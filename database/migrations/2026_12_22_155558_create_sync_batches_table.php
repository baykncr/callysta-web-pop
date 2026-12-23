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
        Schema::create('sync_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('router_id')
                ->constrained('routers')
                ->cascadeOnDelete();
            $table->foreignId('triggered_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('period_month', 7)->index()->comment('Format YYYY-MM untuk filter periode');
            $table->string('source', 30)->default('manual');
            $table->string('status', 30)->default('pending');
            $table->unsignedInteger('total_secrets')->default(0);
            $table->unsignedInteger('total_active')->default(0);
            $table->unsignedInteger('total_standard')->default(0);
            $table->unsignedInteger('total_non_standard')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['router_id', 'period_month']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sync_batches');
    }
};
