<?php

namespace App\Modules\LeadAutomation\Telegram\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LeadAutomation\Telegram\Events\TelegramMessageEvent;
use App\Modules\LeadAutomation\Telegram\Jobs\SendTelegramMessage;
use App\Modules\LeadAutomation\Telegram\Models\TelegramContact;
use App\Modules\LeadAutomation\Telegram\Models\TelegramConversation;
use App\Modules\LeadAutomation\Telegram\Models\TelegramMessage;
use App\Modules\LeadAutomation\Telegram\Models\TelegramWebhookEvent;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TelegramChannelController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('q')->toString();
        $selectedId = $request->integer('conversation');

        $conversations = TelegramConversation::query()
            ->with('contact')
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('contact', function ($cq) use ($search) {
                    $cq->where('username', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")
                        ->orWhere('chat_id', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('last_message_at')
            ->limit(50)
            ->get();

        $activeConversation = $selectedId
            ? $conversations->firstWhere('id', $selectedId)
            : $conversations->first();

        $messages = $activeConversation
            ? TelegramMessage::query()->where('conversation_id', $activeConversation->id)->orderBy('id')->get()
            : collect();

        $formatContactName = static fn (TelegramContact $c): string => trim(($c->first_name ?? '').' '.($c->last_name ?? ''))
            ?: ($c->username ? '@'.$c->username : 'Chat '.$c->chat_id);

        return Inertia::render('LeadAutomation/ChannelWorkspace', [
            'channel' => 'telegram',
            'channelTitle' => 'Telegram Automation',
            'channelSubtitle' => 'Dedicated Telegram Bot API pipeline (telegram_contacts & telegram_messages)',
            'search' => $search,
            'stats' => [
                'contacts' => TelegramContact::query()->count(),
                'conversations' => TelegramConversation::query()->count(),
                'messages' => TelegramMessage::query()->count(),
                'failed_messages' => TelegramMessage::query()->where('delivery_status', 'failed')->count(),
                'webhook_events' => TelegramWebhookEvent::query()->count(),
            ],
            'conversations' => $conversations->map(fn (TelegramConversation $c) => [
                'id' => $c->id,
                'status' => $c->status,
                'ai_auto_reply' => $c->ai_auto_reply,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'contact' => [
                    'id' => $c->contact->id,
                    'display_name' => $formatContactName($c->contact),
                    'identifier' => $c->contact->username ? '@'.$c->contact->username : $c->contact->chat_id,
                ],
            ])->values(),
            'activeConversation' => $activeConversation ? [
                'id' => $activeConversation->id,
                'status' => $activeConversation->status,
                'ai_auto_reply' => $activeConversation->ai_auto_reply,
                'contact' => [
                    'id' => $activeConversation->contact->id,
                    'display_name' => $formatContactName($activeConversation->contact),
                    'identifier' => $activeConversation->contact->username ? '@'.$activeConversation->contact->username : $activeConversation->contact->chat_id,
                ],
            ] : null,
            'messages' => $messages->map(fn (TelegramMessage $m) => [
                'id' => $m->id,
                'direction' => $m->direction,
                'message_type' => $m->message_type,
                'message_content' => $m->message_content,
                'ai_generated' => $m->ai_generated,
                'ai_model' => $m->ai_model,
                'delivery_status' => $m->delivery_status,
                'processing_status' => $m->processing_status,
                'error_message' => $m->error_message,
                'created_at' => $m->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function sendReply(Request $request, TelegramConversation $conversation, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
        ]);

        $outbound = TelegramMessage::query()->create([
            'contact_id' => $conversation->contact_id,
            'conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'message_type' => 'text',
            'message_content' => $validated['message'],
            'ai_generated' => false,
            'delivery_status' => 'pending',
            'processing_status' => 'processing',
            'sent_by_user_id' => $request->user()->id,
        ]);

        $conversation->update(['last_message_at' => now()]);

        SendTelegramMessage::dispatch($outbound->id)->onQueue('telegram');
        broadcast(new TelegramMessageEvent('manual_reply_queued', $conversation->id, $outbound->id, 'outbound', 'pending'));

        $auditLogger->log(
            action: 'telegram.manual_reply',
            module: 'lead_automation',
            summary: "Queued manual Telegram reply in conversation #{$conversation->id}.",
            auditable: $outbound,
            request: $request,
        );

        return back()->with('success', 'Telegram reply queued for delivery.');
    }

    public function toggleAutoReply(TelegramConversation $conversation): RedirectResponse
    {
        $conversation->update(['ai_auto_reply' => ! $conversation->ai_auto_reply]);

        return back()->with('info', 'Telegram AI auto-reply '.($conversation->ai_auto_reply ? 'enabled' : 'paused').' for this conversation.');
    }

    public function retryMessage(TelegramMessage $message): RedirectResponse
    {
        if ($message->direction !== 'outbound') {
            return back()->with('error', 'Only outbound messages can be retried.');
        }

        $message->update([
            'delivery_status' => 'pending',
            'processing_status' => 'processing',
            'error_message' => null,
        ]);

        SendTelegramMessage::dispatch($message->id)->onQueue('telegram');

        return back()->with('info', 'Telegram message re-queued.');
    }
}
