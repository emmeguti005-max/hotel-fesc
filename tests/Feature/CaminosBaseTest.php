<?php

namespace Tests\Feature;

use App\Models\Habitacion;
use App\Models\Pedido;
use App\Models\Reserva;
use App\Models\TareaAseo;
use App\Models\User;
use App\Services\Facturador;
use App\Services\Recepcion;
use App\Support\Tarifa;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/**
 * Ítem C3 — Caja blanca: una prueba por cada camino independiente (camino base).
 * Los grafos de flujo y el cálculo de V(G) = E - N + 2 están en docs/calidad/caja-blanca.md.
 *
 *  HabitacionController::cambiarEstado  E=16, N=12 -> V(G)=6  (P1..P6)
 *  Recepcion::checkOut                  E=8,  N=7  -> V(G)=3  (P1..P3)
 *  Tarifa::porcentajeDescuento          E=10, N=8  -> V(G)=4  (P1..P4)
 */
class CaminosBaseTest extends TestCase
{
    use CreaHotel, RefreshDatabase;

    private User $recepcion;

    protected function setUp(): void
    {
        parent::setUp();

        config(['hotel.descuentos_estadia' => [14 => 15, 7 => 10]]);
        $this->recepcion = User::factory()->create();
        $this->actingAs($this->recepcion);
    }

    private function cambiarEstado(Habitacion $habitacion, string $estado): TestResponse
    {
        return $this->post(route('panel.habitaciones.estado', $habitacion), ['estado' => $estado]);
    }

    // ---------- HabitacionController::cambiarEstado (V(G) = 6) ----------

    /** P1: 1-2-3-10 — habitación ocupada: se rechaza sin tocar nada. */
    public function test_cambiar_estado_p1_ocupada(): void
    {
        $habitacion = $this->crearHabitacion(['estado' => Habitacion::OCUPADA]);

        $this->cambiarEstado($habitacion, 'bloqueada')->assertSessionHasErrors('estado');

        $this->assertSame(Habitacion::OCUPADA, $habitacion->fresh()->estado);
    }

    /** P2: 1-2-4a-4b-5-10 — pedir "disponible" desde un estado no permitido (sucia). */
    public function test_cambiar_estado_p2_disponible_desde_sucia(): void
    {
        $habitacion = $this->crearHabitacion(['estado' => Habitacion::SUCIA]);

        $this->cambiarEstado($habitacion, 'disponible')->assertSessionHasErrors('estado');

        $this->assertSame(Habitacion::SUCIA, $habitacion->fresh()->estado);
    }

    /** P3: 1-2-4a-4b-6-7a-9-10 — "disponible" desde bloqueada: se acepta y no crea tarea. */
    public function test_cambiar_estado_p3_disponible_desde_bloqueada(): void
    {
        $habitacion = $this->crearHabitacion(['estado' => Habitacion::BLOQUEADA]);

        $this->cambiarEstado($habitacion, 'disponible')->assertSessionHasNoErrors();

        $this->assertSame(Habitacion::DISPONIBLE, $habitacion->fresh()->estado);
        $this->assertDatabaseCount('tareas_aseo', 0);
    }

    /** P4: 1-2-4a-6-7a-9-10 — otro estado (mantenimiento): se acepta y no crea tarea. */
    public function test_cambiar_estado_p4_a_mantenimiento(): void
    {
        $habitacion = $this->crearHabitacion();

        $this->cambiarEstado($habitacion, 'mantenimiento')->assertSessionHasNoErrors();

        $this->assertSame(Habitacion::EN_MANTENIMIENTO, $habitacion->fresh()->estado);
        $this->assertDatabaseCount('tareas_aseo', 0);
        $this->assertDatabaseHas('auditoria', ['accion' => 'estado_habitacion', 'entidad_id' => $habitacion->id]);
    }

