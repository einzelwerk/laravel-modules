[← MoonShine](moonshine.md) · [Back to README](../README.md) · [Loaders →](loaders.md)

# Architecture

Ядро пакета — Modular Laravel Runtime с typed manifest layer, dependency-aware registry, loader pipeline, lifecycle UseCase-классами, scoped feature runtime и optional integration bridges.

## Runtime flow

1. `ModuleLoaderServiceProvider::register()` merge'ит package config.
2. Provider регистрирует core bindings, default loaders и optional MoonShine integration.
3. `boot()` публикует config, регистрирует console commands и подключает Laravel optimizer hooks.
4. `boot()` создаёт `ModuleLoaderPipeline` из tagged loaders.
5. Pipeline применяет отсортированные loaders к enabled-модулям из `ModuleRegistryInterface::all()`.

## Core services

| Service | Responsibility |
|---------|----------------|
| `ModuleManifestRepository` | Читает и валидирует иммутабельный `module.json`; `load()` и `writeManifest()` |
| `ModuleStateRepository` | Читает/пишет mutable `state.json` (`enabled`, timestamps, `source` origin, `settings.values`) |
| `ModuleStatePaths` | Resolution путей к `state.json`: state root, state directory, state file |
| `ModuleDirectoryScanner` | Находит module directories в configured roots |
| `ModuleRegistry` | Загружает modules из cache или filesystem и даёт lookup/load order |
| `ModuleRegistryCache` | Читает и пишет `bootstrap/cache/modules.php` payload format |
| `TopologicalSorter` | Сортирует modules по dependencies и проверяет SemVer constraints |
| `ModuleLoaderPipeline` | Сортирует loaders по priority и применяет их к enabled modules |
| `FeatureRepository` | Читает текущие feature values из `state.json` через `ModuleStateRepository` per request |

## Loader pipeline

Provider собирает tagged loaders, сортирует их по `priority()` и применяет к
enabled-модулям в dependency order. Ошибка одного loader изолируется, а результат
каждой попытки передаётся в `ModuleDiagnosticsInterface` как `LoadReport`.

Полный список 15 loaders, причины пропуска и пример custom loader находятся в
[Loaders](loaders.md).

## Production cache

`ModuleRegistry` сначала проверяет `bootstrap/cache/modules.php`.

Если cache существует, registry загружает его через `require` и заворачивает повреждённый PHP cache в `InvalidModuleCacheException`. Если cache нет, registry сканирует configured directories, читает manifests, резолвит namespaces и сортирует modules.

`modules:optimize` пишет cache payload атомарно через temp file, flush и rename. `modules:optimize-clear` удаляет его и сбрасывает in-memory registry.

### Изоляция ошибок registry (fail-open)

Ошибка одного модуля не роняет всё приложение — blast radius ограничен самим
модулем, валидация при этом остаётся строгой:

- **Cache-путь** — модуль, чей manifest не прошёл ревалидацию из кеша, чей
  `state.json` невалиден или чья директория исчезла с диска, **пропускается**;
  остальные модули загружаются.
- **Fresh-scan-путь** — то же самое на уровне `ModuleRegistrySnapshotBuilder`:
  битый manifest/state пропускает только этот модуль. Сам
  `ModuleManifestRepository` остаётся строгим — изоляция живёт на уровне билдера.
- **Pipeline boot** — если разрешение registry падает целиком (повреждённый
  cache payload, несортируемый граф зависимостей), `ModuleLoaderPipeline::boot()`
  репортит ошибку и грузит ноль модулей вместо фатала на boot.

Каждый пропуск идёт по двойному каналу: diagnostics-событие
`discovery.module.skipped` (см. [Logging](logging.md)) **плюс**
`ExceptionHandler::report()` с typed `ModuleRegistryException` — дополнительно к
host error tracker'у, а не вместо него.

## Feature runtime

`FeatureRepositoryInterface` биндится как scoped. Это сохраняет request-level cache совместимым с Octane-style runtimes и предотвращает stale feature values между requests.

Feature values читаются из `state.json`, а не из production registry cache. Изменение `settings.values` не требует `modules:optimize-clear`.

## Optional MoonShine bridge

MoonShine-мост не является pipeline loader и регистрируется только при наличии
`CoreContract`. Он находит resources/pages enabled-модулей и подключает их после
resolve MoonShine core. Детали discovery и admin UI находятся в
[MoonShine](moonshine.md).

## Lifecycle layer

UseCase-классы в `Application/UseCases/` реализуют бизнес-операции жизненного цикла модулей: enable, disable, scaffold, install, update, remove. Все — `final readonly` с constructor DI.

### Core services

| Service | Responsibility |
|---------|----------------|
| `EnableModuleUseCase` | Включает модуль с проверкой dependency graph |
| `DisableModuleUseCase` | Отключает модуль с проверкой reverse dependencies |
| `ScaffoldModuleUseCase` | Создаёт структуру нового модуля из stubs |
| `InstallModuleUseCase` | Устанавливает модуль из `.zip` source |
| `UpdateModuleUseCase` | Обновляет модуль с backup и merge settings values |
| `RemoveModuleUseCase` | Удаляет модуль с backup или без |

### Support services

