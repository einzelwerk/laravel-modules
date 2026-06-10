---
name: laravel-modules-feature-toggles
description: Use when reading or writing module feature toggles (settings) in a Laravel app that uses ewk/laravel-modules — defining settings.schema, reading values through FeatureRepositoryInterface, and writing overrides through the state repository.
---

# Feature Toggles

Feature toggles are per-module settings with no database: the schema (types and defaults) lives in the immutable `module.json`, explicit overrides live in `state.json`.

## Defining the schema (`module.json` → `settings.schema`)

```json
{
  "settings": {
    "schema": {
      "enable_comments": { "type": "bool", "default": true, "label": "Enable comments" },
      "max_posts_per_page": { "type": "int", "default": 20, "min": 1, "max": 100 },
      "api_token_prefix": { "type": "string", "default": "blog_", "min": 1, "max": 16 },
      "moderation_mode": { "type": "enum", "default": "auto", "options": ["auto", "manual", "off"] }
    }
  }
}
```

| Key | Required | Applies to | Notes |
|-----|----------|-----------|-------|
| `type` | yes | all | `bool`, `int`, `string`, `enum` |
| `default` | no | all | Normalized against type and constraints on manifest read |
| `min` / `max` | no | `int`, `string` | Value range for `int`; UTF-8 character length for `string`. Forbidden for `bool`/`enum`; `min` must not exceed `max` |
| `options` | for `enum` | `enum` only | Non-empty list of unique non-empty strings; forbidden for other types |
| `label`, `description`, `group` | no | all | UI metadata — ignored by the runtime |

Unknown keys in a feature definition fail manifest validation.

## Defaults vs overrides

The schema holds defaults. `state.json` → `settings.values` holds **only explicit overrides** — a missing key resolves to the schema default without ever being written to the file. Don't copy defaults into values.

## Reading values: `FeatureRepositoryInterface`

Inject `Ewk\LaravelModules\Contracts\FeatureRepositoryInterface` through the constructor — never resolve it via facades or `app()`:

```php
public function get(string $moduleName, string $key): bool|int|string;
public function getBool(string $moduleName, string $key): bool;
public function getInt(string $moduleName, string $key): int;
public function getString(string $moduleName, string $key): string;
```

In a UseCase:

```php
final readonly class PublishPostUseCase
{
    public function __construct(
        private FeatureRepositoryInterface $features,
    ) {}

    public function execute(PublishPostDto $dto): void
    {
        if (! $this->features->getBool('blog', 'enable_comments')) {
            // skip comment bootstrapping
        }

        $mode = $this->features->getString('blog', 'moderation_mode');
    }
}
```

In an invokable controller (constructor DI, no helpers):

```php
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;

final class ListPostsController
{
    public function __construct(
        private readonly FeatureRepositoryInterface $features,
        private readonly ViewFactory $views,
    ) {}

    public function __invoke(): View
    {
        $perPage = $this->features->getInt('blog', 'max_posts_per_page');

        return $this->views->make('blog::posts.index', ['posts' => Post::query()->paginate($perPage)]);
    }
}
```

Typed getters throw `FeatureTypeMismatchException` when the resolved value doesn't match the requested type. Other error cases: unknown module → `ModuleNotFoundException`, undefined key → `FeatureNotFoundException`.

## Runtime semantics

- The binding is **scoped**, not singleton: values are cached per request and re-read on the next one, which keeps long-running workers (Octane and similar) free of stale values.
- Values are read from `state.json` via `ModuleStateRepositoryInterface::readValues()` — never from the `modules:optimize` cache. Changing a value requires **no cache clear**; it is live on the next request.

## Writing values

The only sanctioned write path is the state repository — it validates each value against the schema and writes atomically:

```php
use Ewk\LaravelModules\Contracts\ModuleRegistryInterface;
use Ewk\LaravelModules\Contracts\ModuleStateRepositoryInterface;
use Ewk\LaravelModules\Manifest\VO\FeatureValues;

final readonly class UpdateBlogSettingsUseCase
{
    public function __construct(
        private ModuleRegistryInterface $registry,
        private ModuleStateRepositoryInterface $states,
    ) {}

    public function execute(bool $enableComments): void
    {
        $module = $this->registry->find('blog');

        $this->states->writeValues($module, FeatureValues::fromArray(
            ['enable_comments' => $enableComments],
            $module->features,
            $module->name,
            $module->manifestPath(),
        ));
    }
}
```

Never edit `state.json` with raw file writes, and never write values into `module.json` — the manifest is immutable at runtime.

## Pitfalls

- `label`/`description`/`group` are display metadata only; don't expect them to change behavior.
- An `enum` value must be one of `options`; an out-of-range `int` or too-long `string` fails validation on read **and** write.
- Don't cache feature values in your own singletons — that re-introduces the staleness the scoped binding exists to prevent.
