# Guía de contribución — Hotel FESC

## Ramas (Git Flow simplificado)

| Rama | Uso |
|------|-----|
| `main` | Versión estable entregada. Solo recibe merges desde `develop`. Las versiones evaluadas se marcan con un tag (`vX.Y-…`). |
| `develop` | Integración. Cada push dispara el pipeline de CI completo. |
| `feature/<tema>` | Funcionalidad nueva o pruebas. Sale de `develop` y vuelve con `git merge --no-ff`. |
| `fix/<defecto>` | Corrección de un defecto del registro (`docs/calidad/registro-defectos.md`). |

## Convención de mensajes (Conventional Commits)

```
<tipo>(<alcance>): <resumen en minúscula, imperativo, sin punto final>

<cuerpo opcional: qué y por qué>
```

Tipos: `feat` (funcionalidad), `fix` (corrección), `test` (pruebas), `refactor` (sin cambio de comportamiento),
`ci` (pipeline), `docs` (documentación), `chore` (configuración/herramientas), `style` (formato).

En TDD los commits siguen el ciclo **rojo → verde → refactorizar**:

1. `test(<alcance>): ... (rojo)`: la prueba nueva falla.
2. `feat|fix(<alcance>): ... (verde)`: implementación mínima, la prueba pasa.
3. `refactor(<alcance>): ...`: se mejora el diseño con todas las pruebas en verde.

## Antes de hacer push

```bash
composer calidad      # Pint (PSR-12/Laravel), PHPStan nivel 5, Lizard (CCN <= 10)
php artisan test      # PHPUnit
npm run suite         # PHPUnit + Cypress
```

Nunca se versionan credenciales: el `.env` está en `.gitignore` y el pipeline corre gitleaks sobre todo el historial.
