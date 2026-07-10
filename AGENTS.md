# AGENTS.md

> Краткая карта проекта для AI-агентов. Продуктовый контракт находится в `.ai-factory/DESCRIPTION.md`, архитектурные решения — в `.ai-factory/ARCHITECTURE.md`. Обновляй этот файл только при существенном изменении структуры или ключевых точек входа.

## Обзор проекта

`ewk/laravel-modules` — manifest-driven Laravel-пакет для discovery, dependency-aware loading, lifecycle management и runtime feature settings модулей без собственной БД.

Не смешивай реализованный runtime с roadmap: lifecycle events, marketplace/signatures, remote fetch и zip-upload в admin UI ещё не реализованы. Актуальные границы перечислены в `.ai-factory/DESCRIPTION.md` и `.ai-factory/ROADMAP.md`.

## Технологический стек

- PHP 8.3+, Laravel 12/13.
- Optional integrations: MoonShine 4 и Inertia Laravel 3.
- Pest/Pest Arch, PHPUnit, Orchestra Testbench, Mockery.
- PHPStan + Larastan, Rector, PHP-CS-Fixer; PER Coding Style 3.0.
- Immutable manifest в `module.json`; mutable state в `storage/app/private/modules/{name}/state.json`.

Точные dependency constraints и scripts смотри в `composer.json`.

## Структура проекта

```text
.
├── src/
│   ├── Application/          # lifecycle/optimize UseCases, DTO, enums и support
│   ├── Console/              # Artisan commands, module-aware и architecture generators
│   ├── Contracts/            # публичные интерфейсы пакета
│   ├── Exceptions/           # типизированные исключения
│   ├── Loaders/              # loader implementations, pipeline и result VO
│   ├── Manifest/             # manifest/state repositories, parsers, registry-facing VO
│   ├── MoonShine/            # optional bridge и package-level admin UI
│   ├── Providers/            # Laravel service providers
│   ├── Registry/             # filesystem snapshot и production cache
│   └── Support/              # paths, locks, atomic IO, sorting, logging
├── config/modules.php        # directories, archive limits, MoonShine, logging, routes
├── lang/                     # переводы package-level MoonShine UI
├── resources/ai/skills/      # Agent Skills, устанавливаемые modules:ai-install
├── stubs/                    # templates генераторов
├── tests/                    # Architecture, Unit, Feature, Fixtures, Support
├── docs/                     # пользовательская и эксплуатационная документация
├── .ai-factory/              # description, architecture, roadmap, plans и rules
├── .agents/                  # project-local Agent Skills
├── .codex/                   # Codex agents и skills
├── .claude/                  # Claude agents и skills
└── composer.json             # зависимости, autoload и quality scripts
```

## Ключевые точки входа

| Файл | Назначение |
|------|------------|
| `src/Providers/ModuleLoaderServiceProvider.php` | DI bindings, default loaders, optional integrations, optimizer hooks |
| `src/Loaders/Pipeline/ModuleLoaderPipeline.php` | Запуск loaders для enabled-модулей и изоляция ошибок |
| `src/Manifest/ModuleRegistry.php` | Registry lookup и выбор cache/filesystem source |
| `src/Registry/ModuleRegistrySnapshotBuilder.php` | Fresh filesystem scan и построение snapshot |
| `src/Registry/ModuleRegistryCache.php` | Формат `bootstrap/cache/modules.php` |
| `src/Manifest/ModuleManifestRepository.php` | Чтение и запись immutable `module.json` |
| `src/Manifest/ModuleStateRepository.php` | Чтение и запись mutable `state.json` |
| `src/Manifest/FeatureRepository.php` | Scoped runtime API feature settings |
| `src/Application/UseCases/` | Lifecycle и optimize orchestration |
| `src/MoonShine/MoonShineModuleAutoloader.php` | Регистрация resources/pages enabled-модулей |
| `src/MoonShine/Resources/ModulesResource.php` | Optional package-level MoonShine admin UI |
| `config/modules.php` | Публичный runtime config |
| `tests/Architecture/ArchitectureTest.php` | Архитектурные инварианты |

## Документация

| Документ | Путь | Назначение |
|----------|------|------------|
| README | `README.md` | Landing и quick start |
| Getting Started | `docs/getting-started.md` | Установка и первая проверка |
| Module Structure | `docs/module-structure.md` | Layout модулей |
| Manifest | `docs/manifest.md` | Контракт manifest и state |
| Configuration | `docs/configuration.md` | Runtime config |
| MoonShine | `docs/moonshine.md` | Optional admin UI |
| Architecture | `docs/architecture.md` | Runtime flow и boundaries |
| Loaders | `docs/loaders.md` | Loader reference |
| Feature Toggles | `docs/feature-toggles.md` | Runtime settings API |
| Logging | `docs/logging.md` | Диагностические события |
| Octane | `docs/octane.md` | Worker lifecycle |
| Deployment | `docs/deployment.md` | Production cache order |
| CLI | `docs/cli.md` | Artisan commands |
| AI Skills | `docs/ai-skills.md` | Bundled Agent Skills |
| Contributing | `docs/contributing.md` | Quality gates |

Не копируй подробный контракт между страницами: оставляй краткое резюме и ссылку на канонический файл области.

## AI-контекст

| Файл | Владелец содержания |
|------|---------------------|
| `AGENTS.md` | Навигация и ключевые точки входа |
| `.ai-factory/DESCRIPTION.md` | Назначение, реализованный срез и границы продукта |
| `.ai-factory/ARCHITECTURE.md` | Архитектурные решения, dependency rules и runtime flow |
| `.ai-factory/ROADMAP.md` | Будущие и завершённые milestones |
| `.ai-factory/config.yaml` | Настройки AI Factory и пути артефактов |
| `.ai-factory/rules/*.md` | Проектные правила; изменяются через `$aif-rules` |

## Правила для агентов

- Декомпозируй shell-команды, если результат каждой нужно проверить: сначала `git checkout main`, затем отдельно `git pull origin main`.
- Не изменяй `.ai-factory/rules/*` без явного запроса; используй `$aif-rules`.
- Для новых PHP-файлов в `src/`, `tests/` и `stubs/` обязателен `declare(strict_types=1);`.
- В `src/` не используй Laravel facades, глобальные helpers для runtime-логики или debug/termination calls (`dd`, `dump`, `var_dump`, `print_r`, `exit`, `die`).
- `module.json` записывай только через `ModuleManifestRepository`; mutable state — через `ModuleStateRepository`. Не используй прямой `file_put_contents`.
- Если менялся PHP-код, runtime/tooling config или тесты, перед PR/коммитом отдельно запускай `composer format`, `composer phpstan`, `composer test`; для review — `composer format:dry` и `composer rector:dry`. Для documentation-only изменений эти Composer-проверки не требуются.
- PR title пиши на английском в Conventional Commits формате; остальные секции PR-шаблона — на русском.
