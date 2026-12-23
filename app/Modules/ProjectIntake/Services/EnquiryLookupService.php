<?php

namespace App\Modules\ProjectIntake\Services;

use App\Modules\LeadAutomation\Email\Models\EmailConversation;
use App\Modules\LeadAutomation\Facebook\Models\FacebookConversation;
use App\Modules\LeadAutomation\Instagram\Models\InstagramConversation;
use App\Modules\LeadAutomation\Telegram\Models\TelegramConversation;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppConversation;

class EnquiryLookupService
{
    /**
     * Fetch recent Module 1 enquiries across each independent channel table
     * so Module 2 can link and reuse existing client details without duplicate entry.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listRecentEnquiries(int $perChannelLimit = 8): array
    {
        $enquiries = [];

        foreach (WhatsAppConversation::query()->with(['contact', 'messages' => fn ($q) => $q->where('direction', 'inbound')->latest('id')->limit(1)])->latest('last_message_at')->limit($perChannelLimit)->get() as $c) {
            $enquiries[] = [
                'key' => "whatsapp:{$c->id}",
                'channel' => 'whatsapp',
                'conversation_id' => $c->id,
                'contact_id' => $c->contact->id,
                'client_name' => $c->contact->profile_name ?? $c->contact->phone_number,
                'company' => $c->contact->company,
                'email' => '',
                'phone' => $c->contact->phone_number,
                'snippet' => (string) ($c->messages->first()?->message_content ?? ''),
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ];
        }

        foreach (TelegramConversation::query()->with(['contact', 'messages' => fn ($q) => $q->where('direction', 'inbound')->latest('id')->limit(1)])->latest('last_message_at')->limit($perChannelLimit)->get() as $c) {
            $name = trim(($c->contact->first_name ?? '').' '.($c->contact->last_name ?? ''))
                ?: ($c->contact->username ? '@'.$c->contact->username : 'Telegram '.$c->contact->chat_id);
            $enquiries[] = [
                'key' => "telegram:{$c->id}",
                'channel' => 'telegram',
                'conversation_id' => $c->id,
                'contact_id' => $c->contact->id,
                'client_name' => $name,
                'company' => null,
                'email' => '',
                'phone' => '',
                'snippet' => (string) ($c->messages->first()?->message_content ?? ''),
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ];
        }

        foreach (FacebookConversation::query()->with(['contact', 'messages' => fn ($q) => $q->where('direction', 'inbound')->latest('id')->limit(1)])->latest('last_message_at')->limit($perChannelLimit)->get() as $c) {
            $enquiries[] = [
                'key' => "facebook:{$c->id}",
                'channel' => 'facebook',
                'conversation_id' => $c->id,
                'contact_id' => $c->contact->id,
                'client_name' => $c->contact->full_name ?? 'FB '.$c->contact->psid,
                'company' => null,
                'email' => '',
                'phone' => '',
                'snippet' => (string) ($c->messages->first()?->message_content ?? ''),
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ];
        }

        foreach (InstagramConversation::query()->with(['contact', 'messages' => fn ($q) => $q->where('direction', 'inbound')->latest('id')->limit(1)])->latest('last_message_at')->limit($perChannelLimit)->get() as $c) {
            $enquiries[] = [
                'key' => "instagram:{$c->id}",
                'channel' => 'instagram',
                'conversation_id' => $c->id,
                'contact_id' => $c->contact->id,
                'client_name' => $c->contact->ig_username ? '@'.$c->contact->ig_username : ($c->contact->full_name ?? 'IG '.$c->contact->ig_scoped_id),
                'company' => null,
                'email' => '',
                'phone' => '',
                'snippet' => (string) ($c->messages->first()?->message_content ?? ''),
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ];
        }

        foreach (EmailConversation::query()->with(['contact', 'messages' => fn ($q) => $q->where('direction', 'inbound')->latest('id')->limit(1)])->latest('last_message_at')->limit($perChannelLimit)->get() as $c) {
            $enquiries[] = [
                'key' => "email:{$c->id}",
                'channel' => 'email',
                'conversation_id' => $c->id,
                'contact_id' => $c->contact->id,
                'client_name' => $c->contact->display_name ?? $c->contact->email_address,
                'company' => $c->contact->company,
                'email' => $c->contact->email_address,
                'phone' => '',
                'snippet' => trim(($c->subject ? $c->subject.' — ' : '').($c->messages->first()?->message_content ?? '')),
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ];
        }

        usort($enquiries, fn ($a, $b) => strcmp((string) ($b['last_message_at'] ?? ''), (string) ($a['last_message_at'] ?? '')));

        return $enquiries;
    }

    /**
     * Resolve client/contact details directly from a specific Module 1 channel conversation.
     *
     * @return array<string, mixed>|null
     */
    public function resolveEnquiry(string $channel, int $conversationId): ?array
    {
        return match ($channel) {
            'whatsapp' => $this->fromWhatsApp($conversationId),
            'telegram' => $this->fromTelegram($conversationId),
            'facebook' => $this->fromFacebook($conversationId),
            'instagram' => $this->fromInstagram($conversationId),
            'email' => $this->fromEmail($conversationId),
            default => null,
        };
    }

