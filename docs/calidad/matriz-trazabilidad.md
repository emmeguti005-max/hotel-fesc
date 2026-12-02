# Matriz de trazabilidad RF → riesgo → casos de prueba → resultado (ítem C7)

Fuente de los RF y riesgos: Plan de Pruebas PP-HFESC-001. Resultado: ejecución local del
02/12/2026 (`docs/evidencias/phpunit-testdox.txt`, 226 pruebas OK) y CI en GitHub Actions
(PHPUnit + Cypress 3/3). Todas las clases están en `tests/Feature`, `tests/Unit` o `cypress/e2e`.

| RF | Requisito | Riesgo (P×I) | Casos (CP) | Clases de prueba (n.º de pruebas) | Resultado |
|----|-----------|--------------|------------|-----------------------------------|-----------|
| RF-01 | Inicio de sesión y permisos por rol | R-03 (15, Alta) | CP-16..CP-21, CP-39 | AutenticacionTest (8), PermisosPorRolTest (30) | 38/38 ✔ |
| RF-02 | Gestión de habitaciones | — | CP-46 | HabitacionAdminTest (13) | 13/13 ✔ |
| RF-03 | Reservas y huéspedes (choque de fechas y cupo) | R-02 (15, Alta) | CP-01..CP-03, CP-07, CP-32, CP-33, CP-40, CP-56, CP-61 | ReservaFlujoTest (7), ReservaLimitesTest (9), ReservasPanelTest (9), ZonaHorariaTest (2) | 27/27 ✔ |
| RF-04 | Check-in | R-08 (8, Media) | CP-04 | ReservaFlujoTest, ReservasPanelTest (check-in inmediato), ClausulasDeGuardaTest (guardas de checkIn) | ✔ |
| RF-05 | Check-out con factura automática (+ CE-01 descuento) | R-01 (15, Alta) | CP-05, CP-06, CP-14, CP-15, CP-31, CP-35, CP-36, CP-57, CP-59, CP-60 | FacturadorTotalesTest (5), RecepcionCheckOutUnitTest (2), CargoHabitacionTest (2), IntegracionAscendenteTest (4), CaminosBaseTest (checkOut P1..P3), TarifaDescuentoTest (13), Cypress `reserva.cy.js` | ✔ |
| RF-06 | Anulación de facturas y factura pública | R-05 (12, Media) | CP-08..CP-10, CP-44 | FacturaTest (3), ReservasPanelTest (filtros y factura pública) | ✔ |
| RF-07 | Tareas de aseo | R-07 (9, Media) | CP-38, CP-42, CP-54 | AseoFlujoTest (2), AseoPanelTest (8), ClausulasDeGuardaTest (2) | 12/12 ✔ |
| RF-08 | Menú, pedidos y cargo a la habitación | R-04 (12, Media) | CP-34, CP-36, CP-41, CP-45, CP-48, CP-52, CP-58 | PedidoTransicionesTest (7), MenuRestauranteTest (6), PedidosRestauranteTest (8), CocinaDoblesTest (4), ClausulasDeGuardaTest (4), Cypress `restaurante.cy.js` | ✔ |
| RF-09 | Portal del huésped por QR | R-06 (10, Media) | CP-27..CP-30, CP-37, CP-53 | PortalTokenTest (5), PortalHuespedTest (8), SolicitudPublicaTest (4) | 17/17 ✔ |
| RF-10 | Mantenimiento con evidencias | R-09 (6, Baja) | CP-22..CP-26, CP-43, CP-55 | PanelSolicitudTest (6), MantenimientoPanelTest (7) | 13/13 ✔ |
| RF-11 | Estructura, activos y plano | R-11 (4, Baja) | CP-49, CP-50, CP-51 | EstructuraHotelTest (8), ActivosTest (9), TableroYPlanoTest (plano) | ✔ |
| RF-12 | Personal y auditoría | — | CP-47, CP-49 | PersonalTest (7), TableroYPlanoTest (tablero y auditoría) | ✔ |
| RF-13 | Bloqueo por limpieza o mantenimiento | — | CP-59 | CaminosBaseTest (cambiarEstado P1..P6), AseoPanelTest, AseoFlujoTest (en_limpieza → disponible) | ✔ |

Casos nuevos de esta entrega: CP-45 (E2E restaurante), CP-46..CP-56 (una clase por módulo),
CP-57 integración ascendente, CP-58 dobles stub/spy, CP-59 caminos base, CP-60 descuento CE-01,
CP-61 zona horaria (D-08), CP-62 cláusulas de guarda de los servicios.

## Defectos hallados, corregidos y re-probados

| Defecto | RF | Prueba que lo detectó / re-prueba | Antes | Después |
|---------|----|-----------------------------------|-------|---------|
| D-06 | RF-09 | PortalTokenTest::test_el_huesped_hospedado_puede_pedir_desde_el_qr | ✘ HTTP 500 | ✔ |
| D-08 | RF-03 | ZonaHorariaTest (2) | ✘ error `fecha_entrada` | ✔ |
| D-09 | RF-10 | PanelSolicitudTest::test_un_tecnico_puede_eliminar_una_foto_de_evidencia | ✘ RouteNotFoundException | ✔ |
| D-10 | RF-02 | HabitacionAdminTest::test_el_tablero_muestra_las_habitaciones_filtradas | ✘ 1/60 intermitente | ✔ 0/60 |

Detalle completo y commits: [registro-defectos.md](registro-defectos.md).
