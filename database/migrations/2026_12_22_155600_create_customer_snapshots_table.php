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
        Schema::create('customer_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sync_batch_id')
                ->constrained('sync_batches')
                ->cascadeOnDelete();
            $table->foreignId('router_id')
                ->constrained('routers')
                ->cascadeOnDelete();
            $table->foreignId('customer_override_id')
                ->nullable()
                ->constrained('customer_overrides')
                ->nullOnDelete();
            $table->foreignId('kelurahan_id')
                ->nullable()
                ->constrained('kelurahans')
                ->nullOnDelete();
            $table->string('mikrotik_id', 64)->nullable();
            $table->string('pppoe_username', 150);
            $table->string('service', 30)->nullable();
            $table->string('profile', 100)->nullable();
            $table->string('remote_address', 45)->nullable();
            $table->string('caller_id', 64)->nullable()->index();
            $table->boolean('is_online')->default(false);
            $table->boolean('is_disabled')->default(false);
            $table->string('uptime', 64)->nullable();
            $table->text('mikrotik_comment')->nullable();
            $table->string('parsed_name', 150)->nullable();
            $table->string('parsed_rt', 10)->nullable();
            $table->string('parsed_rw', 10)->nullable();
            $table->string('parsed_kelurahan_code', 20)->nullable();
            $table->boolean('is_standard_format')->default(false)->index();
            $table->string('parse_issue', 255)->nullable();
            $table->string('suggested_username', 150)->nullable();
            $table->string('final_name', 150)->nullable();
            $table->string('final_rt', 10)->nullable();
            $table->string('final_rw', 10)->nullable();
            $table->boolean('is_overridden')->default(false);
            $table->timestamps();

            $table->unique(['sync_batch_id', 'pppoe_username']);
            $table->index(['router_id', 'kelurahan_id', 'final_rt', 'final_rw'], 'snapshots_filter_idx');
            $table->index(['sync_batch_id', 'is_standard_format'], 'snapshots_audit_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_snapshots');
    }
};
