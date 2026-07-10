[Back to README](../README.md) · [Module Structure →](module-structure.md)

# Getting Started

Этот раздел устанавливает пакет в Laravel host-приложение и проверяет реализованный core runtime.

## Prerequisites

| Инструмент | Требование |
|------------|------------|
| PHP | 8.3+ |
| Laravel | 12 / 13 |
| Composer | Доступен в host-приложении |

Optional packages:

- `inertiajs/inertia-laravel` — для `Routes/inertia.php`.
- `moonshine/core` + `moonshine/contracts` — для регистрации ресурсов модулей.
- `moonshine/moonshine` — для package-level admin UI.

Различия MoonShine-сценариев описаны в [MoonShine](moonshine.md#требуемые-пакеты).

## Установка

Установите пакет:

```bash
composer require ewk/laravel-modules
```

Опубликуйте config:

```bash
php artisan vendor:publish --tag=modules-config
```

Файл будет опубликован в `config/modules.php`. В нём задаются root-директории модулей и route type attributes.

## Настройка путей

По умолчанию пакет сканирует эти директории host-приложения:

```php
<?php

return [
    'paths' => [
        'directories' => [
            'app/Modules',
            'app/Integrations',
            'app/Subsystems',
        ],
    ],
];
```

Каждая дочерняя директория считается модулем только при наличии `module.json`.

## Первый модуль

Создайте модуль командой:

```bash
php artisan make:module blog
```

Команда создаёт `app/Modules/Blog`, immutable `module.json`, ServiceProvider и
приватный `storage/app/private/modules/blog/state.json`. Без state-файла модуль
обнаруживается, но считается disabled.

Полный формат обоих файлов и правила source-архивов описаны в
[Manifest](manifest.md). Поддерживаемые каталоги модуля перечислены в
[Module Structure](module-structure.md).

## Проверка discovery cache

Соберите production registry cache:

```bash
php artisan modules:optimize
```

Ожидаемый результат:

```text
Caching module registry...
Module registry cached successfully.
```

Очистите cache:

```bash
php artisan modules:optimize-clear
```

Пакет также подключается к Laravel optimizer hooks. `php artisan optimize` включает `modules:optimize`, а `php artisan optimize:clear` включает `modules:optimize-clear`.

## Первая runtime-проверка

При boot Laravel-приложения `ModuleLoaderServiceProvider` создаёт `ModuleLoaderPipeline` и применяет default loaders к enabled-модулям в dependency order.

Текущий runtime использует 15 loaders. Layout показан в
[Module Structure](module-structure.md), а поведение каждого loader — в
[Loaders](loaders.md).

## See Also

- [Module Structure](module-structure.md) - поддерживаемые пути модуля.
- [Manifest](manifest.md) - обязательные поля `module.json`.
- [CLI](cli.md) - реализованные Artisan-команды.
