---
name: laravel-modules-lifecycle
description: Use when installing, updating, removing, enabling, disabling, listing, or caching modules in a Laravel app that uses ewk/laravel-modules — the modules:* artisan commands, dependency guards, backups, and optimize-cache semantics.
---

# Module Lifecycle

All lifecycle operations go through artisan commands. Each mutating command validates first, mutates second, and invalidates the discovery cache afterwards.

## Command cheat sheet

| Command | What it does | Key options |
|---------|--------------|-------------|
| `modules:install <zip>` | Validates and installs a module from a zip archive | `--disabled`, `--directory=<configured root>`, `--force` |
| `modules:update <name> <zip>` | Replaces module files with backup; merges surviving `settings.values` | `--force` (skip production confirmation) |
| `modules:remove <name>` | Removes a module (to backup by default) | `--force`, `--delete-permanently` |
| `modules:enable <name>` | Enables after checking its dependencies | — |
| `modules:disable <name>` | Disables after checking reverse dependencies | — |
| `modules:list` | Table of registered modules | `--enabled` / `--disabled` (mutually exclusive), `--kind=`, `--group=` |
| `modules:optimize` | Builds `bootstrap/cache/modules.php` | — |
| `modules:optimize-clear` | Deletes the cached registry | — |

`modules:install`, `modules:update`, and `modules:remove` use Laravel's `ConfirmableTrait` — in production add `--force` or the command will prompt.

## Dependency guard semantics

Dependencies (`meta.dependencies`, SemVer-checked) are enforced on every mutation:

- **enable** — fails unless every dependency is installed, enabled, and version-compatible.
- **disable** — fails while other *enabled* modules depend on the target.
- **remove** — forbidden while any *installed* module depends on the target, enabled or not.
- **install/update** — the source manifest is fully validated (structure, `module.json`, dependencies) *before* any file is copied; a broken archive never touches the target directory.

## Install and update flow

```bash
php artisan modules:install /path/to/blog.zip
php artisan modules:update blog /path/to/blog-v2.zip --force
```

- Install stages the zip in a temp directory, validates, copies into the configured root, writes `module.json` and a fresh `state.json` with `zip` provenance (version + sha256 checksum). If persistence fails after copying, the command rolls back the target and state and verifies the result — when the module directory cannot be removed it says so and asks for manual cleanup before retrying.
- Update backs up the current directory, replaces files, and merges `settings.values`: explicit values survive for keys still present in the new schema; dropped or now-invalid values are reported with the reason. On persistence failure the module is restored from backup.
- Migrations are never run automatically — run `php artisan migrate` after install/update.

## Remove: backup vs permanent

```bash
php artisan modules:remove blog                        # moves to config('modules.paths.backup')
php artisan modules:remove blog --delete-permanently   # deletes module dir and state
```

Without `--delete-permanently` the module directory moves to the backup path and `state.json` is copied alongside before being removed from the state root. With it, `state.json` is deleted first, then the directory — if state deletion fails, the module directory stays intact. Migrations are not rolled back automatically.

## Cache semantics

`modules:optimize` caches **discovery only**: validated manifest descriptors and the topological load order.

| Cached | Never cached |
|--------|--------------|
| Manifest descriptors (`meta`, feature schema) | `state.json` contents (`enabled`, timestamps, provenance) |
| Dependency-sorted load order | Feature values (`settings.values`) |

Consequences:

- Changing `settings.values` or toggling enable/disable needs **no** cache rebuild.
- Adding/removing modules or editing `module.json` **does** need `modules:optimize` (or `optimize-clear`) — though every lifecycle command already invalidates the cache for you; manual rebuilds matter after hand-edits or deploys.
- A corrupted cache file throws `InvalidModuleCacheException`; clear with `modules:optimize-clear`.

## Laravel optimizer integration

The package hooks into the host optimizer flow, so standard deploy scripts just work:

| Laravel command | Triggers |
|-----------------|----------|
| `php artisan optimize` | `modules:optimize` |
| `php artisan optimize:clear` | `modules:optimize-clear` |

## Pitfalls

- All commands report failures via typed module exceptions with a clean error message and non-zero exit code — check the message before retrying.
- `--directory` must name one of the configured `modules.paths.directories`; arbitrary paths are rejected.
- A zip source containing `state.json` is rejected — state belongs to the host app.
- `modules:list --enabled --disabled` is invalid; pick one filter.
- Don't edit installed module files in place and expect the registry to notice — rebuild the cache or use the lifecycle commands.
- When the host's route cache is active, every mutating command warns that it is now stale — rerun `php artisan route:cache` (and `php artisan octane:reload` under Octane) or the module's route changes won't be visible.
