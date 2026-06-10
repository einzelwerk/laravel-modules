[← Loaders](loaders.md) · [Back to README](../README.md) · [Logging →](logging.md)

# Feature Toggles

Feature toggles - это настройки модулей. Schema задаётся в `module.json` (иммутабельный manifest); explicit values хранятся в `state.json` (`storage/app/private/modules/{name}/`).

## Schema (в `module.json`)

```json
{
  "settings": {
    "schema": {
      "enable_comments": {
        "type": "bool",
        "default": true
      },
      "max_posts_per_page": {
        "type": "int",
        "default": 20,
        "min": 1,
        "max": 100
      },
      "moderation_mode": {
        "type": "enum",
        "default": "auto",
        "options": ["auto", "manual", "off"]
      }
    }
  }
}
```

## Values (в `state.json`)

```json
{
  "settings": {
    "values": {
      "enable_comments": false,
      "max_posts_per_page": 50
    }
  }
}
```

`settings.values` не обязан повторять defaults. Missing values fallback'ятся на `settings.schema` из `module.json`.

## Runtime API

Inject `FeatureRepositoryInterface` через Laravel container:

```php
<?php

declare(strict_types=1);

use Ewk\LaravelModules\Contracts\FeatureRepositoryInterface;

final readonly class PostController
{
    public function __construct(
        private FeatureRepositoryInterface $features,
    ) {
    }

    public function index(): void
    {
        $commentsEnabled = $this->features->getBool('blog', 'enable_comments');
        $perPage = $this->features->getInt('blog', 'max_posts_per_page');
        $mode = $this->features->getString('blog', 'moderation_mode');
    }
}
```

## Methods

| Method | Return type | Behavior |
|--------|-------------|----------|
| `get(string $moduleName, string $key)` | `bool\|int\|string` | Возвращает resolved value |
| `getBool(string $moduleName, string $key)` | `bool` | Требует boolean value |
| `getInt(string $moduleName, string $key)` | `int` | Требует integer value |
| `getString(string $moduleName, string $key)` | `string` | Требует string value |

Typed methods бросают `FeatureTypeMismatchException`, если resolved value type не совпадает с requested type.

## Fresh values

`FeatureRepository` читает feature values через `ModuleStateRepository::readValues()` из `state.json`.

Он намеренно не читает feature values из `bootstrap/cache/modules.php`. Production registry cache ускоряет module discovery, а feature values остаются актуальными на следующем request.

## Write boundary

Записывайте feature values через `ModuleStateRepository::writeValues()`. Метод валидирует values против schema и использует `AtomicJsonWriter`.

`module.json` иммутабелен в runtime — не пишите в него из application code.

## Error cases

| Case | Exception |
|------|-----------|
| Module is not registered | `ModuleNotFoundException` |
| Feature key is not defined | `FeatureNotFoundException` |
| Value type не совпадает с typed getter | `FeatureTypeMismatchException` |
| Manifest value fails schema validation | `InvalidManifestException` |

## See Also

- [Manifest](manifest.md) - schema и value format.
- [Architecture](architecture.md) - scoped binding и cache behavior.
- [Configuration](configuration.md) - module discovery settings.
