# Pruebas de sistema y aceptación (ítem C5)

Escenarios derivados de los RF y automatizados con **Cypress 16** (patrón Page Object en
`cypress/support/pages/`, esperas explícitas con `cy.intercept`/`cy.wait` y `should`). Se ejecutan
con `npm run suite` (base SQLite propia, servidor en el puerto 8001) y en el job **E2E** del CI.

Datos comunes: base cargada con los seeders (60 habitaciones, 14 usuarios, menú) y la clave de
prueba `Usuario1`. Cada escenario usa datos propios (documento con `Date.now()`), así que son
independientes entre sí.

## CA-01 — Reserva hasta la factura (CP-31 · RF-03, RF-04, RF-05)

| Campo | Detalle |
|-------|---------|
| Spec | `cypress/e2e/reserva.cy.js` → "crea la reserva, hace check-in y check-out, y llega a la factura" |
| Precondiciones | Usuario `recepcion@hotel.local` con sesión iniciada; habitación 1 disponible |
| Pasos | 1. Abrir `/panel/reservas/crear`. 2. Elegir la habitación, escribir documento y nombre del huésped, entrada hoy (fecha mínima del servidor) y salida mañana. 3. Guardar. 4. Pulsar "Hacer check-in". 5. Elegir forma de pago efectivo y pulsar "Check-out y facturar" |
| Resultado esperado | Mensaje "Reserva creada."; luego "Check-in realizado"; al final se abre `/panel/facturas/{id}` con un número `FV-######` |
| Resultado obtenido | ✔ Igual al esperado (local 02/12/2026 y CI #17, job E2E en verde) |

## CA-02 — Doble reserva rechazada (CP-40 parcial · RF-03)

| Campo | Detalle |
|-------|---------|
| Spec | `cypress/e2e/reserva.cy.js` → "rechaza una segunda reserva de la misma habitación en esas fechas" |
| Precondiciones | Usuario de recepción con sesión iniciada; habitación 2 disponible |
| Pasos | 1. Crear una reserva para la habitación 2 (primer huésped). 2. Abrir de nuevo el formulario. 3. Reservar la misma habitación en las mismas fechas para otro huésped |
| Resultado esperado | La primera muestra "Reserva creada."; la segunda se rechaza con "ya está reservada en esas fechas" y no se crea |
| Resultado obtenido | ✔ Igual al esperado |

## CA-03 — Pedido del restaurante hasta la factura (CP-45 · RF-08)

| Campo | Detalle |
|-------|---------|
| Spec | `cypress/e2e/restaurante.cy.js` |
| Precondiciones | Usuario `restaurante@hotel.local` con sesión iniciada; al menos un producto disponible en el menú |
| Pasos | 1. Abrir "Nuevo pedido", origen mostrador, cliente "Cliente E2E", 2 unidades, pago en efectivo. 2. Abrir el pedido `PED-######` creado. 3. "Empezar a preparar". 4. "Marcar listo". 5. "Despachar (lo llevo yo)". 6. Escribir quién recibe y "Confirmar entrega" |
| Resultado esperado | Cada paso muestra el nuevo estado (en preparación → listo para despachar → despachado) y al entregar aparece "Se emitió su factura." |
| Resultado obtenido | ✔ Igual al esperado |

## Escenarios manuales (guion formal)

| ID | Escenario | Por qué es manual | Resultado |
|----|-----------|-------------------|-----------|
| CA-M1 | Portal QR desde el celular del huésped (escanear, pedir, reportar) | Exploratorio: cámara y pantalla pequeña | Ver plan v2.0, §7 |
| CA-M2 | Impresión de la factura y lectura de su QR | Revisión visual en papel | Ver plan v2.0, §7 |
| CA-M3 | Dos recepcionistas reservan a la vez la misma habitación | Requiere MySQL real y dos sesiones (SQLite no bloquea filas) | Riesgo aceptado; la regla se cubre en CA-02 y `ReservaFlujoTest` |
