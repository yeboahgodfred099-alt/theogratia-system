<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creative_brief_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 160)->unique();
            $table->string('service_type', 120)->index();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('creative_brief_template_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('creative_brief_templates')->cascadeOnDelete();
            $table->string('section', 60)->default('creative_info'); // creative_info | deliverables_specs | creative_direction | deadline | additional
            $table->string('field_key', 80);
            $table->string('label', 160);
            $table->string('field_type', 30)->default('text'); // text | textarea | number | date | select
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->string('placeholder')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['template_id', 'field_key']);
        });

        Schema::create('creative_brief_template_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('creative_brief_templates')->cascadeOnDelete();
            $table->string('asset_key', 80);
            $table->string('label', 160);
            $table->string('asset_category', 40)->default('reference_image');
            $table->boolean('is_required')->default(false);
            $table->string('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['template_id', 'asset_key']);
        });

        Schema::table('creative_briefs', function (Blueprint $table) {
            $table->foreignId('template_id')->nullable()->after('project_request_id')->constrained('creative_brief_templates')->nullOnDelete();
            $table->json('field_values')->nullable()->after('client_preferences');
            $table->boolean('is_complete')->default(false)->after('field_values');
            $table->unsignedTinyInteger('completion_percentage')->default(0)->after('is_complete');
        });

        Schema::table('creative_brief_assets', function (Blueprint $table) {
            $table->foreignId('template_asset_id')->nullable()->after('creative_brief_id')->constrained('creative_brief_template_assets')->nullOnDelete();
            $table->string('asset_key', 80)->nullable()->after('template_asset_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('creative_brief_assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_asset_id');
            $table->dropColumn('asset_key');
        });

        Schema::table('creative_briefs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_id');
            $table->dropColumn(['field_values', 'is_complete', 'completion_percentage']);
        });

        Schema::dropIfExists('creative_brief_template_assets');
        Schema::dropIfExists('creative_brief_template_fields');
        Schema::dropIfExists('creative_brief_templates');
    }
};
