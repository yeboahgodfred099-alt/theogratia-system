<?php

namespace App\Http\Controllers;

use App\Events\SystemPingBroadcast;
use App\Models\AuditLog;
use App\Models\Integration;
use App\Models\User;
use App\Modules\CreativeBrief\Models\CreativeBrief;
use App\Modules\LeadAutomation\Email\Models\EmailMessage;
use App\Modules\LeadAutomation\Facebook\Models\FacebookMessage;
use App\Modules\LeadAutomation\Instagram\Models\InstagramMessage;
use App\Modules\LeadAutomation\Telegram\Models\TelegramMessage;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppMessage;
use App\Modules\ProjectIntake\Models\ProjectRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

        $connectedIntegrations = Integration::query()->where('status', Integration::STATUS_CONNECTED)->count();
        $totalIntegrations = Integration::query()->count();
        $totalChannelMessages = WhatsAppMessage::query()->count()
            + TelegramMessage::query()->count()
            + FacebookMessage::query()->count()
            + InstagramMessage::query()->count()
            + EmailMessage::query()->count();

        $projectRequestsTotal = ProjectRequest::query()->count();
        $projectRequestsPending = ProjectRequest::query()
            ->whereIn('status', ['enquiry_review', 'information_required', 'awaiting_client_agreement', 'awaiting_internal_approval'])
            ->count();

        $briefsTotal = CreativeBrief::query()->count();
        $briefsApproved = CreativeBrief::query()->where('status', 'ready_for_production')->count();

        $recentActivity = AuditLog::query()
            ->with('user:id,name,email')
            ->latest('created_at')
            ->limit(10)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'module' => $log->module,
                'summary' => $log->summary,
                'actor' => $log->user?->name ?? 'System',
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Dashboard/Index', [
            'systemHealth' => [
                'databaseDriver' => config('database.default'),
                'databaseConnected' => $this->checkDatabaseConnection(),
                'queueDriver' => config('queue.default'),
                'pendingJobs' => $pendingJobs,
                'failedJobs' => $failedJobs,
                'broadcastDriver' => config('broadcasting.default'),
                'activeUsers' => User::query()->where('is_active', true)->count(),
            ],
            'modules' => [
                [
                    'key' => 'lead_automation',
                    'name' => 'Lead & Enquiry Automation',
                    'status' => "{$totalChannelMessages} msgs · {$connectedIntegrations}/{$totalIntegrations} integrations connected",
                    'description' => 'Independent automation pipelines & channel-specific tables for WhatsApp, Telegram, Facebook, Instagram, and Email.',
                    'href' => '/lead-automation',
                ],
                [
                    'key' => 'project_intake',
                    'name' => 'Project Intake Automation',
                    'status' => "{$projectRequestsTotal} total · {$projectRequestsPending} pending",
                    'description' => 'Structured project request capture, validation, attachment handling, and approval workflow.',
                    'href' => '/project-intake',
                ],
                [
                    'key' => 'creative_brief',
                    'name' => 'Creative Brief Automation',
                    'status' => "{$briefsTotal} briefs · {$briefsApproved} approved",
                    'description' => 'Creative requirements gathering, asset management, revision tracking, and Creative Lead sign-off.',
                    'href' => '/creative-brief',
                ],
            ],
            'recentActivity' => $recentActivity,
        ]);
    }

    public function pingReverb(Request $request): RedirectResponse
    {
        $user = $request->user();

        broadcast(new SystemPingBroadcast(
            message: 'Real-time broadcast verified from Laravel backend.',
            triggeredBy: $user?->name ?? 'System',
            timestamp: now()->toIso8601String(),
        ));

        return back()->with('info', 'Broadcast ping dispatched via '.config('broadcasting.default').'.');
    }

    private function checkDatabaseConnection(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
