<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50)->unique();
            $table->string('display_name');
            $table->text('description')->nullable();
            $table->string('category', 30)->index();
            $table->string('status', 40)->default('not_connected')->index();
            $table->json('settings')->nullable();
            $table->string('webhook_path')->nullable();
            $table->timestamp('last_connected_at')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->text('last_error')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('integration_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->unique()->constrained('integrations')->cascadeOnDelete();
            $table->text('encrypted_payload');
            $table->json('secret_fingerprints')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('rotated_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('integration_oauth_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained('integrations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('state', 128)->unique();
            $table->text('code_verifier');
            $table->string('redirect_uri');
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_oauth_states');
        Schema::dropIfExists('integration_credentials');
        Schema::dropIfExists('integrations');
    }
};
