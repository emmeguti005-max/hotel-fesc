<?php

namespace Tests\Feature;

use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** RF-08 Menú del restaurante: alta, edición y disponibilidad de productos. */
class MenuRestauranteTest extends TestCase
{
    use RefreshDatabase;

    private User $cocina;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cocina = User::factory()->rol('restaurante')->create();
    }

    public function test_el_restaurante_ve_el_menu_agrupado_por_categoria(): void
    {
        Producto::create(['nombre' => 'Jugo de mora', 'categoria' => 'bebida', 'precio' => 7000, 'disponible' => true]);

        $this->actingAs($this->cocina)->get(route('panel.productos.index'))
            ->assertOk()
            ->assertSee('Jugo de mora');
    }

    public function test_agrega_un_producto_valido(): void
    {
        $this->actingAs($this->cocina)->post(route('panel.productos.store'), [
            'nombre' => 'Bandeja paisa',
            'categoria' => 'plato_fuerte',
            'precio' => 32000,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('productos', ['nombre' => 'Bandeja paisa', 'categoria' => 'plato_fuerte']);
        $this->assertDatabaseHas('auditoria', ['accion' => 'crear_producto']);
    }

    public function test_rechaza_precio_negativo_y_categoria_inexistente(): void
    {
        $this->actingAs($this->cocina)->post(route('panel.productos.store'), [
            'nombre' => 'Error',
            'categoria' => 'licores',
            'precio' => -1,
        ])->assertSessionHasErrors(['categoria', 'precio']);

        $this->assertDatabaseCount('productos', 0);
    }

    public function test_actualiza_el_precio_de_un_producto(): void
    {
        $producto = Producto::create(['nombre' => 'Café', 'categoria' => 'bebida', 'precio' => 3000, 'disponible' => true]);

        $this->actingAs($this->cocina)->put(route('panel.productos.update', $producto), [
            'nombre' => 'Café',
            'categoria' => 'bebida',
            'precio' => 3500,
        ])->assertSessionHasNoErrors();

        $this->assertEquals(3500, (float) $producto->fresh()->precio);
    }

    public function test_alternar_marca_agotado_y_luego_disponible(): void
    {
        $producto = Producto::create(['nombre' => 'Arepa', 'categoria' => 'desayuno', 'precio' => 5000, 'disponible' => true]);

        $this->actingAs($this->cocina)->post(route('panel.productos.alternar', $producto))->assertSessionHas('status', 'Arepa agotado.');
        $this->assertFalse($producto->fresh()->disponible);

        $this->actingAs($this->cocina)->post(route('panel.productos.alternar', $producto))->assertSessionHas('status', 'Arepa disponible.');
        $this->assertTrue($producto->fresh()->disponible);
    }

    public function test_recepcion_no_administra_el_menu(): void
    {
        $this->actingAs(User::factory()->rol('recepcion')->create())
            ->get(route('panel.productos.index'))
            ->assertForbidden();
    }
}
