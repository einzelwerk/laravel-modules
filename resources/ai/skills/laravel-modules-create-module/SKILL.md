---
name: laravel-modules-create-module
description: Create or scaffold a module in a Laravel application that uses ewk/laravel-modules. Use for make:module options, component selection, module-aware generators, directory conventions, routes, dependencies, and optional per-module MoonShine resources or pages.
---

# Create a Module

A discovered module is a direct child of a configured `modules.paths.directories`
root and contains `module.json`. The defaults are `app/Modules`,
`app/Integrations`, and `app/Subsystems`; every root must stay inside `app_path()`.

```bash
php artisan make:module blog
php artisan make:module payments --kind=integration --group=billing --with=application,http,routes
```

## Choose the scaffold

| Option | Effect |
|---|---|
| `--kind=` | `module`, `subsystem`, or `integration`; inferred from the target root when omitted |
| `--group=` | Optional segment kebab-case display group; does not affect loading or dependencies |
| `--directory=` | Target root; must match a configured module directory |
| `--disabled` | Write the initial state with `enabled: false` |
| `--overwrite` | Replace an existing module in the same target root |
| `--with=` | CSV of `application`, `config`, `console`, `database`, `domain`, `http`, `routes`, `views` |

An explicit empty `--with=` creates only the mandatory root, provider, manifest,
and state. Without `--with`, interactive runs show a multiselect;
`--no-interaction` creates the default minimal skeleton.

## Use runtime conventions

Missing paths are skipped. The package interprets these paths:

| Path | Runtime behavior |
|---|---|
| `Config/*.php`, `Providers/*ServiceProvider.php` | Merge module config and register providers |
| `Database/Migrations/`, `Database/Factories/` | Register migrations and factory namespace guessing |
| `Lang/`, `Resources/views/`, `View/Components/` | Register translations, views, and Blade components |
| `Domain/Listeners/`, `Domain/Observers/`, `Domain/Policies/` | Register event discovery and convention-matched observers/policies |
| `Console/Commands/`, `Http/Middleware/*.php` | Register commands and `<module>.<snake_class>` middleware aliases |
| `Routes/<type>.php` | Load configured route types with their group attributes |
| `Routes/console.php`, `Routes/channels.php` | Load console routes and broadcast channels |
| `MoonShine/Resources/`, `MoonShine/Pages/` | Conventional homes for optional MoonShine resources/pages |

When MoonShine is installed, its bridge recursively discovers concrete
`ResourceContract` and `PageContract` implementations in enabled modules. The
`MoonShine/Resources` and `MoonShine/Pages` paths are conventions, not manifest
flags.

Route types come from `modules.routing.types`. A key such as `api_v1` maps to
`Routes/api_v1.php`; its prefix and middleware come entirely from config.
`inertia` is skipped when Inertia is unavailable.

## Declare identity and dependencies

`meta.kind` and `meta.group` are presentational. Declare dependencies as an
object map from canonical module name to Composer SemVer constraint:

```json
{
  "schema_version": 1,
  "meta": {
    "name": "blog",
    "kind": "module",
    "version": "1.0.0",
    "dependencies": { "users": "^1.5", "media": "*" }
  },
  "settings": { "schema": {} }
}
```

List-form dependencies are invalid. Dependencies determine topological load
order and lifecycle guards. Use `laravel-modules-manifest-state` for the full
document contract.

## Add classes

Use native Laravel generators with `--module` to place supported artifacts in
their module homes:

```bash
php artisan make:model Post --module=blog -mfs
php artisan make:controller PostController --module=blog --requests
php artisan make:use-case PublishPost --module=blog
```

Do not use module-aware test options (`--test`, `--pest`, `--phpunit`); host tests
remain outside shipped modules.

## Avoid invalid layouts

- Do not nest a module below another directory inside a configured root.
- Do not add `autoload` or mutable state to `module.json`.
- Do not ship `state.json` in module source or zip archives.
- Rebuild discovery cache after manual structural or manifest changes in production.
