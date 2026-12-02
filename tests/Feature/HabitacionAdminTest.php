<?php

namespace Tests\Feature;

use App\Models\Habitacion;
use App\Models\Huesped;
use App\Models\Reserva;
use App\Models\TareaAseo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/** RF-02 Gestión de habitaciones: tablero, ficha, alta/edición/baja (admin) y cambios manuales de estado. */
class HabitacionAdminTest extends TestCase
{
    use CreaHotel, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datosHabitacion(Habitacion $base, array $cambios = []): array
    {
        return [
            'piso_id' => $base->piso_id,
            'numero' => '202',
            'tipo' => 'suite',
            'capacidad' => 4,
            'tarifa_noche' => 320000,
            'descripcion' => 'Vista a la ciudad',
            ...$cambios,
        ];
    }

    public function test_el_tablero_muestra_las_habitaciones_filtradas(): void
    {
        $libre = $this->crearHabitacion(['numero' => '101']);
        $this->crearHabitacion(['numero' => '999', 'estado' => Habitacion::SUCIA]);

        $respuesta = $this->actingAs($this->admin)->get(route('panel.habitaciones.index', [
            'estado' => 'disponible', 'tipo' => 'doble', 'torre_id' => $libre->piso->torre_id,
        ]));

        // D-10: no usar assertDontSee('999'): la página trae tokens aleatorios (CSRF, QR) que
        // a veces contienen esos dígitos y la prueba fallaba de forma intermitente en CI.
        $respuesta->assertOk()->assertViewHas('grupos', fn ($grupos) => $grupos->flatten()->pluck('numero')->all() === ['101']);
    }

    public function test_la_ficha_muestra_el_huesped_hospedado(): void
    {
        $habitacion = $this->crearHabitacion(['numero' => '305']);
        $this->hospedarHuesped($habitacion, ['nombre' => 'Ana Ruiz']);

        $this->actingAs($this->admin)->get(route('panel.habitaciones.show', $habitacion))
            ->assertOk()
            ->assertSee('305')
            ->assertSee('Ana Ruiz');
    }

