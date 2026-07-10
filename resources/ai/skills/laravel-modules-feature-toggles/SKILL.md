---
name: laravel-modules-feature-toggles
description: Define, read, validate, or write runtime module settings in ewk/laravel-modules. Use for settings.schema types and defaults, FeatureRepositoryInterface getters, explicit state.json overrides, ModuleStateRepositoryInterface writes, MoonShine-backed settings forms, and Octane-safe freshness.
---

# Feature Toggles

Define types and optional defaults in immutable `module.json`; persist only
explicit overrides in host-owned `state.json`.

## Define schema

```json
{
  "settings": {
    "schema": {
      "enable_comments": { "type": "bool", "default": true },
      "max_posts": { "type": "int", "default": 20, "min": 1, "max": 100 },
      "prefix": { "type": "string", "default": "blog_", "min": 1, "max": 16 },
      "mode": { "type": "enum", "default": "auto", "options": ["auto", "manual"] }
    }
  }
}
```

| Key | Rule |
|---|---|
| `type` | Required: `bool`, `int`, `string`, or `enum` |
| `default` | Optional; must satisfy the feature type and constraints |
| `min`, `max` | Optional integer bounds for `int`, UTF-8 length bounds for `string` |
| `options` | Required non-empty unique string list for `enum`; forbidden otherwise |
| `label`, `description`, `group` | Optional display metadata |

Unknown definition keys are invalid. `min`/`max` are forbidden for `bool` and
`enum`; `min` cannot exceed `max`.

## Read resolved values

Inject `Ewk\LaravelModules\Contracts\FeatureRepositoryInterface`:

```php
final readonly class PublishPostUseCase
{
    public function __construct(
        private FeatureRepositoryInterface $features,
    ) {}

    public function execute(): void
    {
        $enabled = $this->features->getBool('blog', 'enable_comments');
        $limit = $this->features->getInt('blog', 'max_posts');
        $mode = $this->features->getString('blog', 'mode');
    }
}
```

Available methods are `get()`, `getBool()`, `getInt()`, and `getString()`.
Resolution uses an explicit override first, then the schema default. If neither
exists, `FeatureNotFoundException` is thrown. The same exception covers an
undefined key; an unknown module throws `ModuleNotFoundException`, and a wrong
typed getter throws `FeatureTypeMismatchException`.

## Write explicit overrides

Construct a validated `FeatureValues` value and write through the state repository:

```php
$module = $registry->find('blog');

$states->writeValues($module, FeatureValues::fromArray(
    ['enable_comments' => false],
    $module->features,
    $module->name,
    $module->manifestPath(),
));
```

Do not write defaults into `settings.values`, edit JSON directly, or store values
in `module.json`. MoonShine's optional module form follows the same boundary and
persists only explicit overrides.

## Keep values fresh

`FeatureRepositoryInterface` is scoped. It caches within the current request or
container scope, then rereads `state.json` in the next scope. Feature values are
never read from `modules:optimize`; changing them needs neither cache rebuild nor
`octane:reload`.

Do not copy resolved values into singleton or static application state.
