<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/** RF-08 Pedidos del restaurante: toma, tablero de cocina, avance por estados, despacho y cierre. */
class PedidosRestauranteTest extends TestCase
{
    use CreaHotel, RefreshDatabase;

    private User $mesero;

    private Producto $almuerzo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mesero = User::factory()->rol('restaurante')->create(['nombre' => 'Pedro Mesero']);
        $this->almuerzo = Producto::create(['nombre' => 'Almuerzo ejecutivo', 'categoria' => 'plato_fuerte', 'precio' => 18000, 'disponible' => true]);
    }

    public function test_el_formulario_lista_productos_y_habitaciones_ocupadas(): void
    {
        $habitacion = $this->crearHabitacion(['numero' => '512']);
        $this->hospedarHuesped($habitacion);

        $this->actingAs($this->mesero)->get(route('panel.pedidos.create', ['habitacion_id' => $habitacion->id]))
            ->assertOk()
            ->assertSee('Almuerzo ejecutivo')
            ->assertViewHas('ocupadas', fn ($ocupadas) => $ocupadas->pluck('numero')->all() === ['512'])
            ->assertViewHas('habitacionElegida', $habitacion->id);
    }

    public function test_toma_un_pedido_de_mesa_y_calcula_el_total(): void
    {
        // Act
        $respuesta = $this->actingAs($this->mesero)->post(route('panel.pedidos.store'), [
            'origen' => 'mesa',
            'mesa' => '4',
            'forma_pago' => 'efectivo',
            'cantidades' => [$this->almuerzo->id => 2],
        ]);

        // Assert
        $respuesta->assertRedirect(route('panel.pedidos.index'));
        $pedido = Pedido::firstOrFail();
        $this->assertEquals(36000, (float) $pedido->total);
        $this->assertSame('Mesa 4', $pedido->destino());
        $this->assertSame($this->mesero->id, $pedido->tomado_por);
    }

    public function test_la_mesa_es_obligatoria_cuando_el_origen_es_mesa(): void
    {
        $this->actingAs($this->mesero)->post(route('panel.pedidos.store'), [
            'origen' => 'mesa',
            'forma_pago' => 'efectivo',
            'cantidades' => [$this->almuerzo->id => 1],
        ])->assertSessionHasErrors('mesa');
    }

    public function test_el_pedido_recorre_todos_los_estados_y_al_entregarse_se_factura(): void
    {
        // Arrange
        $this->actingAs($this->mesero)->post(route('panel.pedidos.store'), [
            'origen' => 'mostrador', 'cliente_nombre' => 'Carlos', 'forma_pago' => 'tarjeta',
            'cantidades' => [$this->almuerzo->id => 1],
        ]);
        $pedido = Pedido::firstOrFail();
        $esperados = ['en_preparacion' => 'en preparación', 'listo' => 'listo para despachar', 'despachado' => 'despachado', 'entregado' => 'Se emitió su factura'];

        // Act + Assert: cada avance deja el mensaje del paso
        foreach ($esperados as $estado => $mensaje) {
            $this->actingAs($this->mesero)->post(route('panel.pedidos.avanzar', $pedido), ['recibido_por' => 'Carlos'])
                ->assertSessionHas('status', fn ($s) => str_contains($s, $mensaje));
            $this->assertSame($estado, $pedido->fresh()->estado);
        }

        $pedido->refresh();
        $this->assertNotNull($pedido->factura_id);
        $this->assertSame('Carlos', $pedido->recibido_por);
        $this->assertSame($this->mesero->id, $pedido->despachado_por);
        $this->assertFalse($pedido->estaActivo());
    }

    public function test_un_pedido_cargado_a_la_habitacion_no_se_factura_al_entregarse(): void
    {
        $habitacion = $this->crearHabitacion();
        $this->hospedarHuesped($habitacion);
        $this->actingAs($this->mesero)->post(route('panel.pedidos.store'), [
            'origen' => 'habitacion', 'habitacion_id' => $habitacion->id, 'forma_pago' => 'cargo_habitacion',
            'cantidades' => [$this->almuerzo->id => 1],
        ]);
        $pedido = Pedido::firstOrFail();
        $pedido->update(['estado' => 'despachado']);

        $this->actingAs($this->mesero)->post(route('panel.pedidos.avanzar', $pedido))
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Cargado a la cuenta de la habitación'));

        $this->assertNull($pedido->fresh()->factura_id);
    }

    public function test_tablero_registro_imprimible_e_historial(): void
    {
        $abierto = Pedido::create(['origen' => 'mostrador', 'estado' => 'recibido', 'forma_pago' => 'efectivo', 'total' => 5000]);
        $cerrado = Pedido::create(['origen' => 'mesa', 'mesa' => '9', 'estado' => 'entregado', 'forma_pago' => 'efectivo', 'total' => 9000, 'entregado_at' => now()]);

        $this->actingAs($this->mesero)->get(route('panel.pedidos.index'))
            ->assertOk()
            ->assertViewHas('entregadosHoy', 1)
            ->assertViewHas('ventasHoy', fn ($v) => (float) $v === 9000.0);
        $this->actingAs($this->mesero)->get(route('panel.pedidos.show', $abierto))->assertOk()->assertSee($abierto->fresh()->codigo);
        $this->actingAs($this->mesero)->get(route('panel.pedidos.historial', ['estado' => 'entregado', 'fecha' => today()->toDateString()]))
            ->assertOk()
            ->assertSee($cerrado->fresh()->codigo)
            ->assertDontSee($abierto->fresh()->codigo);
    }

    public function test_cancela_un_pedido_en_cocina_pero_no_uno_despachado(): void
    {
        $enCocina = Pedido::create(['origen' => 'mostrador', 'estado' => 'en_preparacion', 'forma_pago' => 'efectivo', 'total' => 0]);
        $despachado = Pedido::create(['origen' => 'mostrador', 'estado' => 'despachado', 'forma_pago' => 'efectivo', 'total' => 0]);

        $this->actingAs($this->mesero)->post(route('panel.pedidos.cancelar', $enCocina))->assertSessionHas('status');
        $this->assertSame('cancelado', $enCocina->fresh()->estado);

        $this->actingAs($this->mesero)->post(route('panel.pedidos.cancelar', $despachado))
            ->assertSessionHasErrors(['operacion' => 'Un pedido ya despachado o cerrado no se puede cancelar.']);
        $this->assertSame('despachado', $despachado->fresh()->estado);
    }

    public function test_un_pedido_cerrado_no_avanza(): void
    {
        $pedido = Pedido::create(['origen' => 'mostrador', 'estado' => 'cancelado', 'forma_pago' => 'efectivo', 'total' => 0]);

        $this->actingAs($this->mesero)->post(route('panel.pedidos.avanzar', $pedido))
            ->assertSessionHasErrors(['operacion' => 'Este pedido ya está cerrado.']);
    }
}
