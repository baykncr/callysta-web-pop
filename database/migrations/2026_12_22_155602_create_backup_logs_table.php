<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('backup_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('router_id')
                ->constrained('routers')
                ->cascadeOnDelete();
            $table->foreignId('triggered_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('trigger_type', 30)->default('manual');
            $table->string('status', 30)->default('queued');
            $table->string('file_name', 255)->nullable();
            $table->string('local_path', 500)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            $table->string('sha256_hash', 64)->nullable();
            $table->string('gdrive_folder_path', 255)->nullable();
            $table->string('gdrive_file_id', 255)->nullable();
            $table->string('gdrive_web_url', 500)->nullable();
            $table->timestamp('gdrive_uploaded_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['router_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('backup_logs');
    }
};
