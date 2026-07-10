# Laravel Modules

> Manifest-driven runtime для модулей в Laravel 12/13.

`ewk/laravel-modules` находит модули по `module.json`, проверяет зависимости и
загружает enabled-модули через предсказуемый loader pipeline. Пакет также даёт
lifecycle-команды, runtime feature settings и опциональный MoonShine admin UI.

## Quick Start

```bash
composer require ewk/laravel-modules
php artisan vendor:publish --tag=modules-config
php artisan make:module blog
```

Проверка production cache:

```bash
php artisan modules:optimize
```

## Требования

| Компонент | Версия |
|-----------|--------|
| PHP | 8.3+ |
| Laravel | 12 / 13 |
| Optional admin bridge | MoonShine 4 |
| Optional routes bridge | Inertia Laravel 3 |

## Возможности

- **Manifest-first**: immutable metadata и feature schema отделены от mutable state.
- **Dependency-aware registry**: зависимости сортируются и проверяются по Composer SemVer.
- **15 runtime loaders**: config, providers, migrations, routes и другие Laravel-артефакты.
- **Lifecycle toolkit**: scaffold, install, update, remove, enable и disable с rollback boundaries.
- **Fresh feature values**: scoped API читает актуальные overrides из `state.json`.
- **Production-ready**: registry cache, Octane contract и opt-in diagnostics.

## Пример

Feature settings читаются через scoped repository; schema, values и write boundary
описаны в [Feature Toggles](docs/feature-toggles.md).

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
    }
}
```

## Документация

| Раздел | Описание |
|--------|----------|
| [Getting Started](docs/getting-started.md) | Установка и первая проверка |
| [Module Structure](docs/module-structure.md) | Поддерживаемые runtime-пути |
| [Manifest](docs/manifest.md) | Контракт `module.json` |
| [Configuration](docs/configuration.md) | Конфиг и routing options |
| [MoonShine](docs/moonshine.md) | Опциональный admin-UI управления модулями |
| [Architecture](docs/architecture.md) | Registry, cache, loaders, lifecycle |
| [Loaders](docs/loaders.md) | Справочник лоадеров и написание своего |
| [Feature Toggles](docs/feature-toggles.md) | Runtime settings API |
| [Logging](docs/logging.md) | Opt-in диагностический слой и каталог событий |
| [Octane](docs/octane.md) | Octane worker contract и reload-операционка |
| [Deployment](docs/deployment.md) | Docker-контракт деплоя и порядок кеширования |
| [CLI](docs/cli.md) | Реализованные Artisan-команды |
| [AI Skills](docs/ai-skills.md) | Поставляемые Agent Skills и `modules:ai-install` |
| [Contributing](docs/contributing.md) | Quality gates и PR rules |

## License

MIT
