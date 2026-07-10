---
name: laravel-modules-lifecycle
description: Operate modules in ewk/laravel-modules through lifecycle UseCases, Artisan modules:* commands, or the optional MoonShine admin UI. Use for install, update, remove, enable, disable, list, dependency guards, backups, registry cache, route cache, deployment order, and Octane reload decisions.
---

# Module Lifecycle

Lifecycle logic belongs to Application UseCases. Artisan commands are the full
operational interface; the optional MoonShine UI delegates enable, disable, and
backup removal to the same UseCases. Do not reimplement dependency checks or
filesystem mutation in commands, controllers, or admin resources.

## Use lifecycle commands

| Command | Purpose | Key options |
|---|---|---|
| `modules:install <zip>` | Validate and install archive source | `--disabled`, `--directory=`, `--force` |
| `modules:update <name> <zip>` | Replace files with rollback backup and merge surviving overrides | `--force` |
| `modules:remove <name>` | Move to backup or permanently delete | `--force`, `--delete-permanently` |
| `modules:enable <name>` | Enable after validating dependencies | none |
| `modules:disable <name>` | Disable after validating enabled dependants | none |
| `modules:list` | List registry modules | `--enabled`, `--disabled`, `--kind=`, `--group=` |
| `modules:optimize` | Write `bootstrap/cache/modules.php` | none |
| `modules:optimize-clear` | Remove registry cache | none |

Install, update, and remove require confirmation in production unless `--force`
is supplied. `--enabled` and `--disabled` cannot be combined.

## Apply dependency guards

- Enable only when every dependency is installed, enabled, and version-compatible.
- Disable only when no enabled module depends on the target.
- Remove only when no installed module, enabled or disabled, depends on the target.
- Validate archive structure, manifest, and dependencies before replacing target files.

Install records zip provenance. Update preserves explicit values only for keys
that remain valid in the new schema and reports discarded values. Neither flow
runs migrations automatically. Removal uses backup by default and does not roll
back migrations.

## Understand registry cache

`modules:optimize` caches validated manifest descriptors and topological order.
It never caches `enabled`, provenance, timestamps, or feature values.

- Lifecycle mutations invalidate persistent cache and the in-process registry snapshot.
- Manual module additions, removals, or manifest changes require cache rebuild or clear.
- Enable/disable and feature-value writes require no discovery-cache rebuild.
- `php artisan optimize` runs `modules:optimize`; `optimize:clear` runs its clear command.

## Refresh boot-time surfaces

Routes, providers, config, commands, and other loader artifacts are registered at
application boot. After a structural mutation such as install, update, remove,
enable, disable, optimize/optimize-clear, or a manual manifest change:

- If routes are cached, rebuild them with `php artisan route:cache` or the host's
  normal optimize/release flow. CLI lifecycle commands warn when route cache is stale.
- Under Octane, always run `php artisan octane:reload` (or restart workers), even
  when routes are not cached. The registry snapshot, `enabled`, and loaded
  artifacts remain frozen for the worker lifetime.

Feature-value-only changes are different: the scoped feature repository rereads
them next request, so they require neither route-cache rebuild nor Octane reload.

During image builds, `modules:optimize` is safe before a state volume is mounted,
but `route:cache`, `config:cache`, or aggregate `optimize` must run after state is
available. Otherwise module routes can be baked as disabled.
