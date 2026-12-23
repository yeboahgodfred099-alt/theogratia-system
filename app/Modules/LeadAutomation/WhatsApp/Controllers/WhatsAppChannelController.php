<?php

namespace App\Modules\LeadAutomation\WhatsApp\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LeadAutomation\WhatsApp\Events\WhatsAppMessageEvent;
use App\Modules\LeadAutomation\WhatsApp\Jobs\SendWhatsAppMessage;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppContact;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppConversation;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppMessage;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppWebhookEvent;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WhatsAppChannelController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('q')->toString();
        $selectedId = $request->integer('conversation');

        $conversations = WhatsAppConversation::query()
            ->with(['contact', 'assignee:id,name'])
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('contact', function ($cq) use ($search) {
                    $cq->where('profile_name', 'like', "%{$search}%")
                        ->orWhere('phone_number', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('last_message_at')
            ->limit(50)
            ->get();

        $activeConversation = $selectedId
            ? $conversations->firstWhere('id', $selectedId)
            : $conversations->first();

        $messages = $activeConversation
            ? WhatsAppMessage::query()
                ->where('conversation_id', $activeConversation->id)
                ->orderBy('id')
                ->get()
            : collect();

        return Inertia::render('LeadAutomation/ChannelWorkspace', [
            'channel' => 'whatsapp',
            'channelTitle' => 'WhatsApp Automation',
            'channelSubtitle' => 'Dedicated WhatsApp Business API pipeline (whatsapp_contacts & whatsapp_messages)',
            'search' => $search,
            'stats' => [
                'contacts' => WhatsAppContact::query()->count(),
                'conversations' => WhatsAppConversation::query()->count(),
                'messages' => WhatsAppMessage::query()->count(),
                'failed_messages' => WhatsAppMessage::query()->where('delivery_status', 'failed')->count(),
                'webhook_events' => WhatsAppWebhookEvent::query()->count(),
            ],
            'conversations' => $conversations->map(fn (WhatsAppConversation $c) => [
                'id' => $c->id,
                'status' => $c->status,
                'ai_auto_reply' => $c->ai_auto_reply,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'contact' => [
                    'id' => $c->contact->id,
                    'display_name' => $c->contact->profile_name ?? $c->contact->phone_number,
                    'identifier' => $c->contact->phone_number,
                ],
            ])->values(),
            'activeConversation' => $activeConversation ? [
                'id' => $activeConversation->id,
                'status' => $activeConversation->status,
                'ai_auto_reply' => $activeConversation->ai_auto_reply,
                'contact' => [
                    'id' => $activeConversation->contact->id,
                    'display_name' => $activeConversation->contact->profile_name ?? $activeConversation->contact->phone_number,
                    'identifier' => $activeConversation->contact->phone_number,
                ],
            ] : null,
            'messages' => $messages->map(fn (WhatsAppMessage $m) => [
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

    public function sendReply(Request $request, WhatsAppConversation $conversation, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
        ]);

        $outbound = WhatsAppMessage::query()->create([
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

        SendWhatsAppMessage::dispatch($outbound->id)->onQueue('whatsapp');
        broadcast(new WhatsAppMessageEvent('manual_reply_queued', $conversation->id, $outbound->id, 'outbound', 'pending'));

        $auditLogger->log(
            action: 'whatsapp.manual_reply',
            module: 'lead_automation',
            summary: "Queued manual WhatsApp reply in conversation #{$conversation->id}.",
            auditable: $outbound,
            request: $request,
        );

        return back()->with('success', 'WhatsApp reply queued for delivery.');
    }

    public function toggleAutoReply(WhatsAppConversation $conversation): RedirectResponse
    {
        $conversation->update(['ai_auto_reply' => ! $conversation->ai_auto_reply]);

        return back()->with('info', 'WhatsApp AI auto-reply '.($conversation->ai_auto_reply ? 'enabled' : 'paused').' for this conversation.');
    }

    public function retryMessage(WhatsAppMessage $message): RedirectResponse
    {
        if ($message->direction !== 'outbound') {
            return back()->with('error', 'Only outbound messages can be retried.');
        }

        $message->update([
            'delivery_status' => 'pending',
            'processing_status' => 'processing',
            'error_message' => null,
        ]);

        SendWhatsAppMessage::dispatch($message->id)->onQueue('whatsapp');

        return back()->with('info', 'WhatsApp message re-queued.');
    }
}