    /** P5: 1-2-4a-6-7a-7b-8-9-10 — "sucia" sin tarea pendiente: crea la tarea de aseo. */
    public function test_cambiar_estado_p5_sucia_sin_tarea(): void
    {
        $habitacion = $this->crearHabitacion();

        $this->cambiarEstado($habitacion, 'sucia')->assertSessionHasNoErrors();

        $this->assertSame(1, $habitacion->tareasAseo()->where('tipo', 'profunda')->count());
    }

    /** P6: 1-2-4a-6-7a-7b-9-10 — "sucia" con una tarea abierta: no la duplica. */
    public function test_cambiar_estado_p6_sucia_con_tarea_abierta(): void
    {
        $habitacion = $this->crearHabitacion();
        TareaAseo::create(['habitacion_id' => $habitacion->id, 'tipo' => 'diaria']);

        $this->cambiarEstado($habitacion, 'sucia')->assertSessionHasNoErrors();

        $this->assertSame(1, $habitacion->tareasAseo()->count());
    }

    // ---------- Recepcion::checkOut (V(G) = 3) ----------

    /** P1: 1-2-3-7 — la reserva no está en curso. */
    public function test_checkout_p1_reserva_no_en_curso(): void
    {
        $reserva = $this->hospedarHuesped($this->crearHabitacion());
        $reserva->update(['estado' => Reserva::RESERVADA]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Solo se puede hacer check-out de una estadía en curso.');

        (new Recepcion(new Facturador))->checkOut($reserva, 'efectivo');
    }

    /** P2: 1-2-4-5-7 — hay pedidos del restaurante sin entregar. */
    public function test_checkout_p2_pedidos_abiertos(): void
    {
        $habitacion = $this->crearHabitacion();
        $reserva = $this->hospedarHuesped($habitacion);
        Pedido::create(['origen' => 'habitacion', 'habitacion_id' => $habitacion->id, 'reserva_id' => $reserva->id, 'estado' => 'listo', 'forma_pago' => 'cargo_habitacion', 'total' => 1]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('1 pedido(s) del restaurante sin entregar');

        (new Recepcion(new Facturador))->checkOut($reserva, 'efectivo');
    }

    /** P3: 1-2-4-6-7 — camino feliz: factura, habitación sucia y tarea de aseo de salida. */
    public function test_checkout_p3_camino_feliz(): void
    {
        $habitacion = $this->crearHabitacion();
        $reserva = $this->hospedarHuesped($habitacion);

        $factura = (new Recepcion(new Facturador))->checkOut($reserva, 'efectivo', $this->recepcion->id);

        $this->assertSame('hospedaje', $factura->tipo);
        $this->assertSame(Reserva::FINALIZADA, $reserva->fresh()->estado);
        $this->assertSame(Habitacion::SUCIA, $habitacion->fresh()->estado);
        $this->assertDatabaseHas('tareas_aseo', ['habitacion_id' => $habitacion->id, 'tipo' => 'salida', 'prioridad' => 'alta']);
    }

    // ---------- Tarifa::porcentajeDescuento (V(G) = 4) ----------

    /** P1: 1-2-8 — menos de una noche: excepción. */
    public function test_tarifa_p1_noches_invalidas(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Tarifa::porcentajeDescuento(0);
    }

    /** P2: 1-3-4-7-8 — sin tramos configurados: el ciclo no itera y devuelve 0. */
    public function test_tarifa_p2_sin_tramos(): void
    {
        config(['hotel.descuentos_estadia' => []]);

        $this->assertSame(0, Tarifa::porcentajeDescuento(30));
    }

    /** P3: 1-3-4-5-6-8 — alcanza el primer tramo evaluado (el más alto). */
    public function test_tarifa_p3_primer_tramo(): void
    {
        $this->assertSame(15, Tarifa::porcentajeDescuento(14));
    }

    /** P4: 1-3-4-5-4-7-8 — recorre los tramos sin alcanzar ninguno y devuelve 0. */
    public function test_tarifa_p4_ningun_tramo(): void
    {
        $this->assertSame(0, Tarifa::porcentajeDescuento(6));
    }
}
