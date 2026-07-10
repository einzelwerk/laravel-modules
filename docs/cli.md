[← Deployment](deployment.md) · [Back to README](../README.md) · [AI Skills →](ai-skills.md)

# CLI

Пакет реализует production cache, lifecycle management, scaffolding и module-aware генераторы.

## Реализованные команды

| Command | Description |
|---------|-------------|
| `modules:optimize` | Собирает `bootstrap/cache/modules.php` |
| `modules:optimize-clear` | Удаляет cached module registry |
| `make:module` | Создаёт структуру нового модуля (опционально component-driven через `--with`) |
| `modules:enable` | Включает модуль с проверкой зависимостей |
| `modules:disable` | Отключает модуль с проверкой reverse dependencies |
| `modules:list` | Показывает таблицу зарегистрированных модулей |
| `modules:install` | Устанавливает модуль из zip-архива |
| `modules:update` | Обновляет модуль с backup и merge settings values |
| `modules:remove` | Удаляет модуль с backup или без |
| `modules:ai-install` | Копирует поставляемые AI agent skills в директории скиллов host-приложения |
| `make:*` с `--module` | Module-aware режим native Laravel-генераторов, включая `make:test` (см. [Module-aware генераторы](#module-aware-генераторы)) |
| `make:use-case` / `make:action` / `make:query` / `make:dto` / `make:vo` | Архитектурные генераторы пакета |

## Build cache

```bash
php artisan modules:optimize
```

Expected output включает:

```text
Caching module registry...

  Cache path ........... bootstrap/cache/modules.php
  Modules cached ......................... 3
  Enabled ................................ 2
  Disabled ............................... 1

Module registry cached successfully.
```

Команда сканирует configured module directories, валидирует manifests, резолвит
namespaces, сортирует modules и пишет cache payload.

Дополнительные сигналы:

- Если state root (`modules.paths.state`) отсутствует или все обнаруженные
  модули disabled, команда выводит предупреждение — типичный маркер «optimize
  выполняется до монтирования тома» (см. [Deployment](deployment.md)).
- Ошибка записи кеша пробрасывается исключением и фейлит в том числе общий
  `php artisan optimize` — битый кеш не проходит в прод молча.

## Clear cache

```bash
php artisan modules:optimize-clear
```

Expected output при наличии cache:

```text
Clearing cached module registry...
Module registry cache cleared.
```

Expected output, если cache нет:

```text
Clearing cached module registry...
No cache to clear.
```

## Laravel optimizer hooks

Service provider подключает команды к Laravel optimizer flow:

| Laravel command | Module command |
|-----------------|----------------|
| `php artisan optimize` | `modules:optimize` |
| `php artisan optimize:clear` | `modules:optimize-clear` |

> Внутри `php artisan optimize` задача `route:cache` выполняется **до**
> `modules:optimize`, поэтому запускать `optimize` можно только когда state
> модулей уже доступен (в Docker — после монтирования тома). Порядок деплоя и
> симптом «все модульные роуты 404» описаны в [Deployment](deployment.md).

## Scaffold

```bash
php artisan make:module blog
php artisan make:module user_auth --disabled
php artisan make:module payments --kind=integration --group=billing
php artisan make:module analytics --directory=app/Integrations --overwrite
```

`make:module` создаёт директорию модуля с `module.json`, `state.json`, ServiceProvider stub и базовые поддиректории. Опции:

| Опция | Назначение |
|-------|------------|
| `--kind` | `ModuleKind`: `module`, `subsystem`, `integration`. По умолчанию infer'ится из target root (`Modules→module`, `Integrations→integration`, `Subsystems→subsystem`) |
| `--group` | Логическая группа в kebab-case (`meta.group`); невалидное значение → ошибка с указанием имени модуля и группы |
| `--directory` | Target root из configured `modules.paths.directories` |
| `--disabled` | Создать модуль в отключённом состоянии |
| `--overwrite` | Перезаписать существующий модуль в той же target-директории |
| `--with` | Component-driven скелет: CSV из `application`, `config`, `console`, `database`, `domain`, `http`, `routes`, `views`. Создаётся только выбранное плюс обязательные root/Providers. Неизвестное значение → fail-fast до создания директории; пустой `--with=` → только обязательное |

Без `--with` интерактивный запуск показывает multiselect «что создать?», а `--no-interaction` оставляет текущий минимальный скелет (Config, Console/Commands, Database/Factories, Database/Migrations, Domain/Models, Http/Middleware, Providers, Routes). Scaffold записывает в `state.json` provenance `source.kind = local` (без checksum) и никогда не пишет mutable state в `module.json`.

## Enable / Disable / List

```bash
php artisan modules:enable blog
php artisan modules:disable blog
php artisan modules:list
php artisan modules:list --enabled
php artisan modules:list --disabled
php artisan modules:list --kind=integration
php artisan modules:list --group=billing
```

`modules:enable` проверяет зависимости через `TopologicalSorter` перед включением. `modules:disable` запрещает отключение, если enabled-модули зависят от целевого. Обе команды модифицируют только `state.json`, не трогая `module.json`.

`modules:list` печатает колонки Name, Kind, Group, Display Name, Version, Enabled, Path. Колонка Group рендерится как `"Label (code)"` при наличии маппинга в `modules.groups`, иначе — голый код (пусто для модуля без группы). Фильтры `--kind` и `--group` сужают список по коду; `--enabled` и `--disabled` нельзя комбинировать. Невалидный формат `--group` (не segment kebab-case) падает с явной ошибкой ещё до запроса registry, а валидная группа без совпадений даёт сообщение `No modules found in group [<group>].` вместо общего пустого результата.

## Install

```bash
php artisan modules:install /path/to/module.zip
php artisan modules:install /path/to/module.zip --disabled
php artisan modules:install /path/to/module.zip --directory=app/OtherModules
```

Модуль валидируется до копирования файлов. Команда создаёт `module.json` в target директории и `state.json` в state-хранилище, фиксируя provenance: `source.kind = zip`, `installed_version` и `checksum` архива. `--directory` позволяет указать целевой configured root. Если запись manifest или state падает после копирования, target директория и state автоматически откатываются. После установки нужно запустить `php artisan migrate`.

> `checksum` — это provenance-запись sha256 архива в момент чтения, а не проверка целостности. Команда не сверяет архив с ожидаемым digest или подписью; integrity verification и signature flow относятся к roadmap, а не к текущему runtime.

## Update

```bash
php artisan modules:update blog /path/to/blog-v2.zip
php artisan modules:update blog /path/to/blog-v2.zip --force
```

Update использует Laravel `ConfirmableTrait`; в production окружении добавляйте `--force`. Команда бэкапит текущую директорию, заменяет файлы и мержит `settings.values` в `state.json`: сохраняются explicit values для ключей, которые остались в новой schema. Пропущенные values выводятся с указанием причины (removed from schema / invalid value). Provenance перезаписывается: `source.kind = zip`, новый `installed_version` и `checksum`. Если запись manifest или state падает после замены, модуль автоматически восстанавливается из backup.

## Remove

```bash
php artisan modules:remove blog
php artisan modules:remove blog --force
php artisan modules:remove blog --delete-permanently
php artisan modules:remove blog --force --delete-permanently
```

`modules:remove` тоже использует Laravel `ConfirmableTrait`; в production окружении добавляйте `--force`. Без `--delete-permanently` модуль перемещается в `config('modules.paths.backup')`, а `state.json` копируется в backup и удаляется из state root. С `--delete-permanently` сначала удаляется `state.json`, затем директория модуля; если удаление state не удалось, директория остаётся intact. Remove запрещён, если другие installed модули зависят от удаляемого. Миграции не откатываются автоматически.

## AI agent skills

```bash
php artisan modules:ai-install
php artisan modules:ai-install --agent=claude
php artisan modules:ai-install --agent=claude --agent=agents
```

Копирует поставляемые с пакетом Agent Skills (формат `{skill-name}/SKILL.md`) в директории скиллов host-приложения. Цели `--agent`:

| Значение | Директория |
|----------|------------|
| `claude` | `.claude/skills/` |
| `codex` | `.codex/skills/` |
| `agents` | `.agents/skills/` |

Без `--agent` интерактивный запуск показывает multiselect со всеми целями, предвыбранными по умолчанию; `--no-interaction` устанавливает во все цели. Невалидное значение `--agent` завершает команду с ошибкой до каких-либо файловых операций. Повторный запуск перезаписывает только namespaced-директории `laravel-modules-*` (артефакт пакета) и не трогает остальное содержимое целевых директорий. Состав и формат скиллов — в [AI Skills](ai-skills.md).

## Module-aware генераторы

Опция `--module=<name>` добавляется к native Laravel-генераторам прозрачно: имя и signature команды не меняются, без `--module` поведение байт-в-байт совпадает с host. Имя модуля резолвится через registry-контракт и нечувствительно к регистру (`--module=blog` = `--module=Blog`); неизвестный модуль завершает команду failure-кодом, не создавая partial-файлов. Поскольку модули лежат под `app/`, наследованный `getPath()` привязан к `app_path()`, а корневой namespace берётся из PSR-4-маппинга `composer.json` (через `rootNamespace()`) — обычно это `App\`, но не-`App\` корень тоже работает; файл автоматически попадает внутрь модуля.

```bash
php artisan make:model Post --module=blog -mfs
php artisan make:controller PostController --module=blog --model=Post --requests
php artisan make:mail Digest --module=blog --markdown=mail.digest
php artisan make:component Alert --module=blog
php artisan make:test CreatePostTest --module=blog --phpunit
php artisan make:test MoneyTest --module=blog --unit --pest
```

Поддерживаемые native-команды и их «дом» внутри модуля (23 команды с явным размещением):

| Команда | Размещение в модуле |
|---------|---------------------|
| `make:model` | `Domain/Models` |
| `make:controller` | `Http/Controllers` |
| `make:request` | `Http/Requests` |
| `make:resource` | `Http/Resources` |
| `make:middleware` | `Http/Middleware` |
| `make:event` | `Domain/Events` |
| `make:listener` | `Domain/Listeners` |
| `make:observer` | `Domain/Observers` |
| `make:policy` | `Domain/Policies` |
| `make:job` | `Jobs` |
| `make:mail` | `Mail` (+ Blade в `Resources/views`) |
| `make:notification` | `Notifications` |
| `make:command` | `Console/Commands` |
| `make:rule` | `Rules` |
| `make:cast` | `Casts` |
| `make:channel` | `Broadcasting` |
| `make:provider` | `Providers` |
| `make:exception` | `Exceptions` |
| `make:component` | `View/Components` (+ Blade в `Resources/views/components`) |
| `make:factory` | `Database/Factories` |
| `make:seeder` | `Database/Seeders` |
| `make:migration` | `Database/Migrations` (через native `--path`) |
| `make:test` | `Tests/Feature` или `Tests/Unit` с `--unit` |

Под-генераторы наследуют `--module`: `make:model -mfs --module=blog` создаёт model, migration, factory и seeder только внутри модуля, а сгенерированная model ссылается на module factory namespace. `make:controller --requests` кладёт form requests в `Http/Requests` модуля. Matching-test опции (`--test`, `--pest`, `--phpunit`) других генераторов пока отклоняются fail-fast, чтобы не создать тест в неверном месте; у `make:test --module` опции `--pest` и `--phpunit` штатно выбирают формат теста.

`make:test --module=blog` хранит тест вместе с кодом модуля и сохраняет native Laravel semantics: feature test создаётся в `Tests/Feature`, `--unit` переключает каталог на `Tests/Unit`, `--pest` и `--phpunit` выбирают native stub.

### PHPUnit discovery для тестов модулей

Пакет не регистрирует эти каталоги автоматически: test discovery принадлежит конфигурации и CLI PHPUnit, а Laravel service providers не расширяют его testsuites. Поэтому host-приложение один раз добавляет module directories в `phpunit.xml`:

```xml
<testsuites>
    <testsuite name="Unit">
        <directory suffix="Test.php">tests/Unit</directory>
        <directory suffix="Test.php">app/Modules/*/Tests/Unit</directory>
    </testsuite>
    <testsuite name="Feature">
        <directory suffix="Test.php">tests/Feature</directory>
        <directory suffix="Test.php">app/Modules/*/Tests/Feature</directory>
    </testsuite>
</testsuites>
```

После этого обычные `php artisan test`, `vendor/bin/phpunit` и Composer scripts host-приложения находят тесты модулей. Дополнительные project-specific suites подключаются тем же способом, например:

```xml
<directory suffix="Test.php">app/Modules/*/Tests/OpenAPI</directory>
```

Если coverage source включает весь `app/`, тесты модулей нужно исключить из production source metrics:

```xml
<source>
    <include>
        <directory>app</directory>
    </include>
    <exclude>
        <directory>app/Modules/*/Tests</directory>
    </exclude>
</source>
```

Поскольку тесты находятся под PSR-4 root `app/`, для production optimized autoload рекомендуется исключить их из classmap в `composer.json` host-приложения:

```json
{
  "autoload": {
    "exclude-from-classmap": [
      "**/Tests/**"
    ]
  }
}
```

Это исключение не мешает PHPUnit подключать найденные test files.

`make:migration --module` транслирует `--module` в native `--path`/`--realpath`, поэтому каталог `Database/Migrations` модуля создаётся автоматически, если его ещё нет — даже когда модуль был отскаффолен без `--with=database`. Это осознанный framework-fit: рабочий путь «минимальный модуль → первая миграция» не требует предварительного `--with=database`, а миграция корректно подхватывается `MigrationLoader`.

### Архитектурные генераторы пакета

`make:use-case`, `make:action`, `make:query`, `make:dto`, `make:vo` создают `final readonly`-классы в house-style. Без `--module` пишут в host (`app/Application/{UseCases,Actions,Queries,DTOs}`, `app/Domain/VO`), с `--module` — в соответствующий слой модуля.

```bash
php artisan make:use-case PublishPost --module=blog   # Application/UseCases/PublishPostUseCase.php
php artisan make:dto CreatePost --module=blog          # Application/DTOs/CreatePostDto.php
php artisan make:vo Money --module=blog                # <корень модуля>/Domain/VO/Money.php (без суффикса)
```

Суффикс добавляется автоматически (`UseCase`/`Action`/`Query`/`Dto`) и не дублируется; `make:vo` сохраняет имя без суффикса, как VO ядра (`Version`, `Checksum`).

## Ещё не реализовано

| Command family | Status |
|----------------|--------|
| Generic `make:class/interface/trait/enum/scope/view/config` с `--module` | Roadmap — у них нет конвенционного «дома» в модуле, остаются host-командами |
| MoonShine-генераторы | Out of scope — артефакты создаёт сам MoonShine |

## See Also

- [Getting Started](getting-started.md) - первая cache-проверка.
- [Architecture](architecture.md) - registry cache flow.
- [Contributing](contributing.md) - local quality gates.
