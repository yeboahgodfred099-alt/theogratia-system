<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Modules\LeadAutomation\Shared\AI\AgentResolver;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GlobalAISettingsController extends Controller
{
    public function index(AgentResolver $resolver): Response
    {
        $global = $resolver->getGlobalSettings();

        return Inertia::render('AI/GlobalSettings', [
            'globalSettings' => [
                'default_provider' => $global->default_provider,
                'default_model' => $global->default_model,
                'default_system_instructions' => $global->default_system_instructions,
                'default_personality' => $global->default_personality,
                'default_tone' => $global->default_tone,
                'default_response_behaviour' => $global->default_response_behaviour,
                'default_temperature' => $global->default_temperature,
                'default_max_tokens' => $global->default_max_tokens,
                'default_language' => $global->default_language,
                'default_response_length' => $global->default_response_length,
                'default_safety_instructions' => $global->default_safety_instructions,
                'default_fallback_behaviour' => $global->default_fallback_behaviour,
                'updated_at' => $global->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function update(Request $request, AgentResolver $resolver, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'default_provider' => ['required', 'string', 'in:openai,gemini,openrouter'],
            'default_model' => ['required', 'string', 'max:100'],
            'default_system_instructions' => ['required', 'string'],
            'default_personality' => ['required', 'string', 'max:120'],
            'default_tone' => ['required', 'string', 'max:80'],
            'default_response_behaviour' => ['required', 'string', 'max:80'],
            'default_temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'default_max_tokens' => ['required', 'integer', 'min:50', 'max:8192'],
            'default_language' => ['required', 'string', 'max:60'],
            'default_response_length' => ['required', 'string', 'in:short,medium,detailed'],
            'default_safety_instructions' => ['nullable', 'string'],
            'default_fallback_behaviour' => ['nullable', 'string'],
        ]);

        $global = $resolver->getGlobalSettings();
        $global->update([
            ...$validated,
            'updated_by' => $request->user()->id,
        ]);

        $auditLogger->log(
            action: 'ai.global_updated',
            module: 'ai',
            summary: 'Updated Global AI Default Settings (applies to inheriting channel agents).',
            auditable: $global,
            metadata: [
                'default_model' => $validated['default_model'],
                'default_tone' => $validated['default_tone'],
                'default_language' => $validated['default_language'],
            ],
            request: $request,
        );

        return back()->with('success', 'Global AI defaults updated. Channel agents inheriting these fields now use the new defaults without overwriting custom overrides.');
    }
}
