<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Equipo;
use App\Models\Factura;
use App\Models\Habitacion;
use App\Models\Pedido;
use App\Models\Solicitud;
use App\Models\TareaAseo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/** RF-12 Tablero gerencial y bitácora de auditoría; RF-11 plano de pisos. */
class TableroYPlanoTest extends TestCase
{
    use CreaHotel, RefreshDatabase;

    public function test_el_tablero_calcula_la_ocupacion_sobre_habitaciones_vendibles(): void
    {
        // Arrange: 1 ocupada + 1 disponible + 1 en mantenimiento => 1 / 2 vendibles = 50 %
        $ocupada = $this->crearHabitacion(['numero' => '101']);
        $this->hospedarHuesped($ocupada);
        $this->crearHabitacion(['numero' => '102']);
        $this->crearHabitacion(['numero' => '103', 'estado' => Habitacion::EN_MANTENIMIENTO]);

        $aseo = User::factory()->rol('aseo')->create(['nombre' => 'Marta']);
        TareaAseo::create([
            'habitacion_id' => $ocupada->id, 'tipo' => 'diaria', 'estado' => 'terminada',
            'asignada_a' => $aseo->id, 'inicio_at' => now()->subMinutes(40), 'fin_at' => now(),
        ]);
        Factura::create(['tipo' => 'hospedaje', 'cliente_nombre' => 'X', 'subtotal' => 100, 'iva' => 19, 'total' => 119, 'forma_pago' => 'efectivo', 'estado' => 'emitida']);
        Pedido::create(['origen' => 'mostrador', 'estado' => 'recibido', 'forma_pago' => 'efectivo', 'total' => 1000]);

        // Act
        $respuesta = $this->actingAs(User::factory()->create())->get(route('panel.dashboard'));

        // Assert
        $respuesta->assertOk()
            ->assertViewHas('ocupacion', 50.0)
            ->assertViewHas('pedidosActivos', 1)
            ->assertViewHas('ingresosHoy', fn ($v) => (float) $v === 119.0)
            ->assertViewHas('rankingAseo', fn ($r) => $r->first()->total === 1 && $r->first()->promedio == 40);
    }

    public function test_el_tablero_sin_habitaciones_no_divide_por_cero(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('panel.dashboard'))
            ->assertOk()
            ->assertViewHas('ocupacion', 0);
    }

    public function test_panel_lleva_a_cada_rol_a_su_pantalla(): void
    {
        $this->actingAs(User::factory()->rol('aseo')->create())->get(route('panel.inicio'))->assertRedirect(route('panel.aseo.index'));
        $this->actingAs(User::factory()->rol('restaurante')->create())->get(route('panel.inicio'))->assertRedirect(route('panel.pedidos.index'));
        $this->actingAs(User::factory()->rol('mantenimiento')->create())->get(route('panel.inicio'))->assertRedirect(route('panel.mantenimiento.index'));
    }

    public function test_el_plano_lista_torres_y_muestra_equipos_con_y_sin_posicion(): void
    {
        $habitacion = $this->crearHabitacion(['numero' => '401']);
        Equipo::create(['habitacion_id' => $habitacion->id, 'tipo' => 'televisor', 'nombre' => 'TV ubicada', 'estado' => 'activo', 'pos_x' => 10, 'pos_y' => 20]);
        Equipo::create(['habitacion_id' => $habitacion->id, 'tipo' => 'minibar', 'nombre' => 'Minibar suelto', 'estado' => 'activo']);
        $usuario = User::factory()->rol('mantenimiento')->create();

        $this->actingAs($usuario)->get(route('plano.index'))->assertOk();
        $this->actingAs($usuario)->get(route('plano.show', $habitacion->piso))
            ->assertOk()
            ->assertViewHas('posicionados', fn ($c) => $c->pluck('nombre')->all() === ['TV ubicada'])
            ->assertViewHas('sinPosicion', fn ($c) => $c->pluck('nombre')->all() === ['Minibar suelto']);
    }

    public function test_la_auditoria_filtra_por_usuario_accion_y_fechas(): void
    {
        $admin = User::factory()->admin()->create();
        $otro = User::factory()->create();
        Auditoria::create(['usuario_id' => $admin->id, 'accion' => 'checkin', 'entidad' => 'reservas', 'fecha' => now()]);
        Auditoria::create(['usuario_id' => $otro->id, 'accion' => 'checkout', 'entidad' => 'reservas', 'fecha' => now()->subDays(10)]);
        Auditoria::create(['usuario_id' => null, 'accion' => 'crear_pedido', 'entidad' => 'pedidos', 'fecha' => now()]);

        $this->actingAs($admin)->get(route('panel.auditoria', [
            'usuario_id' => $admin->id, 'accion' => 'checkin',
            'desde' => today()->subDay()->toDateString(), 'hasta' => today()->toDateString(),
        ]))->assertOk()->assertViewHas('registros', fn ($p) => $p->total() === 1);

        $this->actingAs($admin)->get(route('panel.auditoria'))
            ->assertOk()
            ->assertSee('Huésped (portal QR)');
    }

    public function test_el_tablero_cuenta_reportes_de_mantenimiento_abiertos(): void
    {
        $habitacion = $this->crearHabitacion();
        Solicitud::create(['habitacion_id' => $habitacion->id, 'tipo' => 'wifi', 'descripcion' => 'Sin señal', 'prioridad' => 'alta', 'estado' => 'pendiente']);

        $this->actingAs(User::factory()->create())->get(route('panel.dashboard'))
            ->assertOk()
            ->assertViewHas('mantenimientoAbierto', 1);
    }
}
