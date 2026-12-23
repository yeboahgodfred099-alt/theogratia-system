<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppContact;
use App\Modules\LeadAutomation\WhatsApp\Models\WhatsAppConversation;
use App\Modules\ProjectIntake\Events\ProjectRequestApproved;
use App\Modules\ProjectIntake\Models\ProjectRequest;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase5ProjectIntakeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->admin = User::query()->where('email', 'admin@theogratia.local')->firstOrFail();
    }

    public function test_enquiry_review_dual_approval_gates_and_module1_linkage(): void
    {
        Storage::fake('local');
        Event::fake([ProjectRequestApproved::class]);

        $waContact = WhatsAppContact::query()->create([
            'wa_id' => '15550009999',
            'phone_number' => '+15550009999',
            'profile_name' => 'Acme Contact',
            'company' => 'Acme Corp',
        ]);
        $waConversation = WhatsAppConversation::query()->create([
            'contact_id' => $waContact->id,
            'status' => 'open',
            'ai_auto_reply' => true,
        ]);

        $file = UploadedFile::fake()->create('scope.pdf', 128, 'application/pdf');

        $response = $this->actingAs($this->admin)->post('/project-intake/requests', [
            'enquiry_channel' => 'whatsapp',
            'enquiry_conversation_id' => $waConversation->id,
            'client_name' => 'Acme Contact',
            'email' => 'projects@acme.com',
            'project_title' => 'Five Promotional Videos',
            'project_category' => 'Video Production',
            'description' => 'Customer requested 5 promo videos via WhatsApp.',
            'priority' => 'high',
            'requires_creative_work' => true,
            'attachments' => [$file],
        ]);

        $project = ProjectRequest::query()->firstOrFail();
        $response->assertRedirect(route('project-intake.show', $project));
        $this->assertSame('enquiry_review', $project->status);
        $this->assertSame('pending_approval', $project->project_tag);
        $this->assertSame('whatsapp', $project->enquiry_channel);
        $this->assertSame($waConversation->id, $project->enquiry_conversation_id);
        $this->assertSame($waContact->id, $project->enquiry_contact_id);
        $this->assertFalse($project->internal_approved);
        $this->assertFalse($project->isApprovedProject());

        Storage::disk('local')->assertExists($project->attachments->first()->storage_path);
        $this->actingAs($this->admin)
            ->get("/project-intake/attachments/{$project->attachments->first()->id}")
            ->assertOk();

        // Cannot jump directly to approved via status endpoint without internal approval
        $this->actingAs($this->admin)->patch("/project-intake/requests/{$project->id}/status", [
            'status' => 'approved',
        ])->assertSessionHasErrors('status');

        // Internal Decision-Maker Approval (no Client Agreement required)
        $this->actingAs($this->admin)->post("/project-intake/requests/{$project->id}/internal-approval", [
            'internal_approved' => true,
            'notes' => 'Founder approved.',
        ])->assertRedirect();

        $project->refresh();
        $this->assertTrue($project->internal_approved);
        $this->assertSame('approved', $project->status);
        $this->assertSame('needs_creative_brief', $project->project_tag);
        $this->assertTrue($project->isApprovedProject());

        // Approved project appears in Creative Brief queue awaiting requirements
        $this->actingAs($this->admin)
            ->get('/creative-brief/briefs')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('projectsAwaitingBrief.0.id', $project->id)
                ->where('projectsAwaitingBrief.0.project_tag', 'needs_creative_brief')
            );

        Event::assertDispatched(ProjectRequestApproved::class);
    }

    public function test_configurable_required_field_is_enforced_and_unauthorized_role_blocked(): void
    {
        $this->actingAs($this->admin)->post('/project-intake/fields', [
            'label' => 'Target Market',
            'field_type' => 'text',
            'is_required' => true,
        ])->assertRedirect();

        $this->actingAs($this->admin)->post('/project-intake/requests', [
            'client_name' => 'Beta Co',
            'email' => 'hi@beta.co',
            'project_title' => 'Campaign',
            'project_category' => 'Marketing',
            'description' => 'Launch campaign',
            'priority' => 'medium',
            'custom_fields' => [],
        ])->assertSessionHasErrors('custom_fields.target_market');

        // Support agent cannot create projects or approve internally
        $agentRole = Role::query()->where('name', 'support_agent')->firstOrFail();
        $agentUser = User::query()->create([
            'name' => 'Agent',
            'email' => 'agent_intake@theogratia.local',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        $agentUser->roles()->attach($agentRole->id);

        $this->actingAs($agentUser)->post('/project-intake/requests', [
            'client_name' => 'Test',
            'email' => 't@t.com',
            'project_title' => 'Test',
            'project_category' => 'Test',
            'description' => 'Test',
            'priority' => 'medium',
        ])->assertForbidden();
    }
}
