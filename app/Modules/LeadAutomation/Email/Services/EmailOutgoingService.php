<?php

namespace App\Modules\LeadAutomation\Email\Services;

use App\Modules\LeadAutomation\Email\Events\EmailMessageEvent;
use App\Modules\LeadAutomation\Email\Models\EmailDeliveryLog;
use App\Modules\LeadAutomation\Email\Models\EmailMessage;
use App\Services\Encryption\SecretVaultService;
use App\Services\Integrations\IntegrationManager;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email as SymfonyEmail;

class EmailOutgoingService
{
    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly SecretVaultService $vault,
    ) {}

    public function send(EmailMessage $message): void
    {
        $creds = $this->integrations->getActiveCredentials('email');
        $integration = $creds['integration'];
        $secrets = $creds['secrets'];

        if (! $integration->is_enabled) {
            throw new \RuntimeException('Email integration is disabled.');
        }

        $settings = $integration->settings ?? [];
        $mode = (string) ($settings['provider_type'] ?? 'gmail_oauth');
        $recipient = $message->contact->email_address;
        $subject = $message->subject ?: ('Re: '.($message->conversation->subject ?? 'Your Enquiry'));

        try {
            $providerMessageId = match ($mode) {
                'microsoft_oauth' => $this->sendViaMicrosoftGraph($secrets, $recipient, $subject, (string) $message->message_content),
                'imap_smtp' => $this->sendViaSmtp($settings, $secrets, $recipient, $subject, (string) $message->message_content),
                default => $this->sendViaGmail($settings, $secrets, $recipient, $subject, (string) $message->message_content, $message->in_reply_to),
            };
        } catch (\Throwable $e) {
            $err = $this->vault->sanitizeErrorMessage($e->getMessage(), $secrets);

            $message->update([
                'delivery_status' => 'failed',
                'processing_status' => 'failed',
                'error_message' => $err,
            ]);

            EmailDeliveryLog::query()->create([
                'message_id' => $message->id,
                'status' => 'failed',
                'error_message' => $err,
                'occurred_at' => now(),
            ]);

            broadcast(new EmailMessageEvent('delivery_failed', $message->conversation_id, $message->id, 'outbound', 'failed'));

            throw new \RuntimeException("Email send failed: {$err}", 0, $e);
        }

        $message->update([
            'external_message_id' => $providerMessageId ?: $message->external_message_id,
            'delivery_status' => 'sent',
            'processing_status' => 'completed',
            'sent_at' => now(),
            'error_message' => null,
        ]);

        EmailDeliveryLog::query()->create([
            'message_id' => $message->id,
            'external_message_id' => $providerMessageId ?: null,
            'status' => 'sent',
            'provider_response' => ['mode' => $mode],
            'occurred_at' => now(),
        ]);

        broadcast(new EmailMessageEvent('message_sent', $message->conversation_id, $message->id, 'outbound', 'sent'));
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, string>  $secrets
     */
    private function sendViaGmail(
        array $settings,
        array $secrets,
        string $to,
        string $subject,
        string $body,
        ?string $inReplyTo,
    ): string {
        $accessToken = $secrets['access_token'] ?? '';
        if ($accessToken === '') {
            throw new \RuntimeException('Gmail OAuth access token is missing.');
        }

        $from = (string) ($settings['mailbox_email'] ?? '');
        $headers = [
            "To: {$to}",
            "Subject: {$subject}",
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
        ];
        if ($from !== '') {
            array_unshift($headers, "From: {$from}");
        }
        if ($inReplyTo) {
            $headers[] = "In-Reply-To: {$inReplyTo}";
            $headers[] = "References: {$inReplyTo}";
        }

        $rawMime = implode("\r\n", $headers)."\r\n\r\n{$body}";
        $encoded = rtrim(strtr(base64_encode($rawMime), '+/', '-_'), '=');

        $response = Http::withToken($accessToken)
            ->timeout(15)
            ->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', [
                'raw' => $encoded,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('Gmail API rejected message (HTTP '.$response->status().').');
        }

        return (string) ($response->json('id') ?? '');
    }

    /**
     * @param  array<string, string>  $secrets
     */
    private function sendViaMicrosoftGraph(array $secrets, string $to, string $subject, string $body): string
    {
        $accessToken = $secrets['access_token'] ?? '';
        if ($accessToken === '') {
            throw new \RuntimeException('Microsoft Graph OAuth access token is missing.');
        }

        $response = Http::withToken($accessToken)
            ->timeout(15)
            ->post('https://graph.microsoft.com/v1.0/me/sendMail', [
                'message' => [
                    'subject' => $subject,
                    'body' => ['contentType' => 'Text', 'content' => $body],
                    'toRecipients' => [
                        ['emailAddress' => ['address' => $to]],
                    ],
                ],
                'saveToSentItems' => true,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('Microsoft Graph sendMail failed (HTTP '.$response->status().').');
        }

        return 'graph-'.uniqid();
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, string>  $secrets
     */
    private function sendViaSmtp(array $settings, array $secrets, string $to, string $subject, string $body): string
    {
        $host = (string) ($settings['smtp_host'] ?? '');
        $port = (int) ($settings['smtp_port'] ?? 587);
        $username = (string) ($settings['mailbox_email'] ?? '');
        $password = (string) ($secrets['smtp_password'] ?? '');

        if ($host === '' || $username === '' || $password === '') {
            throw new \RuntimeException('SMTP configuration is incomplete.');
        }

        $dsn = sprintf(
            'smtp://%s:%s@%s:%d',
            rawurlencode($username),
            rawurlencode($password),
            $host,
            $port
        );

        $mailer = new Mailer(Transport::fromDsn($dsn));
        $email = (new SymfonyEmail)
            ->from($username)
            ->to($to)
            ->subject($subject)
            ->text($body);

        $mailer->send($email);

        return 'smtp-'.uniqid();
    }
}
