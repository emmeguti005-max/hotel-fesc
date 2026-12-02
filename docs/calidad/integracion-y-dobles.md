# Estrategia de integración y dobles de prueba (ítem C4: integración y dobles de prueba)

## Estrategia: ascendente (bottom-up)

Se integra desde los componentes sin dependencias hacia los que las usan, porque las reglas de
dinero (IVA, descuento) están en las hojas y conviene validarlas antes de componerlas. No se
necesitan *stubs* de capas inferiores: cada nivel usa los componentes reales ya probados.

```
Nivel 0  Modelos + BD, Dinero, Tarifa               → DineroTest, TarifaDescuentoTest, FacturadorTotalesTest
Nivel 1  Facturador (sin otros servicios)           → FacturadorTotalesTest
Nivel 2  Cocina y Recepcion con Facturador REAL     → IntegracionAscendenteTest (nivel2 ×2)
Nivel 3  Controladores HTTP → servicios nivel 2     → IntegracionAscendenteTest (nivel3 ×2)
Sistema  Navegador (Cypress)                        → reserva.cy.js, restaurante.cy.js
```

Justificación (también en el docblock de la clase): los módulos de abajo concentran el riesgo de
dinero y ya estaban estables; integrar hacia arriba permite usar componentes reales sin escribir
*stubs* de módulos superiores (como exigiría *top-down*) y, cuando una prueba falla, el defecto está
en el nivel recién agregado.

| Prueba (`tests/Feature/IntegracionAscendenteTest.php`) | Componentes reales integrados | Verifica |
|---|---|---|
| `test_nivel2_cocina_con_facturador_real_emite_la_factura_al_entregar` | Cocina + Facturador + BD | al entregar un pedido pagado en el momento se emite su factura con IVA |
| `test_nivel2_estadia_con_consumo_checkout_y_aseo` | Cocina + Recepcion + Facturador | el consumo cargado aparece en la factura; reserva finalizada, habitación sucia y tarea de aseo |
| `test_nivel3_del_qr_del_huesped_a_la_factura_del_checkout` | HTTP + middleware + Cocina + Recepcion | flujo completo desde el portal público (cubre D-06) |
| `test_nivel3_el_checkout_se_bloquea_con_pedidos_abiertos` | HTTP + Recepcion + Cocina | el check-out se rechaza con un pedido sin entregar y no se factura |

Además, las demás clases Feature (185 pruebas en total) integran controlador + validación + servicio + base
SQLite en memoria con `RefreshDatabase`.

## Dobles de prueba

| Tipo | Dónde | Qué reemplaza | Por qué |
|------|-------|---------------|---------|
| **Mock** (expectativas previas, `shouldReceive()->once()->with()`) | `tests/Unit/RecepcionCheckOutUnitTest.php`, `tests/Unit/PedidoTransicionesTest.php` | `Facturador` | Aislar la lógica de `Recepcion::checkOut` y verificar que factura **una vez** con los argumentos correctos |
| **Stub** (`shouldReceive()->andReturn()` sin verificar llamadas) | `tests/Unit/CocinaDoblesTest.php::test_stub_del_facturador_permite_verificar_solo_el_estado_entregado` | `Facturador` | Solo importa el estado final del pedido |
| **Spy** (verificación posterior `shouldHaveReceived` / `shouldNotHaveReceived`) | `tests/Unit/CocinaDoblesTest.php` (3 pruebas) | `Facturador` | Comprobar la regla "solo se factura al entregar y si no va cargado a la habitación" |
| **Fake** (implementación funcional simplificada) | `Storage::fake('public')` en `PanelSolicitudTest`, `EstructuraHotelTest`; SQLite en memoria en toda la suite | Disco de archivos y MySQL | Pruebas rápidas, sin archivos residuales ni base real |
| **Reloj controlado** | `Carbon::setTestNow` en `ZonaHorariaTest` | Hora del sistema | Reproducir las 8:30 p. m. de Colombia (01:30 UTC) para D-08 |

`MockeryPHPUnitIntegration` cierra Mockery al final de cada prueba y cuenta las verificaciones de los
*spies* como aserciones (evita pruebas "risky" sin aserciones).
