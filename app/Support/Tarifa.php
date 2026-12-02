<?php

namespace App\Support;

use InvalidArgumentException;

class Tarifa
{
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

    public static function descuento(int $noches, float $tarifaNoche): float
    {
        return round($noches * $tarifaNoche * self::porcentajeDescuento($noches) / 100, 2);
    }
}
