<?php

namespace Tests\Feature;

use App\Models\AIAgent;
use App\Models\User;
use App\Modules\LeadAutomation\Shared\AI\AgentResolver;
use App\Services\AI\AIResponseRunner;
use Database\Seeders\AISeeder;
use Database\Seeders\IntegrationSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase3AIInfrastructureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, IntegrationSeeder::class, AISeeder::class]);
        $this->admin = User::query()->where('email', 'admin@theogratia.local')->firstOrFail();
    }

    public function test_option_c_inheritance_updates_inheriting_agents_without_overwriting_overrides(): void
    {
        // Customize WhatsApp & Email tones independently
        $this->actingAs($this->admin)->put('/ai-management/agents/whatsapp', [
            'name' => 'WhatsApp AI Agent',
            'is_enabled' => true,
            'tone' => 'Friendly and conversational',
        ])->assertRedirect();

        $this->actingAs($this->admin)->put('/ai-management/agents/email', [
            'name' => 'Email AI Agent',
            'is_enabled' => true,
            'tone' => 'Formal',
        ])->assertRedirect();

        // Update global tone -> Telegram inherits, WhatsApp & Email keep overrides
        $this->actingAs($this->admin)->put('/ai-management/global', [
            'default_provider' => 'openai',
            'default_model' => 'gpt-4o-mini',
            'default_system_instructions' => 'Updated global instructions.',
            'default_personality' => 'Consultative specialist',
            'default_tone' => 'Executive',
            'default_response_behaviour' => 'consultative',
            'default_temperature' => 0.6,
            'default_max_tokens' => 700,
            'default_language' => 'English',
            'default_response_length' => 'medium',
        ])->assertRedirect();

        $resolver = app(AgentResolver::class);

        $wa = $resolver->resolve(AIAgent::query()->where('channel', 'whatsapp')->firstOrFail());
        $tg = $resolver->resolve(AIAgent::query()->where('channel', 'telegram')->firstOrFail());
        $em = $resolver->resolve(AIAgent::query()->where('channel', 'email')->firstOrFail());

        $this->assertSame('Friendly and conversational', $wa->effective['tone']);
        $this->assertSame('overridden', $wa->sources['tone']);

        $this->assertSame('Executive', $tg->effective['tone']);
        $this->assertSame('inherited', $tg->sources['tone']);

        $this->assertSame('Formal', $em->effective['tone']);
        $this->assertSame('overridden', $em->sources['tone']);

        // Restore WhatsApp back to global defaults
        $this->actingAs($this->admin)->post('/ai-management/agents/whatsapp/restore-defaults')
            ->assertRedirect();

        $waRestored = $resolver->resolve(AIAgent::query()->where('channel', 'whatsapp')->firstOrFail());
        $this->assertSame('Executive', $waRestored->effective['tone']);
        $this->assertSame('inherited', $waRestored->sources['tone']);
    }

    public function test_agent_testing_sandbox_executes_channel_agent_and_logs_usage(): void
    {
        $this->actingAs($this->admin)->put('/settings/integrations/openai', [
            'settings' => ['default_model' => 'gpt-4o-mini'],
            'secrets' => ['api_key' => 'sk-test-openai-key-123456'],
        ]);

        $this->actingAs($this->admin)->put('/ai-management/agents/whatsapp', [
            'name' => 'WhatsApp AI Agent',
            'is_enabled' => true,
            'model' => 'gpt-4o',
            'tone' => 'Warm and brief',
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o',
                'choices' => [
                    ['message' => ['content' => 'Hello! How can we help with your project today?']],
                ],
                'usage' => [
                    'prompt_tokens' => 45,
                    'completion_tokens' => 12,
                    'total_tokens' => 57,
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)->postJson('/ai-management/testing/whatsapp', [
            'message' => 'Hi, I need a brand redesign.',
            'history' => [],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('model', 'gpt-4o')
            ->assertJsonPath('total_tokens', 57);

        $this->assertDatabaseHas('ai_request_logs', [
            'channel' => 'whatsapp',
            'model' => 'gpt-4o',
            'total_tokens' => 57,
            'status' => 'success',
            'is_test' => 1,
        ]);
    }

    public function test_ai_runner_uses_fallback_when_openai_fails_in_production_mode(): void
    {
        $this->actingAs($this->admin)->put('/settings/integrations/openai', [
            'settings' => ['default_model' => 'gpt-4o-mini'],
            'secrets' => ['api_key' => 'sk-failing-key-99999'],
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Rate limit exceeded for sk-failing-key-99999'],
            ], 429),
        ]);

        $runner = app(AIResponseRunner::class);
        $result = $runner->runForChannel(
            channel: 'telegram',
            incomingMessage: 'Hello there',
            channelHistory: [],
            isTest: false,
            allowFallback: true,
        );

        $this->assertFalse($result->success);
        $this->assertTrue($result->usedFallback);
        $this->assertNotEmpty($result->reply);
        $this->assertStringNotContainsString('sk-failing-key-99999', (string) $result->errorMessage);

        $this->assertDatabaseHas('ai_request_logs', [
            'channel' => 'telegram',
            'status' => 'fallback',
        ]);
    }

    public function test_agent_can_override_provider_to_gemini_and_route_requests_to_gemini(): void
    {
        $this->actingAs($this->admin)->put('/settings/integrations/gemini', [
            'settings' => [
                'host' => 'https://generativelanguage.googleapis.com',
                'allowed_http_domains_mode' => 'all',
            ],
            'secrets' => ['api_key' => 'AIzaSyTestGeminiKey123456'],
        ]);

        $this->actingAs($this->admin)->put('/ai-management/agents/whatsapp', [
            'name' => 'WhatsApp Gemini Agent',
            'is_enabled' => true,
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
        ])->assertRedirect();

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Hello from Gemini!'],
                            ],
                        ],
                    ],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 30,
                    'candidatesTokenCount' => 10,
                    'totalTokenCount' => 40,
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)->postJson('/ai-management/testing/whatsapp', [
            'message' => 'Hello Gemini',
            'history' => [],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('reply', 'Hello from Gemini!')
            ->assertJsonPath('model', 'gemini-2.5-flash')
            ->assertJsonPath('total_tokens', 40);

        $this->assertDatabaseHas('ai_request_logs', [
            'channel' => 'whatsapp',
            'model' => 'gemini-2.5-flash',
            'total_tokens' => 40,
            'status' => 'success',
            'is_test' => 1,
        ]);
    }

    public function test_agent_can_override_provider_to_openrouter_and_route_requests_to_openrouter(): void
    {
        $this->actingAs($this->admin)->put('/settings/integrations/openrouter', [
            'settings' => [
                'site_url' => 'https://theogratia.local',
                'app_name' => 'Theogratia Automation',
            ],
            'secrets' => ['api_key' => 'sk-or-v1-test-openrouter-key-123'],
        ]);

        $this->actingAs($this->admin)->put('/ai-management/agents/telegram', [
            'name' => 'Telegram OpenRouter Agent',
            'is_enabled' => true,
            'provider' => 'openrouter',
            'model' => 'anthropic/claude-3.5-sonnet',
        ])->assertRedirect();

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'model' => 'anthropic/claude-3.5-sonnet',
                'choices' => [
                    ['message' => ['content' => 'Hello from OpenRouter!']],
                ],
                'usage' => [
                    'prompt_tokens' => 25,
                    'completion_tokens' => 15,
                    'total_tokens' => 40,
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)->postJson('/ai-management/testing/telegram', [
            'message' => 'Hello OpenRouter',
            'history' => [],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('reply', 'Hello from OpenRouter!')
            ->assertJsonPath('model', 'anthropic/claude-3.5-sonnet')
            ->assertJsonPath('total_tokens', 40);

        $this->assertDatabaseHas('ai_request_logs', [
            'channel' => 'telegram',
            'model' => 'anthropic/claude-3.5-sonnet',
            'total_tokens' => 40,
            'status' => 'success',
            'is_test' => 1,
        ]);
    }
}
