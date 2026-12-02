<?php

namespace Tests\Concerns;

use App\Models\Habitacion;
use App\Models\Huesped;
use App\Models\Reserva;
use App\Models\Torre;

trait CreaHotel
{
    /**
     * @param  array<string, mixed>  $atributos
     */
    protected function crearHabitacion(array $atributos = []): Habitacion
    {
        $torre = Torre::create(['nombre' => 'A-'.uniqid()]);
        $piso = $torre->pisos()->create(['numero' => 1]);

        return $piso->habitaciones()->create([
            'numero' => $atributos['numero'] ?? '101',
            'tipo' => $atributos['tipo'] ?? 'doble',
            'capacidad' => $atributos['capacidad'] ?? 2,
            'tarifa_noche' => $atributos['tarifa_noche'] ?? 150000,
            'estado' => $atributos['estado'] ?? Habitacion::DISPONIBLE,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function datosHuesped(array $overrides = []): array
    {
        return [
            'nombre' => 'Huesped de prueba',
            'tipo_documento' => 'CC',
            'documento' => '123456789',
            ...$overrides,
        ];
    }

    /**
     * Deja la habitación ocupada con una estadía en curso (check-in ya hecho), de hoy a mañana.
     *
     * @param  array<string, mixed>  $huesped
     */
    protected function hospedarHuesped(Habitacion $habitacion, array $huesped = []): Reserva
    {
        $habitacion->update(['estado' => Habitacion::OCUPADA]);

        return Reserva::create([
            'huesped_id' => Huesped::create($this->datosHuesped($huesped))->id,
            'habitacion_id' => $habitacion->id,
            'fecha_entrada' => today(),
            'fecha_salida' => today()->addDay(),
            'adultos' => 1,
            'tarifa_noche' => $habitacion->tarifa_noche,
            'estado' => Reserva::EN_CURSO,
            'checkin_at' => now(),
        ]);
    }
}
