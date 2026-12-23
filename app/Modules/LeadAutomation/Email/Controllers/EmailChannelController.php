<?php

namespace App\Modules\LeadAutomation\Email\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LeadAutomation\Email\Events\EmailMessageEvent;
use App\Modules\LeadAutomation\Email\Jobs\FetchIncomingEmails;
use App\Modules\LeadAutomation\Email\Jobs\SendEmailResponse;
use App\Modules\LeadAutomation\Email\Models\EmailContact;
use App\Modules\LeadAutomation\Email\Models\EmailConversation;
use App\Modules\LeadAutomation\Email\Models\EmailMessage;
use App\Modules\LeadAutomation\Email\Models\EmailSyncLog;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailChannelController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('q')->toString();
        $selectedId = $request->integer('conversation');

        $conversations = EmailConversation::query()
            ->with('contact')
            ->when($search !== '', function ($q) use ($search) {
                $q->where('subject', 'like', "%{$search}%")
                    ->orWhereHas('contact', function ($cq) use ($search) {
                        $cq->where('email_address', 'like', "%{$search}%")
                            ->orWhere('display_name', 'like', "%{$search}%");
                    });
            })
            ->orderByDesc('last_message_at')
            ->limit(50)
            ->get();

        $activeConversation = $selectedId
            ? $conversations->firstWhere('id', $selectedId)
            : $conversations->first();

        $messages = $activeConversation
            ? EmailMessage::query()->where('conversation_id', $activeConversation->id)->orderBy('id')->get()
            : collect();

        return Inertia::render('LeadAutomation/ChannelWorkspace', [
            'channel' => 'email',
            'channelTitle' => 'Email Automation',
            'channelSubtitle' => 'Dedicated Email pipeline (email_contacts & email_messages)',
            'search' => $search,
            'stats' => [
                'contacts' => EmailContact::query()->count(),
                'conversations' => EmailConversation::query()->count(),
                'messages' => EmailMessage::query()->count(),
                'failed_messages' => EmailMessage::query()->where('delivery_status', 'failed')->count(),
                'webhook_events' => EmailSyncLog::query()->count(),
            ],
            'conversations' => $conversations->map(fn (EmailConversation $c) => [
                'id' => $c->id,
                'status' => $c->status,
                'subject' => $c->subject,
                'ai_auto_reply' => $c->ai_auto_reply,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'contact' => [
                    'id' => $c->contact->id,
                    'display_name' => $c->contact->display_name ?? $c->contact->email_address,
                    'identifier' => $c->contact->email_address,
                ],
            ])->values(),
            'activeConversation' => $activeConversation ? [
                'id' => $activeConversation->id,
                'status' => $activeConversation->status,
                'subject' => $activeConversation->subject,
                'ai_auto_reply' => $activeConversation->ai_auto_reply,
                'contact' => [
                    'id' => $activeConversation->contact->id,
                    'display_name' => $activeConversation->contact->display_name ?? $activeConversation->contact->email_address,
                    'identifier' => $activeConversation->contact->email_address,
                ],
            ] : null,
            'messages' => $messages->map(fn (EmailMessage $m) => [
                'id' => $m->id,
                'direction' => $m->direction,
                'message_type' => $m->message_type,
                'subject' => $m->subject,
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

    public function sendReply(Request $request, EmailConversation $conversation, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate(['message' => ['required', 'string', 'max:10000']]);

        $outbound = EmailMessage::query()->create([
            'contact_id' => $conversation->contact_id,
            'conversation_id' => $conversation->id,
            'subject' => 'Re: '.$conversation->subject,
            'direction' => 'outbound',
            'message_type' => 'email',
            'message_content' => $validated['message'],
            'ai_generated' => false,
            'delivery_status' => 'pending',
            'processing_status' => 'processing',
            'sent_by_user_id' => $request->user()->id,
        ]);

        $conversation->update(['last_message_at' => now()]);
        SendEmailResponse::dispatch($outbound->id)->onQueue('email');
        broadcast(new EmailMessageEvent('manual_reply_queued', $conversation->id, $outbound->id, 'outbound', 'pending'));

        $auditLogger->log(
            action: 'email.manual_reply',
            module: 'lead_automation',
            summary: "Queued manual email reply in conversation #{$conversation->id}.",
            auditable: $outbound,
            request: $request,
        );

        return back()->with('success', 'Email reply queued for delivery.');
    }

    public function toggleAutoReply(EmailConversation $conversation): RedirectResponse
    {
        $conversation->update(['ai_auto_reply' => ! $conversation->ai_auto_reply]);

        return back()->with('info', 'Email AI auto-reply '.($conversation->ai_auto_reply ? 'enabled' : 'paused').' for this thread.');
    }

    public function retryMessage(EmailMessage $message): RedirectResponse
    {
        if ($message->direction !== 'outbound') {
            return back()->with('error', 'Only outbound emails can be retried.');
        }

        $message->update(['delivery_status' => 'pending', 'processing_status' => 'processing', 'error_message' => null]);
        SendEmailResponse::dispatch($message->id)->onQueue('email');

        return back()->with('info', 'Email response re-queued.');
    }

    public function syncNow(): RedirectResponse
    {
        FetchIncomingEmails::dispatch()->onQueue('email');

        return back()->with('info', 'Email inbox sync queued.');
    }
}
