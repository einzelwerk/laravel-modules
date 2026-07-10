[← CLI](cli.md) · [Back to README](../README.md) · [Contributing →](contributing.md)

# AI Skills

Пакет поставляет набор Agent Skills — компактных инструкций для AI-агентов (Claude Code, Codex и других), которые учат агента корректно работать с модульной архитектурой `ewk/laravel-modules` в host-приложении: scaffold модулей, контракты `module.json`/`state.json`, feature toggles, lifecycle и расширение loader pipeline.

## Что поставляется

Скиллы лежат в пакете под `resources/ai/skills/` и устанавливаются командой [`modules:ai-install`](cli.md#ai-agent-skills). Все имена namespaced — префикс `laravel-modules-`.

| Skill | Когда агент его подгружает |
|-------|----------------------------|
| `laravel-modules-create-module` | Создание нового модуля: `make:module`, компоненты `--with`, runtime-конвенции, routing types, зависимости и per-module MoonShine paths |
| `laravel-modules-architecture` | Размещение кода и генераторы `make:use-case/action/query/dto/vo`; layered house style как рекомендация, а не runtime-требование |
| `laravel-modules-manifest-state` | Работа с `module.json` и `state.json`: разрешённые/запрещённые ключи, двухфайловая модель, source provenance |
| `laravel-modules-feature-toggles` | Чтение и запись фичетоглов: `settings.schema`, `FeatureRepositoryInterface`, write boundary и freshness |
| `laravel-modules-lifecycle` | UseCase/CLI/MoonShine lifecycle, dependency guards, cache/deployment и Octane reload |
| `laravel-modules-extend-loader-pipeline` | Собственный `LoaderInterface`: `LoadReport`, skip/failure semantics, priority, container tag и тестирование |

## Формат

Используется открытый стандарт [Agent Skills](https://agentskills.io): каждый скилл — директория `{skill-name}/SKILL.md` с YAML frontmatter (`name`, `description`). Поле `description` — триггер: по нему агент решает, когда подгрузить скилл в контекст. Формат един для всех агентов, поэтому установка — простое копирование без трансформаций.

## Установка

```bash
php artisan modules:ai-install
```

Команда копирует скиллы в директории, которые читают агенты:

| Агент | Директория |
|-------|------------|
| Claude Code | `.claude/skills/` |
| Codex | `.codex/skills/` |
| Универсальная конвенция (Codex и растущий список агентов) | `.agents/skills/` |

Выбор целей — опцией `--agent=claude|codex|agents` (можно несколько), интерактивным multiselect или, в `--no-interaction`-режиме, все цели сразу. Детали поведения — в [CLI](cli.md#ai-agent-skills).

## Обновление после composer update

Установленные скиллы — копия из vendor-директории на момент запуска команды; автоматически они не обновляются. После обновления пакета повторите установку:

```bash
composer update ewk/laravel-modules
php artisan modules:ai-install
```

Повторный запуск перезаписывает только директории `laravel-modules-*` — это артефакт пакета, как published config. Ваши собственные скиллы и другие файлы в `.claude/skills/` и аналогичных директориях не затрагиваются.

## Коммитить или игнорировать?

Оба подхода рабочие:

- **Коммитить** (рекомендуется) — скиллы доступны всей команде и CI сразу после `git clone`, без дополнительного шага установки. Diff после `modules:ai-install` показывает, что изменилось между версиями пакета.
- **Игнорировать** — добавьте директории в `.gitignore` и запускайте `modules:ai-install` после `composer install/update` (например, в composer scripts). Подходит, если вы не хотите хранить vendor-артефакты в репозитории.

Выбор не влияет на runtime пакета: скиллы читают только AI-агенты.

## See Also

- [CLI](cli.md) - команда `modules:ai-install` и остальные Artisan-команды.
- [Architecture](architecture.md) - архитектура, которой скиллы учат агентов.
- [Manifest](manifest.md) - канонический контракт manifest и state.
