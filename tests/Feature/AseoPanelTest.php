<?php

namespace Tests\Feature;

use App\Models\Habitacion;
use App\Models\TareaAseo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/** RF-05 Aseo: tablero por rol, creación y asignación de tareas, registro de productividad. */
class AseoPanelTest extends TestCase
{
    use CreaHotel, RefreshDatabase;

    private User $recepcion;

    private User $marta;

    private User $jose;

    protected function setUp(): void
    {
        parent::setUp();

        $this->recepcion = User::factory()->create();
        $this->marta = User::factory()->rol('aseo')->create(['nombre' => 'Marta']);
        $this->jose = User::factory()->rol('aseo')->create(['nombre' => 'José']);
    }

    public function test_el_personal_de_aseo_solo_ve_sus_tareas_y_las_libres(): void
    {
        $libre = TareaAseo::create(['habitacion_id' => $this->crearHabitacion(['numero' => '101'])->id, 'tipo' => 'diaria']);
        $deJose = TareaAseo::create(['habitacion_id' => $this->crearHabitacion(['numero' => '102'])->id, 'tipo' => 'diaria', 'asignada_a' => $this->jose->id]);

        $this->actingAs($this->marta)->get(route('panel.aseo.index'))
            ->assertOk()
            ->assertViewHas('abiertas', fn ($c) => $c->pluck('id')->all() === [$libre->id])
            ->assertViewHas('esSupervisor', false);

        $this->actingAs($this->recepcion)->get(route('panel.aseo.index'))
            ->assertOk()
            ->assertViewHas('abiertas', fn ($c) => $c->count() === 2)
            ->assertViewHas('habitaciones', fn ($c) => $c->count() === 2);
        $this->assertNotNull($deJose);
    }

    public function test_recepcion_crea_una_tarea_asignada_a_personal_de_aseo(): void
    {
        $habitacion = $this->crearHabitacion();

        $this->actingAs($this->recepcion)->post(route('panel.aseo.store'), [
            'habitacion_id' => $habitacion->id, 'tipo' => 'profunda', 'prioridad' => 'alta', 'asignada_a' => $this->marta->id,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tareas_aseo', ['habitacion_id' => $habitacion->id, 'asignada_a' => $this->marta->id, 'creada_por' => $this->recepcion->id]);
    }

    public function test_no_se_asigna_una_tarea_a_quien_no_es_de_aseo(): void
    {
        $habitacion = $this->crearHabitacion();

        $this->actingAs($this->recepcion)->post(route('panel.aseo.store'), [
            'habitacion_id' => $habitacion->id, 'tipo' => 'diaria', 'prioridad' => 'normal', 'asignada_a' => $this->recepcion->id,
        ])->assertSessionHasErrors('asignada_a');
    }

    public function test_reasigna_solo_tareas_pendientes(): void
    {
        $pendiente = TareaAseo::create(['habitacion_id' => $this->crearHabitacion(['numero' => '101'])->id, 'tipo' => 'diaria']);
        $enProceso = TareaAseo::create(['habitacion_id' => $this->crearHabitacion(['numero' => '102'])->id, 'tipo' => 'diaria', 'estado' => 'en_proceso', 'asignada_a' => $this->marta->id]);

        $this->actingAs($this->recepcion)->post(route('panel.aseo.asignar', $pendiente), ['asignada_a' => $this->jose->id])->assertSessionHasNoErrors();
        $this->actingAs($this->recepcion)->post(route('panel.aseo.asignar', $enProceso), ['asignada_a' => $this->jose->id])->assertSessionHasErrors('asignada_a');

        $this->assertSame($this->jose->id, $pendiente->fresh()->asignada_a);
        $this->assertSame($this->marta->id, $enProceso->fresh()->asignada_a);
    }

    public function test_no_se_inicia_una_tarea_asignada_a_otra_persona(): void
    {
        $tarea = TareaAseo::create(['habitacion_id' => $this->crearHabitacion()->id, 'tipo' => 'diaria', 'asignada_a' => $this->jose->id]);

        $this->actingAs($this->marta)->post(route('panel.aseo.iniciar', $tarea))
            ->assertSessionHasErrors(['operacion' => 'Esta tarea está asignada a otra persona.']);
    }

    public function test_el_repaso_diario_con_huesped_mantiene_la_habitacion_ocupada(): void
    {
        $habitacion = $this->crearHabitacion();
        $this->hospedarHuesped($habitacion);
        $tarea = TareaAseo::create(['habitacion_id' => $habitacion->id, 'tipo' => 'diaria']);

        $this->actingAs($this->marta)->post(route('panel.aseo.iniciar', $tarea));
        $this->assertSame(Habitacion::OCUPADA, $habitacion->fresh()->estado);

        $this->actingAs($this->marta)->post(route('panel.aseo.terminar', $tarea), ['observaciones' => 'Todo en orden']);
        $this->assertSame('terminada', $tarea->fresh()->estado);
        $this->assertSame(Habitacion::OCUPADA, $habitacion->fresh()->estado);
    }

    public function test_el_registro_de_personal_resume_tareas_y_minutos_por_persona(): void
    {
        $habitacion = $this->crearHabitacion();
        foreach ([30, 50] as $minutos) {
            TareaAseo::create([
                'habitacion_id' => $habitacion->id, 'tipo' => 'salida', 'estado' => 'terminada', 'asignada_a' => $this->marta->id,
                'inicio_at' => now()->subMinutes($minutos), 'fin_at' => now(),
            ]);
        }

        $this->actingAs($this->recepcion)->get(route('panel.aseo.personal', [
            'desde' => today()->toDateString(), 'hasta' => today()->toDateString(), 'usuario_id' => $this->marta->id,
        ]))
            ->assertOk()
            ->assertViewHas('resumen', function ($resumen) {
                $marta = $resumen->firstWhere('usuario.nombre', 'Marta');
                $jose = $resumen->firstWhere('usuario.nombre', 'José');

                return $marta->total === 2 && $marta->promedio == 40 && $marta->minutos === 80 && $jose->promedio === null;
            });
    }

    public function test_aseo_no_entra_al_registro_de_personal(): void
    {
        $this->actingAs($this->marta)->get(route('panel.aseo.personal'))->assertForbidden();
    }
}
