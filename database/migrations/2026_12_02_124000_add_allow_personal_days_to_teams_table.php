<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            if (!Schema::hasColumn('teams', 'allow_personal_days')) {
                $table->boolean('allow_personal_days')
                    ->default(true)
                    ->after('force_max_workday_duration');
            }
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            if (Schema::hasColumn('teams', 'allow_personal_days')) {
                $table->dropColumn('allow_personal_days');
            }
        });
    }
};
