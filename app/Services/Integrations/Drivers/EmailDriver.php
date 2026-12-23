<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use Illuminate\Support\Facades\Http;

class EmailDriver extends AbstractIntegrationDriver
{
    public function provider(): string
    {
        return 'email';
    }

    public function displayName(): string
    {
        return 'Email Provider (OAuth 2.0 / SMTP-IMAP)';
    }

    public function description(): string
    {
        return 'Independent Email automation pipeline supporting Gmail/Microsoft OAuth 2.0 or custom IMAP/SMTP.';
    }

    public function category(): string
    {
        return 'channel';
    }

    public function webhookPath(): ?string
    {
        return '/webhooks/email';
    }

    public function supportsOAuth(): bool
    {
        return true;
    }

    public function schema(): array
    {
        return [
            [
                'key' => 'provider_type',
                'label' => 'Email Provider Mode',
                'type' => 'select',
                'secret' => false,
                'required' => true,
                'options' => [
                    ['value' => 'gmail_oauth', 'label' => 'Google Gmail (OAuth 2.0)'],
                    ['value' => 'microsoft_oauth', 'label' => 'Microsoft 365 / Outlook (OAuth 2.0)'],
                    ['value' => 'custom_oauth', 'label' => 'Custom OAuth 2.0 Provider'],
                    ['value' => 'imap_smtp', 'label' => 'Direct IMAP / SMTP Credentials'],
                ],
            ],
            ['key' => 'mailbox_email', 'label' => 'Mailbox Email Address', 'type' => 'text', 'secret' => false, 'required' => true, 'placeholder' => 'support@company.com'],
            ['key' => 'oauth_client_id', 'label' => 'OAuth Client ID', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'Client ID from Google/Microsoft'],
            ['key' => 'oauth_client_secret', 'label' => 'OAuth Client Secret', 'type' => 'password', 'secret' => true, 'required' => false, 'placeholder' => 'OAuth Client Secret'],
            ['key' => 'authorization_endpoint', 'label' => 'Authorization Endpoint (Optional override)', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'Auto-filled for Gmail/Microsoft'],
            ['key' => 'token_endpoint', 'label' => 'Token Endpoint (Optional override)', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'Auto-filled for Gmail/Microsoft'],
            ['key' => 'scopes', 'label' => 'OAuth Scopes', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'https://www.googleapis.com/auth/gmail.modify'],
            ['key' => 'imap_host', 'label' => 'IMAP Host (IMAP/SMTP mode)', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'imap.example.com'],
            ['key' => 'imap_port', 'label' => 'IMAP Port', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => '993'],
            ['key' => 'smtp_host', 'label' => 'SMTP Host (IMAP/SMTP mode)', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => 'smtp.example.com'],
            ['key' => 'smtp_port', 'label' => 'SMTP Port', 'type' => 'text', 'secret' => false, 'required' => false, 'placeholder' => '587'],
            ['key' => 'smtp_password', 'label' => 'App Password / SMTP Secret', 'type' => 'password', 'secret' => true, 'required' => false, 'placeholder' => 'Secret for IMAP/SMTP mode'],
        ];
    }

    public function hasMinimumConfiguration(array $settings, array $secrets): bool
    {
        $mode = (string) ($settings['provider_type'] ?? 'gmail_oauth');
        if (empty($settings['mailbox_email'])) {
            return false;
        }

        if ($mode === 'imap_smtp') {
            return ! empty($settings['imap_host']) && ! empty($settings['smtp_host']) && ! empty($secrets['smtp_password']);
        }

        return ! empty($settings['oauth_client_id']) && ! empty($secrets['oauth_client_secret']);
    }

