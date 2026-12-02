<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/**
 * D-08 (adaptativo): el hotel opera en Cúcuta (UTC-5). Con la aplicación en UTC,
 * desde las 7:00 p. m. "hoy" ya era el día siguiente y la recepción no podía
 * registrar una llegada del mismo día.
 */
class ZonaHorariaTest extends TestCase
{
    use CreaHotel, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_las_8_30_pm_de_colombia_se_puede_reservar_con_entrada_hoy(): void
    {
        // Arrange: 2 de diciembre 01:30 UTC = 1 de diciembre 8:30 p. m. en Colombia.
        Carbon::setTestNow(Carbon::parse('2026-12-02 01:30:00', 'UTC'));
        $habitacion = $this->crearHabitacion();

        // Act
        $respuesta = $this->actingAs(User::factory()->create())->post(route('panel.reservas.store'), [
            'huesped' => $this->datosHuesped(),
            'habitacion_id' => $habitacion->id,
            'fecha_entrada' => '2026-12-01',
            'fecha_salida' => '2026-12-02',
            'adultos' => 1,
        ]);

        // Assert
        $respuesta->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reservas', 1);
    }

    public function test_las_fechas_se_muestran_en_hora_de_colombia(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 01:30:00', 'UTC'));

        $this->assertSame('America/Bogota', now()->getTimezone()->getName());
        $this->assertSame('2026-12-01 20:30', now()->format('Y-m-d H:i'));
    }
}
