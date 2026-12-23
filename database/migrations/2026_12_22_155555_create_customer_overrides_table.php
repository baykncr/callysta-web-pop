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
        Schema::create('customer_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('router_id')
                ->constrained('routers')
                ->cascadeOnDelete();
            $table->string('pppoe_username', 150);
            $table->string('caller_id', 64)->nullable()->index()->comment('MAC address / caller-id untuk tracking migrasi username');
            $table->string('display_name', 150)->nullable();
            $table->string('rt', 10)->nullable();
            $table->string('rw', 10)->nullable();
            $table->foreignId('kelurahan_id')
                ->nullable()
                ->constrained('kelurahans')
                ->nullOnDelete();
            $table->string('suggested_username', 150)->nullable();
            $table->string('migrated_to_username', 150)->nullable();
            $table->timestamp('migrated_at')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['router_id', 'pppoe_username']);
            $table->index(['router_id', 'caller_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_overrides');
    }
};
