<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_allowance_settings') && !Schema::hasColumn('user_allowance_settings', 'default_origin_address')) {
            Schema::table('user_allowance_settings', function (Blueprint $table) {
                $table->string('default_origin_address')->nullable()->after('municipality');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_allowance_settings') && Schema::hasColumn('user_allowance_settings', 'default_origin_address')) {
            Schema::table('user_allowance_settings', function (Blueprint $table) {
                $table->dropColumn('default_origin_address');
            });
        }
    }
};
