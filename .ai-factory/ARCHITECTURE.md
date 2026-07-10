# Архитектура `ewk/laravel-modules`

> Архитектурные решения для разработки пакета: границы слоёв, направления зависимостей, runtime flow и service lifetimes. Продуктовый срез принадлежит `.ai-factory/DESCRIPTION.md`, карта проекта — `AGENTS.md`, пользовательские runtime-контракты — `docs/`.

## Обзор

**Паттерн:** слоистая package architecture с ports/adapters, registry snapshot и loader pipeline, адаптированная к Laravel.

Это адаптированная к Laravel-пакету архитектура: `Contracts` задаёт порты, `Application` оркестрирует lifecycle use cases, а filesystem, Laravel и optional integrations остаются во внешних adapters. Отдельного domain layer нет, потому что пакет управляет инфраструктурным lifecycle модулей, а не моделирует бизнес-домен host-приложения.

Ключевой выбор — разделение поставляемого описания модуля и состояния конкретной инсталляции. Immutable descriptor хранится в `module.json`, mutable state — вне source-модуля в `storage/app/private/modules/{name}/state.json`. Registry cache ускоряет discovery, но не становится источником mutable state.

## Обоснование

- **Тип проекта:** переиспользуемый Laravel-пакет без собственной БД.
- **Стек:** PHP 8.3+, Laravel 12/13; MoonShine и Inertia опциональны.
- **Главный фактор:** runtime должен расширяться через контракты и работать одинаково в обычном PHP runtime и long-lived workers.
- **Компромисс:** технические слои отражают реальные точки расширения Laravel лучше, чем искусственные bounded contexts или отдельный domain layer.

## Слои

| Слой | Ответственность |
|------|-----------------|
| `Contracts` | Публичные порты пакета; не импортируют реализации. |
| `Application` | Lifecycle/optimize use cases, DTO и orchestration без UI-логики. |
| `Manifest` | Parser/VO, manifest и state repositories, registry-facing API и feature settings. |
| `Registry` | Filesystem discovery, immutable snapshot и production cache. |
| `Loaders` | Convention-based adapters, применяемые к enabled-модулям. |
| `Console` | Тонкие Artisan adapters и module-aware generators. |
| `MoonShine` | Опциональный UI/bridge adapter. |
| `Support` | Общая инфраструктура: paths, locks, atomic IO, sorting и diagnostics. |
| `Providers` | Composition root: bindings, tags, hooks и optional wiring. |

## Структура

```text
src/
├── Application/{DTOs,Enums,Support,UseCases}/
├── Console/{Commands,Concerns}/
├── Contracts/
├── Exceptions/
├── Loaders/{Pipeline,VO}/
├── Manifest/{Enums,Parsing,VO}/
├── MoonShine/
├── Providers/
├── Registry/VO/
└── Support/Logging/
```

Полная навигационная карта и ключевые точки входа находятся в `AGENTS.md`. Новую директорию верхнего уровня добавляй только для самостоятельной ответственности, которую нельзя ясно разместить в существующем слое.

## Организация кода

- Новый код размещается по ответственности в существующих технических слоях.
- Изменение существующего flow не требует структурного рефакторинга несвязанного кода.
- Commands, UI и framework integrations взаимодействуют с core через контракты и use cases, а concrete implementations связываются в providers.

## Правила зависимостей

Разрешённые направления:

- `Providers ->` все runtime-слои: provider является composition root.
- `Console/Commands -> Application/UseCases + Contracts`; generators также могут использовать typed manifest VO и `Support`.
- `Application -> Contracts + typed VO/enums + Application/Support + Support + Registry`.
- `Manifest -> Contracts + typed Manifest/Registry VO + Parsing + Support + Registry`.
- `Registry -> Contracts + Manifest/VO + Registry/VO + Support`.
- `Loaders -> Contracts + Manifest/VO/Module + Loaders/VO + Support + Laravel abstractions`.
- `Support -> Laravel abstractions` только в infrastructure adapters; зависимость от typed VO допустима для узких утилит.
- `Contracts -> typed VO/enums` допустимо; зависимости от concrete services запрещены.

Запрещено:

- `Application -> Loaders | Providers | MoonShine`.
- `Manifest -> concrete Loaders`.
- `Support -> Providers | Console`.
- Взаимные зависимости слоёв и обращение к concrete persistence из commands/UI.
- Laravel facades, global runtime helpers, mutable static state и debug/termination calls в `src/`.
- Превращать MoonShine или Inertia в обязательную runtime dependency.

