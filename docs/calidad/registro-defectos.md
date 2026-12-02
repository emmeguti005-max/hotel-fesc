# Registro de defectos y mantenimiento — Hotel FESC

Ítems B7 (mantenimiento) y C7 (regresión). Clasificación según el tipo de mantenimiento
(ISO/IEC 14764): **correctivo** (corrige una falla), **adaptativo** (ajusta a un cambio del
entorno), **perfectivo** (mejora calidad interna sin cambiar el comportamiento) y
**preventivo** (evita fallas futuras). Severidad: Crítica / Alta / Media / Baja.

Repositorio: <https://github.com/emmeguti005-max/hotel-fesc>

## Registro de fallos

| ID | Tipo | Severidad | Descripción y causa raíz | Cómo se detectó | Corrección (commit) | Re-prueba (regresión) | Estado |
|----|------|-----------|--------------------------|-----------------|---------------------|-----------------------|--------|
| D-06 | Correctivo | Alta | El huésped no podía pedir al restaurante desde el QR: `Auditoria::registrar` guarda `usuario_id = Auth::id()` y la columna era `NOT NULL` (sin login → HTTP 500). | Prueba `PortalTokenTest` marcada incompleta en la Unidad 3. | Rojo `0029798` → verde `1e7c65c` (migración `2026_12_02_000001_auditoria_usuario_id_nullable.php`) → refactor `2ea5175`. | `PortalTokenTest::test_el_huesped_hospedado_puede_pedir_desde_el_qr`, `IntegracionAscendenteTest::test_nivel3_del_qr_del_huesped_a_la_factura_del_checkout`. | Cerrado |
| D-07 | Correctivo | Media | Número de factura, código de reserva y de pedido no se guardaban: faltaban en `$fillable` y el `update` los descartaba. | Prueba de automatización (Unidad 3). | `4d20c62` (se guardan con `forceFill` en el evento `created`). | `FacturaTest`, `PedidosRestauranteTest` (verifican `FV-…`, `PED-…`). | Cerrado |
| D-08 | Adaptativo | Media | La aplicación estaba en UTC; desde las 7:00 p. m. de Colombia "hoy" ya era el día siguiente: no se podía registrar una llegada del mismo día y las facturas salían con fecha del día siguiente. | Captura del CP-31 (factura del 04/11 con fecha 05/11 00:24). | Rojo `402f1e1` → verde `a92cb29` (`config/app.php`: `America/Bogota`, configurable con `APP_TIMEZONE`). | `ZonaHorariaTest` (2 pruebas con `Carbon::setTestNow` a las 01:30 UTC). | Cerrado |
| D-09 | Correctivo | Media | Al borrar una foto de evidencia se redirigía a la ruta `panel.show`, que ya no existe (resto del sistema de tickets): HTTP 500 aunque la foto sí se borraba. | Revisión de código + prueba nueva. Se verificó además que ningún otro `route('…')` apunte a rutas inexistentes (92 nombres revisados). | Rojo `40c6bd4` → verde `f1bdf3e`. | `PanelSolicitudTest::test_un_tecnico_puede_eliminar_una_foto_de_evidencia`. | Cerrado |
| D-10 | Preventivo | Baja | Prueba inestable (*flaky*): `assertDontSee('999')` sobre HTML que contiene tokens aleatorios de 40 caracteres (CSRF y enlaces QR); fallaba ~1 de cada 25–60 corridas. Fue la causa de la ejecución #12 del CI en rojo. | Ejecución #12 en rojo con el mismo código PHP que la #13 en verde. | `e781483` (se verifica la colección de la vista con `assertViewHas`). | 60 ejecuciones de la prueba aislada: antes 1 fallo, después 0. Suite en orden aleatorio con 6 semillas: 6/6 OK. Evidencia: `docs/evidencias/d10-prueba-inestable.txt`. | Cerrado |
| D-11 | Adaptativo | Baja | El pipeline usaba acciones que corren en Node 20, marcado como obsoleto por GitHub (aviso en cada ejecución). | Anotaciones de advertencia del CI. | `390b8c8` (checkout, setup-node y cache v5) y `78ee6ae` (upload-artifact v6, porque la v5 seguía avisando en la #15). | Ejecución #15: solo quedó el aviso de upload-artifact; ejecuciones siguientes sin avisos. | Cerrado |
| M-01 | Perfectivo | Baja | `Cocina::crearPedido` tenía complejidad ciclomática 11 (umbral del proyecto: 10). | Reporte de Lizard (`docs/evidencias/complejidad-lizard-antes.txt`). | `e9efec9`: se extrajeron `reservaACargar`, `productosDisponibles` y `agregarItems`; queda en CCN 5. | Las 89 pruebas existentes en verde tras el refactor; Lizard en el CI bloquea cualquier función con CCN > 10. | Cerrado |

> D-01 a D-05 corresponden a la primera adaptación del sistema de tickets a hotel (seeders y rutas),
> registrados en el Plan de Pruebas v1.0 (densidad 5 defectos ÷ 9,81 KLOC = 0,51 def/KLOC).

## Cambio evolutivo con trazabilidad

**CE-01 — Descuento por estadía larga** (RF-05, check-out con factura).

| Campo | Detalle |
|-------|---------|
| Solicitud | Fidelizar estadías largas: 7 a 13 noches 10 %, 14 o más noches 15 % sobre el hospedaje (antes del IVA). |
| Diseño | `App\Support\Tarifa` (regla pura y configurable en `config/hotel.php` → `descuentos_estadia`), `Reserva::porcentajeDescuento()` y `Reserva::descuentoHospedaje()`; `Facturador::facturarEstadia` agrega la línea negativa; la ficha de la reserva muestra el descuento en el estimado. |
| Desarrollo (TDD) | Rama `feature/tdd-descuento-estadia`: rojo `3bc2227` → verde `c0fc7b5` → refactor `e53e20c`; merge `2b88980`. |
| Pruebas | `TarifaDescuentoTest` (13 casos de partición y valores límite), `FacturadorTotalesTest::test_estadia_larga_incluye_la_linea_de_descuento`, `ReservasPanelTest::test_la_ficha_muestra_el_estimado_con_descuento_por_estadia_larga`, `CaminosBaseTest::test_tarifa_p1_noches_invalidas` … `test_tarifa_p4_ningun_tramo`. |
| Impacto | Sin cambios de base de datos. Las estadías de 1 a 6 noches facturan igual que antes (cubierto por `FacturadorTotalesTest`). |

## Bitácora de reejecución (regresión)

| Fecha | Ejecución | Resultado | Observación |
|-------|-----------|-----------|-------------|
| 02/12/2026 | Local, antes de los cambios | 89 OK, 1 incompleta | Línea base (D-06 abierto). |
| 02/12/2026 | CI #9 (`d936ccc`) | Falla en umbral | 43,14 % < 70 %: el nuevo umbral bloquea el build (esperado). |
| 02/12/2026 | CI #10 (`ef453ec`) | Falla en umbral | D-06, D-08 y D-09 corregidos; cobertura aún baja. |
| 02/12/2026 | CI #11 (`840cbb2`) | Verde | 156 pruebas; cobertura 77,09 %. |
| 02/12/2026 | CI #12 (`af99376`) | Falla en PHPUnit | Prueba inestable D-10 (no reproducible a la primera). |
| 02/12/2026 | CI #13 (`9684898`) | Verde | 196 pruebas; cobertura 97,73 %; E2E 3/3. |
| 02/12/2026 | Local, 6 órdenes aleatorios | 6/6 OK | Descarta dependencias de orden entre pruebas. |
| 02/12/2026 | CI #15 y siguientes | Verde | D-10 y D-11 corregidos; 204+ pruebas. |
