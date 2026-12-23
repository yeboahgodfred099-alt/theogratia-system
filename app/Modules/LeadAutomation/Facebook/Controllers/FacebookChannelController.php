<?php

namespace App\Modules\LeadAutomation\Facebook\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LeadAutomation\Facebook\Events\FacebookMessageEvent;
use App\Modules\LeadAutomation\Facebook\Jobs\SendFacebookMessage;
use App\Modules\LeadAutomation\Facebook\Models\FacebookContact;
use App\Modules\LeadAutomation\Facebook\Models\FacebookConversation;
use App\Modules\LeadAutomation\Facebook\Models\FacebookMessage;
use App\Modules\LeadAutomation\Facebook\Models\FacebookWebhookEvent;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FacebookChannelController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('q')->toString();
        $selectedId = $request->integer('conversation');

        $conversations = FacebookConversation::query()
            ->with('contact')
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('contact', function ($cq) use ($search) {
                    $cq->where('full_name', 'like', "%{$search}%")
                        ->orWhere('psid', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('last_message_at')
            ->limit(50)
            ->get();

        $activeConversation = $selectedId
            ? $conversations->firstWhere('id', $selectedId)
            : $conversations->first();

        $messages = $activeConversation
            ? FacebookMessage::query()->where('conversation_id', $activeConversation->id)->orderBy('id')->get()
            : collect();

        return Inertia::render('LeadAutomation/ChannelWorkspace', [
            'channel' => 'facebook',
            'channelTitle' => 'Facebook Messenger Automation',
            'channelSubtitle' => 'Dedicated Facebook Messenger pipeline (facebook_contacts & facebook_messages)',
            'search' => $search,
            'stats' => [
                'contacts' => FacebookContact::query()->count(),
                'conversations' => FacebookConversation::query()->count(),
                'messages' => FacebookMessage::query()->count(),
                'failed_messages' => FacebookMessage::query()->where('delivery_status', 'failed')->count(),
                'webhook_events' => FacebookWebhookEvent::query()->count(),
            ],
            'conversations' => $conversations->map(fn (FacebookConversation $c) => [
                'id' => $c->id,
                'status' => $c->status,
                'ai_auto_reply' => $c->ai_auto_reply,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'contact' => [
                    'id' => $c->contact->id,
                    'display_name' => $c->contact->full_name ?? 'FB User '.$c->contact->psid,
                    'identifier' => 'PSID '.$c->contact->psid,
                ],
            ])->values(),
            'activeConversation' => $activeConversation ? [
                'id' => $activeConversation->id,
                'status' => $activeConversation->status,
                'ai_auto_reply' => $activeConversation->ai_auto_reply,
                'contact' => [
                    'id' => $activeConversation->contact->id,
                    'display_name' => $activeConversation->contact->full_name ?? 'FB User '.$activeConversation->contact->psid,
                    'identifier' => 'PSID '.$activeConversation->contact->psid,
                ],
            ] : null,
            'messages' => $messages->map(fn (FacebookMessage $m) => [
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

    public function sendReply(Request $request, FacebookConversation $conversation, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate(['message' => ['required', 'string', 'max:4000']]);

        $outbound = FacebookMessage::query()->create([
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
        SendFacebookMessage::dispatch($outbound->id)->onQueue('facebook');
        broadcast(new FacebookMessageEvent('manual_reply_queued', $conversation->id, $outbound->id, 'outbound', 'pending'));

        $auditLogger->log(
            action: 'facebook.manual_reply',
            module: 'lead_automation',
            summary: "Queued manual Facebook Messenger reply in conversation #{$conversation->id}.",
            auditable: $outbound,
            request: $request,
        );

        return back()->with('success', 'Facebook Messenger reply queued.');
    }

    public function toggleAutoReply(FacebookConversation $conversation): RedirectResponse
    {
        $conversation->update(['ai_auto_reply' => ! $conversation->ai_auto_reply]);

        return back()->with('info', 'Facebook AI auto-reply '.($conversation->ai_auto_reply ? 'enabled' : 'paused').' for this conversation.');
    }

    public function retryMessage(FacebookMessage $message): RedirectResponse
    {
        if ($message->direction !== 'outbound') {
            return back()->with('error', 'Only outbound messages can be retried.');
        }

        $message->update(['delivery_status' => 'pending', 'processing_status' => 'processing', 'error_message' => null]);
        SendFacebookMessage::dispatch($message->id)->onQueue('facebook');

        return back()->with('info', 'Facebook message re-queued.');
    }
}
