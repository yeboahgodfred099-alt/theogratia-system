<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('original_filename');
            $table->string('extension', 20);
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('storage_path', 500);
            $table->string('status', 30)->default('queued');
            $table->string('vector_status', 30)->default('pending');
            $table->string('graph_status', 30)->default('pending');
            $table->unsignedInteger('chunks_count')->default(0);
            $table->unsignedInteger('nodes_count')->default(0);
            $table->unsignedInteger('edges_count')->default(0);
            $table->text('error_message')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_documents');
    }
};
