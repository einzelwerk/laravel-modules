[← Configuration](configuration.md) · [Back to README](../README.md) · [Architecture →](architecture.md)

# MoonShine Admin UI

Пакет поставляет **опциональный** admin-UI поверх [MoonShine 4](https://moonshine-laravel.com)
для управления модулями из админки: список модулей, включение/выключение, удаление
с бэкапом, редактирование feature-флагов и read-only debug-страница. Без MoonShine
ядро грузится как обычно — UI просто не регистрируется.

## Что умеет UI

- **Index** — внешние табы по `ModuleKind` (Subsystems / Integrations / Modules), а
  внутри каждого таба отдельная таблица на каждую `meta.group`. Колонки: имя
  (displayName), версия, переключатель `enabled`; строки отсортированы по алфавиту.
  Список намеренно использует собственные `TableBuilder` **без пагинации и поиска** —
  осознанный trade-off для манифест-driven списка (модулей единицы–десятки), а не
  недоделка.
- **Async enable/disable** — `Switcher` в строке переключает `enabled` через
  `EnableModuleUseCase` / `DisableModuleUseCase` без перезагрузки страницы. Это
  **lifecycle-операция**, а не дефолтный CRUD-`save()` ресурса: ресурсный `save()`
  (см. Form) пишет только feature-значения и `enabled` не трогает.
- **Удаление (Backup-only)** — строковое действие зовёт `RemoveModuleUseCase` строго
  со стратегией `RemoveStrategy::Backup`. Permanent в UI не выводится.
- **Guard UX** — если у модуля есть зависимые, переключатель/удаление превентивно
  блокируются с tooltip-списком зависимых. Это только UX: бизнес-enforcement
  остаётся в `ModuleDependencyGuard` внутри UseCase'ов.
- **Form (feature flags)** — поля строятся динамически из `settings.schema` модуля и
  группируются по `settings.schema.*.group`: `bool → Switcher`, `int → Number`
  (с `min`/`max`), `enum → Select`, `string → Text`. Валидация — на странице
  (`rules()`); запись — через `ModuleStateRepository::writeValues()` объектом
  `FeatureValues`. Значение `settings.schema.*.label`, если оно задано, разрешается
  через текущую локаль Laravel Translator и может быть translation key модуля;
  без него UI humanize'ит key фичи. Дефолты остаются в схеме: персистятся только
  явные override'ы.
- **Detail (debug)** — read-only превью: пути, namespace, версия, зависимости и
  вычисленные зависимые, порядок загрузки, provenance (`source` из `state.json`) и
  текущие значения фич. Страница **не читает логи**.

## Требуемые пакеты

Admin-UI требует полный стек MoonShine v4 в host-приложении:

```bash
composer require moonshine/moonshine
```

`moonshine/moonshine` — umbrella-пакет: он `replaces` под-пакеты
(`contracts`/`core`/`crud`/`ui`/`laravel`/`menu-manager`/…), которые нужны для
`CrudResource`, страниц Index/Form/Detail и `autoloadMenu()`. Сам MoonShine остаётся
**опциональной** зависимостью (`suggest`): пакет добавляет admin-ресурс только когда
полный CRUD/UI-стек доступен.

> Лёгкий модульный мост (`MoonShineModuleAutoloader`) — регистрация ресурсов и
> страниц самих модулей — работает уже при наличии одного `CoreContract` и
> **не зависит** от полного admin-UI — это разные ветки интеграции. Подробнее —
> в разделе [Ресурсы и страницы модулей](#ресурсы-и-страницы-модулей).

## Конфигурация

Секция `modules.moonshine` в `config/modules.php`:

```php
'moonshine' => [
    'enabled' => true,          // регистрировать ModulesResource и его страницы
    'menu' => [
        'visible' => true,      // показывать ресурс в авто-меню MoonShine
        'title' => null,        // label пункта; null → 'Modules'
        'icon' => null,         // имя иконки MoonShine (напр. 'squares-2x2'); null → без иконки
        'group' => null,        // label группы меню; null → вне групп
        'group_icon' => null,   // иконка группы (учитывается, если group задан)
        'order' => null,        // int-позиция в меню; null → дефолтная
    ],
],
```

- `enabled = false` отключает регистрацию admin-ресурса и страниц, **не затрагивая**
  регистрацию ресурсов и страниц самих модулей.
- `menu.visible` читается через `#[CanSee('menuVisible')]` на ресурсе. MoonShine
  сбрасывает состояние меню на `RequestHandled`, поэтому флаг пере-вычисляется на
  каждый запрос — смена значения вступает в силу без пересборки.
- Остальные ключи `menu.*` пробрасываются в методы `MenuFillerContract` ресурса
  (`getTitle()` / `getIcon()` / `getGroup()` / `getGroupIcon()` / `getPosition()`).
  Значение неверного типа (или пустая строка) тихо падает в дефолт.

Все значения читаются через инжектированный `Repository`, а не через `config()`-хелпер.

## Меню

Ресурс опирается на host-овский `autoloadMenu()` в layout MoonShine — отдельную
регистрацию пункта меню добавлять не нужно. URI-ключ ресурса — `modules`
(через `->alias('modules')`).

Примеры настройки пункта через `modules.moonshine.menu`:

```php
// Переименовать и добавить иконку.
'menu' => [
    'visible' => true,
    'title' => 'Модули',
    'icon' => 'squares-2x2',
],

// Спрятать в группу «System» с иконкой и поднять выше.
'menu' => [
    'visible' => true,
    'group' => 'System',
    'group_icon' => 'cog-6-tooth',
    'order' => 0,
],
```

Нюансы:

- **`group` и `order` действуют только в авто-меню.** `autoloadMenu()` — opt-in на
  стороне хоста: дефолтный `menu()` в Layout MoonShine — ручной. При ручном меню
  группировку и порядок хост задаёт сам в `menu()`, а вот `title` и `icon`
  применяются и к ручному `MenuItem::make(ModulesResource::class)` — MoonShine
  резолвит их из ресурса.
- **Группировка идёт по строковому label.** Если `group` совпадает с label
  существующей группы ресурсов хоста (например, заданной атрибутом `#[Group]`),
  пункт вольётся в неё; иначе появится отдельная группа.
- **Скрыть из авто-меню, но оставить доступным.** При `visible => false` ресурс
  остаётся routable — хост может добавить собственный пункт в свой Layout:

  ```php
  MenuItem::make(ModulesResource::class)
  ```

- **Переводы.** Значение `title` из конфига — статичная строка, translation-ключи
  (`__()`) через конфиг не прогоняются. Если нужен переводимый label — путь через
  собственный `MenuItem` в Layout хоста.

## Ресурсы и страницы модулей

Модуль может поставлять собственные MoonShine-ресурсы и страницы в любом месте
своего дерева (конвенция — `MoonShine/Resources/`, `MoonShine/Pages/`).
`ModuleResourceDiscovery` рекурсивно сканирует директорию каждого enabled-модуля,
выводит FQCN из пути относительно корня модуля и отбирает конкретные
(не-abstract) классы, реализующие `ResourceContract`/`PageContract`. Затем
`MoonShineModuleAutoloader` регистрирует найденные классы всех enabled-модулей
**одним** явным вызовом `$core->resources([...])->pages([...])` — аддитивно к
ресурсам host-приложения; порядок детерминирован (load order модулей, внутри
модуля — сортировка FQCN).

Почему явная регистрация, а не vendor-канал `$core->autoload($namespace)`:
vendor-канал мемоизирует первый скан (`OptimizerCollection::getTypes()`) и
игнорирует аргумент namespace во всех последующих вызовах, поэтому при
нескольких модулях зарегистрировался бы только первый.

### Кэш `moonshine:optimize` и авто-меню

- Кэш `moonshine:optimize` (`bootstrap/cache/moonshine.php`) собирается только по
  app-namespace хоста и **не влияет** на регистрацию модульных ресурсов: они
  регистрируются явно на каждый boot, мимо optimizer-кэша.
- Нюанс авто-меню: без moonshine-кэша `autoloadMenu()` строит меню из
  зарегистрированных `getResources()`/`getPages()`, и модульные пункты попадают
  в меню автоматически. При наличии optimizer-кэша меню строится из кэша
  (собранного только по app-namespace), и модульные пункты в авто-меню **не
  попадают** — в этом случае host добавляет `MenuItem` для модульных ресурсов
  вручную.

## Свежие значения и кэш

`Detail`/`Form` всегда показывают актуальные данные: `findItem()` читает `state.json`
на каждый рендер, а `modules:optimize` **никогда** не кэширует `settings.values`.
Поэтому отдельная инвалидация кэша после правки фич не нужна.

## Доступ и авторизация

Все мутирующие операции UI — ресурсный `save()` (feature-значения), `toggleEnabled()`
и `removeModule()` — защищены **только** глобальным MoonShine-логином/мидлварью
админ-панели. Отдельного per-resource `Gate`/ability у пакета нет.

Mass-assignment закрыт по построению:

- `save()` принимает только колонки с префиксом `featureValues.` (фильтр в
  `FeatureValueWriter`); `enabled` через форму не инжектится — он меняется
  исключительно lifecycle-свитчером.
- `delete()` / `massDelete()` — no-op: дефолтная кнопка удаления убрана, удаление
  доступно лишь через явное Backup-действие.

Для гранулярного доступа host может навесить собственный middleware/policy на
MoonShine-ресурс — пакет этого не навязывает.

## Диагностика

Lifecycle-экшены (`toggleEnabled` / `removeModule`) наблюдаемы: они делегируют в
diagnostics-aware UseCase'ы. Запись же feature-значений из формы (`save()` →
`FeatureValueWriter::write()`) **намеренно не эмитит** diagnostics-событий: это не
lifecycle-операция (нет соответствующего `LifecycleOperation`), и она идёт через уже
валидирующий `ModuleStateRepository::writeValues()`. Контракт
`ModuleDiagnosticsInterface` ради admin-edit'а не расширяется.

## Roadmap

Вне текущего runtime (помечено как будущие фазы):

- установка/обновление модулей через zip-upload прямо в UI;
- i18n для `settings.schema.*.description`, заголовков групп и enum option labels;
- дополнительные типы feature schema и соответствующие MoonShine-поля.

## See Also

- [Configuration](configuration.md) — `modules.moonshine.*` и прочие опции.
- [Feature Toggles](feature-toggles.md) — feature schema, values и scoped repository.
- [CLI](cli.md) — те же lifecycle-операции из консоли.
