# Caja blanca: grafo de flujo, V(G) y caminos base (ítem C3)

Fórmulas: **V(G) = E − N + 2** (aristas − nodos + 2), comprobada con **V(G) = P + 1**
(nodos predicado; las condiciones compuestas `a && b` se separan en dos nodos).
Cada camino independiente tiene su prueba en `tests/Feature/CaminosBaseTest.php`.

## 1. `HabitacionController::cambiarEstado()` — V(G) = 6

![Grafo cambiarEstado](../diagramas/grafo-cambiar-estado.png)

- E = 16, N = 12 → V(G) = 16 − 12 + 2 = **6**. Predicados: 2, 4a, 4b, 7a, 7b → 5 + 1 = 6.

| Camino | Recorrido | Datos | Prueba |
|--------|-----------|-------|--------|
| P1 | 1-2-3-10 | habitación ocupada | `test_cambiar_estado_p1_ocupada` |
| P2 | 1-2-4a-4b-5-10 | "disponible" desde sucia | `test_cambiar_estado_p2_disponible_desde_sucia` |
| P3 | 1-2-4a-4b-6-7a-9-10 | "disponible" desde bloqueada | `test_cambiar_estado_p3_disponible_desde_bloqueada` |
| P4 | 1-2-4a-6-7a-9-10 | a mantenimiento | `test_cambiar_estado_p4_a_mantenimiento` |
| P5 | 1-2-4a-6-7a-7b-8-9-10 | sucia sin tarea abierta | `test_cambiar_estado_p5_sucia_sin_tarea` |
| P6 | 1-2-4a-6-7a-7b-9-10 | sucia con tarea abierta | `test_cambiar_estado_p6_sucia_con_tarea_abierta` |

## 2. `Recepcion::checkOut()` — V(G) = 3

![Grafo checkOut](../diagramas/grafo-checkout.png)

- E = 8, N = 7 → V(G) = 8 − 7 + 2 = **3**. Predicados: 2 y 4 → 2 + 1 = 3.

| Camino | Recorrido | Datos | Prueba |
|--------|-----------|-------|--------|
| P1 | 1-2-3-7 | reserva en estado `reservada` | `test_checkout_p1_reserva_no_en_curso` |
| P2 | 1-2-4-5-7 | un pedido en estado `listo` | `test_checkout_p2_pedidos_abiertos` |
| P3 | 1-2-4-6-7 | estadía en curso sin pedidos abiertos | `test_checkout_p3_camino_feliz` |

## 3. `Tarifa::porcentajeDescuento()` — V(G) = 4

![Grafo porcentajeDescuento](../diagramas/grafo-porcentaje-descuento.png)

- E = 10, N = 8 → V(G) = 10 − 8 + 2 = **4**. Predicados: 1, 4 (foreach) y 5 → 3 + 1 = 4.

| Camino | Recorrido | Datos | Prueba |
|--------|-----------|-------|--------|
| P1 | 1-2-8 | 0 noches | `test_tarifa_p1_noches_invalidas` |
| P2 | 1-3-4-7-8 | sin tramos configurados | `test_tarifa_p2_sin_tramos` |
| P3 | 1-3-4-5-6-8 | 14 noches | `test_tarifa_p3_primer_tramo` |
| P4 | 1-3-4-5-4-7-8 | 6 noches | `test_tarifa_p4_ningun_tramo` |

## Cobertura de sentencias y ramas

Medida con PCOV en el CI (Clover, ejecución #17): `HabitacionController` 64/65 líneas, `Recepcion`
61/63 y `Tarifa` 100 %. Los caminos P1..Pn ejercitan **ambas salidas de cada predicado** (cobertura
de ramas del 100 % en las tres funciones): cada nodo predicado del grafo aparece al menos una vez por
su salida verdadera y otra por la falsa en la tabla de caminos. Las 2 líneas sin cubrir de
`Recepcion` (75 y 79) eran las guardas de `checkIn()`, fuera de las funciones analizadas; quedaron
cubiertas con `tests/Unit/ClausulasDeGuardaTest.php`.
