<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\AIRequestLog;
use App\Models\AuditLog;
use App\Models\Integration;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class SystemLogController extends Controller
{
    public function index(Request $request): Response
    {
        $moduleFilter = $request->string('module')->toString();

        $logs = AuditLog::query()
            ->with('user:id,name,email')
            ->when($moduleFilter !== '', fn ($q) => $q->where('module', $moduleFilter))
            ->latest('created_at')
            ->limit(100)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'module' => $log->module,
                'summary' => $log->summary,
                'metadata' => $log->metadata,
                'ip_address' => $log->ip_address,
                'actor' => $log->user ? [
                    'name' => $log->user->name,
                    'email' => $log->user->email,
                ] : null,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        $failedJobs = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->orderByDesc('failed_at')->limit(50)->get()->map(fn ($job) => [
                'id' => $job->id,
                'uuid' => $job->uuid,
                'connection' => $job->connection,
                'queue' => $job->queue,
                'failed_at' => $job->failed_at,
                'exception_excerpt' => str((string) $job->exception)->limit(240)->toString(),
            ])
            : [];

        $aiErrors = Schema::hasTable('ai_request_logs')
            ? AIRequestLog::query()
                ->whereIn('status', ['failed', 'fallback'])
                ->latest('created_at')
                ->limit(25)
                ->get()
                ->map(fn (AIRequestLog $e) => [
                    'id' => $e->id,
                    'channel' => $e->channel,
                    'model' => $e->model,
                    'status' => $e->status,
                    'error_message' => $e->error_message,
                    'created_at' => $e->created_at?->toIso8601String(),
                ])
            : [];

        $integrationStatuses = Schema::hasTable('integrations')
            ? Integration::query()->orderBy('provider')->get(['provider', 'display_name', 'status', 'last_error'])
            : [];

        return Inertia::render('Settings/SystemLogs', [
            'logs' => $logs,
            'failedJobs' => $failedJobs,
            'aiErrors' => $aiErrors,
            'integrationStatuses' => $integrationStatuses,
            'activeModule' => $moduleFilter,
        ]);
    }

    public function retryFailedJob(Request $request, string $uuid, AuditLogger $auditLogger): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);

        $auditLogger->log(
            action: 'queue.retry_failed_job',
            module: 'settings',
            summary: "Retried failed queue job {$uuid}.",
            request: $request,
        );

        return back()->with('info', "Failed job {$uuid} re-queued.");
    }

    public function forgetFailedJob(Request $request, string $uuid, AuditLogger $auditLogger): RedirectResponse
    {
        Artisan::call('queue:forget', ['id' => $uuid]);

        $auditLogger->log(
            action: 'queue.forget_failed_job',
            module: 'settings',
            summary: "Discarded failed queue job {$uuid}.",
            request: $request,
        );

        return back()->with('info', "Failed job {$uuid} discarded.");
    }
}
