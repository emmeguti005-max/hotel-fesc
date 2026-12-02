# Caja negra: partición de equivalencia y valores límite (ítem C2)

Se diseñan los casos a partir de la especificación (sin mirar el código) para tres funciones.

## 1. `Tarifa::porcentajeDescuento(int $noches): int` (CE-01)

Especificación: 1–6 noches → 0 %; 7–13 noches → 10 %; 14 o más → 15 %; menos de 1 noche es inválido.

**Clases de equivalencia**

| Clase | Rango | Tipo | Resultado esperado |
|-------|-------|------|--------------------|
| V1 | 1 ≤ noches ≤ 6 | Válida | 0 % |
| V2 | 7 ≤ noches ≤ 13 | Válida | 10 % |
| V3 | noches ≥ 14 | Válida | 15 % |
| I1 | noches ≤ 0 | Inválida | `InvalidArgumentException` |

**Valores límite** (a cada lado de cada frontera): 0 | 1 · 6 | 7 · 13 | 14.

**Casos derivados** (`tests/Unit/TarifaDescuentoTest.php`, *data providers* `nochesValidas` y `nochesInvalidas`)

| Caso | Noches | Clase / límite | Esperado | Obtenido |
|------|--------|----------------|----------|----------|
| CN-01 | 0 | I1, límite | Excepción | Excepción ✔ |
| CN-02 | −5 | I1, representante | Excepción | Excepción ✔ |
| CN-03 | 1 | V1, límite inferior | 0 | 0 ✔ |
| CN-04 | 3 | V1, representante | 0 | 0 ✔ |
| CN-05 | 6 | V1, límite superior | 0 | 0 ✔ |
| CN-06 | 7 | V2, límite inferior | 10 | 10 ✔ |
| CN-07 | 10 | V2, representante | 10 | 10 ✔ |
| CN-08 | 13 | V2, límite superior | 10 | 10 ✔ |
| CN-09 | 14 | V3, límite inferior | 15 | 15 ✔ |
| CN-10 | 30 | V3, representante | 15 | 15 ✔ |
| CN-11 | 7 noches × 150.000 | valor del descuento | 105.000 | 105.000 ✔ |
| CN-12 | 2 noches | sin descuento | 0,0 | 0,0 ✔ |
| CN-13 | 20 noches, sin tramos configurados | configuración vacía | 0 | 0 ✔ |

## 2. Crear reserva — fechas (`StoreReservaRequest`: `fecha_entrada ≥ hoy`, `fecha_salida > fecha_entrada`)

| Clase | Condición | Tipo |
|-------|-----------|------|
| F-V1 | entrada = hoy o posterior y salida > entrada | Válida |
| F-I1 | entrada < hoy | Inválida (`fecha_entrada`) |
| F-I2 | salida = entrada | Inválida (`fecha_salida`) |
| F-I3 | salida < entrada | Inválida (`fecha_salida`) |

| Caso (`ReservaLimitesTest::limitesDeFechas`) | Entrada (días desde hoy) | Salida | Esperado | Obtenido |
|------|----|----|----|----|
| una noche, el mínimo válido | 0 | 1 | se crea | ✔ |
| entrada hoy, el límite válido | 0 | 3 | se crea | ✔ |
| salida igual a la entrada (límite) | 0 | 0 | error `fecha_salida` | ✔ |
| salida anterior a la entrada | 2 | 1 | error `fecha_salida` | ✔ |
| entrada ayer, ya vencida (límite) | −1 | 1 | error `fecha_entrada` | ✔ |
| 8:30 p. m. de Colombia, entrada "hoy" (D-08) | 0 (hora local) | 1 | se crea | ✔ (`ZonaHorariaTest`) |

## 3. Crear reserva — cupo (`Recepcion::crear`: adultos + niños ≤ capacidad)

Habitación de capacidad 2. Clases: C-V1 personas ≤ capacidad (válida), C-I1 personas > capacidad (inválida).
Límites: capacidad exacta (2) y capacidad + 1 (3).

| Caso (`ReservaLimitesTest::limitesDeCupo`) | Adultos | Niños | Esperado | Obtenido |
|------|----|----|----|----|
| capacidad exacta con adultos | 2 | 0 | se crea | ✔ |
| capacidad exacta con un niño | 1 | 1 | se crea | ✔ |
| capacidad + 1 con adultos | 3 | 0 | error `operacion` | ✔ |
| capacidad + 1 con un niño | 2 | 1 | error `operacion` | ✔ |

## 4. Otras validaciones con valores límite

| Entrada | Regla | Casos límite probados | Prueba |
|---------|-------|----------------------|--------|
| Capacidad de habitación | entero 1–10 | 11 rechazado | `HabitacionAdminTest::test_no_permite_numeros_repetidos_ni_capacidad_fuera_de_rango` |
| Posición en el plano | 0–100 | −1 y 101 rechazados; 0 y 100 aceptados | `ActivosTest::test_guarda_la_posicion_en_el_plano_dentro_de_0_a_100` |
| Número de piso | −1 a 8, un solo sótano | 9 rechazado, 8 aceptado, segundo −1 rechazado | `EstructuraHotelTest` |
