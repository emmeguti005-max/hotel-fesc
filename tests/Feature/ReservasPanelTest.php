<?php

namespace Tests\Feature;

use App\Models\Factura;
use App\Models\Habitacion;
use App\Models\Huesped;
use App\Models\Reserva;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/** RF-03 Reservas y huéspedes, RF-05 estimado/check-out y RF-06 facturas, desde el panel de recepción. */
class ReservasPanelTest extends TestCase
{
    use CreaHotel, RefreshDatabase;

    private User $recepcion;

    protected function setUp(): void
    {
        parent::setUp();

        config(['hotel.iva' => 19, 'hotel.descuentos_estadia' => [14 => 15, 7 => 10]]);
        $this->recepcion = User::factory()->create();
    }

    private function reservar(Habitacion $habitacion, int $desdeHoy, int $noches, string $documento = '111'): Reserva
    {
        return Reserva::create([
            'huesped_id' => Huesped::create($this->datosHuesped(['documento' => $documento, 'nombre' => "Huésped {$documento}"]))->id,
            'habitacion_id' => $habitacion->id,
            'fecha_entrada' => today()->addDays($desdeHoy),
            'fecha_salida' => today()->addDays($desdeHoy + $noches),
            'adultos' => 1,
            'tarifa_noche' => $habitacion->tarifa_noche,
        ]);
    }

    public function test_las_vistas_del_listado_separan_llegadas_hospedados_e_historial(): void
    {
        $llega = $this->reservar($this->crearHabitacion(['numero' => '101']), 0, 1, '111');
        $hospedado = $this->hospedarHuesped($this->crearHabitacion(['numero' => '102']), ['documento' => '222', 'nombre' => 'Hospedado Dos']);
        $cancelada = $this->reservar($this->crearHabitacion(['numero' => '103']), 3, 1, '333');
        $cancelada->update(['estado' => Reserva::CANCELADA]);

        $codigos = fn (string $vista, array $extra = []) => $this->actingAs($this->recepcion)
            ->get(route('panel.reservas.index', ['vista' => $vista, ...$extra]))
            ->assertOk()
            ->viewData('reservas')->pluck('id')->all();

        $this->assertSame([$llega->id], $codigos('llegadas'));
        $this->assertSame([$hospedado->id], $codigos('hospedados'));
        $this->assertSame([$cancelada->id], $codigos('historial'));
        $this->assertSame([$hospedado->id], $codigos('activas', ['q' => 'Hospedado']));
        $this->assertSame([], $codigos('salidas'));
    }

    public function test_el_formulario_no_ofrece_habitaciones_bloqueadas(): void
    {
        $this->crearHabitacion(['numero' => '101']);
        $this->crearHabitacion(['numero' => '102', 'estado' => Habitacion::BLOQUEADA]);

        $this->actingAs($this->recepcion)->get(route('panel.reservas.create'))
            ->assertOk()
            ->assertViewHas('habitaciones', fn ($h) => $h->pluck('numero')->all() === ['101']);
    }

    public function test_reserva_con_checkin_inmediato_deja_la_habitacion_ocupada(): void
    {
        $habitacion = $this->crearHabitacion();

        $this->actingAs($this->recepcion)->post(route('panel.reservas.store'), [
            'huesped' => $this->datosHuesped(),
            'habitacion_id' => $habitacion->id,
            'fecha_entrada' => today()->toDateString(),
            'fecha_salida' => today()->addDays(2)->toDateString(),
            'adultos' => 2,
            'checkin_inmediato' => 1,
        ])->assertSessionHas('status', 'Reserva creada y check-in realizado.');

        $this->assertSame(Habitacion::OCUPADA, $habitacion->fresh()->estado);
        $this->assertSame(Reserva::EN_CURSO, Reserva::firstOrFail()->estado);
    }

