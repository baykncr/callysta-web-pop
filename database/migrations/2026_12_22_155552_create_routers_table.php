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
        Schema::create('routers', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('area_code', 30)->unique()->comment('Kode unik POP / router, dipakai untuk identitas POP dan prefix nama file backup');
            $table->foreignId('default_kelurahan_id')
                ->nullable()
                ->constrained('kelurahans')
                ->nullOnDelete();
            $table->string('host', 255);
            $table->unsignedInteger('rest_port')->default(443);
            $table->boolean('rest_use_ssl')->default(true);
            $table->boolean('rest_verify_ssl')->default(false);
            $table->text('rest_username');
            $table->text('rest_password');
            $table->unsignedInteger('ssh_port')->default(22);
            $table->text('ssh_username')->nullable();
            $table->text('ssh_password')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('auto_backup_enabled')->default(true)->index();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('last_backed_up_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('routers');
    }
};
