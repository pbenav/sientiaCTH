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
        // 1. Agregar campos de antigüedad y contratación a la tabla users
        Schema::table('users', function (Blueprint $table) {
            $table->date('seniority_date')->nullable()->after('vacation_working_days')
                ->comment('Fecha de antigüedad reconocida en Administraciones Públicas para trienios');
            $table->date('contract_start_date')->nullable()->after('seniority_date')
                ->comment('Fecha de inicio del contrato / alta en el ejercicio');
            $table->date('contract_end_date')->nullable()->after('contract_start_date')
                ->comment('Fecha fin de contrato o cese previsto');
        });

        // 2. Configuración anual de permisos por equipo / ayuntamiento
        Schema::create('team_annual_leave_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('base_personal_days')->default(6)
                ->comment('Días base de asuntos propios según art. 48.k TREBEP');
            $table->unsignedTinyInteger('extra_calendar_days')->default(0)
                ->comment('Días adicionales aprobados por mesa de negociación (ej. 24/31 dic en sábado)');
            $table->unsignedTinyInteger('carryover_deadline_month')->default(1)
                ->comment('Mes límite de disfrute de remanentes (1 = Enero)');
            $table->unsignedTinyInteger('carryover_deadline_day')->default(31)
                ->comment('Día límite de disfrute de remanentes (ej. 31)');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['team_id', 'year']);
        });

        // 3. Libro de saldos / bolsas de asuntos propios por empleado y ejercicio
        Schema::create('personal_day_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            
            $table->unsignedTinyInteger('base_days')->default(6)
                ->comment('Días base tras redondeo y prorrateo');
            $table->unsignedTinyInteger('seniority_days')->default(0)
                ->comment('Días adicionales devengados por trienios según DA 13ª TREBEP');
            $table->unsignedTinyInteger('global_extra_days')->default(0)
                ->comment('Días adicionales de calendario del equipo');
            $table->unsignedTinyInteger('carryover_days')->default(0)
                ->comment('Remanente arrastrado del año anterior N-1');
            $table->unsignedTinyInteger('carryover_used')->default(0)
                ->comment('Remanente del año anterior ya consumido en enero');
            $table->boolean('carryover_expired')->default(false)
                ->comment('Indica si el remanente ya caducó al pasar el plazo límite');

            $table->unsignedTinyInteger('total_allocated')->default(6);
            $table->unsignedTinyInteger('days_used')->default(0);

            $table->timestamps();

            $table->unique(['user_id', 'team_id', 'year']);
        });

        // 4. Periodos no computables para antigüedad (ej. excedencias, suspensiones de empleo)
        Schema::create('user_non_computable_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('reason')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_non_computable_periods');
        Schema::dropIfExists('personal_day_balances');
        Schema::dropIfExists('team_annual_leave_configs');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['seniority_date', 'contract_start_date', 'contract_end_date']);
        });
    }
};
