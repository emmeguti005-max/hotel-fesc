# Lista de chequeo del examen final — evidencias

Estado: **C** cumple · **P** parcial · **N** no cumple. Repositorio:
<https://github.com/emmeguti005-max/hotel-fesc> · versión evaluada: tag `v1.0-examen-final`.

## Codificación y mantenimiento

| Ítem | Estado | Evidencia |
|------|--------|-----------|
| B1 Estándar y analizadores | C | [`pint.json`](../../pint.json) (PSR-12), [`phpstan.neon`](../../phpstan.neon) (nivel 5), [`.gitleaks.toml`](../../.gitleaks.toml); reportes [`pint.txt`](../evidencias/pint.txt) y [`phpstan.txt`](../evidencias/phpstan.txt): 0 errores |
| B2 Legibilidad y complejidad ≤ 10 | C | [`complejidad-lizard-antes.txt`](../evidencias/complejidad-lizard-antes.txt) (1 función con CCN 11) → refactor M-01 `e9efec9` → [`complejidad-lizard-despues.txt`](../evidencias/complejidad-lizard-despues.txt) (0 advertencias, máx. 7) |
| B3 SOLID | C | [solid.md](solid.md) (S, O y D con fragmentos; L e I explicados) |
| B4 Codificación defensiva | C | [entradas-validadas.md](entradas-validadas.md), [`escaneo-secretos-local.txt`](../evidencias/escaneo-secretos-local.txt), job gitleaks del CI |
| B5 TDD en ≥ 2 funcionalidades | C | TDD-1 pedido por QR (D-06): `0029798` → `1e7c65c` → `2ea5175` ([salida roja](../evidencias/tdd-1-pedido-qr-rojo.txt)); TDD-2 descuento (CE-01): `3bc2227` → `c0fc7b5` → `e53e20c` ([salida roja](../evidencias/tdd-2-descuento-rojo.txt)) |
| B6 Control de versiones | C | [`git-log-graph.txt`](../evidencias/git-log-graph.txt), [`git-shortlog.txt`](../evidencias/git-shortlog.txt), [CONTRIBUTING.md](../../CONTRIBUTING.md) |
| B7 Mantenimiento | C | [registro-defectos.md](registro-defectos.md): 7 fallos clasificados (3 correctivos, 2 adaptativos, 1 perfectivo, 1 preventivo) + CE-01 evolutivo |

## Pruebas con xUnit

| Ítem | Estado | Evidencia |
|------|--------|-----------|
| C1 xUnit, ≥ 15 unitarias AAA | C | [`phpunit.xml`](../../phpunit.xml), [`tests/Unit`](../../tests/Unit) (42 pruebas), [`phpunit-testdox.txt`](../evidencias/phpunit-testdox.txt): 227 pruebas OK |
| C2 Caja negra | C | [caja-negra.md](caja-negra.md) + `TarifaDescuentoTest`, `ReservaLimitesTest` |
| C3 Caja blanca | C | [caja-blanca.md](caja-blanca.md), [`docs/diagramas/grafo-*.png`](../diagramas), `CaminosBaseTest` |
| C4 Integración | C | [integracion-y-dobles.md](integracion-y-dobles.md), `IntegracionAscendenteTest` (bottom-up) |
| C4 Dobles de prueba | C | [integracion-y-dobles.md](integracion-y-dobles.md): mock, stub, spy y fake |
| C5 Sistema / aceptación | C | [escenarios-aceptacion.md](escenarios-aceptacion.md), [`cypress/e2e`](../../cypress/e2e) |
| C6 Cobertura ≥ 70 % (meta 80 %) | C | 98,87 % — [cobertura.md](cobertura.md) (análisis de las 14 líneas sin cubrir), [`cobertura-final-ci19.txt`](../evidencias/cobertura-final-ci19.txt) |
| C7 Regresión y trazabilidad | C | [matriz-trazabilidad.md](matriz-trazabilidad.md), [registro-defectos.md](registro-defectos.md) (bitácora de reejecución) |

## Proceso de pruebas e integración continua

| Ítem | Estado | Evidencia |
|------|--------|-----------|
| D1 Plan de pruebas | C | [plan-pruebas-v2.md](plan-pruebas-v2.md) (v1.0 en `docs/Taller-Unidad-3-Plan-de-pruebas-Hotel-FESC.docx`) |
| D2 Esfuerzo y priorización | C | [plan-pruebas-v2.md §5](plan-pruebas-v2.md#5-estimación-del-esfuerzo-y-priorización-estimado-vs-real-d2) |
| D3 Métricas y criterios de salida | C | [plan-pruebas-v2.md §6](plan-pruebas-v2.md#6-métricas-y-criterios-de-salida-d3) |
| D4 Automatizar vs. manual | C | [plan-pruebas-v2.md §7](plan-pruebas-v2.md#7-automatizar-vs-manual-d4) |
| D5 Pipeline CI | C | [`.github/workflows/ci.yml`](../../.github/workflows/ci.yml), [reporte-ci.md](reporte-ci.md) |
| D6 Retroalimentación del CI | C | [reporte-ci.md §2](reporte-ci.md#2-ejecuciones-d6), [`ci-ejecuciones.txt`](../evidencias/ci-ejecuciones.txt) |
| D7 Informe de CI | C | [reporte-ci.md](reporte-ci.md), [`docs/diagramas/ci-arquitectura.png`](../diagramas/ci-arquitectura.png) |

**Conteo**: B 7 C / 0 P / 0 N · C 8 C / 0 P / 0 N · D 7 C / 0 P / 0 N.

Diagrama de clases UML: [`docs/diagramas/uml-clases.png`](../diagramas/uml-clases.png). Informe técnico final: [`docs/Informe Tecnico Final - Hotel FESC.pdf`](../Informe%20Tecnico%20Final%20-%20Hotel%20FESC.pdf).
