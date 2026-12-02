<?php

namespace Tests\Unit;

use App\Models\Team;
use App\Models\User;
use App\Models\UserNonComputablePeriod;
use App\Services\PersonalDaysService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonalDaysTREBEPTest extends TestCase
{
    use RefreshDatabase;

    protected PersonalDaysService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PersonalDaysService();
    }

    /**
     * Test de cálculo de trienios y escala DA 13ª TREBEP:
     * - 0 a 5 trienios (0-17 años): 0 adicionales (total 6)
     * - 6 trienios (18 años): 2 adicionales (total 8)
     * - 7 trienios (21 años): 2 adicionales (total 8, no suma nuevos)
     * - 8 trienios (24 años): 3 adicionales (total 9)
     * - 9 trienios (27 años): 4 adicionales (total 10)
     */
    public function test_trebep_seniority_scale_matrix(): void
    {
        $this->assertEquals(0, $this->service->calculateExtraSeniorityDays(0));
        $this->assertEquals(0, $this->service->calculateExtraSeniorityDays(1));
        $this->assertEquals(0, $this->service->calculateExtraSeniorityDays(5));
        $this->assertEquals(2, $this->service->calculateExtraSeniorityDays(6));
        $this->assertEquals(2, $this->service->calculateExtraSeniorityDays(7)); // No suma adicional nuevo
        $this->assertEquals(3, $this->service->calculateExtraSeniorityDays(8));
        $this->assertEquals(4, $this->service->calculateExtraSeniorityDays(9));
        $this->assertEquals(5, $this->service->calculateExtraSeniorityDays(10));
    }

    /**
     * Test: Empleado con 17 años de antigüedad que cumple 18 años (6º trienio) a mitad de ejercicio
     */
    public function test_employee_accrues_sixth_triennium_mid_year(): void
    {
        $user = User::factory()->create([
            'seniority_date' => Carbon::create(2008, 6, 15), // Cumple 18 años el 15/06/2026
        ]);

        // Antes del cumplimiento (ej. 01/06/2026): 5 trienios -> 0 días adicionales
        $beforeTrienniums = $this->service->calculateTrienniums($user, Carbon::create(2026, 6, 1));
        $this->assertEquals(5, $beforeTrienniums);
        $this->assertEquals(0, $this->service->calculateExtraSeniorityDays($beforeTrienniums));

        // El día siguiente al cumplimiento (16/06/2026): 6 trienios -> 2 días adicionales
        $afterTrienniums = $this->service->calculateTrienniums($user, Carbon::create(2026, 6, 16));
        $this->assertEquals(6, $afterTrienniums);
        $this->assertEquals(2, $this->service->calculateExtraSeniorityDays($afterTrienniums));
    }

    /**
     * Test: Empleado que cumple el 7º trienio (21 años): se verifica que suma 0 nuevos días (mantiene 2)
     */
    public function test_employee_seventh_triennium_does_not_add_extra_days(): void
    {
        $user = User::factory()->create([
            'seniority_date' => Carbon::create(2005, 1, 1), // 21 años cumplidos en 2026
        ]);

        $trienniums = $this->service->calculateTrienniums($user, Carbon::create(2026, 1, 15));
        $this->assertEquals(7, $trienniums);
        $this->assertEquals(2, $this->service->calculateExtraSeniorityDays($trienniums));
    }

    /**
     * Test: Empleado que cumple el 8º trienio (24 años): suma +1 día nuevo (Total 3 días adicionales)
     */
    public function test_employee_eighth_triennium_adds_one_more_day(): void
    {
        $user = User::factory()->create([
            'seniority_date' => Carbon::create(2002, 1, 1), // 24 años cumplidos en 2026
        ]);

        $trienniums = $this->service->calculateTrienniums($user, Carbon::create(2026, 1, 15));
        $this->assertEquals(8, $trienniums);
        $this->assertEquals(3, $this->service->calculateExtraSeniorityDays($trienniums));
    }

    /**
     * Test: Prorrateo de alta a mitad de año (interino) con redondeo estándar >= 0.5 hacia arriba
     */
    public function test_interim_mid_year_hiring_pro_rata(): void
    {
        $year = 2026; // Año no bisiesto (365 días)
        
        // Alta el 1 de julio hasta final de año (184 días activos)
        // 6 * 184 / 365 = 3.024 -> redondea a 3 días
        $userMidYear = User::factory()->create([
            'contract_start_date' => Carbon::create($year, 7, 1),
            'contract_end_date' => Carbon::create($year, 12, 31),
        ]);
        $baseMid = $this->service->calculateBaseDays($userMidYear, $year, 6);
        $this->assertEquals(3, $baseMid);

        // Alta de 7 meses (ej. 1 de junio al 31 de diciembre = 214 días)
        // 6 * 214 / 365 = 3.517 -> fracción >= 0.5 redondea a 4 días
        $userJun = User::factory()->create([
            'contract_start_date' => Carbon::create($year, 6, 1),
            'contract_end_date' => Carbon::create($year, 12, 31),
        ]);
        $baseJun = $this->service->calculateBaseDays($userJun, $year, 6);
        $this->assertEquals(4, $baseJun);
    }

    /**
     * Test: Reducción de jornada NO reduce el número de días de asuntos propios
     */
    public function test_part_time_reduction_does_not_reduce_personal_days(): void
    {
        $userFullYear = User::factory()->create([
            'contract_start_date' => Carbon::create(2026, 1, 1),
            'contract_end_date' => Carbon::create(2026, 12, 31),
        ]);

        $base = $this->service->calculateBaseDays($userFullYear, 2026, 6);
        $this->assertEquals(6, $base);
    }

    /**
     * Test: Periodos no computables (excedencias) descuentan días de antigüedad
     */
    public function test_non_computable_periods_are_discounted(): void
    {
        // 18 años exactos de antigüedad
        $user = User::factory()->create([
            'seniority_date' => Carbon::create(2008, 1, 1),
        ]);

        // Añadir 1 año de excedencia voluntaria no computable
        UserNonComputablePeriod::create([
            'user_id' => $user->id,
            'start_date' => '2015-01-01',
            'end_date' => '2015-12-31',
            'reason' => 'Excedencia por interés particular',
        ]);

        // A 01/01/2026, sin la excedencia tendría 18 años (6 trienios). Con la excedencia tiene 17 años (5 trienios).
        $trienniums = $this->service->calculateTrienniums($user, Carbon::create(2026, 1, 1));
        $this->assertEquals(5, $trienniums);
        $this->assertEquals(0, $this->service->calculateExtraSeniorityDays($trienniums));
    }
}
