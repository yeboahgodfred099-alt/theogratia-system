<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Modules\CreativeBrief\Models\CreativeBrief;
use App\Modules\CreativeBrief\Models\CreativeBriefTemplate;
use App\Modules\ProjectIntake\Models\ProjectRequest;
use Database\Seeders\CreativeBriefTemplateSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase6CreativeBriefTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, CreativeBriefTemplateSeeder::class]);
        $this->admin = User::query()->where('email', 'admin@theogratia.local')->firstOrFail();
    }

    private function createApprovedProject(): ProjectRequest
    {
        $this->actingAs($this->admin)->post('/project-intake/requests', [
            'client_name' => 'Nova Studio',
            'company' => 'Nova LLC',
            'email' => 'team@nova.io',
            'project_title' => 'Five Promotional Videos',
            'project_category' => 'Video Production',
            'description' => '5 promotional videos for Q1 launch.',
            'priority' => 'high',
            'requires_creative_work' => true,
        ]);

        $project = ProjectRequest::query()->firstOrFail();

        $this->actingAs($this->admin)->post("/project-intake/requests/{$project->id}/client-agreement", [
            'client_agreed' => true,
            'proposed_scope' => '5 promo videos',
            'commercial_terms' => '$8,000',
        ]);

        $this->actingAs($this->admin)->post("/project-intake/requests/{$project->id}/internal-approval", [
            'internal_approved' => true,
        ]);

        return $project->fresh();
    }

    public function test_unapproved_project_cannot_have_creative_brief_and_approved_project_supports_multiple_templated_briefs(): void
    {
        $this->actingAs($this->admin)->post('/project-intake/requests', [
            'client_name' => 'Unapproved Client',
            'email' => 'u@example.com',
            'project_title' => 'Pending Enquiry',
            'project_category' => 'Video',
            'description' => 'Not yet approved.',
            'priority' => 'medium',
        ]);

        $pendingProject = ProjectRequest::query()->firstOrFail();
        $videoTpl = CreativeBriefTemplate::query()->where('slug', 'video-production')->firstOrFail();
        $graphicTpl = CreativeBriefTemplate::query()->where('slug', 'graphic-design')->firstOrFail();

        // Blocked for unapproved project
        $this->actingAs($this->admin)->post('/creative-brief/briefs', [
            'project_request_id' => $pendingProject->id,
            'template_id' => $videoTpl->id,
        ])->assertSessionHasErrors('project_request_id');

        // Approved project can have multiple creative briefs with different templates
        $approvedProject = $this->createApprovedProject();

        $this->actingAs($this->admin)->post('/creative-brief/briefs', [
            'project_request_id' => $approvedProject->id,
            'template_id' => $videoTpl->id,
            'project_name' => 'Promo Videos Brief',
        ])->assertRedirect();

        $this->actingAs($this->admin)->post('/creative-brief/briefs', [
            'project_request_id' => $approvedProject->id,
            'template_id' => $graphicTpl->id,
            'project_name' => 'Launch Thumbnails & Posters Brief',
        ])->assertRedirect();

        $this->assertSame(2, $approvedProject->creativeBriefs()->count());
    }

    public function test_completeness_validation_blocks_incomplete_submission_and_separates_completeness_from_lead_approval(): void
    {
        Storage::fake('local');

        $project = $this->createApprovedProject();
        $videoTpl = CreativeBriefTemplate::query()->where('slug', 'video-production')->with('requiredAssets')->firstOrFail();

        $this->actingAs($this->admin)->post('/creative-brief/briefs', [
            'project_request_id' => $project->id,
            'template_id' => $videoTpl->id,
        ])->assertRedirect();

        $brief = CreativeBrief::query()->firstOrFail();
        $this->assertFalse($brief->is_complete);

        // Cannot submit or mark ready_for_production while mandatory fields & uploads are missing
        $this->actingAs($this->admin)->patch("/creative-brief/briefs/{$brief->id}/status", [
            'status' => 'submitted_for_review',
        ])->assertSessionHasErrors('status');

        $this->actingAs($this->admin)->patch("/creative-brief/briefs/{$brief->id}/status", [
            'status' => 'ready_for_production',
        ])->assertSessionHasErrors('status');

        // Fill all mandatory fields (leaving optional fields empty)
        $this->actingAs($this->admin)->put("/creative-brief/briefs/{$brief->id}", [
            'project_name' => $brief->project_name,
            'description' => $brief->description,
            'field_values' => [
                'creative_objective' => 'Drive Q1 signups',
                'target_audience' => 'B2B Founders',
                'key_message' => 'Automate workflows in minutes',
                'video_type' => 'Promotional',
                'video_count' => '5',
                'video_duration' => '60 seconds',
                'dimensions' => '16:9 and 9:16',
                'format' => 'MP4 H.264',
                'publishing_platforms' => 'YouTube, LinkedIn',
                'required_delivery_date' => '2027-03-01',
            ],
        ])->assertRedirect();

        $brief->refresh();
        // Still incomplete because mandatory file uploads (company_logo, product_images) are missing!
        $this->assertFalse($brief->is_complete);

        // Upload actual files to the two mandatory asset slots
        $logoSlot = $videoTpl->requiredAssets->firstWhere('asset_key', 'company_logo');
        $productSlot = $videoTpl->requiredAssets->firstWhere('asset_key', 'product_images');

        $this->actingAs($this->admin)->post("/creative-brief/briefs/{$brief->id}/assets", [
            'template_asset_id' => $logoSlot->id,
            'asset_category' => 'brand_logo',
            'file' => UploadedFile::fake()->image('logo.png'),
        ])->assertRedirect();

        $this->actingAs($this->admin)->post("/creative-brief/briefs/{$brief->id}/assets", [
            'template_asset_id' => $productSlot->id,
            'asset_category' => 'reference_image',
            'file' => UploadedFile::fake()->image('product.jpg'),
        ])->assertRedirect();

        $brief->refresh();
        $this->assertTrue($brief->is_complete);
        $this->assertSame(100, $brief->completion_percentage);

        // Completeness != Approval: brief can now be submitted for Creative Lead review
        $this->actingAs($this->admin)->patch("/creative-brief/briefs/{$brief->id}/status", [
            'status' => 'submitted_for_review',
        ])->assertRedirect();

        // Operations Manager (without creative_brief.approve) CANNOT mark Ready for Production
        $opsRole = Role::query()->where('name', 'operations_manager')->firstOrFail();
        $opsUser = User::query()->create([
            'name' => 'Ops User',
            'email' => 'ops_brief@theogratia.local',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        $opsUser->roles()->attach($opsRole->id);

        $this->actingAs($opsUser)->patch("/creative-brief/briefs/{$brief->id}/status", [
            'status' => 'ready_for_production',
        ])->assertForbidden();

        // Creative Lead can request changes first, then approve as Ready for Production
        $leadRole = Role::query()->where('name', 'creative_lead')->firstOrFail();
        $creativeLead = User::query()->create([
            'name' => 'Lead Designer',
            'email' => 'lead@theogratia.local',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        $creativeLead->roles()->attach($leadRole->id);

        $this->actingAs($creativeLead)->patch("/creative-brief/briefs/{$brief->id}/status", [
            'status' => 'changes_requested',
            'clarification_notes' => 'Please clarify accent colour hex codes.',
        ])->assertRedirect();

        $this->actingAs($creativeLead)->patch("/creative-brief/briefs/{$brief->id}/status", [
            'status' => 'ready_for_production',
            'clarification_notes' => 'All clear for production.',
        ])->assertRedirect();

        $brief->refresh();
        $this->assertSame('ready_for_production', $brief->status);
        $this->assertSame($creativeLead->id, $brief->approved_by);
        $this->assertNotNull($brief->approved_at);
    }

    public function test_creative_lead_can_manage_reusable_templates(): void
    {
        $leadRole = Role::query()->where('name', 'creative_lead')->firstOrFail();
        $creativeLead = User::query()->create([
            'name' => 'Template Lead',
            'email' => 'tpl_lead@theogratia.local',
            'password' => Hash::make('Password123!'),
            'is_active' => true,
        ]);
        $creativeLead->roles()->attach($leadRole->id);

        $this->actingAs($creativeLead)->get('/creative-brief/templates')->assertOk();

        $this->actingAs($creativeLead)->post('/creative-brief/templates', [
            'name' => 'Podcast Production Brief',
            'service_type' => 'Audio & Podcast',
            'description' => 'Requirements for podcast episodes.',
        ])->assertRedirect();

        $tpl = CreativeBriefTemplate::query()->where('service_type', 'Audio & Podcast')->firstOrFail();

        $this->actingAs($creativeLead)->post("/creative-brief/templates/{$tpl->id}/fields", [
            'section' => 'creative_info',
            'label' => 'Episode Topic',
            'field_type' => 'text',
            'is_required' => true,
        ])->assertRedirect();

        $this->actingAs($creativeLead)->post("/creative-brief/templates/{$tpl->id}/assets", [
            'label' => 'Intro Jingle Audio',
            'asset_category' => 'other',
            'is_required' => false,
        ])->assertRedirect();

        $this->assertSame(1, $tpl->fields()->count());
        $this->assertSame(1, $tpl->requiredAssets()->count());
    }
}
