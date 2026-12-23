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
        Schema::table('routers', function (Blueprint $table): void {
            $table->string('router_type', 30)->default('pop_pppoe')->after('area_code')->index();
            $table->string('backup_frequency', 20)->default('daily')->after('auto_backup_enabled')->index();
            $table->unsignedTinyInteger('backup_day_of_week')->nullable()->after('backup_frequency');
            $table->unsignedTinyInteger('backup_day_of_month')->nullable()->after('backup_day_of_week');

            $table->unsignedInteger('rest_port')->nullable()->default(1414)->change();
            $table->text('rest_username')->nullable()->change();
            $table->text('rest_password')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('routers', function (Blueprint $table): void {
            $table->dropIndex(['router_type']);
            $table->dropIndex(['backup_frequency']);
            $table->dropColumn([
                'router_type',
                'backup_frequency',
                'backup_day_of_week',
                'backup_day_of_month',
            ]);
        });
    }
};
