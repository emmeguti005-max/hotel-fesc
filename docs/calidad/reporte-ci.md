# Reporte de integración continua (ítems D5, D6 y D7)

Pipeline: [`.github/workflows/ci.yml`](../../.github/workflows/ci.yml) en GitHub Actions.
Historial completo con enlaces: [`docs/evidencias/ci-ejecuciones.txt`](../evidencias/ci-ejecuciones.txt).

> El 02/12/2026 se reescribió el historial para quitar de los mensajes las líneas de coautoría de la
> herramienta de IA (solo los dos integrantes deben figurar como contribuidores). Los hashes de esta
> tabla son los actuales; en GitHub, las ejecuciones anteriores muestran el hash original. Equivalencias:
> [`mapa-hashes-reescritura.txt`](../evidencias/mapa-hashes-reescritura.txt).

## 1. Disparadores y etapas (D5)

`on: push` a `main` y `develop` y `on: pull_request` hacia esas ramas. `concurrency` con
`cancel-in-progress` cancela la ejecución vieja de la misma rama (ejecución #14).

![Arquitectura del pipeline](../diagramas/ci-arquitectura.png)

| Job | Etapa | Herramienta | Rompe el build si… |
|-----|-------|-------------|--------------------|
| Secretos | Escaneo de todo el historial | gitleaks 8.21.2 + `.gitleaks.toml` | encuentra un secreto |
| Calidad | 1. Validar `composer.json`/`lock` | Composer | el lock no corresponde |
| Calidad | 2. Instalación (con caché) | `composer install` | falla una dependencia |
| Calidad | 3. Estilo | Pint `--test` (PSR-12, preset laravel) | hay un archivo sin formato |
| Calidad | 4. Análisis estático | PHPStan/Larastan nivel 5 | hay un error nuevo frente a la línea base |
| Calidad | 5. Complejidad | Lizard `--CCN 10` | una función supera CCN 10 |
| Calidad | 6. Pruebas + cobertura | PHPUnit 11 + PCOV (JUnit, Clover, HTML) | falla una prueba (6b publica cada fallo como anotación) |
| Calidad | 7. Umbral de cobertura | `scripts/umbral-cobertura.php` (`COBERTURA_MINIMA` = 70) | la cobertura de líneas es < 70 % |
| Calidad | Artefacto | upload-artifact v6 (14 días) | — (se publica siempre) |
| E2E | 8–10. `npm ci`, `vite build`, Cypress | Cypress 16, 3 escenarios | falla un escenario (solo corre si Calidad pasa) |

Retroalimentación: check ✓/✗ en el commit y el PR, insignias en el README, anotaciones con el
resumen de PHPUnit, la cobertura total, la cobertura por archivo y las **líneas exactas sin cubrir**,
y correo de GitHub al autor cuando falla.

## 2. Ejecuciones (D6)

| # | Commit | Resultado | Qué pasó | Enlace |
|---|--------|-----------|----------|--------|
| 2 | `fef4dc3` | ✘ | Fallo no planeado: faltaba `public/build/manifest.json` en el runner (Vite) | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/44429411277) |
| 3 | `3f010e4` | ✔ | Corrección: `withoutVite()` en `tests/TestCase.php` | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/44429700517) |
| 4 | `f4a28be` | ✘ | **Fallo provocado**: umbral subido a 90 % → "42,89 % (mínimo 90 %) → FALLA EL UMBRAL"; E2E omitido | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/44430553590) |
| 5 | `065c7bf` | ✔ | Corrección del #4 (umbral al valor del plan) | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/44430769427) |
| 9 | `c78dfeb` | ✘ | **Build bajo el umbral**: se sube `COBERTURA_MINIMA` a 70 % y la cobertura real era 43,14 % | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/46955500849) |
| 10 | `2f2c878` | ✘ | Aún bajo el umbral tras corregir D-06, D-08 y D-09 | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/46956579628) |
| 11 | `856beee` | ✔ | Pruebas nuevas por módulo: 77,09 % | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/46957224721) |
| 12 | `e6d791e` | ✘ | Prueba inestable (D-10), detectada por el CI y no en local | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/46957703933) |
| 13 | `22205bb` | ✔ | 97,73 % | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/46958238233) |
| 15 | `7400a17` | ✔ | D-10 corregido; aviso de Node 20 en upload-artifact (D-11) | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/46959740485) |
| 16 | `c87b93c` | ✔ | D-11 corregido: sin avisos | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/46960309633) |
| 17 | `b7bbb10` | ✔ | Anotación nueva con las líneas sin cubrir | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/46961278846) |
| 18 | `5f50af3` | ✔ | Cláusulas de guarda: 98,79 % | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/46963201800) |
| 19 | `1d34e05` | ✔ | Vista interna de factura: 98,87 %, 227 pruebas | [run](https://github.com/emmeguti005-max/hotel-fesc/actions/runs/46963997478) |

Ejecuciones posteriores (merge a `main` y tag) se ven en la pestaña Actions del repositorio.

## 3. Métricas del pipeline

| Métrica | Valor |
|---------|-------|
| Ejecuciones totales / exitosas (hasta la #19) | 19 / 12 (63,2 %); sin contar los fallos provocados o esperados (#4, #9, #10) y la cancelada (#14): 12 de 15 (80 %) |
| Duración media de una ejecución verde | ≈ 2 min (93–156 s) |
| Tiempo medio de recuperación (MTTR) | #2→#3 3 min, #4→#5 2 min, #9→#11 9 min, #12→#13 3 min → ≈ 4,3 min |
| Fallo más rápido detectado | ≈ 40 s (fail fast: el E2E no gasta su minuto) |
| Estado actual | 5 ejecuciones verdes consecutivas (#15 a #19) |

## 4. Reflexión crítica (D7)

**Lo que funcionó.** (1) El CI encontró dos problemas que en nuestras PC no aparecían: la
dependencia de `public/build` (#2) y la prueba inestable (#12). Sin el CI, el *flaky* habría
aparecido semanas después como un "a veces falla" que nadie entiende. (2) El umbral de cobertura
como *quality gate* cambió el comportamiento del equipo: al subirlo a 70 % el build quedó en rojo
(#9) y eso obligó a escribir pruebas para módulos que el plan v1.0 dejaba como "revisión manual";
al hacerlo aparecieron D-08 y D-09. (3) Las anotaciones evitan descargar artefactos: la cobertura
por archivo y las líneas sin cubrir dirigieron las últimas pruebas (cláusulas de guarda).

**Limitaciones.** (1) Una cobertura del 97 % no prueba ausencia de defectos: mide líneas
ejecutadas, no aserciones correctas; por eso se complementa con caminos base y valores límite.
Una prueba de mutación (Infection) sería el siguiente paso para medir la calidad de las aserciones.
(2) SQLite no reproduce el bloqueo `lockForUpdate` de MySQL: la concurrencia real (CP-40) sigue sin
cubrirse; un servicio MySQL en el job lo resolvería a costa de ≈ 30 s más por ejecución. (3) La
protección de rama ("Require status checks") se configura a mano en GitHub y depende del dueño del
repositorio. (4) Los logs completos piden iniciar sesión, por eso publicamos lo esencial como
anotaciones públicas. (5) Se trabajó con *push* directo a `develop` en lugar de *pull requests*; con
PR el check rojo bloquearía el merge antes y la revisión cruzada quedaría registrada.

**Qué haríamos distinto.** Fijar el umbral alto desde el inicio del proyecto (subirlo al final
generó una ráfaga de pruebas en pocos días), usar PR para cada rama `feature/*` y añadir el
servicio MySQL y la prueba de mutación al pipeline.
