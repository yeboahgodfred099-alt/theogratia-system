<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('ig_scoped_id', 80)->unique();
            $table->string('ig_username')->nullable()->index();
            $table->string('full_name')->nullable();
            $table->string('instagram_account_id', 80)->nullable()->index();
            $table->json('metadata')->nullable();
            $table->timestamp('last_interaction_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('instagram_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('instagram_contacts')->cascadeOnDelete();
            $table->string('instagram_account_id', 80)->nullable()->index();
            $table->string('status', 30)->default('open')->index();
            $table->boolean('ai_auto_reply')->default(true);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('instagram_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('instagram_contacts')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('instagram_conversations')->cascadeOnDelete();
            $table->string('external_message_id', 160)->nullable()->unique();
            $table->string('direction', 20)->index();
            $table->string('message_type', 40)->default('text');
            $table->text('message_content')->nullable();
            $table->json('media_payload')->nullable();
            $table->boolean('ai_generated')->default(false);
            $table->string('ai_model', 100)->nullable();
            $table->string('delivery_status', 30)->default('pending')->index();
            $table->string('processing_status', 30)->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
        });

        Schema::create('instagram_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_hash', 64)->unique();
            $table->string('event_type', 60)->index();
            $table->json('payload');
            $table->string('processing_status', 30)->default('queued')->index();
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('instagram_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->nullable()->constrained('instagram_messages')->nullOnDelete();
            $table->string('external_message_id', 160)->nullable()->index();
            $table->string('status', 30)->index();
            $table->json('provider_response')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_delivery_logs');
        Schema::dropIfExists('instagram_webhook_events');
        Schema::dropIfExists('instagram_messages');
        Schema::dropIfExists('instagram_conversations');
        Schema::dropIfExists('instagram_contacts');
    }
};
