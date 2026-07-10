# Roadmap пакета `ewk/laravel-modules`

> Manifest-driven Laravel-платформа для безопасной поставки и runtime-управления модулями без собственной БД.

## Milestones

### Следующие этапы

- [ ] **Готовность к публикации** — добавить GitHub Actions для поддерживаемой матрицы PHP/Laravel и smoke-проверки под реальными Swoole, RoadRunner и FrankenPHP; локальные `composer format`, `composer phpstan`, `composer rector:dry` и `composer test` остаются обязательными до появления CI.
- [ ] **События жизненного цикла модуля** — публиковать типизированные `ModuleInstalled`, `ModuleUpdated`, `ModuleRemoved`, `ModuleEnabled`, `ModuleDisabled` и `FeatureValueChanged`, чтобы host-приложение могло подписываться через стандартный Laravel event layer.
- [ ] **Composer-зависимости zip-модулей** — читать поддерживаемый subset `require` из module-level `composer.json`, проверять conflicts через root Composer host-приложения и фиксировать связь `module -> packages`, не выполняя автоматически `require-dev`, `autoload`, `scripts`, `plugins` и `repositories`.
- [ ] **CLI для разработки и поставки модулей** — добавить `modules:doctor`, `modules:diff <name> <version>` и `modules:pack <name>` для диагностики, предварительного просмотра update и воспроизводимой zip-сборки с опциональной подписью.
- [ ] **Доверенная удалённая поставка** — определить формат `zip + manifest + signature`, проверять integrity и подпись до распаковки, добавить `modules:fetch <url>` и `modules:upgrade-all`, а также опциональный приватный registry через HTTP/S3.
- [ ] **Завершение lifecycle-операций в MoonShine** — добавить install/update через zip-upload с делегированием в существующие UseCase-классы и показывать после enable/disable предупреждение об `octane:reload` и закешированных routes.
- [ ] **i18n presentation-контракт feature schema** — до публикации формальной schema закрепить единый manifest без locale-map: `label`, `description`, group headings и enum option labels задаются обычным текстом или Laravel translation keys, а переводы поставляются модулем через `Lang/{locale}`; MoonShine резолвит их в текущей locale с детерминированным fallback, не меняя стабильные feature keys и enum values.
- [ ] **Версионированная JSON Schema для `module.json`** — после стабилизации i18n-контракта добавить immutable `schemas/module-v1.schema.json`, разрешить необязательный top-level `$schema`, закрепить parity JSON Schema с PHP validator тестами и публиковать schemas по стабильным URL через GitHub Pages/GitHub Actions без собственного сервера.
- [ ] **Расширенные типы feature schema и MoonShine-формы** — добавить типы `multiselect`, `json`, `file`, `relation` и соответствующую строгую validation/storage semantics; несовместимые изменения manifest-контракта выпускать только новой версией schema.
- [ ] **Presentation bridge для feature values** — предоставить Blade directive `@feature(...)` поверх `FeatureRepositoryInterface`, не перенося feature values в registry cache и не связывая core с Gate/Policy.

### Завершено

- [x] **Фундамент и quality tooling** — поддерживаемые Laravel/PHP dependency-линейки, PHPStan/Larastan, Rector, PHP-CS-Fixer, Pest/PHPUnit и локальные Composer quality scripts.
- [x] **Manifest-driven runtime** — immutable `module.json`, mutable `state.json`, dependency-aware registry/cache, 15 convention-based loaders, scoped feature API и архитектурные/Unit/Feature тесты.
- [x] **Lifecycle и безопасность архивов** — scaffold/install/update/remove/enable/disable UseCase-классы и Artisan-команды, zip-only source flow, provenance, ordered locks, atomic rollback boundaries, cache invalidation и archive limits.
- [x] **Инструменты разработчика и диагностика** — module-aware native/architecture generators, поставляемые Agent Skills, `modules:ai-install` и opt-in PSR-3 diagnostics для discovery/cache/pipeline/lifecycle.
- [x] **MoonShine admin и module bridge** — явная регистрация resources/pages enabled-модулей, Index/Form/Detail UI, taxonomy/grouping, feature settings, async enable/disable, backup-only remove и настраиваемое меню.
- [x] **Octane-safe архитектура и документация** — scoped feature cache, immutable registry snapshot, worker-reuse/architecture tests и актуальная тематическая документация по runtime, deployment и optional integrations.

## Completed

| Milestone | Date |
|-----------|------|
| Фундамент и quality tooling | 2026-05-23 |
| Manifest-driven runtime | 2026-05-25 |
| Lifecycle и безопасность архивов | 2026-07-10 |
| Инструменты разработчика и диагностика | 2026-06-02 |
| MoonShine admin и module bridge | 2026-07-06 |
| Octane-safe архитектура и документация | 2026-07-10 |
