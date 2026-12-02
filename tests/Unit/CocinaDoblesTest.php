<?php

namespace Tests\Unit;

use App\Models\Factura;
use App\Models\Pedido;
use App\Models\User;
use App\Services\Cocina;
use App\Services\Facturador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Tests\TestCase;

/**
 * Ítem C4 — Dobles de prueba para aislar Cocina del servicio de facturación.
 *
 *  - STUB: Facturador que solo devuelve una factura fija. Se usa cuando interesa el
 *    estado final del pedido y no cómo se factura (ni cuántas veces se llama).
 *  - SPY: Facturador que registra las llamadas sin programarlas antes; la verificación
 *    se hace DESPUÉS de actuar (shouldHaveReceived / shouldNotHaveReceived). Sirve para
 *    comprobar la regla "solo se factura al entregar y si no va cargado a la habitación".
 *  - (MOCK con expectativas previas: RecepcionCheckOutUnitTest y PedidoTransicionesTest.)
 *  - (FAKE del disco: Storage::fake('public') en PanelSolicitudTest y EstructuraHotelTest,
 *    un sistema de archivos en memoria que reemplaza al disco real.)
 */
class CocinaDoblesTest extends TestCase
{
    // Cierra Mockery al final de cada prueba y cuenta sus verificaciones como aserciones.
    use MockeryPHPUnitIntegration, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    private function pedido(string $estado, string $formaPago = 'efectivo'): Pedido
    {
        return Pedido::create(['origen' => 'mostrador', 'estado' => $estado, 'forma_pago' => $formaPago, 'total' => 10000]);
    }

    public function test_stub_del_facturador_permite_verificar_solo_el_estado_entregado(): void
    {
        // Arrange: el stub responde siempre lo mismo, sin expectativas de llamadas
        $stub = Mockery::mock(Facturador::class);
        $stub->allows('facturarPedido')->andReturn(new Factura(['numero' => 'FV-STUB']));
        $cocina = new Cocina($stub);

        // Act
        $resultado = $cocina->avanzar($this->pedido('despachado'), null, 'Recepción');

        // Assert
        $this->assertSame(Pedido::ENTREGADO, $resultado->estado);
        $this->assertSame('Recepción', $resultado->recibido_por);
        $this->assertNotNull($resultado->entregado_at);
    }

    public function test_spy_comprueba_que_se_facturo_una_vez_al_entregar(): void
    {
        // Arrange
        $spy = Mockery::spy(Facturador::class);
        $cocina = new Cocina($spy);
        $pedido = $this->pedido('despachado', 'tarjeta');

        // Act
        $cocina->avanzar($pedido);

        // Assert (después de actuar)
        $spy->shouldHaveReceived('facturarPedido')->once();
    }

    public function test_spy_comprueba_que_no_se_factura_un_cargo_a_la_habitacion(): void
    {
        $spy = Mockery::spy(Facturador::class);
        $cocina = new Cocina($spy);

        $cocina->avanzar($this->pedido('despachado', Pedido::CARGO_HABITACION));

        $spy->shouldNotHaveReceived('facturarPedido');
    }

    public function test_spy_comprueba_que_no_se_factura_en_pasos_intermedios(): void
    {
        $spy = Mockery::spy(Facturador::class);
        $cocina = new Cocina($spy);
        $pedido = $this->pedido('recibido');

        $pedido = $cocina->avanzar($pedido);
        $pedido = $cocina->avanzar($pedido);
        $cocina->avanzar($pedido);

        $spy->shouldNotHaveReceived('facturarPedido');
    }
}
