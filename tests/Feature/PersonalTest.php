<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** RF-11 Administración del personal y sus roles (solo administrador). */
class PersonalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['nombre' => 'Admin Principal']);
    }

    public function test_el_admin_lista_y_filtra_el_personal_por_rol(): void
    {
        User::factory()->rol('aseo')->create(['nombre' => 'Marta Aseo']);
        User::factory()->rol('restaurante')->create(['nombre' => 'Luis Cocina']);

        $this->actingAs($this->admin)->get(route('panel.personal.index', ['rol' => 'aseo']))
            ->assertOk()
            ->assertSee('Marta Aseo')
            ->assertDontSee('Luis Cocina');
    }

    public function test_el_admin_ve_el_formulario_de_alta_y_de_edicion(): void
    {
        $empleado = User::factory()->create();

        $this->actingAs($this->admin)->get(route('panel.personal.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('panel.personal.edit', $empleado))->assertOk();
    }

    public function test_el_admin_agrega_una_persona_activa_con_clave_cifrada(): void
    {
        // Act
        $respuesta = $this->actingAs($this->admin)->post(route('panel.personal.store'), [
            'nombre' => 'Rosa Recepción',
            'correo' => 'rosa@hotel.local',
            'rol' => 'recepcion',
            'password' => 'ClaveSegura1',
        ]);

        // Assert
        $respuesta->assertRedirect(route('panel.personal.index'));
        $rosa = User::where('correo', 'rosa@hotel.local')->firstOrFail();
        $this->assertTrue($rosa->activo);
        $this->assertTrue(Hash::check('ClaveSegura1', $rosa->password));
        $this->assertDatabaseHas('auditoria', ['accion' => 'crear_usuario', 'entidad_id' => $rosa->id]);
    }

    public function test_rechaza_correo_repetido_rol_inexistente_y_clave_corta(): void
    {
        User::factory()->create(['correo' => 'ocupado@hotel.local']);

        $this->actingAs($this->admin)->post(route('panel.personal.store'), [
            'nombre' => 'X',
            'correo' => 'ocupado@hotel.local',
            'rol' => 'gerente',
            'password' => '123',
        ])->assertSessionHasErrors(['correo', 'rol', 'password']);
    }

    public function test_editar_sin_clave_conserva_la_anterior_y_puede_desactivar(): void
    {
        $empleado = User::factory()->rol('aseo')->create(['correo' => 'e@hotel.local']);
        $claveAnterior = $empleado->password;

        $this->actingAs($this->admin)->put(route('panel.personal.update', $empleado), [
            'nombre' => 'Empleado Editado',
            'correo' => 'e@hotel.local',
            'rol' => 'aseo',
            'password' => '',
            'activo' => '0',
        ])->assertRedirect(route('panel.personal.index'));

        $empleado->refresh();
        $this->assertSame('Empleado Editado', $empleado->nombre);
        $this->assertFalse($empleado->activo);
        $this->assertSame($claveAnterior, $empleado->password);
    }

    public function test_el_admin_no_puede_quitarse_su_propio_rol(): void
    {
        $this->actingAs($this->admin)->put(route('panel.personal.update', $this->admin), [
            'nombre' => $this->admin->nombre,
            'correo' => $this->admin->correo,
            'rol' => 'recepcion',
            'activo' => '1',
        ])->assertSessionHasErrors('rol');

        $this->assertSame('admin', $this->admin->fresh()->rol);
    }

    public function test_otro_rol_no_entra_a_personal(): void
    {
        $this->actingAs(User::factory()->rol('recepcion')->create())
            ->get(route('panel.personal.index'))
            ->assertForbidden();
    }
}
