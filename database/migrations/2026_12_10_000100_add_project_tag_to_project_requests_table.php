<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_requests', function (Blueprint $table): void {
            $table->string('project_tag', 60)->default('pending_approval')->after('status');
            $table->index('project_tag');
        });

        // Backfill existing rows cleanly
        DB::table('project_requests')
            ->where('status', 'rejected')
            ->update(['project_tag' => 'rejected']);

        DB::table('project_requests')
            ->where('internal_approved', true)
            ->whereIn('status', ['approved', 'ready_to_start'])
            ->update(['project_tag' => 'needs_creative_brief']);

        DB::table('project_requests')
            ->whereExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('creative_briefs')
                    ->whereColumn('creative_briefs.project_request_id', 'project_requests.id');
            })
            ->update(['project_tag' => 'brief_in_progress']);

        DB::table('project_requests')
            ->whereExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('creative_briefs')
                    ->whereColumn('creative_briefs.project_request_id', 'project_requests.id')
                    ->where('creative_briefs.status', 'ready_for_production');
            })
            ->update(['project_tag' => 'ready_for_production']);
    }

    public function down(): void
    {
        Schema::table('project_requests', function (Blueprint $table): void {
            $table->dropIndex(['project_tag']);
            $table->dropColumn('project_tag');
        });
    }
};