    public function buildAuthorizationUrl(Integration $integration, string $state, string $codeChallenge, string $redirectUri): ?string
    {
        $settings = $integration->settings ?? [];
        $mode = (string) ($settings['provider_type'] ?? 'gmail_oauth');
        $clientId = (string) ($settings['oauth_client_id'] ?? '');

        if ($clientId === '' || $mode === 'imap_smtp') {
            return null;
        }

        [$authEndpoint, $defaultScopes] = match ($mode) {
            'microsoft_oauth' => [
                'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
                'offline_access https://graph.microsoft.com/Mail.ReadWrite https://graph.microsoft.com/Mail.Send User.Read',
            ],
            'custom_oauth' => [
                (string) ($settings['authorization_endpoint'] ?? ''),
                (string) ($settings['scopes'] ?? ''),
            ],
            default => [
                'https://accounts.google.com/o/oauth2/v2/auth',
                'https://www.googleapis.com/auth/gmail.readonly https://www.googleapis.com/auth/gmail.send',
            ],
        };

        $endpoint = ! empty($settings['authorization_endpoint']) ? (string) $settings['authorization_endpoint'] : $authEndpoint;
        if ($endpoint === '') {
            return null;
        }

        $scopes = ! empty($settings['scopes']) ? (string) $settings['scopes'] : $defaultScopes;

        $params = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $scopes,
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'access_type' => 'offline',
            'prompt' => 'consent',
        ]);

        return "{$endpoint}?{$params}";
    }

    public function exchangeOAuthCode(Integration $integration, array $secrets, string $code, string $codeVerifier, string $redirectUri): array
    {
        $settings = $integration->settings ?? [];
        $mode = (string) ($settings['provider_type'] ?? 'gmail_oauth');
        $clientId = (string) ($settings['oauth_client_id'] ?? '');
        $clientSecret = (string) ($secrets['oauth_client_secret'] ?? '');

        $defaultTokenUrl = match ($mode) {
            'microsoft_oauth' => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
            'custom_oauth' => (string) ($settings['token_endpoint'] ?? ''),
            default => 'https://oauth2.googleapis.com/token',
        };

        $tokenUrl = ! empty($settings['token_endpoint']) ? (string) $settings['token_endpoint'] : $defaultTokenUrl;

        $response = Http::asForm()->timeout(15)->post($tokenUrl, [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'code' => $code,
            'code_verifier' => $codeVerifier,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
        ]);

        if (! $response->successful() || empty($response->json('access_token'))) {
            throw new \RuntimeException('OAuth token exchange failed (HTTP '.$response->status().').');
        }

        return [
            'access_token' => (string) $response->json('access_token'),
            'refresh_token' => $response->json('refresh_token'),
            'expires_in' => $response->json('expires_in'),
        ];
    }

    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult
    {
        $settings = $integration->settings ?? [];
        $mode = (string) ($settings['provider_type'] ?? 'gmail_oauth');

        if ($mode === 'imap_smtp') {
            $imapHost = (string) ($settings['imap_host'] ?? '');
            $imapPort = (int) ($settings['imap_port'] ?? 993);
            $smtpHost = (string) ($settings['smtp_host'] ?? '');
            $smtpPort = (int) ($settings['smtp_port'] ?? 587);

            if ($imapHost === '' || $smtpHost === '' || empty($secrets['smtp_password'])) {
                return new ConnectionTestResult(false, 'IMAP host, SMTP host, and password are required.');
            }

            $socket = @fsockopen($smtpHost, $smtpPort, $errno, $errstr, 6);
            if (! $socket) {
                return new ConnectionTestResult(false, "Unable to reach SMTP server {$smtpHost}:{$smtpPort} ({$errstr}).");
            }
            fclose($socket);

            return new ConnectionTestResult(true, "SMTP endpoint {$smtpHost}:{$smtpPort} reachable for {$settings['mailbox_email']}.");
        }

        $accessToken = $secrets['access_token'] ?? '';
        if ($accessToken === '') {
            return new ConnectionTestResult(false, 'OAuth authorization has not been completed yet. Click "Authorize with OAuth".');
        }

        $profileUrl = $mode === 'microsoft_oauth'
            ? 'https://graph.microsoft.com/v1.0/me'
            : 'https://gmail.googleapis.com/gmail/v1/users/me/profile';

        $response = Http::withToken($accessToken)->timeout(12)->get($profileUrl);

        if (! $response->successful()) {
            return new ConnectionTestResult(false, 'Email OAuth token verification failed (HTTP '.$response->status().').');
        }

        $emailAddress = $response->json('emailAddress') ?? $response->json('mail') ?? $settings['mailbox_email'] ?? 'mailbox';

        return new ConnectionTestResult(true, "Email OAuth verified for {$emailAddress}.", ['email' => $emailAddress]);
    }
}
