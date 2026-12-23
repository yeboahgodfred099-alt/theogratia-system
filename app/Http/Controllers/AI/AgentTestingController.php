<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\Controller;
use App\Models\AIAgent;
use App\Models\AIRequestLog;
use App\Modules\LeadAutomation\Shared\AI\AgentResolver;
use App\Services\AI\AIResponseRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgentTestingController extends Controller
{
    public function index(AgentResolver $resolver): Response
    {
        $global = $resolver->getGlobalSettings();

        $agents = collect(AIAgent::CHANNELS)->map(function (string $channel) use ($resolver, $global) {
            $agent = $resolver->getAgentForChannel($channel);
            $resolved = $resolver->resolve($agent, $global);

            return [
                'channel' => $agent->channel,
                'name' => $agent->name,
                'is_enabled' => $agent->is_enabled,
                'effective' => $resolved->effective,
                'sources' => $resolved->sources,
            ];
        })->values();

        $recentLogs = AIRequestLog::query()
            ->latest('created_at')
            ->limit(20)
            ->get()
            ->map(fn (AIRequestLog $log) => [
                'id' => $log->id,
                'channel' => $log->channel,
                'model' => $log->model,
                'total_tokens' => $log->total_tokens,
                'latency_ms' => $log->latency_ms,
                'status' => $log->status,
                'is_test' => $log->is_test,
                'error_message' => $log->error_message,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        return Inertia::render('AI/Testing', [
            'agents' => $agents,
            'recentLogs' => $recentLogs,
        ]);
    }

    public function test(Request $request, string $channel, AIResponseRunner $runner): JsonResponse
    {
        abort_unless(in_array($channel, AIAgent::CHANNELS, true), 404);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'history' => ['nullable', 'array', 'max:20'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:4000'],
        ]);

        $result = $runner->runForChannel(
            channel: $channel,
            incomingMessage: $validated['message'],
            channelHistory: $validated['history'] ?? [],
            isTest: true,
            allowFallback: false,
        );

        return response()->json([
            'success' => $result->success,
            'reply' => $result->reply,
            'model' => $result->model,
            'latency_ms' => $result->latencyMs,
            'total_tokens' => $result->totalTokens,
            'error_message' => $result->errorMessage,
            'resolved_config' => [
                'effective' => $result->resolvedConfig->effective,
                'sources' => $result->resolvedConfig->sources,
            ],
            'system_prompt_preview' => $result->promptMessages[0]['content'] ?? '',
        ], $result->success ? 200 : 422);
    }
}
