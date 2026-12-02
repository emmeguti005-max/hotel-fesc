<?php

namespace Tests\Feature;

use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaEstructura;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/** RF-09 Mantenimiento: bandeja priorizada, filtros, SLA vencido, exportación CSV, seguimiento y cierre. */
class MantenimientoPanelTest extends TestCase
{
    use CreaEstructura, CreaHotel, RefreshDatabase;

    private User $tecnico;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tecnico = User::factory()->rol('mantenimiento')->create(['nombre' => 'Técnico Uno']);
    }

    /** @param  array<string, mixed>  $datos */
    private function solicitud(array $datos = []): Solicitud
    {
        return Solicitud::create([
            'ubicacion_id' => $datos['ubicacion_id'] ?? $this->crearUbicacion()->id,
            'tipo' => 'electrico',
            'descripcion' => 'Falla',
            'prioridad' => 'media',
            'estado' => 'pendiente',
            ...$datos,
        ]);
    }

    public function test_la_bandeja_filtra_por_estado_prioridad_lugar_torre_y_vencidas(): void
    {
        $habitacion = $this->crearHabitacion();
        $urgente = Solicitud::create(['habitacion_id' => $habitacion->id, 'tipo' => 'plomeria', 'descripcion' => 'Inundación baño', 'prioridad' => 'urgente', 'estado' => 'pendiente']);
        $urgente->forceFill(['created_at' => now()->subHours(3)])->save();
        $this->solicitud(['descripcion' => 'Lámpara del lobby']);

        $filtros = ['estado' => 'pendiente', 'prioridad' => 'urgente', 'lugar' => 'habitacion', 'torre_id' => $habitacion->piso->torre_id, 'vencidas' => 1];

        $this->actingAs($this->tecnico)->get(route('panel.mantenimiento.index', $filtros))
            ->assertOk()
            ->assertSee('Inundación baño')
            ->assertDontSee('Lámpara del lobby')
            ->assertViewHas('vencidas', 1);
        $this->assertTrue($urgente->fresh()->estaVencida());
    }

    public function test_las_zonas_comunes_se_filtran_aparte(): void
    {
        $this->solicitud(['descripcion' => 'Lámpara del lobby']);

        $this->actingAs($this->tecnico)->get(route('panel.mantenimiento.index', ['lugar' => 'zona']))
            ->assertOk()
            ->assertSee('Lámpara del lobby');
    }

    public function test_exporta_csv_con_bom_y_comillas_escapadas(): void
    {
        $this->solicitud(['descripcion' => 'Dice "no funciona"']);

        $respuesta = $this->actingAs($this->tecnico)->get(route('panel.mantenimiento.exportar'));

        $respuesta->assertOk();
        $this->assertStringContainsString('text/csv', $respuesta->headers->get('Content-Type'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $respuesta->getContent());
        $this->assertStringContainsString('"Dice ""no funciona"""', $respuesta->getContent());
    }

    public function test_la_ficha_muestra_el_reporte_y_permite_comentar(): void
    {
        $solicitud = $this->solicitud(['descripcion' => 'Breaker saltado']);

        $this->actingAs($this->tecnico)->get(route('panel.mantenimiento.show', $solicitud))->assertOk()->assertSee('Breaker saltado');
        $this->actingAs($this->tecnico)->post(route('panel.mantenimiento.comentar', $solicitud), ['comentario' => ''])->assertSessionHasErrors('comentario');
        $this->actingAs($this->tecnico)->post(route('panel.mantenimiento.comentar', $solicitud), ['comentario' => 'Voy en camino'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('seguimientos', ['solicitud_id' => $solicitud->id, 'comentario' => 'Voy en camino']);
    }

    public function test_cerrar_con_comentario_registra_tecnico_fecha_y_nota(): void
    {
        $solicitud = $this->solicitud();

        $this->actingAs($this->tecnico)->post(route('panel.mantenimiento.cerrar', $solicitud), [
            'estado' => 'no_resuelto', 'comentario' => 'Requiere repuesto importado',
        ])->assertRedirect(route('panel.mantenimiento.show', $solicitud));

        $solicitud->refresh();
        $this->assertSame('no_resuelto', $solicitud->estado);
        $this->assertSame($this->tecnico->id, $solicitud->tecnico_id);
        $this->assertNotNull($solicitud->fecha_cierre);
        $this->assertFalse($solicitud->estaVencida());
        $this->assertDatabaseHas('seguimientos', ['comentario' => 'Requiere repuesto importado']);
    }

    public function test_el_estado_de_cierre_debe_ser_valido(): void
    {
        $solicitud = $this->solicitud();

        $this->actingAs($this->tecnico)->post(route('panel.mantenimiento.cerrar', $solicitud), ['estado' => 'archivado'])
            ->assertSessionHasErrors('estado');
    }

    public function test_un_reporte_dentro_del_sla_no_esta_vencido(): void
    {
        $this->assertFalse($this->solicitud(['prioridad' => 'baja'])->estaVencida());
    }
}
