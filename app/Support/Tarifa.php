<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Reglas de precio del hospedaje. CE-01: descuento por estadía larga.
 * Los tramos se configuran en config('hotel.descuentos_estadia') como
 * [noches mínimas => porcentaje], p. ej. [14 => 15, 7 => 10].
 */
class Tarifa
{
    /**
     * Porcentaje que corresponde a la cantidad de noches: el del tramo más alto alcanzado.
     *
     * @throws InvalidArgumentException si la estadía tiene menos de una noche.
     */
    public static function porcentajeDescuento(int $noches): int
    {
        if ($noches < 1) {
            throw new InvalidArgumentException('Una estadía tiene al menos una noche.');
        }

        $tramos = config('hotel.descuentos_estadia', []);
        krsort($tramos);

        foreach ($tramos as $minimo => $porcentaje) {
            if ($noches >= $minimo) {
                return (int) $porcentaje;
            }
        }

        return 0;
    }

    /** Valor en pesos del descuento sobre noches x tarifa, redondeado a 2 decimales. */
    public static function descuento(int $noches, float $tarifaNoche): float
    {
        return round($noches * $tarifaNoche * self::porcentajeDescuento($noches) / 100, 2);
    }
}
