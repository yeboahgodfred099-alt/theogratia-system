<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Models\AIAgent;
use App\Models\KnowledgeDocument;
use App\Modules\LeadAutomation\Shared\AI\AgentResolver;
use App\Services\Knowledge\KnowledgePostgresService;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgentManagementController extends Controller
{
    public function index(AgentResolver $resolver): Response
    {
        $global = $resolver->getGlobalSettings();

        $agents = collect(AIAgent::CHANNELS)->map(function (string $channel) use ($resolver, $global) {
            $agent = $resolver->getAgentForChannel($channel);
            $resolved = $resolver->resolve($agent, $global);

            return [
                'id' => $agent->id,
                'channel' => $agent->channel,
                'name' => $agent->name,
                'description' => $agent->description,
                'is_enabled' => $agent->is_enabled,
                'raw' => [
                    'provider' => $agent->provider,
                    'system_prompt' => $agent->system_prompt,
                    'personality' => $agent->personality,
                    'tone' => $agent->tone,
                    'instructions' => $agent->instructions,
                    'additional_instructions' => $agent->additional_instructions,
                    'model' => $agent->model,
                    'knowledge_collection' => $agent->knowledge_collection,
                    'response_behaviour' => $agent->response_behaviour,
                    'language' => $agent->language,
                    'response_length' => $agent->response_length,
                    'temperature' => $agent->temperature,
                    'max_tokens' => $agent->max_tokens,
                    'safety_instructions' => $agent->safety_instructions,
                    'fallback_behaviour' => $agent->fallback_behaviour,
                ],
                'effective' => $resolved->effective,
                'sources' => $resolved->sources,
            ];
        })->values();

        $collections = KnowledgeDocument::query()
            ->select('collection_name', 'graph_name')
            ->distinct()
            ->orderBy('collection_name')
            ->get()
            ->map(fn ($c) => [
                'name' => $c->collection_name,
                'graph_name' => $c->graph_name,
            ])
            ->values();

        if ($collections->where('name', 'default')->isEmpty()) {
            $collections->prepend([
                'name' => 'default',
                'graph_name' => KnowledgePostgresService::GRAPH_NAME,
            ]);
        }

        return Inertia::render('AI/Agents', [
            'agents' => $agents,
            'knowledgeCollections' => $collections,
            'globalDefaults' => [
                'provider' => $global->default_provider,
                'model' => $global->default_model,
                'system_prompt' => $global->default_system_instructions,
                'personality' => $global->default_personality,
                'tone' => $global->default_tone,
                'response_behaviour' => $global->default_response_behaviour,
                'language' => $global->default_language,
                'response_length' => $global->default_response_length,
                'temperature' => $global->default_temperature,
                'max_tokens' => $global->default_max_tokens,
                'safety_instructions' => $global->default_safety_instructions,
                'fallback_behaviour' => $global->default_fallback_behaviour,
            ],
        ]);
    }

    public function update(Request $request, string $channel, AgentResolver $resolver, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless(in_array($channel, AIAgent::CHANNELS, true), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'is_enabled' => ['required', 'boolean'],
            'provider' => ['nullable', 'string', 'in:openai,gemini,openrouter'],
            'system_prompt' => ['nullable', 'string'],
            'personality' => ['nullable', 'string', 'max:120'],
            'tone' => ['nullable', 'string', 'max:80'],
            'instructions' => ['nullable', 'string'],
            'additional_instructions' => ['nullable', 'string'],
            'model' => ['nullable', 'string', 'max:100'],
            'knowledge_collection' => ['nullable', 'string', 'max:80'],
            'response_behaviour' => ['nullable', 'string', 'max:80'],
            'language' => ['nullable', 'string', 'max:60'],
            'response_length' => ['nullable', 'string', 'in:short,medium,detailed'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['nullable', 'integer', 'min:50', 'max:8192'],
            'safety_instructions' => ['nullable', 'string'],
            'fallback_behaviour' => ['nullable', 'string'],
        ]);

        // Normalize empty strings to null so Option C inheritance stays clean
        foreach (array_keys(AIAgent::INHERITABLE_FIELDS) as $field) {
            if (array_key_exists($field, $validated) && $validated[$field] === '') {
                $validated[$field] = null;
            }
        }

        if (array_key_exists('knowledge_collection', $validated) && $validated['knowledge_collection'] === '') {
            $validated['knowledge_collection'] = null;
        }

        $agent = $resolver->getAgentForChannel($channel);
        $agent->update([
            ...$validated,
            'updated_by' => $request->user()->id,
        ]);

        $auditLogger->log(
            action: 'ai.agent_updated',
            module: 'ai',
            summary: "Updated {$agent->name} ({$channel}) configuration.",
            auditable: $agent,
            metadata: [
                'channel' => $channel,
                'is_enabled' => $agent->is_enabled,
            ],
            request: $request,
        );

        return back()->with('success', "{$agent->name} updated independently.");
    }

    public function restoreDefaults(Request $request, string $channel, AgentResolver $resolver, AuditLogger $auditLogger): RedirectResponse
    {
        abort_unless(in_array($channel, AIAgent::CHANNELS, true), 404);

        $fields = $request->validate([
            'fields' => ['nullable', 'array'],
            'fields.*' => ['string'],
        ])['fields'] ?? null;

        $agent = $resolver->getAgentForChannel($channel);
        $resolver->restoreGlobalDefaults($agent, $fields, $request->user()->id);

        $auditLogger->log(
            action: 'ai.agent_restored_defaults',
            module: 'ai',
            summary: "Restored global defaults for {$agent->name} ({$channel}).",
            auditable: $agent,
            metadata: ['channel' => $channel, 'fields' => $fields ?? 'all'],
            request: $request,
        );

        return back()->with('info', "{$agent->name} restored to inherited global defaults.");
    }
}
