<?php

namespace App\Modules\LeadAutomation\Shared\AI;

class AgentPromptBuilder
{
    /**
     * Build OpenAI chat messages using resolved Option C settings and channel-only history.
     *
     * @param  array<int, array{role: 'user'|'assistant', content: string}>  $channelHistory
     * @return array<int, array{role: 'system'|'user'|'assistant', content: string}>
     */
    public function buildMessages(
        ResolvedAgentConfig $config,
        array $channelHistory,
        string $incomingMessage,
        ?string $knowledgeContext = null,
    ): array {
        $e = $config->effective;

        $systemSections = [
            "Channel: {$config->channel} ({$config->name})",
            'Core Instructions: '.($e['system_prompt'] ?? ''),
            'Personality: '.($e['personality'] ?? 'Helpful'),
            'Tone of Communication: '.($e['tone'] ?? 'Professional'),
            'Response Behaviour: '.($e['response_behaviour'] ?? 'consultative'),
            'Preferred Language: '.($e['language'] ?? 'English'),
            'Response Length Preference: '.($e['response_length'] ?? 'medium'),
        ];

        if (! empty($e['instructions'])) {
            $systemSections[] = 'Channel Instructions: '.$e['instructions'];
        }

        if (! empty($e['additional_instructions'])) {
            $systemSections[] = 'Additional Channel Guidance: '.$e['additional_instructions'];
        }

        if (! empty($e['safety_instructions'])) {
            $systemSections[] = 'Safety & Guardrails: '.$e['safety_instructions'];
        }

        if ($knowledgeContext !== null && trim($knowledgeContext) !== '') {
            $systemSections[] = "Assigned Knowledge Base (Use this verified information to answer accurately when relevant):\n".trim($knowledgeContext);
        }

        $messages = [
            [
                'role' => 'system',
                'content' => implode("\n\n", $systemSections),
            ],
        ];

        foreach ($channelHistory as $turn) {
            if (! in_array($turn['role'] ?? '', ['user', 'assistant'], true)) {
                continue;
            }
            if (empty($turn['content'])) {
                continue;
            }

            $messages[] = [
                'role' => $turn['role'],
                'content' => (string) $turn['content'],
            ];
        }

        $messages[] = [
            'role' => 'user',
            'content' => $incomingMessage,
        ];

        return $messages;
    }
}
