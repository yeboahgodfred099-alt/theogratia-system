<?php

namespace Tests\Feature;

use App\Models\AIAgent;
use App\Models\Integration;
use App\Models\User;
use Database\Seeders\AISeeder;
use Database\Seeders\IntegrationSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase7ArchitectureIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, IntegrationSeeder::class, AISeeder::class]);
    }

    public function test_database_enforces_strict_channel_separation_and_no_generic_messages_table(): void
    {
        $this->assertFalse(Schema::hasTable('messages'), 'Generic messages table must NEVER exist.');
        $this->assertFalse(Schema::hasTable('contacts'), 'Generic contacts table must NEVER exist.');

        foreach (['whatsapp', 'telegram', 'facebook', 'instagram', 'email'] as $channel) {
            $this->assertTrue(Schema::hasTable("{$channel}_contacts"), "Missing {$channel}_contacts table.");
            $this->assertTrue(Schema::hasTable("{$channel}_conversations"), "Missing {$channel}_conversations table.");
            $this->assertTrue(Schema::hasTable("{$channel}_messages"), "Missing {$channel}_messages table.");
            $this->assertTrue(Schema::hasTable("{$channel}_delivery_logs"), "Missing {$channel}_delivery_logs table.");
        }
    }

    public function test_all_five_ai_agents_and_seven_integrations_exist_independently(): void
    {
        $this->assertSame(5, AIAgent::query()->count());
        foreach (AIAgent::CHANNELS as $channel) {
            $this->assertDatabaseHas('ai_agents', ['channel' => $channel]);
        }

        $this->assertSame(10, Integration::query()->count());
        foreach (['whatsapp', 'telegram', 'facebook', 'instagram', 'email', 'openai', 'gemini', 'openrouter', 'knowledge_ai', 'postgresql'] as $provider) {
            $this->assertDatabaseHas('integrations', ['provider' => $provider]);
        }
    }

    public function test_all_primary_dashboard_and_module_views_render_for_admin(): void
    {
        $admin = User::query()->where('email', 'admin@theogratia.local')->firstOrFail();

        $routes = [
            '/dashboard',
            '/lead-automation',
            '/lead-automation/whatsapp',
            '/lead-automation/telegram',
            '/lead-automation/facebook',
            '/lead-automation/instagram',
            '/lead-automation/email',
            '/lead-automation/contacts',
            '/lead-automation/logs',
            '/project-intake',
            '/project-intake/requests',
            '/creative-brief',
            '/creative-brief/templates',
            '/creative-brief/briefs',
            '/creative-brief/assets',
            '/ai-management/global',
            '/ai-management/agents',
            '/ai-management/testing',
            '/settings/integrations',
            '/settings/users',
            '/settings/roles',
            '/settings/general',
            '/settings/logs',
        ];

        foreach ($routes as $uri) {
            $this->actingAs($admin)->get($uri)->assertOk();
        }
    }
}
