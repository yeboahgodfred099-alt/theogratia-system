<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_intake_fields', function (Blueprint $table) {
            $table->id();
            $table->string('field_key', 80)->unique();
            $table->string('label', 120);
            $table->string('field_type', 30)->default('text'); // text | textarea | select | number | date
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('options')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('project_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 40)->unique();
            $table->string('client_name');
            $table->string('company')->nullable();
            $table->string('email')->index();
            $table->string('phone', 40)->nullable();
            $table->string('project_title');
            $table->string('project_category', 100)->index();
            $table->text('description');
            $table->text('objectives')->nullable();
            $table->text('scope_of_work')->nullable();
            $table->text('expected_deliverables')->nullable();
            $table->string('budget', 100)->nullable();
            $table->date('deadline')->nullable();
            $table->string('priority', 20)->default('medium')->index(); // low | medium | high | urgent
            $table->text('additional_requirements')->nullable();
            $table->json('reference_links')->nullable();
            $table->json('custom_fields')->nullable();
            $table->boolean('requires_creative_work')->default(false);
            $table->string('status', 40)->default('new')->index();
            $table->text('missing_info_notes')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_request_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_request_id')->constrained('project_requests')->cascadeOnDelete();
            $table->string('disk', 40)->default('local');
            $table->string('storage_path');
            $table->string('original_filename');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('project_request_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_request_id')->constrained('project_requests')->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->text('notes')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_request_status_histories');
        Schema::dropIfExists('project_request_attachments');
        Schema::dropIfExists('project_requests');
        Schema::dropIfExists('project_intake_fields');
    }
};
