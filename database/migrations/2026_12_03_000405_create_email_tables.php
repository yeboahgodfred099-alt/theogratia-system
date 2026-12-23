<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('email_address')->unique();
            $table->string('display_name')->nullable();
            $table->string('company')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_interaction_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('email_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('email_contacts')->cascadeOnDelete();
            $table->string('provider_thread_id')->nullable()->index();
            $table->string('subject')->default('(No Subject)');
            $table->string('status', 30)->default('open')->index();
            $table->boolean('ai_auto_reply')->default(true);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('email_contacts')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('email_conversations')->cascadeOnDelete();
            $table->string('external_message_id')->nullable()->unique();
            $table->string('rfc_message_id')->nullable()->index();
            $table->string('in_reply_to')->nullable();
            $table->string('subject')->nullable();
            $table->string('direction', 20)->index();
            $table->string('message_type', 40)->default('email');
            $table->text('message_content')->nullable();
            $table->text('body_html_sanitized')->nullable();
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

        Schema::create('email_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->string('sync_source', 40)->index(); // webhook | poll
            $table->string('event_hash', 64)->unique();
            $table->json('payload');
            $table->string('processing_status', 30)->default('queued')->index();
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('email_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->nullable()->constrained('email_messages')->nullOnDelete();
            $table->string('external_message_id')->nullable()->index();
            $table->string('status', 30)->index();
            $table->json('provider_response')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_delivery_logs');
        Schema::dropIfExists('email_sync_logs');
        Schema::dropIfExists('email_messages');
        Schema::dropIfExists('email_conversations');
        Schema::dropIfExists('email_contacts');
    }
};
