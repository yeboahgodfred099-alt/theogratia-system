<?php

namespace App\Modules\LeadAutomation\Instagram\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LeadAutomation\Instagram\Events\InstagramMessageEvent;
use App\Modules\LeadAutomation\Instagram\Jobs\SendInstagramMessage;
use App\Modules\LeadAutomation\Instagram\Models\InstagramContact;
use App\Modules\LeadAutomation\Instagram\Models\InstagramConversation;
use App\Modules\LeadAutomation\Instagram\Models\InstagramMessage;
use App\Modules\LeadAutomation\Instagram\Models\InstagramWebhookEvent;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InstagramChannelController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('q')->toString();
        $selectedId = $request->integer('conversation');

        $conversations = InstagramConversation::query()
            ->with('contact')
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('contact', function ($cq) use ($search) {
                    $cq->where('ig_username', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%")
                        ->orWhere('ig_scoped_id', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('last_message_at')
            ->limit(50)
            ->get();

        $activeConversation = $selectedId
            ? $conversations->firstWhere('id', $selectedId)
            : $conversations->first();

        $messages = $activeConversation
            ? InstagramMessage::query()->where('conversation_id', $activeConversation->id)->orderBy('id')->get()
            : collect();

        return Inertia::render('LeadAutomation/ChannelWorkspace', [
            'channel' => 'instagram',
            'channelTitle' => 'Instagram Automation',
            'channelSubtitle' => 'Dedicated Instagram Messaging pipeline (instagram_contacts & instagram_messages)',
            'search' => $search,
            'stats' => [
                'contacts' => InstagramContact::query()->count(),
                'conversations' => InstagramConversation::query()->count(),
                'messages' => InstagramMessage::query()->count(),
                'failed_messages' => InstagramMessage::query()->where('delivery_status', 'failed')->count(),
                'webhook_events' => InstagramWebhookEvent::query()->count(),
            ],
            'conversations' => $conversations->map(fn (InstagramConversation $c) => [
                'id' => $c->id,
                'status' => $c->status,
                'ai_auto_reply' => $c->ai_auto_reply,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'contact' => [
                    'id' => $c->contact->id,
                    'display_name' => $c->contact->ig_username ? '@'.$c->contact->ig_username : ($c->contact->full_name ?? 'IG '.$c->contact->ig_scoped_id),
                    'identifier' => 'IG '.$c->contact->ig_scoped_id,
                ],
            ])->values(),
            'activeConversation' => $activeConversation ? [
                'id' => $activeConversation->id,
                'status' => $activeConversation->status,
                'ai_auto_reply' => $activeConversation->ai_auto_reply,
                'contact' => [
                    'id' => $activeConversation->contact->id,
                    'display_name' => $activeConversation->contact->ig_username ? '@'.$activeConversation->contact->ig_username : ($activeConversation->contact->full_name ?? 'IG '.$activeConversation->contact->ig_scoped_id),
                    'identifier' => 'IG '.$activeConversation->contact->ig_scoped_id,
                ],
            ] : null,
            'messages' => $messages->map(fn (InstagramMessage $m) => [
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

    public function sendReply(Request $request, InstagramConversation $conversation, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate(['message' => ['required', 'string', 'max:4000']]);

        $outbound = InstagramMessage::query()->create([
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
        SendInstagramMessage::dispatch($outbound->id)->onQueue('instagram');
        broadcast(new InstagramMessageEvent('manual_reply_queued', $conversation->id, $outbound->id, 'outbound', 'pending'));

        $auditLogger->log(
            action: 'instagram.manual_reply',
            module: 'lead_automation',
            summary: "Queued manual Instagram reply in conversation #{$conversation->id}.",
            auditable: $outbound,
            request: $request,
        );

        return back()->with('success', 'Instagram reply queued.');
    }

    public function toggleAutoReply(InstagramConversation $conversation): RedirectResponse
    {
        $conversation->update(['ai_auto_reply' => ! $conversation->ai_auto_reply]);

        return back()->with('info', 'Instagram AI auto-reply '.($conversation->ai_auto_reply ? 'enabled' : 'paused').' for this conversation.');
    }

    public function retryMessage(InstagramMessage $message): RedirectResponse
    {
        if ($message->direction !== 'outbound') {
            return back()->with('error', 'Only outbound messages can be retried.');
        }

        $message->update(['delivery_status' => 'pending', 'processing_status' => 'processing', 'error_message' => null]);
        SendInstagramMessage::dispatch($message->id)->onQueue('instagram');

        return back()->with('info', 'Instagram message re-queued.');
    }
}
