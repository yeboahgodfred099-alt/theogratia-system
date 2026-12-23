<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Integrations\IntegrationManager;
use App\Services\Integrations\OAuthManager;
use App\Services\Integrations\PostgreSQLProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class IntegrationController extends Controller
{
    public function index(IntegrationManager $manager): Response
    {
        $defaultConn = (string) config('database.default');

        return Inertia::render('Settings/Integrations', [
            'integrations' => $manager->listForUi(),
            'databaseStatus' => [
                'driver' => $defaultConn,
                'database' => (string) config("database.connections.{$defaultConn}.database"),
                'host' => config("database.connections.{$defaultConn}.host"),
            ],
        ]);
    }

    public function update(Request $request, string $provider, IntegrationManager $manager): RedirectResponse
    {
        $validated = $request->validate([
            'settings' => ['nullable', 'array'],
            'secrets' => ['nullable', 'array'],
        ]);

        $integration = $manager->saveConfiguration(
            provider: $provider,
            settingsInput: $validated['settings'] ?? [],
            secretsInput: $validated['secrets'] ?? [],
            userId: $request->user()->id,
        );

        return back()->with('success', "{$integration->display_name} configuration saved securely. Run \"Test Connection\" to verify.");
    }

    public function test(Request $request, string $provider, IntegrationManager $manager): RedirectResponse
    {
        $result = $manager->testConnection($provider, $request->user()->id);

        return back()->with(
            $result->success ? 'success' : 'error',
            $result->message,
        );
    }

    public function disconnect(Request $request, string $provider, IntegrationManager $manager): RedirectResponse
    {
        $integration = $manager->disconnect($provider, $request->user()->id);

        return back()->with('info', "{$integration->display_name} disconnected and credentials removed.");
    }

    public function toggle(Request $request, string $provider, IntegrationManager $manager): RedirectResponse
    {
        $integration = $manager->toggleEnabled($provider, $request->user()->id);

        return back()->with('info', "{$integration->display_name} is now ".($integration->is_enabled ? 'enabled' : 'disabled').'.');
    }

    public function provisionPostgres(Request $request, PostgreSQLProvisioner $provisioner): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only Administrators can provision and switch the primary database.');

        $request->validate([
            'confirm_switch' => ['accepted'],
        ], [
            'confirm_switch.accepted' => 'Please confirm initializing tables and switching the primary database.',
        ]);

        try {
            $result = $provisioner->provisionAndSwitch(
                actor: $request->user(),
                switchPrimary: true,
            );

            return back()->with(
                'success',
                "All system tables were created on PostgreSQL ({$result['database']}@{$result['host']}) and the application is now using PostgreSQL as its primary database."
            );
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function oauthRedirect(Request $request, string $provider, OAuthManager $oauthManager): SymfonyResponse
    {
        try {
            $url = $oauthManager->initiateAuthorization($provider, $request->user()->id);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return Inertia::location($url);
    }

    public function oauthCallback(Request $request, string $provider, OAuthManager $oauthManager): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect()
                ->route('settings.integrations.index')
                ->with('error', 'OAuth authorization was denied or failed: '.$request->string('error')->toString());
        }

        $validated = $request->validate([
            'state' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        try {
            $integration = $oauthManager->handleCallback(
                provider: $provider,
                state: $validated['state'],
                code: $validated['code'],
                userId: $request->user()->id,
            );

            return redirect()
                ->route('settings.integrations.index')
                ->with(
                    $integration->status === 'connected' ? 'success' : 'error',
                    $integration->status === 'connected'
                        ? "{$integration->display_name} authorized and connected."
                        : ($integration->last_error ?? 'OAuth verification failed.')
                );
        } catch (\Throwable $e) {
            return redirect()
                ->route('settings.integrations.index')
                ->with('error', $e->getMessage());
        }
    }
}