Архитектурные тесты должны закреплять правила, которые можно выразить автоматически; каноническая точка входа — `tests/Architecture/ArchitectureTest.php`.

## Взаимодействие слоёв

### Bootstrap и loading

```text
ModuleLoaderServiceProvider
  -> регистрирует ports/adapters и tagged loaders
  -> ModuleRegistry получает snapshot
  -> ModuleLoaderPipeline сортирует loaders по priority
  -> каждый loader обрабатывает enabled-модули в dependency order
```

Provider выполняет только wiring. Loader applicability определяется наличием ожидаемых файлов, а не флагами в manifest. Ошибка одного loader диагностируется и не останавливает обработку остальных loaders и модулей. Детальные conventions и priorities принадлежат `docs/loaders.md`.

### Registry и cache

```text
ModuleRegistry
  -> in-memory snapshot, если уже загружен
  -> production cache, если он существует
  -> fresh filesystem snapshot в остальных случаях
```

Snapshot содержит детерминированный dependency order и lookup по имени. Production cache хранит manifest descriptors и load order, но не `state` и не `settings.values`; mutable данные дочитываются из `state.json`. Формат cache и deployment flow принадлежат `docs/architecture.md` и `docs/deployment.md`.

### Lifecycle Mutation

```text
Command или UI adapter
  -> Application UseCase
  -> validation + ordered locks
  -> manifest/state repository + atomic filesystem operation
  -> cache invalidation + registry reset
```

Commands и MoonShine не реализуют lifecycle самостоятельно. Use case валидирует source и зависимости до необратимой замены файлов, пишет через repositories/shared writers и сохраняет rollback boundary. Успешная мутация инвалидирует persistent cache и in-memory snapshot.

## Границы данных

- `module.json` — immutable descriptor; его формат и примеры принадлежат `docs/manifest.md`.
- `state.json` — mutable enabled-state, timestamps, explicit feature values и source provenance.
- `ModuleManifestRepositoryInterface` — единственная граница записи manifest.
- `ModuleStateRepositoryInterface` — единственная граница записи state.
- Source-модуль не поставляет `state.json`; state принадлежит host-инсталляции.
- Defaults остаются в feature schema, в state хранятся только explicit values.
- Registry cache никогда не становится источником актуальных feature values.

## Service lifetimes и runtime safety

- `FeatureRepositoryInterface` — scoped: request-local cache не переживает запрос.
- Registry может держать lazy snapshot в singleton, потому что snapshot не содержит mutable feature values.
- Остальные singleton services stateless либо хранят только immutable runtime configuration.
- Lifecycle mutation всегда сбрасывает persistent registry cache и in-memory snapshot.
- Filesystem writes проходят через shared atomic writers; порядок locks должен быть единым для всех lifecycle flows.
- Diagnostics выключена по умолчанию и доступна только через инъецированный `ModuleDiagnosticsInterface`; context не содержит secrets или feature values.
- Optional adapters регистрируются только после проверки наличия соответствующих contracts/classes.

Подробности long-lived workers и диагностики принадлежат `docs/octane.md` и `docs/logging.md`.

## Примеры

Use case зависит от порта, а не от concrete repository:

```php
final readonly class EnableModuleUseCase
{
    public function __construct(
        private ModuleStateRepositoryInterface $states,
    ) {}
}
```

Composition root связывает порт с adapter:

```php
$app->singleton(
    ModuleStateRepositoryInterface::class,
    ModuleStateRepository::class,
);
```

## Ключевые принципы

1. **Контракты прежде реализаций.** Commands, UI и use cases зависят от ports и typed data.
2. **Descriptor отдельно от state.** Поставляемый код не содержит состояние host-инсталляции.
3. **Cache не меняет семантику.** Optimized и filesystem registry дают одинаковый порядок, mutable state всегда fresh.
4. **Composition root знает реализации.** Framework wiring сосредоточен в providers.
5. **Опциональность реальна.** Интеграции не протекают в обязательное ядро.
6. **Мутации атомарны.** Validation, locks, rollback и invalidation образуют единый lifecycle boundary.

## Anti-patterns

- Прямой `file_put_contents()` для manifest/state или обход соответствующего repository.
- Business/lifecycle orchestration в Artisan command, MoonShine page или resource.
- Cache payload со state или feature values.
- Новый manifest-флаг для loader, чья применимость уже выражается структурой модуля.
- Concrete runtime dependency внутри `Contracts` или optional package внутри core layer.
- Request-specific данные в singleton/static property.
- Копирование manifest schema, loader table или CLI reference сюда вместо ссылки на канонический документ.
