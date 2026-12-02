# Cobertura de líneas y análisis de lo no cubierto (ítem C6)

Herramienta: **PCOV** en el CI (PHP 8.3), reporte Clover evaluado por
[`scripts/umbral-cobertura.php`](../../scripts/umbral-cobertura.php) contra `COBERTURA_MINIMA` = 70 %
(meta del examen: 80 %). El script publica como anotaciones la cobertura total, la cobertura por archivo y los
números de línea sin cubrir. En local no hay driver de cobertura (XAMPP sin Xdebug ni PCOV).

## Resultado final (ejecución #19, commit `4214bef`)

**1.221 / 1.235 líneas = 98,87 %** — 227 pruebas, 621 aserciones.
Evidencia: [`cobertura-final-ci19.txt`](../evidencias/cobertura-final-ci19.txt).

| Momento | Cobertura | Ejecución |
|---------|-----------|-----------|
| Unidad 3 (umbral 40 %) | 42,89 % | #5 |
| Umbral subido a 70 % | 43,14 % → build en rojo | #9 |
| Pruebas por módulo | 77,09 % | #11 |
| Caminos base, integración y dobles | 97,73 % | #13–#17 |
| Cláusulas de guarda | 98,79 % | #18 |
| Vista interna de factura | **98,87 %** | #19 |

## Las 14 líneas que siguen sin cubrir

| Archivo:línea | Qué es | Por qué no se cubre / decisión |
|---------------|--------|--------------------------------|
| `Models/FacturaItem.php:22`, `PedidoItem.php:21,26`, `Seguimiento.php:14,19`, `Evidencia.php:19`, `Factura.php:50`, `Habitacion.php:75`, `TareaAseo.php:34`, `User.php:80` (10 líneas) | Métodos de relación Eloquent **inversos** (`belongsTo`/`hasMany`) que el código nunca recorre en esa dirección | Son declaraciones sin lógica; probarlas solo comprobaría Eloquent. Se aceptan. Si el código no las usa, conviene eliminarlas (deuda técnica registrada). |
| `HabitacionController.php:52` | `: collect()` — rama "sin huésped" del cálculo de consumos en la ficha | La ficha se probó con huésped hospedado (`HabitacionAdminTest`). La rama vacía no tiene riesgo (lista vacía). Se acepta. |
| `PedidoController.php:92` | `default =>` del `match` de mensajes | Inalcanzable: `Cocina::avanzar` solo deja los 4 estados del `match`. Es una defensa ante estados futuros. |
| `StoreSolicitudRequest.php:52,56` | 52: `return` si el equipo no existe; 56: comprobar que el equipo pertenece a la **habitación** (no a una ubicación) | La 52 solo se alcanza con un id inexistente, que la regla `exists:equipos,id` ya marca como error; evita un mensaje duplicado. La 56 es un caso real sin prueba: un reporte de equipo dentro de una habitación desde el formulario público. Queda como **brecha identificada**; se mitiga porque la misma regla con ubicación sí está probada (`SolicitudPublicaTest`). |

**Conclusión.** Todas las líneas de los servicios, las reglas de dinero y los permisos están cubiertas.
Lo que falta son declaraciones de relaciones, ramas defensivas y una validación del formulario público (línea 56),
que queda como brecha identificada para la siguiente iteración. Una cobertura alta
no garantiza aserciones correctas, por eso se complementa con caja negra, caminos base y re-pruebas de defectos.