    private function fromWhatsApp(int $conversationId): ?array
    {
        $conv = WhatsAppConversation::query()->with('contact')->find($conversationId);
        if (! $conv) {
            return null;
        }

        return [
            'enquiry_channel' => 'whatsapp',
            'enquiry_conversation_id' => $conv->id,
            'enquiry_contact_id' => $conv->contact->id,
            'client_name' => $conv->contact->profile_name ?? $conv->contact->phone_number,
            'company' => $conv->contact->company,
            'phone' => $conv->contact->phone_number,
            'email' => null,
        ];
    }

    private function fromTelegram(int $conversationId): ?array
    {
        $conv = TelegramConversation::query()->with('contact')->find($conversationId);
        if (! $conv) {
            return null;
        }

        $name = trim(($conv->contact->first_name ?? '').' '.($conv->contact->last_name ?? ''))
            ?: ($conv->contact->username ? '@'.$conv->contact->username : 'Telegram '.$conv->contact->chat_id);

        return [
            'enquiry_channel' => 'telegram',
            'enquiry_conversation_id' => $conv->id,
            'enquiry_contact_id' => $conv->contact->id,
            'client_name' => $name,
            'company' => null,
            'phone' => null,
            'email' => null,
        ];
    }

    private function fromFacebook(int $conversationId): ?array
    {
        $conv = FacebookConversation::query()->with('contact')->find($conversationId);
        if (! $conv) {
            return null;
        }

        return [
            'enquiry_channel' => 'facebook',
            'enquiry_conversation_id' => $conv->id,
            'enquiry_contact_id' => $conv->contact->id,
            'client_name' => $conv->contact->full_name ?? 'FB '.$conv->contact->psid,
            'company' => null,
            'phone' => null,
            'email' => null,
        ];
    }

    private function fromInstagram(int $conversationId): ?array
    {
        $conv = InstagramConversation::query()->with('contact')->find($conversationId);
        if (! $conv) {
            return null;
        }

        return [
            'enquiry_channel' => 'instagram',
            'enquiry_conversation_id' => $conv->id,
            'enquiry_contact_id' => $conv->contact->id,
            'client_name' => $conv->contact->ig_username ? '@'.$conv->contact->ig_username : ($conv->contact->full_name ?? 'IG '.$conv->contact->ig_scoped_id),
            'company' => null,
            'phone' => null,
            'email' => null,
        ];
    }

    private function fromEmail(int $conversationId): ?array
    {
        $conv = EmailConversation::query()->with('contact')->find($conversationId);
        if (! $conv) {
            return null;
        }

        return [
            'enquiry_channel' => 'email',
            'enquiry_conversation_id' => $conv->id,
            'enquiry_contact_id' => $conv->contact->id,
            'client_name' => $conv->contact->display_name ?? $conv->contact->email_address,
            'company' => $conv->contact->company,
            'phone' => null,
            'email' => $conv->contact->email_address,
        ];
    }
}
