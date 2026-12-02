<?php

namespace Tests\Feature;

use App\Models\Factura;
use App\Models\Habitacion;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\TareaAseo;
use App\Models\User;
use App\Services\Cocina;
use App\Services\Facturador;
use App\Services\Housekeeping;
use App\Services\Recepcion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/**
 * Ítem C4 — Pruebas de integración entre módulos con estrategia ASCENDENTE (bottom-up).
 *
 * Jerarquía de dependencias del sistema (de abajo hacia arriba):
 *   Nivel 0  Modelos + BD (Eloquent)   — ya probados en las pruebas unitarias/de modelo.
 *   Nivel 1  Facturador                — no depende de otros servicios.
 *   Nivel 2  Cocina, Recepcion         — usan Facturador real (sin dobles).
 *            Housekeeping              — usa Habitacion/Reserva.
 *   Nivel 3  Controladores HTTP        — orquestan los servicios del nivel 2.
 *
 * Justificación: los módulos de abajo (Facturador) son los que concentran el riesgo
 * de dinero (IVA, descuentos, consumos) y ya están estables y probados de forma unitaria;
 * integrar hacia arriba permite usar los componentes reales sin escribir "stubs" de
 * módulos superiores (como exigiría top-down) y localizar el defecto en el nivel recién
 * agregado cuando una prueba falla.
 */
class IntegracionAscendenteTest extends TestCase
{
    use CreaHotel, RefreshDatabase;

    private User $recepcion;

    protected function setUp(): void
    {
        parent::setUp();

        config(['hotel.iva' => 19, 'hotel.descuentos_estadia' => [14 => 15, 7 => 10]]);
        $this->recepcion = User::factory()->create();
        $this->actingAs($this->recepcion);
    }

    private function producto(float $precio = 20000): Producto
    {
        return Producto::create(['nombre' => 'Desayuno americano', 'categoria' => 'desayuno', 'precio' => $precio, 'disponible' => true]);
    }

    /** Nivel 2: Cocina + Facturador (real) — al entregar un pedido pagado en el momento se emite su factura. */
    public function test_nivel2_cocina_con_facturador_real_emite_la_factura_al_entregar(): void
    {
        // Arrange
        $cocina = new Cocina(new Facturador);
        $pedido = $cocina->crearPedido(['origen' => 'mostrador', 'forma_pago' => 'efectivo', 'cliente_nombre' => 'Ana'], [$this->producto()->id => 2]);

        // Act: recibido -> en_preparacion -> listo -> despachado -> entregado
        for ($paso = 0; $paso < 4; $paso++) {
            $pedido = $cocina->avanzar($pedido, $this->recepcion->id, 'Ana');
        }

        // Assert: 2 x 20.000 = 40.000 + 19 % = 47.600
        $factura = Factura::findOrFail($pedido->factura_id);
        $this->assertSame('restaurante', $factura->tipo);
        $this->assertEquals(47600, (float) $factura->total);
        $this->assertSame('Ana', $factura->cliente_nombre);
    }

    /** Nivel 2: Recepcion + Cocina + Facturador + Housekeeping — el ciclo de la estadía completo. */
    public function test_nivel2_estadia_con_consumo_checkout_y_aseo(): void
    {
        // Arrange: reserva de 2 noches a 150.000 con un consumo de 20.000 cargado a la habitación
        $habitacion = $this->crearHabitacion(['tarifa_noche' => 150000]);
        $facturador = new Facturador;
        $recepcion = new Recepcion($facturador);
        $cocina = new Cocina($facturador);
        $reserva = $recepcion->crear($habitacion, $this->datosHuesped(), [
            'fecha_entrada' => today()->toDateString(), 'fecha_salida' => today()->addDays(2)->toDateString(), 'adultos' => 1,
        ], $this->recepcion->id);
        $recepcion->checkIn($reserva, $this->recepcion->id);
        $pedido = $cocina->crearPedido(['origen' => 'habitacion', 'habitacion_id' => $habitacion->id, 'forma_pago' => 'cargo_habitacion'], [$this->producto()->id => 1]);
        for ($paso = 0; $paso < 4; $paso++) {
            $pedido = $cocina->avanzar($pedido, $this->recepcion->id);
        }

        // Act
        $factura = $recepcion->checkOut($reserva, 'tarjeta', $this->recepcion->id);
        $tarea = TareaAseo::where('habitacion_id', $habitacion->id)->firstOrFail();
        $aseo = User::factory()->rol('aseo')->create();
        (new Housekeeping)->iniciar($tarea, $aseo->id);
        (new Housekeeping)->terminar($tarea, $aseo->id);

        // Assert: (300.000 + 20.000) x 1,19 = 380.800; el consumo queda facturado una sola vez
        $this->assertEquals(380800, (float) $factura->total);
        $this->assertSame($factura->id, $pedido->fresh()->factura_id);
        $this->assertSame(Habitacion::DISPONIBLE, $habitacion->fresh()->estado);
    }

    /** Nivel 3: HTTP (portal + panel) -> servicios -> BD. El pedido del QR termina en la factura del check-out. */
    public function test_nivel3_del_qr_del_huesped_a_la_factura_del_checkout(): void
    {
        // Arrange
        $habitacion = $this->crearHabitacion(['tarifa_noche' => 100000]);
        $reserva = $this->hospedarHuesped($habitacion);
        $producto = $this->producto(30000);
        auth()->logout();

        // Act 1: el huésped pide desde el QR (sin cuenta)
        $this->post(route('portal.pedir', $habitacion->token), ['cantidades' => [$producto->id => 1]])->assertRedirect();
        $pedido = Pedido::firstOrFail();

        // Act 2: el restaurante lo lleva hasta entregado desde el panel
        $restaurante = User::factory()->rol('restaurante')->create();
        for ($paso = 0; $paso < 4; $paso++) {
            $this->actingAs($restaurante)->post(route('panel.pedidos.avanzar', $pedido))->assertSessionHasNoErrors();
        }

        // Act 3: recepción hace el check-out
        $this->actingAs($this->recepcion)->post(route('panel.reservas.checkout', $reserva), ['forma_pago' => 'efectivo'])->assertRedirect();

        // Assert: (100.000 + 30.000) x 1,19 = 154.700, con la línea del restaurante
        $factura = Factura::where('reserva_id', $reserva->id)->firstOrFail();
        $this->assertEquals(154700, (float) $factura->total);
        $this->assertTrue($factura->items->contains(fn ($i) => str_contains($i->concepto, $pedido->codigo)));
        $this->assertSame(Habitacion::SUCIA, $habitacion->fresh()->estado);
    }

    /** Nivel 3: con un pedido sin entregar, el check-out se detiene y no emite factura (regla entre Recepcion y Cocina). */
    public function test_nivel3_el_checkout_se_bloquea_con_pedidos_abiertos(): void
    {
        $habitacion = $this->crearHabitacion();
        $reserva = $this->hospedarHuesped($habitacion);
        $this->post(route('panel.pedidos.store'), [
            'origen' => 'habitacion', 'habitacion_id' => $habitacion->id, 'forma_pago' => 'cargo_habitacion',
            'cantidades' => [$this->producto()->id => 1],
        ]);

        $this->post(route('panel.reservas.checkout', $reserva), ['forma_pago' => 'efectivo'])
            ->assertSessionHasErrors('operacion');

        $this->assertDatabaseCount('facturas', 0);
        $this->assertSame(Habitacion::OCUPADA, $habitacion->fresh()->estado);
    }
}
