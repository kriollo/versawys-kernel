# AGENTS.md — versawys-kernel

Contexto por-repo para agentes (Hermes/OpenCode/Claude). Creado 2026-12-06 desde inspección real (composer.json, docs raíz). Si algo acá no calza con el código, manda el código.

## Stack real

- **Núcleo del framework versaWYS-PHP**: routing, middlewares, sesión con JWT, protección CSRF, rate limiting, Twig, CLI `versaCLI`, integración con VersaORM (README).
- PHP ^8.4 (ext-intl, ext-mbstring, ext-pdo), `firebase/php-jwt`, `symfony/mailer`, Twig. Lo consumen `versawys/kernel` en todas las apps Versa* → cambios acá tienen impacto transversal.
- Docs obligatorias para cambios de núcleo: `API.md`, `SECURITY.md`, `THREAT_MODEL.md`, `DECISIONS.md`, `LIFECYCLE.md`. Benchmarks en `BENCHMARK.md`/`bench/`.

## Comandos (scripts composer reales)

- `composer test` (phpunit, `phpunit.xml.dist`) · `composer stan` (phpstan) · `composer bench`.
- Formato/análisis: `composer pint` · `composer mago` / `mago:analyze` / `mago:fmt` · `composer rector` · atajos `composer check` / `composer fix`.

## Reglas de trabajo

- **Superficie de seguridad crítica** (auth, sesión, CSRF, rate limit): todo cambio viene con tests y revisión contra `THREAT_MODEL.md`; nada de debilitar protecciones "por compatibilidad" sin registrar la decisión en `DECISIONS.md`.
- Compatibilidad con apps consumidoras primero: API pública estable o ruptura documentada en `CHANGELOG.md`/`UPGRADE.md`.
- Gramática global: skill `pro-coding` (toplevel verificado, árbol limpio o parar, verificación real).

## Verificación

```bash
composer test
composer check
~/.hermes/skills/software-development/pro-coding/scripts/repo_check.sh . --run
```
