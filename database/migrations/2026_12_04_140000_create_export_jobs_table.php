<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('export_jobs')) {
            return;
        }

        Schema::create('export_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 36)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->cascadeOnDelete();
            $table->string('type', 64)->index();
            $table->string('label', 255);
            $table->string('fingerprint', 64)->nullable()->index();
            $table->json('payload')->nullable();
            $table->string('status', 20)->default('queued')->index(); // queued|processing|ready|failed
            $table->string('disk', 32)->default('local');
            $table->string('file_path', 255)->nullable();
            $table->string('file_name', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->boolean('inline')->default(false);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'team_id', 'type', 'fingerprint'], 'export_jobs_cache_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_jobs');
    }
};
