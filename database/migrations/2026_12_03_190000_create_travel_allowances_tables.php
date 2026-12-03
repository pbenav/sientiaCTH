<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_allowance_settings')) {
            Schema::create('user_allowance_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('entity_name')->nullable();
                $table->string('municipality')->nullable();
                $table->string('logo_path')->nullable();
                $table->string('beneficiary_treatment', 32)->default('D./Dña.');
                $table->string('beneficiary_name_default')->nullable();
                $table->string('beneficiary_role_default')->default('Concejal/Funcionario/Personal municipal');
                $table->string('authorizer_treatment', 32)->default('D./Dña.');
                $table->string('authorizer_name')->nullable();
                $table->string('authorizer_role')->nullable();
                $table->string('left_signature_label')->default('LA ALCALDESA');
                $table->string('right_signature_label')->default('El CONCEJAL O FUNCIONARIO.');
                $table->string('default_vehicle_plate', 32)->nullable();
                $table->decimal('km_rate', 8, 4)->default(0.2600);
                $table->decimal('half_diet_rate', 8, 2)->default(20.42);
                $table->decimal('full_diet_rate', 8, 2)->default(40.82);
                $table->decimal('overnight_rate', 8, 2)->default(64.27);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('travel_allowances')) {
            Schema::create('travel_allowances', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();

                $table->string('title');
                $table->text('description')->nullable();
                $table->string('destination')->nullable();
                $table->date('travel_date')->index();
                $table->date('travel_end_date')->nullable();
                $table->string('travel_schedule')->nullable();
                $table->date('issue_date')->nullable();

                $table->string('beneficiary_treatment', 32)->default('D./Dña.');
                $table->string('beneficiary_name')->nullable();
                $table->string('beneficiary_role')->nullable();
                $table->string('authorizer_treatment', 32)->nullable();
                $table->string('authorizer_name')->nullable();
                $table->string('authorizer_role')->nullable();
                $table->string('entity_name')->nullable();
                $table->string('municipality')->nullable();
                $table->string('left_signature_label')->nullable();
                $table->string('right_signature_label')->nullable();

                // Bloque A: Desplazamiento
                $table->decimal('distance_km', 10, 2)->default(0);
                $table->decimal('km_rate', 8, 4)->default(0.2600);
                $table->string('vehicle_plate', 32)->nullable();
                $table->decimal('own_vehicle_total', 10, 2)->default(0);
                $table->decimal('public_transport_amount', 10, 2)->default(0);
                $table->decimal('other_travel_amount', 10, 2)->default(0);
                $table->decimal('total_a', 10, 2)->default(0);

                // Bloque B: Dietas
                $table->boolean('has_allowance_right')->default(true);
                $table->decimal('half_diet_days', 6, 2)->default(0);
                $table->decimal('half_diet_rate', 8, 2)->default(20.42);
                $table->decimal('half_diet_total', 10, 2)->default(0);
                $table->decimal('full_diet_days', 6, 2)->default(0);
                $table->decimal('full_diet_rate', 8, 2)->default(40.82);
                $table->decimal('full_diet_total', 10, 2)->default(0);
                $table->decimal('overnight_days', 6, 2)->default(0);
                $table->decimal('overnight_rate', 8, 2)->default(64.27);
                $table->decimal('overnight_total', 10, 2)->default(0);
                $table->decimal('total_b', 10, 2)->default(0);

                // Total A + B
                $table->decimal('total_amount', 10, 2)->default(0);

                // Estado y trazabilidad
                $table->string('status', 32)->default('pending')->index(); // pending | submitted | paid | cancelled
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('paid_at')->nullable();

                // Sincronización S2S con MTX
                $table->string('external_source', 32)->nullable();
                $table->timestamp('synced_at')->nullable();

                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('travel_allowance_attachments')) {
            Schema::create('travel_allowance_attachments', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('travel_allowance_id')->constrained('travel_allowances')->cascadeOnDelete();
                $table->foreignId('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('category', 32)->default('attachment')->index(); // receipt | attachment
                $table->string('receipt_type', 64)->nullable();
                $table->decimal('amount', 10, 2)->nullable();
                $table->string('file_name');
                $table->string('file_path');
                $table->string('disk', 32)->default('local');
                $table->string('mime_type', 128)->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->string('label')->nullable();
                $table->string('sha256', 64)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_allowance_attachments');
        Schema::dropIfExists('travel_allowances');
        Schema::dropIfExists('user_allowance_settings');
    }
};
