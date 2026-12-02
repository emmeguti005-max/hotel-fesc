<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\TareaAseo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaEstructura;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/** RF-09 Portal del huésped por QR: menú, pedir aseo, reportar daños y seguimiento público. */
class PortalHuespedTest extends TestCase
{
    use CreaEstructura, CreaHotel, RefreshDatabase;

    public function test_la_portada_publica_carga(): void
    {
        $this->get(route('inicio'))->assertOk();
    }

    public function test_con_estadia_activa_el_portal_muestra_el_menu(): void
    {
        $habitacion = $this->crearHabitacion();
        $this->hospedarHuesped($habitacion, ['nombre' => 'Laura Gómez']);
        Producto::create(['nombre' => 'Club sándwich', 'categoria' => 'snack', 'precio' => 16000, 'disponible' => true]);

        $this->get(route('portal.habitacion', $habitacion->token))
            ->assertOk()
            ->assertSee('Club sándwich')
            ->assertViewHas('reserva', fn ($r) => $r !== null);
    }

    public function test_el_huesped_pide_aseo_una_sola_vez(): void
    {
        $habitacion = $this->crearHabitacion();
        $this->hospedarHuesped($habitacion);

        $this->post(route('portal.aseo', $habitacion->token), ['notas' => 'Toallas extra'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'ya recibió tu solicitud'));
        $this->post(route('portal.aseo', $habitacion->token), ['notas' => ''])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Ya hay una limpieza pendiente'));

        $this->assertSame(1, TareaAseo::where('habitacion_id', $habitacion->id)->where('tipo', 'solicitud_huesped')->count());
    }

    public function test_sin_estadia_activa_no_se_puede_pedir_aseo(): void
    {
        $habitacion = $this->crearHabitacion();

        $this->post(route('portal.aseo', $habitacion->token))->assertSessionHasErrors('notas');

        $this->assertDatabaseCount('tareas_aseo', 0);
    }

    public function test_el_reporte_de_un_huesped_hospedado_entra_con_prioridad_alta(): void
    {
        $habitacion = $this->crearHabitacion();
        $this->hospedarHuesped($habitacion, ['nombre' => 'Laura Gómez']);

        $respuesta = $this->post(route('portal.reportar', $habitacion->token), ['tipo' => 'aire_acondicionado', 'descripcion' => 'No enfría']);

        $solicitud = Solicitud::firstOrFail();
        $respuesta->assertRedirect(route('solicitudes.gracias', $solicitud));
        $this->assertSame('alta', $solicitud->prioridad);
        $this->assertSame('Laura Gómez', $solicitud->nombre_solicitante);
        $this->assertStringStartsWith('Habitación', $solicitud->lugar());
    }

    public function test_sin_huesped_el_reporte_entra_con_prioridad_media_y_valida_el_tipo(): void
    {
        $habitacion = $this->crearHabitacion();

        $this->post(route('portal.reportar', $habitacion->token), ['tipo' => 'fantasmas', 'descripcion' => 'x'])->assertSessionHasErrors('tipo');
        $this->post(route('portal.reportar', $habitacion->token), ['tipo' => 'wifi', 'descripcion' => 'Lento']);

        $this->assertSame('media', Solicitud::firstOrFail()->prioridad);
    }

    public function test_el_seguimiento_publico_del_pedido_usa_el_token(): void
    {
        $pedido = Pedido::create(['origen' => 'mostrador', 'estado' => 'listo', 'forma_pago' => 'efectivo', 'total' => 1000]);

        $this->get(route('pedidos.publico', $pedido->token))->assertOk()->assertSee($pedido->fresh()->codigo);
        $this->get('/pedidos/'.$pedido->id)->assertNotFound();
    }

    public function test_el_formulario_publico_de_reporte_y_el_comprobante_de_cierre(): void
    {
        $ubicacion = $this->crearUbicacion();
        $this->crearEquipo($ubicacion);
        $habitacion = $this->crearHabitacion();
        $tecnico = User::factory()->rol('mantenimiento')->create();
        $solicitud = Solicitud::create([
            'habitacion_id' => $habitacion->id, 'tipo' => 'plomeria', 'descripcion' => 'Fuga', 'prioridad' => 'alta',
            'estado' => 'resuelto', 'tecnico_id' => $tecnico->id, 'fecha_cierre' => now(),
        ]);
        $solicitud->seguimientos()->create(['usuario_id' => $tecnico->id, 'comentario' => 'Se cambió el empaque.']);

        $this->get(route('solicitudes.create', ['habitacion_id' => $habitacion->id]))->assertOk()->assertSee('PC Test');
        $this->get(route('solicitudes.comprobante', $solicitud))->assertOk()->assertSee('Se cambió el empaque.');
    }
}
