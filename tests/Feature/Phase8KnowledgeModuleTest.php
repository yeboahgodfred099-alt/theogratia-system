<?php

namespace Tests\Feature;

use App\Jobs\ProcessKnowledgeDocument;
use App\Models\KnowledgeDocument;
use App\Models\Role;
use App\Models\User;
use App\Services\Knowledge\DocumentParserService;
use App\Services\Knowledge\KnowledgeEmbeddingService;
use App\Services\Knowledge\KnowledgeGraphService;
use App\Services\Knowledge\TextChunkerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class Phase8KnowledgeModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::query()->where('email', 'admin@theogratia.local')->firstOrFail();
    }

    public function test_admin_can_view_knowledge_page_and_upload_csv_document(): void
    {
        Storage::fake('local');
        Queue::fake();

        $this->actingAs($this->admin)
            ->get('/ai-management/knowledge')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('AI/Knowledge')
                ->has('pgStatus')
                ->has('vectorStats')
                ->has('graphStats')
                ->has('graphData')
            );

        $csv = UploadedFile::fake()->createWithContent(
            'services.csv',
            "Service,Price,Turnaround\nVideo Production,$2500,7 days\nBrand Identity,$1800,5 days\n"
        );

        $this->actingAs($this->admin)
            ->post('/ai-management/knowledge', [
                'title' => 'Theo Gratia Services',
                'file' => $csv,
            ])
            ->assertRedirect();

        $doc = KnowledgeDocument::query()->firstOrFail();
        $this->assertSame('Theo Gratia Services', $doc->title);
        $this->assertSame('csv', $doc->extension);
        $this->assertSame('queued', $doc->status);

        Queue::assertPushed(ProcessKnowledgeDocument::class, fn ($job) => $job->documentId === $doc->id);
    }

    public function test_csv_parser_and_chunker_extract_structured_records(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'kg_');
        file_put_contents($tmp, "Name,Role\nAlice,Creative Lead\nBob,Producer\n");

        $parser = app(DocumentParserService::class);
        $text = $parser->extractText($tmp, 'csv');
        @unlink($tmp);

        $this->assertStringContainsString('Name: Alice | Role: Creative Lead', $text);
        $this->assertStringContainsString('Name: Bob | Role: Producer', $text);

        $chunks = app(TextChunkerService::class)->chunk($text, 1200, 200);
        $this->assertCount(1, $chunks);
        $this->assertGreaterThan(0, $chunks[0]['token_count']);
    }

    public function test_unauthorized_user_cannot_upload_knowledge_documents(): void
    {
        $viewerRole = Role::query()->where('name', 'viewer')->firstOrFail();
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->roles()->attach($viewerRole->id);

        $file = UploadedFile::fake()->createWithContent('notes.txt', 'Sample text');

        $this->actingAs($viewer)
            ->post('/ai-management/knowledge', ['file' => $file])
            ->assertForbidden();
    }

    public function test_admin_can_configure_dedicated_knowledge_ai_integration(): void
    {
        $this->actingAs($this->admin)->put('/settings/integrations/openrouter', [
            'settings' => [],
            'secrets' => ['api_key' => 'sk-or-v1-test-key'],
        ])->assertRedirect();

        $this->actingAs($this->admin)->put('/settings/integrations/knowledge_ai', [
            'settings' => [
                'embedding_provider' => 'openrouter',
                'embedding_model' => 'openai/text-embedding-3-small',
                'graph_provider' => 'openrouter',
                'graph_model' => 'openai/gpt-4o-mini',
            ],
            'secrets' => [],
        ])->assertRedirect();

        $this->actingAs($this->admin)
            ->post('/settings/integrations/knowledge_ai/test')
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public function test_admin_can_create_new_collection_and_separate_graph_name(): void
    {
        Storage::fake('local');
        Queue::fake();

        $csv = UploadedFile::fake()->createWithContent('sales.csv', "Item,Price\nVideo,$1000\n");

        $this->actingAs($this->admin)
            ->post('/ai-management/knowledge', [
                'title' => 'Sales Playbook',
                'collection_mode' => 'new',
                'new_collection_name' => 'Sales Playbook',
                'file' => $csv,
            ])
            ->assertRedirect('/ai-management/knowledge?collection=Sales%20Playbook');

        $this->assertDatabaseHas('knowledge_documents', [
            'title' => 'Sales Playbook',
            'collection_name' => 'Sales Playbook',
            'graph_name' => 'kg_sales_playbook',
        ]);
    }

    public function test_unauthorized_user_cannot_clear_vectors_or_graph(): void
    {
        $viewerRole = Role::query()->where('name', 'viewer')->firstOrFail();
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->roles()->attach($viewerRole->id);

        $this->actingAs($viewer)
            ->delete('/ai-management/knowledge/vectors/clear')
            ->assertForbidden();

        $this->actingAs($viewer)
            ->delete('/ai-management/knowledge/graph/clear')
            ->assertForbidden();

        $this->actingAs($viewer)
            ->delete('/ai-management/knowledge/collections')
            ->assertForbidden();
    }

    public function test_admin_can_drop_collection_and_its_documents(): void
    {
        Storage::fake('local');
        Queue::fake();

        $csv = UploadedFile::fake()->createWithContent('custom.csv', "A,B\n1,2\n");
        $this->actingAs($this->admin)->post('/ai-management/knowledge', [
            'title' => 'Temp Doc',
            'collection_mode' => 'new',
            'new_collection_name' => 'Temp Collection',
            'file' => $csv,
        ]);

        $this->assertDatabaseHas('knowledge_documents', ['collection_name' => 'Temp Collection']);

        $this->actingAs($this->admin)
            ->delete('/ai-management/knowledge/collections?collection=Temp%20Collection')
            ->assertRedirect('/ai-management/knowledge?collection=default');

        $this->assertDatabaseMissing('knowledge_documents', ['collection_name' => 'Temp Collection']);
    }

    public function test_agent_can_be_assigned_a_knowledge_brain_and_injects_context_into_ai_prompt(): void
    {
        $this->actingAs($this->admin)->put('/settings/integrations/openai', [
            'settings' => [],
            'secrets' => ['api_key' => 'sk-test-openai-brain-key'],
        ])->assertRedirect();

        $this->actingAs($this->admin)->put('/ai-management/agents/telegram', [
            'name' => 'Telegram AI Agent',
            'is_enabled' => true,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'knowledge_collection' => 'Sales Playbook',
        ])->assertRedirect();

        $this->assertDatabaseHas('ai_agents', [
            'channel' => 'telegram',
            'knowledge_collection' => 'Sales Playbook',
        ]);

        $embedMock = Mockery::mock(KnowledgeEmbeddingService::class);
        $embedMock->shouldReceive('search')
            ->once()
            ->with('What is the price?', 5, 'Sales Playbook')
            ->andReturn([
                [
                    'id' => 1,
                    'document_id' => 10,
                    'content' => 'Video package costs $2,500.',
                    'similarity' => 0.92,
                    'metadata' => ['title' => 'Pricing Sheet'],
                ],
            ]);
        $this->app->instance(KnowledgeEmbeddingService::class, $embedMock);

        $graphMock = Mockery::mock(KnowledgeGraphService::class);
        $graphMock->shouldReceive('getGraphData')
            ->once()
            ->andReturn([
                'nodes' => [
                    ['id' => '1', 'label' => 'Service', 'name' => 'Video Package', 'document_id' => 10, 'properties' => []],
                    ['id' => '2', 'label' => 'Organization', 'name' => 'Theo Gratia', 'document_id' => 10, 'properties' => []],
                ],
                'edges' => [
                    ['id' => '10', 'source' => '2', 'target' => '1', 'type' => 'OFFERS'],
                ],
            ]);
        $this->app->instance(KnowledgeGraphService::class, $graphMock);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [['message' => ['content' => 'Our Video package costs $2,500.']]],
                'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 10, 'total_tokens' => 60],
            ], 200),
        ]);

        $res = $this->actingAs($this->admin)->postJson('/ai-management/testing/telegram', [
            'message' => 'What is the price?',
            'history' => [],
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('reply', 'Our Video package costs $2,500.');

        Http::assertSent(function ($request) {
            $systemMsg = $request->data()['messages'][0]['content'] ?? '';

            return str_contains($systemMsg, 'Video package costs $2,500.')
                && str_contains($systemMsg, 'Theo Gratia (Organization) -[OFFERS]-> Video Package (Service)');
        });
    }
}
