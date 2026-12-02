<?php

namespace Tests\Feature;

use App\Models\Equipo;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaEstructura;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/** RF-10 Inventario de activos: registro, ubicación única, posición en el plano y hoja de vida. */
class ActivosTest extends TestCase
{
    use CreaEstructura, CreaHotel, RefreshDatabase;

    private User $tecnico;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tecnico = User::factory()->rol('mantenimiento')->create();
    }

    public function test_el_inventario_filtra_por_tipo_estado_lugar_y_texto(): void
    {
        $habitacion = $this->crearHabitacion(['numero' => '210']);
        Equipo::create(['habitacion_id' => $habitacion->id, 'tipo' => 'televisor', 'codigo' => 'TV-210', 'nombre' => 'Televisor Samsung', 'estado' => 'activo']);
        $this->crearEquipo();

        $this->actingAs($this->tecnico)->get(route('panel.equipos.index', [
            'tipo' => 'televisor', 'estado' => 'activo', 'lugar' => 'habitacion', 'q' => '210',
        ]))->assertOk()->assertSee('Televisor Samsung')->assertDontSee('PC Test');

        $this->actingAs($this->tecnico)->get(route('panel.equipos.index', ['lugar' => 'zona']))
            ->assertOk()->assertSee('PC Test');
    }

    public function test_muestra_los_formularios_de_alta_y_edicion(): void
    {
        $equipo = $this->crearEquipo();

        $this->actingAs($this->tecnico)->get(route('panel.equipos.create'))->assertOk();
        $this->actingAs($this->tecnico)->get(route('panel.equipos.edit', $equipo))->assertOk();
    }

    public function test_registra_un_activo_en_una_habitacion(): void
    {
        // Arrange
        $habitacion = $this->crearHabitacion();

        // Act
        $respuesta = $this->actingAs($this->tecnico)->post(route('panel.equipos.store'), [
            'habitacion_id' => $habitacion->id,
            'ubicacion_id' => '',
            'tipo' => 'minibar',
            'nombre' => 'Minibar 40 L',
            'estado' => 'activo',
        ]);

        // Assert
        $respuesta->assertRedirect(route('panel.equipos.index'));
        $this->assertDatabaseHas('equipos', ['nombre' => 'Minibar 40 L', 'habitacion_id' => $habitacion->id, 'ubicacion_id' => null]);
        $this->assertDatabaseHas('auditoria', ['accion' => 'crear_equipo']);
    }

    public function test_exige_exactamente_un_lugar(): void
    {
        $habitacion = $this->crearHabitacion();
        $ubicacion = $this->crearUbicacion();

        $this->actingAs($this->tecnico)->post(route('panel.equipos.store'), [
            'tipo' => 'minibar', 'nombre' => 'Sin lugar', 'estado' => 'activo',
        ])->assertSessionHasErrors(['habitacion_id', 'ubicacion_id']);

        $this->actingAs($this->tecnico)->post(route('panel.equipos.store'), [
            'habitacion_id' => $habitacion->id, 'ubicacion_id' => $ubicacion->id,
            'tipo' => 'minibar', 'nombre' => 'Dos lugares', 'estado' => 'activo',
        ])->assertSessionHasErrors('habitacion_id');

        $this->assertDatabaseCount('equipos', 0);
    }

    public function test_actualiza_un_activo_y_lo_mueve_a_una_zona_comun(): void
    {
        $habitacion = $this->crearHabitacion();
        $equipo = Equipo::create(['habitacion_id' => $habitacion->id, 'tipo' => 'televisor', 'nombre' => 'TV', 'estado' => 'activo']);
        $ubicacion = $this->crearUbicacion();

        $this->actingAs($this->tecnico)->put(route('panel.equipos.update', $equipo), [
            'ubicacion_id' => $ubicacion->id, 'tipo' => 'televisor', 'nombre' => 'TV Lobby', 'estado' => 'de_baja',
        ])->assertRedirect(route('panel.equipos.index'));

        $equipo->refresh();
        $this->assertNull($equipo->habitacion_id);
        $this->assertSame($ubicacion->id, $equipo->ubicacion_id);
        $this->assertSame('de_baja', $equipo->estado);
    }

    public function test_guarda_la_posicion_en_el_plano_dentro_de_0_a_100(): void
    {
        $equipo = $this->crearEquipo();

        $this->actingAs($this->tecnico)->post(route('panel.equipos.posicion', $equipo), ['pos_x' => 101, 'pos_y' => -1])
            ->assertSessionHasErrors(['pos_x', 'pos_y']);

        $this->actingAs($this->tecnico)->post(route('panel.equipos.posicion', $equipo), ['pos_x' => 0, 'pos_y' => 100])
            ->assertRedirect(route('plano.show', $equipo->piso()));

        $this->assertEquals([0, 100], [(float) $equipo->fresh()->pos_x, (float) $equipo->fresh()->pos_y]);
    }

    public function test_la_ficha_muestra_el_lugar_y_la_hoja_de_vida(): void
    {
        $equipo = $this->crearEquipo();
        Solicitud::create([
            'equipo_id' => $equipo->id, 'ubicacion_id' => $equipo->ubicacion_id, 'tipo' => 'electrico',
            'descripcion' => 'Cambio de fuente', 'prioridad' => 'media', 'estado' => 'resuelto', 'fecha_cierre' => now(),
        ]);

        $this->actingAs($this->tecnico)->get(route('equipos.ficha', $equipo))
            ->assertOk()
            ->assertSee('PC Test')
            ->assertViewHas('mantenimientos', fn ($m) => $m->count() === 1);

        $this->assertStringContainsString('Recepción y lobby', $equipo->lugar());
    }

    public function test_solo_el_admin_elimina_y_no_si_tiene_historial(): void
    {
        $admin = User::factory()->admin()->create();
        $libre = $this->crearEquipo();
        $conHistorial = $this->crearEquipo();
        Solicitud::create([
            'equipo_id' => $conHistorial->id, 'ubicacion_id' => $conHistorial->ubicacion_id, 'tipo' => 'otro',
            'descripcion' => 'x', 'prioridad' => 'baja', 'estado' => 'pendiente',
        ]);

        $this->actingAs($this->tecnico)->delete(route('panel.equipos.destroy', $libre))->assertForbidden();
        $this->actingAs($admin)->delete(route('panel.equipos.destroy', $conHistorial))->assertSessionHasErrors('equipo');
        $this->actingAs($admin)->delete(route('panel.equipos.destroy', $libre))->assertSessionHasNoErrors();

        $this->assertModelMissing($libre);
        $this->assertModelExists($conHistorial);
    }

    public function test_un_activo_sin_lugar_se_describe_con_guion(): void
    {
        $this->assertSame('—', (new Equipo)->lugar());
    }
}
