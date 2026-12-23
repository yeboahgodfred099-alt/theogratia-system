<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('telegram_user_id', 64)->unique();
            $table->string('chat_id', 64)->index();
            $table->string('username')->nullable()->index();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('language_code', 16)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_interaction_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('telegram_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('telegram_contacts')->cascadeOnDelete();
            $table->string('chat_id', 64)->index();
            $table->string('status', 30)->default('open')->index();
            $table->boolean('ai_auto_reply')->default(true);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('telegram_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('telegram_contacts')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('telegram_conversations')->cascadeOnDelete();
            $table->string('external_message_id', 120)->nullable()->unique();
            $table->string('reply_to_message_id', 120)->nullable();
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

        Schema::create('telegram_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('update_id')->nullable()->unique();
            $table->string('event_hash', 64)->unique();
            $table->json('payload');
            $table->string('processing_status', 30)->default('queued')->index();
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('telegram_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->nullable()->constrained('telegram_messages')->nullOnDelete();
            $table->string('external_message_id', 120)->nullable()->index();
            $table->string('status', 30)->index();
            $table->json('provider_response')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_delivery_logs');
        Schema::dropIfExists('telegram_webhook_events');
        Schema::dropIfExists('telegram_messages');
        Schema::dropIfExists('telegram_conversations');
        Schema::dropIfExists('telegram_contacts');
    }
};