| Service | Responsibility |
|---------|----------------|
| `ModuleSourcePreparer` | Staging boundary: валидирует `.zip` source до копирования |
| `ModuleDependencyGuard` | Проверяет dependency graph перед мутациями |
| `ModuleDirectoryOperations` | Filesystem-операции: copy, replace with backup, restore, delete |
| `ModuleDirectoryPaths` | Resolution путей: target root, configured roots, backup directory |
| `ModuleSkeletonBuilder` | Создаёт scaffold-директории и ServiceProvider stub |
| `PartialModuleRollback` | Удаляет частично созданный target после failed persistence |
| `LifecycleRegistryInvalidator` | Делает сброс production cache precondition'ом lifecycle-мутации и сбрасывает in-memory registry |
| `ModuleMutationLock` | Сериализует lifecycle/optimize и feature writes с fail-fast contention error |
| `FileLock` | Центральные persistent advisory locks под private state root |
| `ZipExtractor` | Извлечение zip с защитой от traversal, symlink и resource exhaustion |

### Cache invalidation

После validation/dependency guards, но до первой файловой/state мутации, `LifecycleRegistryInvalidator` удаляет `bootstrap/cache/modules.php` через `ModuleRegistryCache::forget()` и сбрасывает in-memory registry через `ModuleRegistry::reset()`. Ошибка удаления cache завершает операцию до commit boundary, поэтому module bytes и `state.json` остаются неизменными. Если последующая мутация откатится, отсутствие cache безопасно: следующий registry access выполнит fresh scan.

Lifecycle операции захватывают locks в фиксированном порядке `registry -> module operation -> state document -> atomic write`. `modules:optimize`/`modules:optimize-clear` используют тот же registry lock, поэтому cache нельзя пересобрать внутри mutation window. Feature writes используют module-operation lock; lifecycle/feature/optimize contention завершается типизированным `ModuleMutationLockedException`, а короткие state/atomic critical sections ожидают освобождения lock.

### Source staging

Install и update валидируют source ДО копирования файлов. `ModuleSourcePreparer` читает `module.json` из source через `ManifestDocumentReader`, прогоняет через `ManifestValidatorInterface` и возвращает `PreparedSource`. `ModuleManifestRepository::load()` не используется для source paths вне `app_path()`.

`.zip` source не должен содержать `state.json`. Такой source отклоняется, потому что state принадлежит приватному storage host-приложения и переносится отдельными lifecycle boundaries.

До создания staging target `ZipExtractor` проверяет число entries, валидность ZIP metadata, individual/total uncompressed size и compression ratio. Defaults и настройка `modules.archive.*` описаны в [configuration](configuration.md#archive-limits).

### Provenance

Scaffold, install и update фиксируют происхождение модуля в `state.json` через `ModuleOrigin` VO (секция `source`): scaffold пишет `kind = local` без checksum, install/update — `kind = zip` с `installed_version` и sha256 `checksum` архива. Инвариант `kind ↔ checksum` выражен kind-driven через `ModuleOriginKind::requiresChecksum()` и проверяется при чтении state. Provenance не влияет на loader pipeline или registry cache.

### Миграции и rollback

Lifecycle-команды не запускают и не откатывают миграции автоматически. `modules:install` напоминает про `php artisan migrate` после установки. `modules:remove` напоминает про `php artisan migrate:rollback` до удаления. `MigrationLoader` подхватывает миграции модуля на следующем boot.

## Dependency rules

- `Contracts` задают public boundaries и не должны зависеть от implementations.
- `Manifest` владеет parsing, validation, value objects, repository, registry orchestration и feature API.
- `Registry` владеет directory scan и production cache format.
- `Loaders` зависят от contracts, `Manifest\VO\Module`, `ModuleLayout` и Laravel services.
- `Application/UseCases` → `Contracts + Manifest\VO + Application/Support + Application/DTOs + Support`.
- `Application/Support` → `Contracts + Manifest\VO + Support + Registry`.
- `Application/DTOs` → `∅` (value objects без зависимостей).
- `Application` не зависит от `Loaders`, `Providers`, `MoonShine`.
- `Console/Commands` → `Application/UseCases + Contracts`.
- `Contracts` могут зависеть от typed data: `Manifest\VO\Module`, `Loaders\VO\LoadReport`/`PipelineRunSummary`, `Application\Enums\LifecycleOperation` — это значения, не реализации.
- `Support\Logging` (диагностический adapter) зависит от `Contracts + Psr\Log + Loaders\VO + Application\Enums` — допустимое cross-cutting направление для `Support`.
- Optional integrations должны оставаться guarded и optional.
- Runtime code в `src/` остаётся DI-first, без Laravel facades и без global logging helpers (`Log::*`, `logger()`, `info()`). Инъецированный `ModuleDiagnosticsInterface` (обёртка над `Psr\Log\LoggerInterface`) — единственный sanctioned путь логирования.

## Diagnostic logging

Core зависит от `ModuleDiagnosticsInterface`; adapter выбирается через
`modules.logging.enabled`, а default-реализация остаётся silent null object.
События, уровни и whitelist context принадлежат [Logging](logging.md).

## See Also

- [Manifest](manifest.md) - manifest validation и write boundary.
- [Loaders](loaders.md) - loader contract и default pipeline.
- [Logging](logging.md) - каталог диагностических событий.
