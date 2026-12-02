<?php

namespace Tests\Unit;

use App\Support\Tarifa;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Cambio evolutivo CE-01 (TDD 2): descuento por estadía larga.
 * Regla: 1 a 6 noches sin descuento, 7 a 13 noches 10 %, 14 o más noches 15 %.
 * Menos de 1 noche es una entrada inválida.
 *
 * Caja negra (ítem C2): partición de equivalencia + análisis de valores límite.
 *   Clases válidas:   V1 [1..6] -> 0 %   V2 [7..13] -> 10 %   V3 [14..∞) -> 15 %
 *   Clase inválida:   I1 (-∞..0] -> InvalidArgumentException
 *   Valores límite:   0 | 1, 6 | 7, 13 | 14
 */
class TarifaDescuentoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['hotel.descuentos_estadia' => [14 => 15, 7 => 10]]);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function nochesValidas(): array
    {
        return [
            'V1 limite inferior (1 noche)' => [1, 0],
            'V1 representante (3 noches)' => [3, 0],
            'V1 limite superior (6 noches)' => [6, 0],
            'V2 limite inferior (7 noches)' => [7, 10],
            'V2 representante (10 noches)' => [10, 10],
            'V2 limite superior (13 noches)' => [13, 10],
            'V3 limite inferior (14 noches)' => [14, 15],
            'V3 representante (30 noches)' => [30, 15],
        ];
    }

    #[DataProvider('nochesValidas')]
    public function test_porcentaje_de_descuento_segun_las_noches(int $noches, int $esperado): void
    {
        // Arrange: la regla de negocio está en setUp.
        // Act
        $porcentaje = Tarifa::porcentajeDescuento($noches);

        // Assert
        $this->assertSame($esperado, $porcentaje);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function nochesInvalidas(): array
    {
        return [
            'I1 limite (0 noches)' => [0],
            'I1 representante (-5 noches)' => [-5],
        ];
    }

    #[DataProvider('nochesInvalidas')]
    public function test_rechaza_estadias_de_menos_de_una_noche(int $noches): void
    {
        $this->expectException(InvalidArgumentException::class);

        Tarifa::porcentajeDescuento($noches);
    }

    public function test_el_valor_del_descuento_es_el_porcentaje_sobre_el_hospedaje(): void
    {
        // 7 noches x 150.000 = 1.050.000; 10 % = 105.000
        $this->assertSame(105000.0, Tarifa::descuento(7, 150000));
    }

    public function test_sin_descuento_el_valor_es_cero(): void
    {
        $this->assertSame(0.0, Tarifa::descuento(2, 150000));
    }

    public function test_sin_tramos_configurados_no_hay_descuento(): void
    {
        config(['hotel.descuentos_estadia' => []]);

        $this->assertSame(0, Tarifa::porcentajeDescuento(20));
    }
}
