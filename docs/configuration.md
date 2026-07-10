[← Manifest](manifest.md) · [Back to README](../README.md) · [MoonShine →](moonshine.md)

# Configuration

Пакет публикует `config/modules.php`. Config задаёт root-директории модулей и route loading attributes.

## Публикация config

```bash
php artisan vendor:publish --tag=modules-config
```

## Ключи

| Ключ | Default | Назначение |
|------|---------|------------|
| `paths.directories` | `app/Modules`, `app/Integrations`, `app/Subsystems` | Корни discovery |
| `paths.backup` | `storage/app/module-backups` | Backup lifecycle-операций |
| `paths.state` | `storage/app/private/modules` | Mutable state модулей |
| `archive.*` | См. ниже | Ограничения распаковки zip |
| `groups` | `[]` | Labels для кодов `meta.group` |
| `moonshine.*` | См. [MoonShine](moonshine.md) | Package-level admin UI |
| `logging.*` | См. [Logging](logging.md) | Opt-in diagnostics |
| `routing.types` | `api`, `web`, `inertia` | Config-driven route files |

## Module directories

`paths.directories` содержит пути относительно base path host-приложения.

```php
'paths' => [
    'directories' => [
        'app/Modules',
        'app/Integrations',
    ],
],
```

`ModuleDirectoryScanner` сканирует direct child directories и оставляет только директории с `module.json`.

`paths.directories` должен быть непустым списком non-empty строк. Все ключи `modules.paths.*` читаются и валидируются один раз при boot воркера единым владельцем — `ModulePathsConfig`; пустой список, не-строковый или пустой элемент — ошибка конфигурации (`InvalidConfigurationException`) с указанием индекса проблемного элемента.

Lifecycle-команды (`make:module`, `modules:install`) принимают `--directory` для явного указания target root. Аргумент должен быть одним из configured roots.

## Backup path

`paths.backup` задаёт директорию для backup при `modules:update` и `modules:remove`. По умолчанию `storage_path('app/module-backups')`. После merge package config ключ обязателен и должен быть non-empty string path. Относительный путь резолвится в абсолютный относительно base path (через `PathNormalizer`, как и `paths.state`). Формат backup: `<name>-<Ymd-His>-<random-hex>`.

## State path

`paths.state` задаёт корневую директорию для mutable state файлов модулей. По умолчанию `storage_path('app/private/modules')`. После merge package config ключ обязателен и должен быть non-empty string path. Каждый модуль получает поддиректорию `{name}/state.json`:

```
storage/app/private/modules/
├── blog/
│   └── state.json
└── users/
    └── state.json
```

`ModuleStatePaths` резолвит `{name}/state.json` из `paths.state`. Формат файла и
source provenance принадлежат [Manifest](manifest.md#state-file).

Внутри state root также создаётся служебная директория `.locks/` с постоянными SHA-256 lock-файлами. Она сериализует atomic/state/lifecycle операции между PHP-процессами и не должна удаляться, пока работают web/queue/Octane workers или lifecycle-команды.

## Archive limits

`modules.archive` ограничивает ресурсы до начала распаковки `.zip`:

```php
'archive' => [
    'max_entries' => 10_000,
    'max_entry_uncompressed_bytes' => 67_108_864, // 64 MiB
    'max_total_uncompressed_bytes' => 268_435_456, // 256 MiB
    'max_compression_ratio' => 100,
],
```

Все значения обязательны как положительные integers; ноль не отключает лимит. `ZipExtractor` проверяет metadata каждого entry, одиночный и суммарный размер, compression ratio, traversal и symlink до создания target directory. Поднимать limits следует только для доверенных больших модулей с учётом доступного disk space.

## Module groups

`modules.groups` задаёт маппинг кода `meta.group` на label:

```php
'groups' => [
    'content' => 'Content Management',
    'e-commerce' => 'E-Commerce',
],
```

`modules:list` показывает `Human Label (code)`, а без label — код. Невалидный
mapping вызывает `InvalidConfigurationException`; `--group` всегда фильтрует по
коду, не по label.

## Logging

`modules.logging` по умолчанию выключен. Он задаёт канал, порог уровня и тумблеры
категорий `discovery`, `cache`, `pipeline`, `lifecycle`. Полный контракт и каталог
событий находятся в [Logging](logging.md).

## Stubs

```bash
php artisan vendor:publish --tag=modules-stubs
```

Публикует `module-service-provider.stub` и `module.json.stub` в `stubs/modules/`.

## Route types

`RouteLoader` полностью config-driven: он читает `modules.routing.types` и для каждого
объявленного `<type>` загружает файл `Routes/<type>.php` с его attributes. Других
conventions нет — добавить новый route-тип значит добавить ключ в config.

| Config key | Route file | Notes |
|------------|------------|-------|
| `api` | `Routes/api.php` | Использует API route attributes |
| `web` | `Routes/web.php` | Использует web route attributes |
| `inertia` | `Routes/inertia.php` | Skipped, если Inertia не установлена |

Attributes передаются в Laravel router groups после удаления `null` values. Порядок
групп детерминирован и совпадает с порядком ключей в `modules.routing.types`.

## Versioned API routes

Версионирование — это обычный config-driven type, а не отдельная convention.
Объявите профиль (например `api_v1`) с нужным prefix и middleware-группой, и
`RouteLoader` загрузит соответствующий flat-файл `Routes/api_v1.php`.

```php
'routing' => [
    'types' => [
        'api_v1' => [
            'prefix' => 'api/v1',
            'middleware' => ['api_v1'],
        ],
    ],
],
```

```text
Routes/api_v1.php -> api/v1   (middleware: api_v1)
```

Middleware-группу `api_v1` host-приложение объявляет в `bootstrap/app.php`. Для
второй версии добавьте аналогичный тип `api_v2` → `Routes/api_v2.php`.

## Routes cache

При готовом Laravel route cache `RouteLoader` пропускает регистрацию. Собирайте
route cache после подключения актуального module state; production-порядок описан
в [Deployment](deployment.md), а skip-report — в [Loaders](loaders.md).

## Optional integrations

Для `Routes/inertia.php` установите Inertia Laravel:

```bash
composer require inertiajs/inertia-laravel
```

MoonShine имеет lightweight bridge и полный admin UI. Пакеты, команды установки и
секция `modules.moonshine` описаны в [MoonShine](moonshine.md).

Обе интеграции guarded и не требуются ядру пакета.

## See Also

- [Module Structure](module-structure.md) - route files и поддерживаемые пути.
- [MoonShine](moonshine.md) - настройки optional admin UI.
- [Logging](logging.md) - диагностический слой и каталог событий.
