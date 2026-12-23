<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_global_settings', function (Blueprint $table) {
            $table->id();
            $table->string('default_provider', 40)->default('openai');
            $table->string('default_model', 100)->default('gpt-4o-mini');
            $table->text('default_system_instructions');
            $table->string('default_personality', 120)->default('Helpful, knowledgeable business specialist');
            $table->string('default_tone', 80)->default('Professional');
            $table->string('default_response_behaviour', 80)->default('consultative');
            $table->decimal('default_temperature', 3, 2)->nullable()->default(0.70);
            $table->unsignedInteger('default_max_tokens')->default(600);
            $table->string('default_language', 60)->default('English');
            $table->string('default_response_length', 40)->default('medium');
            $table->text('default_safety_instructions')->nullable();
            $table->text('default_fallback_behaviour')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_agents', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 40)->unique();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_enabled')->default(true);

            // Nullable override fields: null inherits from ai_global_settings
            $table->text('system_prompt')->nullable();
            $table->string('personality', 120)->nullable();
            $table->string('tone', 80)->nullable();
            $table->text('instructions')->nullable();
            $table->text('additional_instructions')->nullable();
            $table->string('model', 100)->nullable();
            $table->string('response_behaviour', 80)->nullable();
            $table->string('language', 60)->nullable();
            $table->string('response_length', 40)->nullable();
            $table->decimal('temperature', 3, 2)->nullable();
            $table->unsignedInteger('max_tokens')->nullable();
            $table->text('safety_instructions')->nullable();
            $table->text('fallback_behaviour')->nullable();

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_request_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_agent_id')->constrained('ai_agents')->cascadeOnDelete();
            $table->string('channel', 40)->index();
            $table->string('model', 100);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('total_tokens')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->string('status', 30)->index();
            $table->boolean('is_test')->default(false);
            $table->text('error_message')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_request_logs');
        Schema::dropIfExists('ai_agents');
        Schema::dropIfExists('ai_global_settings');
    }
};
