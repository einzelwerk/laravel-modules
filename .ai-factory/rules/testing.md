# Правила тестирования

> Правила для тестов и quality gates. Загружаются после `rules/base.md`.

## Правила

- Покрывай каждый лоадер unit-тестами на успешную загрузку, ранний return при отсутствующем пути и идемпотентный повторный запуск там, где это наблюдаемо.
- Покрывай запись манифеста тестами на schema validation, atomic write behavior и file locking.
- Покрывай сортировку зависимостей тестами на валидные графы, изолированные модули, отсутствующие зависимости и циклы.
- Покрывай команды жизненного цикла feature-тестами для install, update, remove, enable, disable, list, optimize и optimize-clear behavior.
- Покрывай `FeatureRepository` тестами, доказывающими per-request cache и отсутствие stale values между симулированными scoped requests.
- Закрепляй новые structural rules architecture-тестами; проверяемые ограничения бери из `base.md`, `code-quality.md`, `runtime.md` и других соответствующих area-файлов.
- Для новых VO, services и use cases предпочитай unit-тесты и покрывай как минимум valid path и один error path; feature-тесты оставляй для provider bindings, Artisan commands и интеграционных границ Laravel.
- Структурируй тесты как Arrange-Act-Assert с одним основным action и наблюдаемым поведением; держи значимый setup рядом со сценарием или в явно названном helper/factory.
- Тесты не должны зависеть от порядка запуска, времени ожидания или состояния других тестов; вместо `sleep()` используй fakes, mocks, синхронное выполнение или управляемое время.
