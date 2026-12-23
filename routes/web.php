<?php

use App\Http\Controllers\AI\AgentManagementController;
use App\Http\Controllers\AI\AgentTestingController;
use App\Http\Controllers\AI\GlobalAISettingsController;
use App\Http\Controllers\AI\KnowledgeController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Settings\GeneralSettingsController;
use App\Http\Controllers\Settings\IntegrationController;
use App\Http\Controllers\Settings\RoleManagementController;
use App\Http\Controllers\Settings\SystemLogController;
use App\Http\Controllers\Settings\UserManagementController;
use App\Modules\CreativeBrief\Controllers\CreativeBriefController;
use App\Modules\CreativeBrief\Controllers\CreativeBriefTemplateController;
use App\Modules\LeadAutomation\Email\Controllers\EmailChannelController;
use App\Modules\LeadAutomation\Facebook\Controllers\FacebookChannelController;
use App\Modules\LeadAutomation\Instagram\Controllers\InstagramChannelController;
use App\Modules\LeadAutomation\Shared\Controllers\LeadAutomationOverviewController;
use App\Modules\LeadAutomation\Telegram\Controllers\TelegramChannelController;
use App\Modules\LeadAutomation\WhatsApp\Controllers\WhatsAppChannelController;
use App\Modules\ProjectIntake\Controllers\ProjectIntakeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware(['auth'])->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/', fn () => redirect()->route('dashboard'));

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard');

    Route::post('/dashboard/ping-reverb', [DashboardController::class, 'pingReverb'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard.ping-reverb');

    // Module 1 — Lead & Enquiry Automation (Phase 4 active — strict independent pipelines)
    Route::prefix('lead-automation')->middleware('permission:leads.view')->group(function (): void {
        Route::get('/', [LeadAutomationOverviewController::class, 'overview'])->name('lead.overview');
        Route::get('/conversations', [LeadAutomationOverviewController::class, 'conversations'])->name('lead.conversations');
        Route::get('/contacts', [LeadAutomationOverviewController::class, 'contacts'])->name('lead.contacts');
        Route::get('/logs', [LeadAutomationOverviewController::class, 'logs'])->name('lead.logs');

        // WhatsApp
        Route::get('/whatsapp', [WhatsAppChannelController::class, 'index'])->name('lead.whatsapp');
        Route::post('/whatsapp/conversations/{conversation}/reply', [WhatsAppChannelController::class, 'sendReply'])->middleware('permission:leads.reply');
        Route::post('/whatsapp/conversations/{conversation}/toggle-ai', [WhatsAppChannelController::class, 'toggleAutoReply'])->middleware('permission:leads.manage');
        Route::post('/whatsapp/messages/{message}/retry', [WhatsAppChannelController::class, 'retryMessage'])->middleware('permission:leads.manage');

        // Telegram
        Route::get('/telegram', [TelegramChannelController::class, 'index'])->name('lead.telegram');
        Route::post('/telegram/conversations/{conversation}/reply', [TelegramChannelController::class, 'sendReply'])->middleware('permission:leads.reply');
        Route::post('/telegram/conversations/{conversation}/toggle-ai', [TelegramChannelController::class, 'toggleAutoReply'])->middleware('permission:leads.manage');
        Route::post('/telegram/messages/{message}/retry', [TelegramChannelController::class, 'retryMessage'])->middleware('permission:leads.manage');

        // Facebook Messenger
        Route::get('/facebook', [FacebookChannelController::class, 'index'])->name('lead.facebook');
        Route::post('/facebook/conversations/{conversation}/reply', [FacebookChannelController::class, 'sendReply'])->middleware('permission:leads.reply');
        Route::post('/facebook/conversations/{conversation}/toggle-ai', [FacebookChannelController::class, 'toggleAutoReply'])->middleware('permission:leads.manage');
        Route::post('/facebook/messages/{message}/retry', [FacebookChannelController::class, 'retryMessage'])->middleware('permission:leads.manage');

        // Instagram
        Route::get('/instagram', [InstagramChannelController::class, 'index'])->name('lead.instagram');
        Route::post('/instagram/conversations/{conversation}/reply', [InstagramChannelController::class, 'sendReply'])->middleware('permission:leads.reply');
        Route::post('/instagram/conversations/{conversation}/toggle-ai', [InstagramChannelController::class, 'toggleAutoReply'])->middleware('permission:leads.manage');
        Route::post('/instagram/messages/{message}/retry', [InstagramChannelController::class, 'retryMessage'])->middleware('permission:leads.manage');

        // Email
        Route::get('/email', [EmailChannelController::class, 'index'])->name('lead.email');
        Route::post('/email/sync', [EmailChannelController::class, 'syncNow'])->middleware('permission:leads.manage');
        Route::post('/email/conversations/{conversation}/reply', [EmailChannelController::class, 'sendReply'])->middleware('permission:leads.reply');
        Route::post('/email/conversations/{conversation}/toggle-ai', [EmailChannelController::class, 'toggleAutoReply'])->middleware('permission:leads.manage');
        Route::post('/email/messages/{message}/retry', [EmailChannelController::class, 'retryMessage'])->middleware('permission:leads.manage');
    });

    // Module 2 — Project Intake Automation (Phase 5 active)
    Route::prefix('project-intake')->middleware('permission:project_intake.view')->group(function (): void {
        Route::get('/', [ProjectIntakeController::class, 'overview'])->name('project-intake.overview');
        Route::get('/requests', [ProjectIntakeController::class, 'index'])->name('project-intake.requests');
        Route::post('/requests', [ProjectIntakeController::class, 'store'])
            ->middleware('permission:project_intake.create')
            ->name('project-intake.store');
        Route::get('/requests/{projectRequest}', [ProjectIntakeController::class, 'show'])->name('project-intake.show');
        Route::post('/requests/{projectRequest}/client-agreement', [ProjectIntakeController::class, 'recordClientAgreement'])
            ->middleware('permission:project_intake.manage')
            ->name('project-intake.client-agreement');
        Route::post('/requests/{projectRequest}/internal-approval', [ProjectIntakeController::class, 'recordInternalApproval'])
            ->middleware('permission:project_intake.approve')
            ->name('project-intake.internal-approval');
        Route::patch('/requests/{projectRequest}/status', [ProjectIntakeController::class, 'updateStatus'])
            ->middleware('permission:project_intake.manage')
            ->name('project-intake.status');
        Route::get('/attachments/{attachment}', [ProjectIntakeController::class, 'downloadAttachment'])
            ->name('project-intake.attachment');
        Route::post('/fields', [ProjectIntakeController::class, 'storeField'])
            ->middleware('permission:project_intake.manage')
            ->name('project-intake.fields.store');
        Route::delete('/fields/{field}', [ProjectIntakeController::class, 'destroyField'])
            ->middleware('permission:project_intake.manage')
            ->name('project-intake.fields.destroy');
    });

    // Module 3 — Creative Brief Automation (Templates + Project-Specific Completion + Validation)
    Route::prefix('creative-brief')->middleware('permission:creative_brief.view')->group(function (): void {
        Route::get('/', [CreativeBriefController::class, 'overview'])->name('creative-brief.overview');

        Route::prefix('templates')->middleware('permission:creative_brief.manage_templates')->group(function (): void {
            Route::get('/', [CreativeBriefTemplateController::class, 'index'])->name('creative-brief.templates');
            Route::post('/', [CreativeBriefTemplateController::class, 'store'])->name('creative-brief.templates.store');
            Route::post('/{template}/fields', [CreativeBriefTemplateController::class, 'addField'])->name('creative-brief.templates.fields.store');
            Route::delete('/fields/{field}', [CreativeBriefTemplateController::class, 'destroyField'])->name('creative-brief.templates.fields.destroy');
            Route::post('/{template}/assets', [CreativeBriefTemplateController::class, 'addAsset'])->name('creative-brief.templates.assets.store');
            Route::delete('/assets/{asset}', [CreativeBriefTemplateController::class, 'destroyAsset'])->name('creative-brief.templates.assets.destroy');
            Route::post('/{template}/toggle', [CreativeBriefTemplateController::class, 'toggleActive'])->name('creative-brief.templates.toggle');
        });

        Route::get('/briefs', [CreativeBriefController::class, 'index'])->name('creative-brief.briefs');
        Route::post('/briefs', [CreativeBriefController::class, 'store'])
            ->middleware('permission:creative_brief.create')
            ->name('creative-brief.store');
        Route::get('/briefs/{creativeBrief}', [CreativeBriefController::class, 'show'])->name('creative-brief.show');
        Route::put('/briefs/{creativeBrief}', [CreativeBriefController::class, 'update'])
            ->middleware('permission:creative_brief.create')
            ->name('creative-brief.update');
        Route::patch('/briefs/{creativeBrief}/status', [CreativeBriefController::class, 'updateStatus'])
            ->middleware('permission:creative_brief.manage')
            ->name('creative-brief.status');
        Route::post('/briefs/{creativeBrief}/assets', [CreativeBriefController::class, 'addAsset'])
            ->middleware('permission:creative_brief.create')
            ->name('creative-brief.assets.store');
        Route::get('/assets', [CreativeBriefController::class, 'assetsIndex'])->name('creative-brief.assets');
        Route::get('/assets/{asset}/download', [CreativeBriefController::class, 'downloadAsset'])->name('creative-brief.asset.download');
    });

    // AI Management (Phase 3 active — Option C: Independent Agents + Shared Global Defaults)
    Route::prefix('ai-management')->group(function (): void {
        Route::get('/global', [GlobalAISettingsController::class, 'index'])
            ->middleware('permission:ai.view')
            ->name('ai.global.index');
        Route::put('/global', [GlobalAISettingsController::class, 'update'])
            ->middleware('permission:ai.manage')
            ->name('ai.global.update');

        Route::get('/agents', [AgentManagementController::class, 'index'])
            ->middleware('permission:ai.view')
            ->name('ai.agents.index');
        Route::put('/agents/{channel}', [AgentManagementController::class, 'update'])
            ->middleware('permission:ai.manage')
            ->name('ai.agents.update');
        Route::post('/agents/{channel}/restore-defaults', [AgentManagementController::class, 'restoreDefaults'])
            ->middleware('permission:ai.manage')
            ->name('ai.agents.restore');

        Route::get('/testing', [AgentTestingController::class, 'index'])
            ->middleware('permission:ai.view')
            ->name('ai.testing.index');
        Route::post('/testing/{channel}', [AgentTestingController::class, 'test'])
            ->middleware('permission:ai.manage')
            ->name('ai.testing.run');

        Route::get('/knowledge', [KnowledgeController::class, 'index'])
            ->middleware('permission:ai.view')
            ->name('ai.knowledge.index');
        Route::post('/knowledge', [KnowledgeController::class, 'store'])
            ->middleware('permission:ai.manage')
            ->name('ai.knowledge.store');
        Route::post('/knowledge/search', [KnowledgeController::class, 'searchVectors'])
            ->middleware('permission:ai.view')
            ->name('ai.knowledge.search');
        Route::delete('/knowledge/vectors/chunks/{chunkId}', [KnowledgeController::class, 'deleteVectorChunk'])
            ->middleware('permission:ai.manage')
            ->name('ai.knowledge.vectors.chunk.delete');
        Route::delete('/knowledge/vectors/clear', [KnowledgeController::class, 'clearVectors'])
            ->middleware('permission:ai.manage')
            ->name('ai.knowledge.vectors.clear');
        Route::delete('/knowledge/graph/nodes/{nodeId}', [KnowledgeController::class, 'deleteGraphNode'])
            ->middleware('permission:ai.manage')
            ->name('ai.knowledge.graph.node.delete');
        Route::delete('/knowledge/graph/clear', [KnowledgeController::class, 'clearGraph'])
            ->middleware('permission:ai.manage')
            ->name('ai.knowledge.graph.clear');
        Route::delete('/knowledge/collections', [KnowledgeController::class, 'destroyCollection'])
            ->middleware('permission:ai.manage')
            ->name('ai.knowledge.collections.destroy');
        Route::post('/knowledge/{document}/reprocess', [KnowledgeController::class, 'reprocess'])
            ->middleware('permission:ai.manage')
            ->name('ai.knowledge.reprocess');
        Route::delete('/knowledge/{document}', [KnowledgeController::class, 'destroy'])
            ->middleware('permission:ai.manage')
            ->name('ai.knowledge.destroy');
    });

    // Integrations (Phase 2 active)
    Route::prefix('settings/integrations')->group(function (): void {
        Route::get('/', [IntegrationController::class, 'index'])
            ->middleware('permission:integrations.view')
            ->name('settings.integrations.index');

        Route::middleware('permission:integrations.manage')->group(function (): void {
            Route::post('/postgresql/provision', [IntegrationController::class, 'provisionPostgres'])
                ->name('settings.integrations.postgresql.provision');
            Route::put('/{provider}', [IntegrationController::class, 'update'])->name('settings.integrations.update');
            Route::post('/{provider}/test', [IntegrationController::class, 'test'])->name('settings.integrations.test');
            Route::post('/{provider}/disconnect', [IntegrationController::class, 'disconnect'])->name('settings.integrations.disconnect');
            Route::post('/{provider}/toggle', [IntegrationController::class, 'toggle'])->name('settings.integrations.toggle');
            Route::get('/{provider}/oauth/redirect', [IntegrationController::class, 'oauthRedirect'])->name('settings.integrations.oauth.redirect');
            Route::get('/{provider}/oauth/callback', [IntegrationController::class, 'oauthCallback'])->name('settings.integrations.oauth.callback');
        });
    });

    // Settings & Administration (Phase 1 active)
    Route::prefix('settings')->group(function (): void {
        Route::get('/users', [UserManagementController::class, 'index'])
            ->middleware('permission:users.manage')
            ->name('settings.users.index');
        Route::post('/users', [UserManagementController::class, 'store'])
            ->middleware('permission:users.manage')
            ->name('settings.users.store');
        Route::put('/users/{user}', [UserManagementController::class, 'update'])
            ->middleware('permission:users.manage')
            ->name('settings.users.update');

        Route::get('/roles', [RoleManagementController::class, 'index'])
            ->middleware('permission:roles.manage')
            ->name('settings.roles.index');
        Route::put('/roles/{role}', [RoleManagementController::class, 'update'])
            ->middleware('permission:roles.manage')
            ->name('settings.roles.update');

        Route::get('/general', [GeneralSettingsController::class, 'index'])
            ->middleware('permission:settings.manage')
            ->name('settings.general.index');

        Route::get('/logs', [SystemLogController::class, 'index'])
            ->middleware('permission:monitoring.view')
            ->name('settings.logs.index');
        Route::post('/logs/failed-jobs/{uuid}/retry', [SystemLogController::class, 'retryFailedJob'])
            ->middleware('permission:monitoring.view')
            ->name('settings.logs.retry');
        Route::delete('/logs/failed-jobs/{uuid}', [SystemLogController::class, 'forgetFailedJob'])
            ->middleware('permission:monitoring.view')
            ->name('settings.logs.forget');
    });
});
