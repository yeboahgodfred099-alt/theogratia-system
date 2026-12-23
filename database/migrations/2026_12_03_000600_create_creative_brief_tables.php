<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creative_briefs', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 40)->unique();
            $table->foreignId('project_request_id')->nullable()->constrained('project_requests')->nullOnDelete();

            // Project Information
            $table->string('project_name');
            $table->string('client_name');
            $table->string('client_email')->nullable();
            $table->string('client_company')->nullable();
            $table->string('project_category', 100)->default('Creative');
            $table->text('description');
            $table->text('objectives')->nullable();

            // Creative Requirements
            $table->string('creative_type', 120)->nullable();
            $table->text('design_requirements')->nullable();
            $table->text('brand_guidelines')->nullable();
            $table->text('visual_direction')->nullable();
            $table->string('preferred_style', 160)->nullable();
            $table->string('colour_preferences', 160)->nullable();
            $table->string('typography_preferences', 160)->nullable();
            $table->string('required_dimensions', 160)->nullable();
            $table->string('required_formats', 160)->nullable();
            $table->unsignedInteger('deliverables_count')->nullable();

            // Deadlines
            $table->date('start_date')->nullable();
            $table->date('first_draft_deadline')->nullable();
            $table->date('revision_deadline')->nullable();
            $table->date('final_delivery_deadline')->nullable();

            // Additional Instructions
            $table->text('important_notes')->nullable();
            $table->text('restrictions')->nullable();
            $table->text('special_requirements')->nullable();
            $table->text('client_preferences')->nullable();

            // Workflow & Sign-off
            $table->string('status', 40)->default('draft')->index();
            $table->text('clarification_notes')->nullable();
            $table->foreignId('creative_lead_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('creative_brief_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creative_brief_id')->constrained('creative_briefs')->cascadeOnDelete();
            $table->string('asset_category', 40)->default('reference_image')->index();
            $table->string('title')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('disk', 40)->nullable();
            $table->string('storage_path')->nullable();
            $table->string('original_filename')->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('creative_brief_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('creative_brief_id')->constrained('creative_briefs')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('change_summary');
            $table->json('snapshot');
            $table->text('clarification_notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creative_brief_revisions');
        Schema::dropIfExists('creative_brief_assets');
        Schema::dropIfExists('creative_briefs');
    }
};
