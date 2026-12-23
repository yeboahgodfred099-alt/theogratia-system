<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_documents', function (Blueprint $table): void {
            $table->string('collection_name', 80)->default('default')->after('title');
            $table->string('graph_name', 80)->default('theogratia_knowledge')->after('collection_name');
            $table->index('collection_name');
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_documents', function (Blueprint $table): void {
            $table->dropIndex(['collection_name']);
            $table->dropColumn(['collection_name', 'graph_name']);
        });
    }
};
