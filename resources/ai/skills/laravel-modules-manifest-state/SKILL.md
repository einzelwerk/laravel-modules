---
name: laravel-modules-manifest-state
description: Read, create, validate, or update module.json and state.json for ewk/laravel-modules. Use for manifest fields, dependency declarations, mutable enabled state, source provenance, explicit feature overrides, strict unknown-key handling, and repository-only writes.
---

# Manifest and State

Keep the shipped descriptor separate from host-owned mutable state.

| Concern | Location | Write boundary |
|---|---|---|
| Identity, version, dependencies, feature schema | `<module>/module.json` | `ModuleManifestRepositoryInterface::writeManifest()` |
| Enabled flag, timestamps, source, feature overrides | `storage/app/private/modules/{name}/state.json` | `ModuleStateRepositoryInterface` |

Runtime code must not write these files with raw filesystem calls. Use the
repositories for validated atomic mutations. While authoring module source,
`module.json` remains a declarative source file; validate it through the package
parser or a lifecycle/scaffold flow before deployment.

## Build `module.json`

Exactly three top-level keys are allowed and required:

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

`schema_version` must be integer `1`. Required `meta` fields are `name`, `kind`,
and `version`; optional fields are `display_name`, `group`, `description`,
`author`, `license`, and object-map `dependencies`. `kind` is `module`,
`subsystem`, or `integration` and is presentational.

Under `settings`, only `schema` is allowed. Do not add `state`, `autoload`, or
`settings.values` to the manifest. Unknown keys fail strict validation.

## Build `state.json`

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
  "settings": { "values": { "enable_comments": false } }
}
```

`enabled` is required. Timestamps, `source`, and `settings.values` are optional.
Persist only explicit feature overrides; defaults remain in the manifest schema.
Unknown keys at the top level, below `settings`, or inside `source` are invalid.

If `state.json` is absent, the module remains discoverable but is treated as
disabled with no explicit feature values.

## Preserve provenance

`source.kind` is `local` for scaffolded modules or `zip` for archive installs and
updates. Both carry `installed_version`. A zip source requires a 64-character
lowercase SHA-256 `checksum`; a local source must not carry one. The checksum is
provenance, not runtime integrity verification.

Source modules and zip archives must never contain `state.json`; state belongs
to each host installation. Rewrite provenance as a complete value when module
bytes change.

## Observe cache boundaries

The production registry cache contains manifest descriptors and dependency
order, never `state.json`. Rebuild it after manual `module.json` or structural
changes. State and feature-value changes do not require a discovery-cache rebuild.