    public function test_el_admin_ve_los_formularios_de_crear_y_editar(): void
    {
        $habitacion = $this->crearHabitacion();

        $this->actingAs($this->admin)->get(route('panel.habitaciones.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('panel.habitaciones.edit', $habitacion))->assertOk();
    }

    public function test_el_admin_crea_una_habitacion_y_queda_auditada(): void
    {
        // Arrange
        $base = $this->crearHabitacion();

        // Act
        $respuesta = $this->actingAs($this->admin)->post(route('panel.habitaciones.store'), $this->datosHabitacion($base));

        // Assert
        $nueva = Habitacion::where('numero', '202')->firstOrFail();
        $respuesta->assertRedirect(route('panel.habitaciones.show', $nueva));
        $this->assertSame('suite', $nueva->tipo);
        $this->assertNotEmpty($nueva->token);
        $this->assertDatabaseHas('auditoria', ['accion' => 'crear_habitacion', 'entidad_id' => $nueva->id]);
    }

    public function test_no_permite_numeros_repetidos_ni_capacidad_fuera_de_rango(): void
    {
        $base = $this->crearHabitacion(['numero' => '101']);

        $respuesta = $this->actingAs($this->admin)->post(route('panel.habitaciones.store'), $this->datosHabitacion($base, [
            'numero' => '101', 'capacidad' => 11,
        ]));

        $respuesta->assertSessionHasErrors(['numero', 'capacidad']);
        $this->assertDatabaseCount('habitaciones', 1);
    }

    public function test_el_admin_actualiza_la_tarifa_conservando_el_mismo_numero(): void
    {
        $habitacion = $this->crearHabitacion(['numero' => '101']);

        $this->actingAs($this->admin)
            ->put(route('panel.habitaciones.update', $habitacion), $this->datosHabitacion($habitacion, ['numero' => '101', 'tarifa_noche' => 99000]))
            ->assertRedirect(route('panel.habitaciones.show', $habitacion));

        $this->assertEquals(99000, (float) $habitacion->fresh()->tarifa_noche);
    }

    public function test_se_elimina_una_habitacion_sin_historial(): void
    {
        $habitacion = $this->crearHabitacion();

        $this->actingAs($this->admin)->delete(route('panel.habitaciones.destroy', $habitacion))
            ->assertRedirect(route('panel.habitaciones.index'));

        $this->assertModelMissing($habitacion);
    }

    public function test_no_se_elimina_una_habitacion_con_reservas(): void
    {
        $habitacion = $this->crearHabitacion();
        Reserva::create([
            'huesped_id' => Huesped::create($this->datosHuesped())->id,
            'habitacion_id' => $habitacion->id,
            'fecha_entrada' => today()->addDay(),
            'fecha_salida' => today()->addDays(2),
            'adultos' => 1,
            'tarifa_noche' => 150000,
            'estado' => Reserva::RESERVADA,
        ]);

        $this->actingAs($this->admin)->delete(route('panel.habitaciones.destroy', $habitacion))
            ->assertSessionHasErrors('habitacion');

        $this->assertModelExists($habitacion);
    }

    public function test_recepcion_no_puede_crear_habitaciones(): void
    {
        $base = $this->crearHabitacion();

        $this->actingAs(User::factory()->create())
            ->post(route('panel.habitaciones.store'), $this->datosHabitacion($base))
            ->assertForbidden();
    }

    public function test_marcarla_sucia_crea_una_tarea_de_aseo_profunda(): void
    {
        $habitacion = $this->crearHabitacion();

        $this->actingAs(User::factory()->create())
            ->post(route('panel.habitaciones.estado', $habitacion), ['estado' => 'sucia'])
            ->assertSessionHasNoErrors();

        $this->assertSame('sucia', $habitacion->fresh()->estado);
        $this->assertDatabaseHas('tareas_aseo', ['habitacion_id' => $habitacion->id, 'tipo' => 'profunda']);
    }

    public function test_marcarla_sucia_otra_vez_no_duplica_la_tarea_pendiente(): void
    {
        $habitacion = $this->crearHabitacion(['estado' => Habitacion::EN_MANTENIMIENTO]);
        TareaAseo::create(['habitacion_id' => $habitacion->id, 'tipo' => 'salida']);

        $this->actingAs(User::factory()->create())
            ->post(route('panel.habitaciones.estado', $habitacion), ['estado' => 'sucia']);

        $this->assertSame(1, $habitacion->tareasAseo()->count());
    }

    public function test_una_habitacion_ocupada_no_cambia_de_estado_a_mano(): void
    {
        $habitacion = $this->crearHabitacion(['estado' => Habitacion::OCUPADA]);

        $this->actingAs(User::factory()->create())
            ->post(route('panel.habitaciones.estado', $habitacion), ['estado' => 'mantenimiento'])
            ->assertSessionHasErrors('estado');

        $this->assertSame('ocupada', $habitacion->fresh()->estado);
    }

    public function test_solo_desde_mantenimiento_o_bloqueo_vuelve_a_disponible(): void
    {
        $sucia = $this->crearHabitacion(['numero' => '101', 'estado' => Habitacion::SUCIA]);
        $bloqueada = $this->crearHabitacion(['numero' => '102', 'estado' => Habitacion::BLOQUEADA]);
        $recepcion = User::factory()->create();

        $this->actingAs($recepcion)->post(route('panel.habitaciones.estado', $sucia), ['estado' => 'disponible'])
            ->assertSessionHasErrors('estado');
        $this->actingAs($recepcion)->post(route('panel.habitaciones.estado', $bloqueada), ['estado' => 'disponible'])
            ->assertSessionHasNoErrors();

        $this->assertSame('sucia', $sucia->fresh()->estado);
        $this->assertSame('disponible', $bloqueada->fresh()->estado);
    }
}
