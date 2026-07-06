---
name: laravel-modules-manifest-state
description: Use when reading or editing module.json or state.json in a Laravel app that uses ewk/laravel-modules — manifest contract, allowed and forbidden keys, mutable state, source provenance, and the repository-only write boundary.
---

# Manifest and State: the Two-File Model

Every module splits its metadata into an immutable manifest and a mutable state file:

| Concern | File | Location | Written by |
|---------|------|----------|------------|
| Identity, version, dependencies (`meta`) | `module.json` | module root | `make:module`, `modules:install`, `modules:update` via `ModuleManifestRepositoryInterface::writeManifest()` |
| Feature schema (`settings.schema`) | `module.json` | module root | same as above — immutable at runtime |
| Enabled flag, timestamps | `state.json` | `storage/app/private/modules/{name}/` | `modules:enable`/`disable` and lifecycle commands via `ModuleStateRepositoryInterface` |
| Source provenance (`source`) | `state.json` | same | scaffold/install/update |
| Explicit feature overrides (`settings.values`) | `state.json` | same | `ModuleStateRepositoryInterface::writeValues()` |

Never write either file with raw `file_put_contents` — the repositories validate against the schema and write atomically.

## `module.json` contract

Exactly three top-level keys, all required: `schema_version`, `meta`, `settings`. `schema_version` must be the integer `1`; any other value is a strict fail (`InvalidManifestException`), no fallback. Unknown top-level keys are invalid.

| `meta` field | Required | Notes |
|--------------|----------|-------|
| `name` | yes | Canonical name for the registry and feature API |
| `kind` | yes | `module`, `subsystem`, `integration` — presentational only |
| `version` | yes | Used by dependency SemVer checks |
| `display_name` | no | Falls back to `name` |
| `group` | no | Kebab-case display group |
| `description`, `author`, `license` | no | Informational |
| `dependencies` | no | Object map `moduleName => SemVer constraint` only; wildcard is an explicit `"*"` |

Under `settings`, only `schema` is allowed (feature definitions — full key reference in the `laravel-modules-feature-toggles` skill).

### Forbidden in `module.json`

- `state` — runtime state lives in `state.json`.
- `settings.values` — explicit overrides live in `state.json`.
- `autoload` — loaders discover work by directory convention, never by manifest declaration.
- Any unknown key, at top level or inside a feature definition — strict validation throws `InvalidManifestException`.

## `state.json` contract

| Field | Required | Notes |
|-------|----------|-------|
| `enabled` | yes | Gates the loader pipeline; disabled modules are discovered but not loaded |
| `installed_at`, `updated_at` | no | ISO 8601 timestamps |
| `source` | no | Provenance of the installed module (below) |
| `settings.values` | no | **Only explicit overrides** — defaults stay in the schema and are never copied here |

If `state.json` is missing, the module is treated as disabled with no overrides — visible to the registry, skipped by the pipeline.

### Source provenance invariant

`source.kind` is `local` (scaffolded) or `zip` (installed/updated from archive). The cross-field rule is enforced on every read: **`zip` requires a 64-char lowercase sha256 `checksum`; `local` must not carry one.** Violation throws `InvalidModuleStateException`. `installed_version` records `meta.version` at install/update time. The checksum is a provenance record, not integrity verification.

### A source module never ships `state.json`

State belongs to the host application. A `.zip` source containing `state.json` is rejected at install time, before any files are copied.

## Paired example

`app/Modules/Blog/module.json`:

```json
{
  "schema_version": 1,
  "meta": {
    "name": "blog",
    "kind": "module",
    "version": "1.2.0",
    "dependencies": { "users": "^1.5" }
  },
  "settings": {
    "schema": {
      "enable_comments": { "type": "bool", "default": true }
    }
  }
}
```

`storage/app/private/modules/blog/state.json`:

```json
{
  "enabled": true,
  "installed_at": "2026-05-23T14:12:00+00:00",
  "updated_at": "2026-06-01T09:30:00+00:00",
  "source": {
    "kind": "zip",
    "installed_version": "1.2.0",
    "checksum": "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855"
  },
  "settings": {
    "values": {
      "enable_comments": false
    }
  }
}
```

## Caching

The `modules:optimize` cache stores discovery data only (manifest descriptors and load order) — never `state.json` contents or feature values, so state and value changes need no cache clear.

## Pitfalls

- Editing `module.json` by hand on an installed module bypasses validation; in runtime code go through `writeManifest()`, and rebuild the discovery cache afterwards.
- Don't mirror schema defaults into `settings.values` — missing keys intentionally fall back to the schema default.
- Don't field-patch `source` partially: rewriting module bytes (install/update) must rewrite provenance as a whole.
- `state.json` parsing is as strict as the manifest: unknown keys at the top level, under `settings`, or inside `source` throw `InvalidModuleStateException` — don't stash custom fields there.
