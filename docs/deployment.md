[← Octane](octane.md) · [Back to README](../README.md) · [CLI →](cli.md)

# Deployment

Как собирать production-кеши при деплое — прежде всего в Docker, где `storage/`
является runtime-томом и **не существует** на этапе `docker build`.

## Ключевой инвариант

Код модуля и `module.json` лежат в образе, а mutable state (`enabled`,
timestamps, `settings.values`) живёт в `state.json` под
`storage/app/private/modules/{module}/` — то есть на томе, который монтируется
только в рантайме. Всё, что запекает **структуру** приложения (route cache,
config cache), должно собираться только тогда, когда видно актуальное
состояние модулей.

## Симптом: все модульные роуты отдают 404

Классический сценарий после Docker-ребилда или включения модуля:

1. `php artisan optimize` выполняет `route:cache` **до** `modules:optimize` —
   кастомные optimizer-задачи пакетов Laravel добавляет в конец списка.
2. `route:cache` бутит отдельное свежее приложение и запекает в
   `bootstrap/cache/routes-v7.php` ровно то, что видно на диске в момент билда.
3. На этапе `docker build` том со `storage/` не смонтирован → ни одного
   `state.json` → каждый модуль получает default-состояние **disabled** →
   loader pipeline пропускает все модули → модульные роуты не попадают в route
   cache.
4. В рантайме том смонтирован и модули enabled, но `RouteLoader` видит
   `routesAreCached()` и делает ранний return — **404 на всех модульных
   роутах**, хотя сами модули «включены».
5. Под Octane дополнительно нужен `octane:reload`: воркер прочитал route cache
   и прогнал loader pipeline один раз на своём boot — пересобранные файлы кеша
   он сам не перечитает.

Тот же механизм срабатывает при `modules:enable`/`modules:disable` на живом
приложении с закешированными роутами: lifecycle-команды предупреждают об этом
прямо в выводе.

## Контракт деплоя (Docker)

**Разрешено на этапе `docker build`** (не зависит от state):

- `composer install` / `composer dump-autoload`;
- `php artisan modules:optimize` — кеш `bootstrap/cache/modules.php` содержит
  только manifest descriptors и load order; `enabled` и `settings.values` в
  него не входят и дочитываются в рантайме из `state.json`.

**Только после монтирования тома** (entrypoint или release-step):

- `php artisan route:cache`, `php artisan config:cache` или общий
  `php artisan optimize`;
- завершающий `php artisan octane:reload` (под Octane).

Пример release-шага в entrypoint:

```sh
#!/bin/sh
set -e

# Том storage/ уже смонтирован — можно фиксировать структуру.
php artisan optimize
php artisan migrate --force

exec "$@"
```

При изменении состава модулей на работающем приложении
(`modules:enable|disable|install|update|remove`) повторите те же два шага:
`php artisan route:cache` (или `optimize`), затем `octane:reload`.

## Сигналы от команд

- `modules:optimize` выводит split `Enabled`/`Disabled` и предупреждает, когда
  state root (`modules.paths.state`) отсутствует или все обнаруженные модули
  disabled — маркер «optimize выполняется до монтирования тома».
- Ошибка записи кеша модулей **фейлит** `php artisan optimize` целиком, как и
  собственные `route:cache`/`config:cache` Laravel — битый кеш не проходит в
  прод молча.
- Lifecycle-команды после успешной операции предупреждают, если route cache
  протух и требуется `route:cache` + `octane:reload`.

## See Also

- [Octane](octane.md) — какая поверхность заморожена на срок воркера и когда
  нужен `octane:reload`.
- [CLI](cli.md) — `modules:optimize`, lifecycle-команды и optimizer hooks.
- [Architecture](architecture.md) — registry snapshot и что именно кеширует
  `modules:optimize`.
