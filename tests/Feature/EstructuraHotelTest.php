<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Piso;
use App\Models\Torre;
use App\Models\Ubicacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreaEstructura;
use Tests\Concerns\CreaHotel;
use Tests\TestCase;

/** RF-13 Estructura física del hotel: torres > pisos > áreas > ubicaciones (solo administrador). */
class EstructuraHotelTest extends TestCase
{
    use CreaEstructura, CreaHotel, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_crud_de_torres(): void
    {
        $this->actingAs($this->admin)->get(route('panel.estructura.torres'))->assertOk();

        $this->actingAs($this->admin)->post(route('panel.estructura.torres.store'), ['nombre' => 'B'])->assertSessionHasNoErrors();
        $torre = Torre::where('nombre', 'B')->firstOrFail();

        $this->actingAs($this->admin)->put(route('panel.estructura.torres.update', $torre), ['nombre' => 'Torre Norte'])->assertSessionHasNoErrors();
        $this->assertSame('Torre Norte', $torre->fresh()->nombre);

        $this->actingAs($this->admin)->delete(route('panel.estructura.torres.destroy', $torre))->assertSessionHasNoErrors();
        $this->assertModelMissing($torre);
    }

    public function test_no_elimina_una_torre_con_pisos_ni_acepta_nombre_vacio(): void
    {
        $torre = Torre::create(['nombre' => 'C']);
        $torre->pisos()->create(['numero' => 1]);

        $this->actingAs($this->admin)->delete(route('panel.estructura.torres.destroy', $torre))->assertSessionHasErrors('torre');
        $this->actingAs($this->admin)->post(route('panel.estructura.torres.store'), ['nombre' => ''])->assertSessionHasErrors('nombre');

        $this->assertModelExists($torre);
    }

    public function test_crea_y_elimina_pisos_dentro_del_rango_permitido(): void
    {
        $torre = Torre::create(['nombre' => 'A']);

        $this->actingAs($this->admin)->get(route('panel.estructura.pisos', $torre))->assertOk();
        $this->actingAs($this->admin)->post(route('panel.estructura.pisos.store', $torre), ['numero' => 9])->assertSessionHasErrors('numero');
        $this->actingAs($this->admin)->post(route('panel.estructura.pisos.store', $torre), ['numero' => 8])->assertSessionHasNoErrors();

        $piso = $torre->pisos()->where('numero', 8)->firstOrFail();
        $this->actingAs($this->admin)->delete(route('panel.estructura.pisos.destroy', [$torre, $piso]))->assertSessionHasNoErrors();
        $this->assertModelMissing($piso);
    }

    public function test_solo_puede_existir_un_sotano(): void
    {
        $a = Torre::create(['nombre' => 'A']);
        $b = Torre::create(['nombre' => 'B']);

        $this->actingAs($this->admin)->post(route('panel.estructura.pisos.store', $a), ['numero' => -1])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('panel.estructura.pisos.store', $b), ['numero' => -1])->assertSessionHasErrors('numero');

        $this->assertSame(1, Piso::where('numero', -1)->count());
        $this->assertSame('Sótano', Piso::where('numero', -1)->first()->etiqueta());
    }

    public function test_no_elimina_un_piso_con_habitaciones(): void
    {
        $habitacion = $this->crearHabitacion();
        $piso = $habitacion->piso;

        $this->actingAs($this->admin)->delete(route('panel.estructura.pisos.destroy', [$piso->torre, $piso]))
            ->assertSessionHasErrors('piso');
    }

    public function test_sube_reemplaza_y_elimina_el_plano_del_piso(): void
    {
        Storage::fake('public');
        $torre = Torre::create(['nombre' => 'A']);
        $piso = $torre->pisos()->create(['numero' => 2]);

        $this->actingAs($this->admin)->post(route('panel.estructura.pisos.plano.store', [$torre, $piso]), ['plano' => UploadedFile::fake()->image('p1.png')]);
        $primero = $piso->fresh()->plano_imagen;
        $this->actingAs($this->admin)->post(route('panel.estructura.pisos.plano.store', [$torre, $piso]), ['plano' => UploadedFile::fake()->image('p2.png')]);
        $segundo = $piso->fresh()->plano_imagen;

        Storage::disk('public')->assertMissing($primero);
        Storage::disk('public')->assertExists($segundo);

        $this->actingAs($this->admin)->delete(route('panel.estructura.pisos.plano.destroy', [$torre, $piso]))->assertSessionHasNoErrors();
        $this->assertNull($piso->fresh()->plano_imagen);
        Storage::disk('public')->assertMissing($segundo);
    }

    public function test_crud_de_areas_y_proteccion_si_tiene_ubicaciones(): void
    {
        $torre = Torre::create(['nombre' => 'A']);
        $piso = $torre->pisos()->create(['numero' => 1]);

        $this->actingAs($this->admin)->get(route('panel.estructura.areas', [$torre, $piso]))->assertOk();
        $this->actingAs($this->admin)->post(route('panel.estructura.areas.store', [$torre, $piso]), ['nombre' => 'Piscina'])->assertSessionHasNoErrors();
        $area = Area::where('nombre', 'Piscina')->firstOrFail();

        $this->actingAs($this->admin)->put(route('panel.estructura.areas.update', [$torre, $piso, $area]), ['nombre' => 'Piscina climatizada']);
        $this->assertSame('Piscina climatizada', $area->fresh()->nombre);

        $area->ubicaciones()->create(['nombre' => 'Bar', 'tipo' => 'recreacion']);
        $this->actingAs($this->admin)->delete(route('panel.estructura.areas.destroy', [$torre, $piso, $area]))->assertSessionHasErrors('area');

        $area->ubicaciones()->delete();
        $this->actingAs($this->admin)->delete(route('panel.estructura.areas.destroy', [$torre, $piso, $area]))->assertSessionHasNoErrors();
        $this->assertModelMissing($area);
    }

    public function test_crud_de_ubicaciones_y_proteccion_si_tiene_activos(): void
    {
        $ubicacion = $this->crearUbicacion();
        $area = $ubicacion->area;
        $piso = $area->piso;
        $torre = $piso->torre;
        $ruta = fn (string $nombre, ?Ubicacion $u = null) => route("panel.estructura.ubicaciones{$nombre}", array_filter([$torre, $piso, $area, $u]));

        $this->actingAs($this->admin)->get($ruta(''))->assertOk()->assertSee('Recepción');
        $this->actingAs($this->admin)->post($ruta('.store'), ['nombre' => 'Bodega 1', 'tipo' => 'garaje'])->assertSessionHasErrors('tipo');
        $this->actingAs($this->admin)->post($ruta('.store'), ['nombre' => 'Bodega 1', 'tipo' => 'bodega'])->assertSessionHasNoErrors();
        $bodega = Ubicacion::where('nombre', 'Bodega 1')->firstOrFail();

        $this->actingAs($this->admin)->put($ruta('.update', $bodega), ['nombre' => 'Bodega central', 'tipo' => 'bodega']);
        $this->assertSame('Bodega central', $bodega->fresh()->nombre);

        $this->crearEquipo($ubicacion);
        $this->actingAs($this->admin)->delete($ruta('.destroy', $ubicacion))->assertSessionHasErrors('ubicacion');
        $this->actingAs($this->admin)->delete($ruta('.destroy', $bodega))->assertSessionHasNoErrors();
        $this->assertModelMissing($bodega);
    }
}
