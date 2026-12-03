<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('allowance_routes')) {
            Schema::create('allowance_routes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('origin', 255);
                $table->string('origin_key', 191);
                $table->string('destination', 255);
                $table->string('destination_key', 191);
                $table->string('origin_resolved', 255)->nullable();
                $table->string('destination_resolved', 255)->nullable();
                $table->decimal('one_way_km', 8, 2);
                $table->unsignedSmallInteger('duration_minutes')->nullable();
                $table->string('provider', 64)->nullable();
                $table->string('google_maps_url', 512)->nullable();
                $table->unsignedInteger('times_used')->default(1);
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'origin_key', 'destination_key'], 'allowance_routes_user_orig_dest_unique');
                $table->index(['user_id', 'destination_key'], 'allowance_routes_user_dest_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('allowance_routes');
    }
};