    public function test_la_ficha_muestra_el_estimado_con_descuento_por_estadia_larga(): void
    {
        // 7 noches x 100.000 = 700.000 - 10 % = 630.000 + IVA 119.700 = 749.700
        $reserva = $this->reservar($this->crearHabitacion(['tarifa_noche' => 100000]), 1, 7);

        $this->actingAs($this->recepcion)->get(route('panel.reservas.show', $reserva))
            ->assertOk()
            ->assertSee('Descuento estadía larga (10 %)')
            ->assertViewHas('estimado', fn ($e) => $e['descuento'] === 70000.0 && $e['total'] === 749700.0);
    }

    public function test_cancela_una_reserva_pendiente_pero_no_una_en_curso(): void
    {
        $pendiente = $this->reservar($this->crearHabitacion(['numero' => '101']), 1, 1, '111');
        $enCurso = $this->hospedarHuesped($this->crearHabitacion(['numero' => '102']), ['documento' => '222']);

        $this->actingAs($this->recepcion)->post(route('panel.reservas.cancelar', $pendiente))->assertSessionHas('status', 'Reserva cancelada.');
        $this->actingAs($this->recepcion)->post(route('panel.reservas.cancelar', $enCurso))->assertSessionHasErrors('operacion');

        $this->assertSame(Reserva::CANCELADA, $pendiente->fresh()->estado);
        $this->assertSame(Reserva::EN_CURSO, $enCurso->fresh()->estado);
    }

    public function test_el_checkout_exige_una_forma_de_pago_valida(): void
    {
        $reserva = $this->hospedarHuesped($this->crearHabitacion());

        $this->actingAs($this->recepcion)->post(route('panel.reservas.checkout', $reserva), ['forma_pago' => 'cargo_habitacion'])
            ->assertSessionHasErrors('forma_pago');
    }

    public function test_el_directorio_de_huespedes_busca_por_nombre_o_documento(): void
    {
        Huesped::create($this->datosHuesped(['nombre' => 'María Pérez', 'documento' => '1090']));
        Huesped::create($this->datosHuesped(['nombre' => 'Jorge Díaz', 'documento' => '2080']));

        $this->actingAs($this->recepcion)->get(route('panel.huespedes.index', ['q' => '1090']))
            ->assertOk()
            ->assertSee('María Pérez')
            ->assertDontSee('Jorge Díaz');
    }

    public function test_las_facturas_se_filtran_y_totalizan_solo_las_emitidas(): void
    {
        $emitida = Factura::create(['tipo' => 'hospedaje', 'cliente_nombre' => 'Ana', 'cliente_documento' => 'CC 1', 'subtotal' => 100000, 'iva' => 19000, 'total' => 119000, 'forma_pago' => 'efectivo']);
        Factura::create(['tipo' => 'hospedaje', 'cliente_nombre' => 'Ana', 'subtotal' => 50000, 'iva' => 9500, 'total' => 59500, 'forma_pago' => 'efectivo', 'estado' => Factura::ANULADA]);

        $this->actingAs($this->recepcion)->get(route('panel.facturas.index', [
            'tipo' => 'hospedaje', 'q' => 'Ana', 'desde' => today()->toDateString(), 'hasta' => today()->toDateString(),
        ]))
            ->assertOk()
            ->assertSee($emitida->fresh()->numero)
            ->assertViewHas('totales', fn ($t) => (int) $t->cantidad === 1 && (float) $t->total === 119000.0);

        $this->actingAs($this->recepcion)->get(route('panel.facturas.index', ['estado' => 'anulada']))
            ->assertOk()
            ->assertViewHas('facturas', fn ($p) => $p->total() === 1);
    }

    public function test_la_factura_publica_se_consulta_con_el_token(): void
    {
        $factura = Factura::create(['tipo' => 'restaurante', 'cliente_nombre' => 'Consumidor final', 'subtotal' => 10000, 'iva' => 1900, 'total' => 11900, 'forma_pago' => 'efectivo']);

        $this->get(route('facturas.publica', $factura->token))->assertOk()->assertSee($factura->fresh()->numero);
        $this->get('/facturas/'.$factura->id)->assertNotFound();
    }
}
