<?php

namespace App\Modules\LeadAutomation\Shared\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AIAgent;
use App\Models\Integration;
use App\Modules\LeadAutomation\Email\Models\EmailContact;
use App\Modules\LeadAutomation\Email\Models\EmailConversation;
use App\Modules\LeadAutomation\Email\Models\EmailDeliveryLog;
use App\Modules\LeadAutomation\Email\Models\EmailMessage;
use App\Modules\LeadAutomation\Email\Models\EmailSyncLog;
use App\Modules\LeadAutomation\Facebook\Models\FacebookContact;
use App\Modules\LeadAutomation\Facebook\Models\FacebookConversation;
use App\Modules\LeadAutomation\Facebook\Models\FacebookDeliveryLog;
use App\Modules\LeadAutomation\Facebook\Models\FacebookMessage;
use App\Modules\LeadAutomation\Facebook\Models\FacebookWebhookEvent;
use App\Modules\LeadAutomation\Instagram\Models\InstagramContact;
use App\Modules\LeadAutomation\Instagram\Models\InstagramConversation;
use App\Modules\LeadAutomation\Instagram\Models\InstagramDeliveryLog;
use App\Modules\LeadAutomation\Instagram\Models\InstagramMessage;
use App\Modules\LeadAutomation\Instagram\Models\InstagramWebhookEvent;
use App\Modules\LeadAutomation\Telegram\Models\TelegramContact;
use App\Modules\LeadAutomation\Telegram\Models\TelegramConversation;
use App\Modules\LeadAutomation\Telegram\Models\TelegramDeliveryLog;
use App\Modules\LeadAutomation\Telegram\Models\TelegramMessage;
use App\Modules\LeadAutomation\Telegram\Models\TelegramWebhookEvent;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppContact;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppConversation;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppDeliveryLog;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppMessage;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppWebhookEvent;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LeadAutomationOverviewController extends Controller
{
    public function overview(): Response
    {
        $integrations = Integration::query()
            ->whereIn('provider', ['whatsapp', 'telegram', 'facebook', 'instagram', 'email'])
            ->get()
            ->keyBy('provider');

        $agents = AIAgent::query()->get()->keyBy('channel');

        $channels = [
            [
                'channel' => 'whatsapp',
                'name' => 'WhatsApp',
                'href' => '/lead-automation/whatsapp',
                'queue' => 'whatsapp',
                'integration_status' => $integrations->get('whatsapp')?->status ?? 'not_connected',
                'agent_enabled' => $agents->get('whatsapp')?->is_enabled ?? false,
                'contacts' => WhatsAppContact::query()->count(),
                'conversations' => WhatsAppConversation::query()->count(),
                'messages' => WhatsAppMessage::query()->count(),
                'failed' => WhatsAppMessage::query()->where('delivery_status', 'failed')->count(),
            ],
            [
                'channel' => 'telegram',
                'name' => 'Telegram',
                'href' => '/lead-automation/telegram',
                'queue' => 'telegram',
                'integration_status' => $integrations->get('telegram')?->status ?? 'not_connected',
                'agent_enabled' => $agents->get('telegram')?->is_enabled ?? false,
                'contacts' => TelegramContact::query()->count(),
                'conversations' => TelegramConversation::query()->count(),
                'messages' => TelegramMessage::query()->count(),
                'failed' => TelegramMessage::query()->where('delivery_status', 'failed')->count(),
            ],
            [
                'channel' => 'facebook',
                'name' => 'Facebook Messenger',
                'href' => '/lead-automation/facebook',
                'queue' => 'facebook',
                'integration_status' => $integrations->get('facebook')?->status ?? 'not_connected',
                'agent_enabled' => $agents->get('facebook')?->is_enabled ?? false,
                'contacts' => FacebookContact::query()->count(),
                'conversations' => FacebookConversation::query()->count(),
                'messages' => FacebookMessage::query()->count(),
                'failed' => FacebookMessage::query()->where('delivery_status', 'failed')->count(),
            ],
            [
                'channel' => 'instagram',
                'name' => 'Instagram',
                'href' => '/lead-automation/instagram',
                'queue' => 'instagram',
                'integration_status' => $integrations->get('instagram')?->status ?? 'not_connected',
                'agent_enabled' => $agents->get('instagram')?->is_enabled ?? false,
                'contacts' => InstagramContact::query()->count(),
                'conversations' => InstagramConversation::query()->count(),
                'messages' => InstagramMessage::query()->count(),
                'failed' => InstagramMessage::query()->where('delivery_status', 'failed')->count(),
            ],
            [
                'channel' => 'email',
                'name' => 'Email',
                'href' => '/lead-automation/email',
                'queue' => 'email',
                'integration_status' => $integrations->get('email')?->status ?? 'not_connected',
                'agent_enabled' => $agents->get('email')?->is_enabled ?? false,
                'contacts' => EmailContact::query()->count(),
                'conversations' => EmailConversation::query()->count(),
                'messages' => EmailMessage::query()->count(),
                'failed' => EmailMessage::query()->where('delivery_status', 'failed')->count(),
            ],
        ];

        return Inertia::render('LeadAutomation/Overview', [
            'channels' => $channels,
        ]);
    }

    public function conversations(Request $request): Response
    {
        $channel = $request->string('channel', 'all')->toString();
        $allowed = ['all', 'whatsapp', 'telegram', 'facebook', 'instagram', 'email'];
        if (! in_array($channel, $allowed, true)) {
            $channel = 'all';
        }

        $targetChannels = $channel === 'all'
            ? ['whatsapp', 'telegram', 'facebook', 'instagram', 'email']
            : [$channel];

        $rows = collect();

        foreach ($targetChannels as $ch) {
            $items = match ($ch) {
                'telegram' => TelegramConversation::query()->with('contact')->latest('last_message_at')->limit(50)->get()->map(fn ($c) => [
                    'key' => "telegram-{$c->id}",
                    'id' => $c->id,
                    'channel' => 'telegram',
                    'channel_label' => 'Telegram',
                    'contact_name' => trim(($c->contact?->first_name ?? '').' '.($c->contact?->last_name ?? ''))
                        ?: ($c->contact?->username ? '@'.$c->contact->username : 'Chat '.($c->contact?->chat_id ?? $c->id)),
                    'identifier' => $c->contact?->username ? '@'.$c->contact->username : ($c->contact?->chat_id ?? ''),
                    'status' => $c->status,
                    'ai_auto_reply' => (bool) $c->ai_auto_reply,
                    'last_message_at' => $c->last_message_at?->toIso8601String(),
                    'href' => "/lead-automation/telegram?conversation={$c->id}",
                ]),
                'facebook' => FacebookConversation::query()->with('contact')->latest('last_message_at')->limit(50)->get()->map(fn ($c) => [
                    'key' => "facebook-{$c->id}",
                    'id' => $c->id,
                    'channel' => 'facebook',
                    'channel_label' => 'Facebook Messenger',
                    'contact_name' => $c->contact?->full_name ?? 'Facebook User',
                    'identifier' => $c->contact?->psid ?? '',
                    'status' => $c->status,
                    'ai_auto_reply' => (bool) $c->ai_auto_reply,
                    'last_message_at' => $c->last_message_at?->toIso8601String(),
                    'href' => "/lead-automation/facebook?conversation={$c->id}",
                ]),
                'instagram' => InstagramConversation::query()->with('contact')->latest('last_message_at')->limit(50)->get()->map(fn ($c) => [
                    'key' => "instagram-{$c->id}",
                    'id' => $c->id,
                    'channel' => 'instagram',
                    'channel_label' => 'Instagram',
                    'contact_name' => $c->contact?->full_name ?? ($c->contact?->ig_username ? '@'.$c->contact->ig_username : 'Instagram User'),
                    'identifier' => $c->contact?->ig_scoped_id ?? '',
                    'status' => $c->status,
                    'ai_auto_reply' => (bool) $c->ai_auto_reply,
                    'last_message_at' => $c->last_message_at?->toIso8601String(),
                    'href' => "/lead-automation/instagram?conversation={$c->id}",
                ]),
                'email' => EmailConversation::query()->with('contact')->latest('last_message_at')->limit(50)->get()->map(fn ($c) => [
                    'key' => "email-{$c->id}",
                    'id' => $c->id,
                    'channel' => 'email',
                    'channel_label' => 'Email',
                    'contact_name' => $c->contact?->display_name ?? $c->contact?->email_address ?? 'Email Contact',
                    'identifier' => $c->contact?->email_address ?? '',
                    'status' => $c->status,
                    'ai_auto_reply' => (bool) $c->ai_auto_reply,
                    'last_message_at' => $c->last_message_at?->toIso8601String(),
                    'href' => "/lead-automation/email?conversation={$c->id}",
                ]),
                default => WhatsAppConversation::query()->with('contact')->latest('last_message_at')->limit(50)->get()->map(fn ($c) => [
                    'key' => "whatsapp-{$c->id}",
                    'id' => $c->id,
                    'channel' => 'whatsapp',
                    'channel_label' => 'WhatsApp',
                    'contact_name' => $c->contact?->profile_name ?? $c->contact?->phone_number ?? 'WhatsApp Contact',
                    'identifier' => $c->contact?->phone_number ?? '',
                    'status' => $c->status,
                    'ai_auto_reply' => (bool) $c->ai_auto_reply,
                    'last_message_at' => $c->last_message_at?->toIso8601String(),
                    'href' => "/lead-automation/whatsapp?conversation={$c->id}",
                ]),
            };

            $rows = $rows->concat($items);
        }

        $conversations = $rows
            ->sortByDesc('last_message_at')
            ->values()
            ->take(100);

        return Inertia::render('LeadAutomation/Conversations', [
            'activeChannel' => $channel,
            'conversations' => $conversations,
        ]);
    }

    public function contacts(Request $request): Response
    {
        $channel = $request->string('channel', 'whatsapp')->toString();
        if (! in_array($channel, ['whatsapp', 'telegram', 'facebook', 'instagram', 'email'], true)) {
            $channel = 'whatsapp';
        }

        $contacts = match ($channel) {
            'telegram' => TelegramContact::query()->latest('last_interaction_at')->limit(100)->get()->map(fn ($c) => [
                'id' => $c->id,
                'name' => trim(($c->first_name ?? '').' '.($c->last_name ?? '')) ?: ($c->username ?? 'Telegram User'),
                'identifier' => $c->username ? '@'.$c->username : $c->chat_id,
                'table' => 'telegram_contacts',
                'last_interaction_at' => $c->last_interaction_at?->toIso8601String(),
            ]),
            'facebook' => FacebookContact::query()->latest('last_interaction_at')->limit(100)->get()->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->full_name ?? 'Facebook User',
                'identifier' => $c->psid,
                'table' => 'facebook_contacts',
                'last_interaction_at' => $c->last_interaction_at?->toIso8601String(),
            ]),
            'instagram' => InstagramContact::query()->latest('last_interaction_at')->limit(100)->get()->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->full_name ?? ($c->ig_username ? '@'.$c->ig_username : 'Instagram User'),
                'identifier' => $c->ig_scoped_id,
                'table' => 'instagram_contacts',
                'last_interaction_at' => $c->last_interaction_at?->toIso8601String(),
            ]),
            'email' => EmailContact::query()->latest('last_interaction_at')->limit(100)->get()->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->display_name ?? $c->email_address,
                'identifier' => $c->email_address,
                'table' => 'email_contacts',
                'last_interaction_at' => $c->last_interaction_at?->toIso8601String(),
            ]),
            default => WhatsAppContact::query()->latest('last_interaction_at')->limit(100)->get()->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->profile_name ?? $c->phone_number,
                'identifier' => $c->phone_number,
                'table' => 'whatsapp_contacts',
                'last_interaction_at' => $c->last_interaction_at?->toIso8601String(),
            ]),
        };

        return Inertia::render('LeadAutomation/Contacts', [
            'activeChannel' => $channel,
            'contacts' => $contacts->values(),
        ]);
    }

    public function logs(Request $request): Response
    {
        $channel = $request->string('channel', 'whatsapp')->toString();
        if (! in_array($channel, ['whatsapp', 'telegram', 'facebook', 'instagram', 'email'], true)) {
            $channel = 'whatsapp';
        }

        [$events, $deliveries] = match ($channel) {
            'telegram' => [
                TelegramWebhookEvent::query()->latest('id')->limit(30)->get(),
                TelegramDeliveryLog::query()->latest('id')->limit(30)->get(),
            ],
            'facebook' => [
                FacebookWebhookEvent::query()->latest('id')->limit(30)->get(),
                FacebookDeliveryLog::query()->latest('id')->limit(30)->get(),
            ],
            'instagram' => [
                InstagramWebhookEvent::query()->latest('id')->limit(30)->get(),
                InstagramDeliveryLog::query()->latest('id')->limit(30)->get(),
            ],
            'email' => [
                EmailSyncLog::query()->latest('id')->limit(30)->get(),
                EmailDeliveryLog::query()->latest('id')->limit(30)->get(),
            ],
            default => [
                WhatsAppWebhookEvent::query()->latest('id')->limit(30)->get(),
                WhatsAppDeliveryLog::query()->latest('id')->limit(30)->get(),
            ],
        };

        return Inertia::render('LeadAutomation/AutomationLogs', [
            'activeChannel' => $channel,
            'events' => $events->map(fn ($e) => [
                'id' => $e->id,
                'status' => $e->processing_status,
                'error_message' => $e->error_message,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->values(),
            'deliveries' => $deliveries->map(fn ($d) => [
                'id' => $d->id,
                'status' => $d->status,
                'external_message_id' => $d->external_message_id,
                'error_message' => $d->error_message,
                'occurred_at' => $d->occurred_at?->toIso8601String(),
            ])->values(),
        ]);
    }
}
