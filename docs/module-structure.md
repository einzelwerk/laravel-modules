[← Getting Started](getting-started.md) · [Back to README](../README.md) · [Manifest →](manifest.md)

# Module Structure

Модуль - это директория внутри одного из путей `modules.paths.directories`. Пакет обнаруживает модуль только если в директории есть `module.json`.

## Runtime-supported layout

```text
app/Modules/Blog/
|-- Config/
|   `-- blog.php
|-- Console/
|   `-- Commands/
|       `-- PublishPostCommand.php
|-- Database/
|   |-- Factories/
|   `-- Migrations/
|-- Domain/
|   |-- Listeners/
|   |-- Models/
|   |-- Observers/
|   `-- Policies/
|-- Http/
|   `-- Middleware/
|-- Lang/
|-- MoonShine/
|   |-- Pages/
|   `-- Resources/
|-- Providers/
|   `-- BlogServiceProvider.php
|-- Resources/
|   `-- views/
|-- Routes/
|   |-- api.php
|   |-- api_v1.php
|   |-- web.php
|   |-- inertia.php
|   |-- console.php
|   `-- channels.php
|-- Tests/
|   |-- Feature/
|   `-- Unit/
|-- View/
|   `-- Components/
`-- module.json
```

Host-приложение может хранить внутри модуля свой application/domain/http код и тесты. Пакет интерпретирует только runtime-пути, перечисленные ниже; `Tests/` не загружается loader pipeline.

## Загружаемые пути

| Путь | Назначение |
|------|------------|
| `Config/`, `Providers/` | Config и service providers |
| `Database/Factories/`, `Database/Migrations/` | Database artifacts |
| `Domain/Listeners/`, `Domain/Observers/`, `Domain/Policies/` | Domain discovery |
| `Console/Commands/`, `Http/Middleware/` | Commands и middleware aliases |
| `Lang/`, `Resources/views/`, `View/Components/` | UI resources |
| `Routes/<type>.php` | Config-driven routes; например `api_v1` → `Routes/api_v1.php` |
| `Routes/console.php`, `Routes/channels.php` | Console routes и broadcast channels |
| `MoonShine/Resources/`, `MoonShine/Pages/` | Resources/pages enabled-модуля при установленном MoonShine |

Порядок, точные conventions и причины пропуска принадлежат
[Loaders](loaders.md). MoonShine discovery описан отдельно в
[MoonShine](moonshine.md#ресурсы-и-страницы-модулей).

## Namespace resolution

Namespaces модулей вычисляются из `Application::getNamespace()` и `Application::path()` Laravel-приложения. Модули должны находиться внутри `app_path()`.

Для `app/Modules/Blog` при стандартном `App\\` namespace модуля будет `App\Modules\Blog`.

Кастомный `modules.paths.directories` должен указывать директории внутри `app_path()`.

## Enabled state

Pipeline применяет loaders только к enabled-модулям. State хранится отдельно в
`storage/app/private/modules/{name}/state.json`; без файла модуль считается
disabled. Полный контракт принадлежит [Manifest](manifest.md#state-file).

Module-aware генераторы размещают классы и тесты в этих каталогах; полная таблица
из 23 команд и настройка PHPUnit discovery находятся в
[CLI](cli.md#module-aware-генераторы).

## See Also

- [Configuration](configuration.md) - настройки route types.
- [Loaders](loaders.md) - справочник лоадеров и написание своего.
- [MoonShine](moonshine.md) - optional resources/pages discovery.
