---
name: laravel-modules-create-module
description: Use when creating a new module in a Laravel app that uses ewk/laravel-modules — scaffolding with make:module, choosing components, wiring routes, declaring dependencies, and laying out files so the loader pipeline picks them up.
---

# Creating a Module

A module is a direct child directory of one of the configured roots (`modules.paths.directories`, default `app/Modules`, `app/Integrations`, `app/Subsystems`) that contains a `module.json`. Scaffold with:

```bash
php artisan make:module blog
php artisan make:module payments --kind=integration --group=billing --with=application,http,routes
```

## `make:module` options

| Option | Effect |
|--------|--------|
| `--kind=` | `module`, `subsystem`, `integration`. Defaults to inference from the target root: `Modules→module`, `Integrations→integration`, `Subsystems→subsystem` |
| `--group=` | Logical group (`meta.group`), kebab-case (`/^[a-z0-9]+(-[a-z0-9]+)*$/`). Display/CLI grouping only |
| `--directory=` | Target root; must be one of the configured `modules.paths.directories` |
| `--disabled` | Create the module disabled (`state.json` gets `enabled: false`) |
| `--overwrite` | Overwrite an existing module in the same target directory |
| `--with=` | Comma-separated components to scaffold: `application`, `config`, `console`, `database`, `domain`, `http`, `routes`, `views`. Only the selection plus mandatory root/Providers is created. Unknown value fails fast; empty `--with=` scaffolds the mandatory parts only |

Without `--with`, an interactive run shows a multiselect; `--no-interaction` creates the default minimal skeleton (Config, Console/Commands, Database/Factories, Database/Migrations, Domain/Models, Http/Middleware, Providers, Routes).

## Directory conventions the loaders read

Only these paths have runtime meaning — everything else inside the module is yours:

| Path | What gets loaded |
|------|------------------|
| `Config/*.php` | Merged into host config under `<module>.<config-name>` |
| `Providers/*ServiceProvider.php` | Service providers registered by namespace |
| `Database/Migrations/` | Migration path added to the migrator |
| `Database/Factories/` | Factory namespace guessing for module models |
| `Lang/` | Translation namespace `<module_name>` |
| `Resources/views/` | View namespace `<module_name>` |
| `View/Components/` | Blade component namespace |
| `Domain/Listeners/` | Event discovery path |
| `Domain/Observers/*Observer.php` | Observer bound to the same-named model (`PostObserver` → `Post`) |
| `Domain/Policies/*Policy.php` | Policy registered for the same-named model |
| `Console/Commands/` | Artisan commands (CLI only) |
| `Http/Middleware/*.php` | Middleware alias `<module>.<snake_class>` per class |
| `Routes/<type>.php` | One file per configured routing type (see below) |
| `Routes/console.php` | Console routes (CLI only) |
| `Routes/channels.php` | Broadcast channels |

Missing directories are simply skipped — a module ships only what it needs. Module namespaces resolve from the app namespace and path (`app/Modules/Blog` → `App\Modules\Blog`), so modules must live inside `app_path()`.

## Routing types

`RouteLoader` is fully config-driven by `modules.routing.types`: each `<type>` key loads `Routes/<type>.php` with that type's `prefix`/`middleware` attributes. Defaults: `api` (prefix `api`, middleware `api`), `web`, `inertia` (skipped silently when Inertia is not installed). API versioning is just another flat type — declare `api_v1` with prefix `api/v1` in host config and the loader picks up `Routes/api_v1.php`. No other conventions exist; adding a route type means adding a config key.

## Hierarchy and dependencies

- `meta.kind` (`module`/`subsystem`/`integration`) and `meta.group` are presentational — they affect `modules:list` and the optional admin UI, never the loader pipeline or dependency resolution.
- `meta.dependencies` is an object map `moduleName => Composer SemVer constraint` only (`"users": "^1.5"`). List form is invalid; for a wildcard use an explicit `"*"`. Dependencies drive topological load order and the enable/disable/remove guards.

```json
{
  "dependencies": {
    "users": "^1.5",
    "media": "*"
  }
}
```

## Minimal `module.json`

```json
{
  "schema_version": 1,
  "meta": {
    "name": "blog",
    "kind": "module",
    "version": "1.0.0"
  },
  "settings": {
    "schema": {}
  }
}
```

All three top-level keys are required. For the full manifest/state contract (allowed keys, feature schema, `state.json`) see the `laravel-modules-manifest-state` skill.

## Example: a small, idiomatic module

```text
app/Modules/Blog/
├── Config/
│   └── blog.php              # config('blog.blog')
├── Database/
│   └── Migrations/
├── Domain/
│   └── Models/
│       └── Post.php
├── Http/
│   ├── Controllers/
│   │   └── PostController.php
│   └── Middleware/
├── Providers/
│   └── BlogServiceProvider.php
├── Routes/
│   ├── api.php
│   └── web.php
└── module.json
```

After scaffolding: `php artisan make:model Post --module=blog -m`, then `php artisan migrate`. Generators with `--module` place files into the conventional homes above.

## Pitfalls

- A module must be a **direct child** of a configured root — nested directories are not discovered.
- Discovery requires `module.json`; a directory without it is ignored.
- Never add an `autoload` section to `module.json` — loaders find work by directory convention, and `autoload` is a forbidden manifest key.
- Never ship `state.json` inside a module source — runtime state belongs to the host app; zip sources containing `state.json` are rejected on install.
- Enabled state lives in `state.json`, not in the manifest. A freshly scaffolded module is enabled unless `--disabled` was passed.
- After changing module structure in production, rebuild the discovery cache (`php artisan modules:optimize`).
