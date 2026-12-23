<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_requests', function (Blueprint $table) {
            $table->string('enquiry_channel', 30)->nullable()->after('reference_number')->index();
            $table->unsignedBigInteger('enquiry_conversation_id')->nullable()->after('enquiry_channel');
            $table->unsignedBigInteger('enquiry_contact_id')->nullable()->after('enquiry_conversation_id');

            $table->text('proposed_scope')->nullable()->after('scope_of_work');
            $table->text('commercial_terms')->nullable()->after('budget');

            $table->foreignId('enquiry_reviewed_by')->nullable()->after('submitted_by')->constrained('users')->nullOnDelete();
            $table->timestamp('enquiry_reviewed_at')->nullable()->after('enquiry_reviewed_by');

            $table->boolean('client_agreed')->default(false)->after('enquiry_reviewed_at');
            $table->timestamp('client_agreed_at')->nullable()->after('client_agreed');
            $table->text('client_agreement_notes')->nullable()->after('client_agreed_at');

            $table->boolean('internal_approved')->default(false)->after('client_agreement_notes');
            $table->foreignId('internal_approved_by')->nullable()->after('internal_approved')->constrained('users')->nullOnDelete();
            $table->timestamp('internal_approved_at')->nullable()->after('internal_approved_by');
            $table->text('internal_approval_notes')->nullable()->after('internal_approved_at');
        });
    }

    public function down(): void
    {
        Schema::table('project_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('enquiry_reviewed_by');
            $table->dropConstrainedForeignId('internal_approved_by');
            $table->dropColumn([
                'enquiry_channel',
                'enquiry_conversation_id',
                'enquiry_contact_id',
                'proposed_scope',
                'commercial_terms',
                'enquiry_reviewed_at',
                'client_agreed',
                'client_agreed_at',
                'client_agreement_notes',
                'internal_approved',
                'internal_approved_at',
                'internal_approval_notes',
            ]);
        });
    }
};
