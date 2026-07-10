# Laravel Modules

## Назначение

`ewk/laravel-modules` — Laravel-пакет для manifest-driven модульной архитектуры без собственной БД. Он обнаруживает модули в директориях host-приложения, проверяет их manifest, сортирует по зависимостям и загружает через расширяемый loader pipeline.

Пакет рассчитан на приложения, где состав модулей различается между инсталляциями, а код и декларативное описание модуля должны поставляться отдельно от изменяемого состояния конкретного host-приложения.

## Реализованный срез

- Типизированный manifest layer, filesystem discovery, dependency-aware registry и production cache.
- Immutable `module.json` для metadata и feature schema; mutable `state.json` для enabled-state, timestamps, feature values и source provenance.
- 15 convention-based loaders для config, providers, migrations, factories, translations, views, Blade components, listeners, observers, policies, commands, middleware и routes.
- Scoped runtime API `FeatureRepositoryInterface`, который читает актуальные values из `state.json`, а не из production cache.
- Lifecycle UseCase-классы и Artisan-команды для scaffold, install, update, remove, enable, disable, list и optimize flows.
- Module-aware режим native Laravel generators (`make:* --module`) и генераторы `make:use-case`, `make:action`, `make:query`, `make:dto`, `make:vo`.
- Поставляемые Agent Skills и команда `modules:ai-install`.
- Opt-in диагностика discovery, cache, pipeline и lifecycle через PSR-3.
- Optional integrations: Inertia routes и MoonShine 4. MoonShine bridge явно регистрирует resources/pages enabled-модулей; полный пакет `moonshine/moonshine` дополнительно включает admin UI управления модулями.
- Lifecycle mutations защищены lock ordering, atomic writes, source validation, archive limits и rollback boundaries.

Точный CLI-контракт и список генераторов находятся в `docs/cli.md`, loader semantics — в `docs/loaders.md`, MoonShine integration — в `docs/moonshine.md`.

## Границы продукта

Текущий runtime не реализует:

- lifecycle events (`ModuleInstalled`, `ModuleEnabled` и аналогичные);
- marketplace delivery, remote fetch, signatures и integrity verification;
- install/update через zip-upload в MoonShine UI.

Эти возможности относятся к `.ai-factory/ROADMAP.md` и не должны описываться как доступные.

## Основные контракты

- Каждый модуль содержит `module.json` с `schema_version`, `meta` и `settings.schema`. Полный формат и примеры принадлежат `docs/manifest.md`.
- Runtime state хранится в `storage/app/private/modules/{name}/state.json`. Source-модуль не должен поставлять собственный `state.json`.
- Отсутствующий `state.json` означает default disabled state; модуль виден registry, но loaders к нему не применяются.
- `meta.dependencies` использует Composer SemVer constraints; registry возвращает модули в топологическом порядке.
- `modules:optimize` кеширует manifest descriptors и load order. Enabled-state и feature values в cache не входят и читаются из `state.json`.
- `module.json` записывается только через `ModuleManifestRepositoryInterface`, mutable state — через `ModuleStateRepositoryInterface`.

Подробности разделены по владельцам: manifest/state — `docs/manifest.md`, runtime flow — `docs/architecture.md`, feature API — `docs/feature-toggles.md`, deployment cache boundary — `docs/deployment.md`.

## Технологический стек

- PHP 8.3+, Laravel 12/13.
- `composer/semver`, `psr/log`, `ext-mbstring`, `ext-zip`.
- Optional: MoonShine 4, Inertia Laravel 3.
- Pest 3/4 и Pest Arch 3/4; PHPUnit 11/12, Orchestra Testbench 10/11, Mockery.
- PHPStan 2 + Larastan 3, Rector 2, PHP-CS-Fixer; целевой стиль — PER Coding Style 3.0.

Версии зависимостей определяются `composer.json`; этот раздел описывает только поддерживаемые major-линейки.

## Архитектурные свойства

- DI-first: runtime-код не зависит от Laravel facades и глобального mutable state.
- Octane-safe: request-local feature cache живёт в scoped binding; worker-level registry не сохраняет mutable feature values.
- Fail-open loader pipeline: ошибка отдельного loader диагностируется и не останавливает остальные loaders.
- Детерминированность: dependencies, schemas, discovered classes и cache payload сортируются там, где порядок влияет на результат.
- Расширяемость: дополнительные loaders реализуют `LoaderInterface` и регистрируются через container tag.

Dependency rules, service lifetimes и mutation flow принадлежат `.ai-factory/ARCHITECTURE.md`; эксплуатационные детали — `docs/architecture.md`, `docs/logging.md` и `docs/octane.md`.

## Документация

- `README.md` — краткая landing page и quick start.
- `docs/getting-started.md`, `docs/configuration.md`, `docs/deployment.md` — установка и эксплуатация.
- `docs/manifest.md`, `docs/module-structure.md`, `docs/feature-toggles.md` — публичные контракты модуля.
- `docs/architecture.md`, `docs/loaders.md`, `docs/logging.md`, `docs/octane.md` — runtime internals и extension points.
- `docs/cli.md`, `docs/moonshine.md`, `docs/ai-skills.md` — пользовательские инструменты и integrations.
- `docs/contributing.md` — разработка, quality gates и PR requirements.
