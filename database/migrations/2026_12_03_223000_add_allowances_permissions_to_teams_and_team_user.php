<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('teams') && !Schema::hasColumn('teams', 'allowances_enabled')) {
            Schema::table('teams', function (Blueprint $table) {
                $table->boolean('allowances_enabled')->default(false);
            });
        }

        if (Schema::hasTable('team_user') && !Schema::hasColumn('team_user', 'allow_allowances')) {
            Schema::table('team_user', function (Blueprint $table) {
                $table->boolean('allow_allowances')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('team_user') && Schema::hasColumn('team_user', 'allow_allowances')) {
            Schema::table('team_user', function (Blueprint $table) {
                $table->dropColumn('allow_allowances');
            });
        }

        if (Schema::hasTable('teams') && Schema::hasColumn('teams', 'allowances_enabled')) {
            Schema::table('teams', function (Blueprint $table) {
                $table->dropColumn('allowances_enabled');
            });
        }
    }
};
