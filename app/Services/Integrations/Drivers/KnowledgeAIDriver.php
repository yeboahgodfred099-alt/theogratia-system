<?php

namespace App\Services\Integrations\Drivers;

use App\Models\Integration;
use App\Services\Integrations\Contracts\ConnectionTestResult;
use App\Services\Integrations\IntegrationManager;

class KnowledgeAIDriver extends AbstractIntegrationDriver
{
    public function provider(): string
    {
        return 'knowledge_ai';
    }

    public function displayName(): string
    {
        return 'Knowledge AI (Embeddings & Graph)';
    }

    public function description(): string
    {
        return 'Select the dedicated AI provider and model for Knowledge Base vector embeddings and graph extraction.';
    }

    public function category(): string
    {
        return 'ai';
    }

    public function schema(): array
    {
        return [
            [
                'key' => 'embedding_provider',
                'label' => 'Embedding Provider (Vector DB)',
                'type' => 'select',
                'secret' => false,
                'required' => true,
                'options' => [
                    ['value' => 'openai', 'label' => 'OpenAI'],
                    ['value' => 'openrouter', 'label' => 'OpenRouter'],
                    ['value' => 'gemini', 'label' => 'Google Gemini'],
                ],
            ],
            [
                'key' => 'embedding_model',
                'label' => 'Embedding Model (Vector DB)',
                'type' => 'select',
                'secret' => false,
                'required' => true,
                'options' => [
                    ['value' => 'text-embedding-3-small', 'label' => 'OpenAI: text-embedding-3-small'],
                    ['value' => 'text-embedding-3-large', 'label' => 'OpenAI: text-embedding-3-large'],
                    ['value' => 'openai/text-embedding-3-small', 'label' => 'OpenRouter: openai/text-embedding-3-small'],
                    ['value' => 'openai/text-embedding-3-large', 'label' => 'OpenRouter: openai/text-embedding-3-large'],
                    ['value' => 'text-embedding-004', 'label' => 'Gemini: text-embedding-004'],
                ],
            ],
            [
                'key' => 'graph_provider',
                'label' => 'Graph Extraction Provider (Apache AGE)',
                'type' => 'select',
                'secret' => false,
                'required' => true,
                'options' => [
                    ['value' => 'openai', 'label' => 'OpenAI'],
                    ['value' => 'openrouter', 'label' => 'OpenRouter'],
                    ['value' => 'gemini', 'label' => 'Google Gemini'],
                ],
            ],
            [
                'key' => 'graph_model',
                'label' => 'Graph Extraction Model (Apache AGE)',
                'type' => 'select',
                'secret' => false,
                'required' => true,
                'options' => [
                    ['value' => 'gpt-4o-mini', 'label' => 'OpenAI: gpt-4o-mini'],
                    ['value' => 'gpt-4o', 'label' => 'OpenAI: gpt-4o'],
                    ['value' => 'gpt-4.1-mini', 'label' => 'OpenAI: gpt-4.1-mini'],
                    ['value' => 'openai/gpt-4o-mini', 'label' => 'OpenRouter: openai/gpt-4o-mini'],
                    ['value' => 'anthropic/claude-3.5-sonnet', 'label' => 'OpenRouter: anthropic/claude-3.5-sonnet'],
                    ['value' => 'google/gemini-2.5-flash', 'label' => 'OpenRouter: google/gemini-2.5-flash'],
                    ['value' => 'gemini-2.5-flash', 'label' => 'Gemini: gemini-2.5-flash'],
                    ['value' => 'gemini-2.5-pro', 'label' => 'Gemini: gemini-2.5-pro'],
                ],
            ],
        ];
    }

    public function testConnection(Integration $integration, array $secrets): ConnectionTestResult
    {
        $settings = $integration->settings ?? [];
        $embedProvider = (string) ($settings['embedding_provider'] ?? '');
        $embedModel = (string) ($settings['embedding_model'] ?? '');
        $graphProvider = (string) ($settings['graph_provider'] ?? '');
        $graphModel = (string) ($settings['graph_model'] ?? '');

        if ($embedProvider === '' || $embedModel === '' || $graphProvider === '' || $graphModel === '') {
            return new ConnectionTestResult(false, 'Select both Embedding and Graph Extraction providers and models first.');
        }

        $manager = app(IntegrationManager::class);

        $embedCreds = $manager->getActiveCredentials($embedProvider);
        if (! $embedCreds['integration']->is_enabled || empty($embedCreds['secrets']['api_key'])) {
            return new ConnectionTestResult(false, "Selected Embedding provider ({$embedProvider}) is not configured or enabled in Integrations.");
        }

        $graphCreds = $manager->getActiveCredentials($graphProvider);
        if (! $graphCreds['integration']->is_enabled || empty($graphCreds['secrets']['api_key'])) {
            return new ConnectionTestResult(false, "Selected Graph Extraction provider ({$graphProvider}) is not configured or enabled in Integrations.");
        }

        return new ConnectionTestResult(
            true,
            "Knowledge AI verified: Embeddings ({$embedProvider}/{$embedModel}) & Graph ({$graphProvider}/{$graphModel})."
        );
    }
}
