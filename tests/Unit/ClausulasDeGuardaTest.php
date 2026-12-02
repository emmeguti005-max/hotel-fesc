<?php

namespace Tests\Unit;

use App\Models\Habitacion;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Reserva;
use App\Models\TareaAseo;
use App\Models\User;
use App\Services\Cocina;
use App\Services\Housekeeping;
use App\Services\Recepcion;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/**
 * Ítem B4 / C6 — Codificación defensiva: cada cláusula de guarda de los servicios rechaza la
 * operación con un DomainException y NO deja datos a medias. Estas líneas aparecían como
 * "sin cubrir" en el reporte de cobertura del CI (ejecución #17).
 */
class ClausulasDeGuardaTest extends TestCase
{
    use CreaHotel, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = User::factory()->create();
        $this->actingAs($this->usuario);
    }

    private function producto(bool $disponible = true): Producto
    {
        return Producto::create(['nombre' => 'Jugo natural', 'categoria' => 'bebida', 'precio' => 8000, 'disponible' => $disponible]);
    }

    public function test_un_pedido_sin_productos_se_rechaza(): void
    {
        // Arrange
        $producto = $this->producto();

        // Assert (esperado) + Act
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('no tiene productos');
        app(Cocina::class)->crearPedido(['origen' => 'mostrador', 'forma_pago' => 'efectivo'], [$producto->id => 0]);
    }

    public function test_el_cargo_a_la_habitacion_no_aplica_a_una_mesa(): void
    {
        $producto = $this->producto();

        try {
            app(Cocina::class)->crearPedido(['origen' => 'mesa', 'mesa' => '4', 'forma_pago' => Pedido::CARGO_HABITACION], [$producto->id => 1]);
            $this->fail('Se esperaba DomainException');
        } catch (DomainException $e) {
            $this->assertStringContainsString('sólo aplica a pedidos de servicio a la habitación', $e->getMessage());
        }
        $this->assertDatabaseCount('pedidos', 0);
    }

    public function test_no_se_carga_a_una_habitacion_sin_huesped(): void
    {
        $habitacion = $this->crearHabitacion();
        $producto = $this->producto();

        try {
            app(Cocina::class)->crearPedido(['origen' => 'habitacion', 'habitacion_id' => $habitacion->id, 'forma_pago' => Pedido::CARGO_HABITACION], [$producto->id => 1]);
            $this->fail('Se esperaba DomainException');
        } catch (DomainException $e) {
            $this->assertStringContainsString('no tiene un huésped hospedado', $e->getMessage());
        }
        $this->assertDatabaseCount('pedidos', 0);
    }

    public function test_un_producto_agotado_rechaza_todo_el_pedido(): void
    {
        $disponible = $this->producto();
        $agotado = $this->producto(disponible: false);

        try {
            app(Cocina::class)->crearPedido(['origen' => 'mostrador', 'forma_pago' => 'efectivo'], [$disponible->id => 1, $agotado->id => 2]);
            $this->fail('Se esperaba DomainException');
        } catch (DomainException $e) {
            $this->assertStringContainsString('ya no está disponible', $e->getMessage());
        }
        $this->assertDatabaseCount('pedidos', 0);
        $this->assertDatabaseCount('pedido_items', 0);
    }

    public function test_no_se_hace_checkin_de_una_estadia_ya_en_curso(): void
    {
        $reserva = $this->hospedarHuesped($this->crearHabitacion());

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('en estado "reservada"');
        app(Recepcion::class)->checkIn($reserva);
    }

    public function test_no_se_hace_checkin_si_la_habitacion_esta_sucia(): void
    {
        $habitacion = $this->crearHabitacion(['estado' => Habitacion::SUCIA]);
        $reserva = Reserva::create([
            'huesped_id' => $this->hospedarHuesped($this->crearHabitacion(['numero' => '102']))->huesped_id,
            'habitacion_id' => $habitacion->id,
            'fecha_entrada' => today(),
            'fecha_salida' => today()->addDays(2),
            'adultos' => 1,
            'tarifa_noche' => $habitacion->tarifa_noche,
            'estado' => Reserva::RESERVADA,
        ]);

        try {
            app(Recepcion::class)->checkIn($reserva);
            $this->fail('Se esperaba DomainException');
        } catch (DomainException $e) {
            $this->assertStringContainsString('no está disponible', $e->getMessage());
        }
        $this->assertSame(Reserva::RESERVADA, $reserva->fresh()->estado);
        $this->assertSame(Habitacion::SUCIA, $habitacion->fresh()->estado);
    }

    public function test_no_se_inicia_dos_veces_la_misma_tarea_de_aseo(): void
    {
        $tarea = TareaAseo::create(['habitacion_id' => $this->crearHabitacion()->id, 'tipo' => 'salida', 'prioridad' => 'alta', 'estado' => 'en_proceso', 'asignada_a' => $this->usuario->id]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('ya fue iniciada');
        app(Housekeeping::class)->iniciar($tarea, $this->usuario->id);
    }

    public function test_no_se_termina_una_tarea_que_no_se_ha_iniciado(): void
    {
        $habitacion = $this->crearHabitacion(['estado' => Habitacion::SUCIA]);
        $tarea = TareaAseo::create(['habitacion_id' => $habitacion->id, 'tipo' => 'salida', 'prioridad' => 'alta', 'estado' => 'pendiente']);

        try {
            app(Housekeeping::class)->terminar($tarea, $this->usuario->id);
            $this->fail('Se esperaba DomainException');
        } catch (DomainException $e) {
            $this->assertStringContainsString('en proceso', $e->getMessage());
        }
        $this->assertSame(Habitacion::SUCIA, $habitacion->fresh()->estado);
    }
}
