<!--
  Title (EN): используйте Conventional Commits формат.
  Примеры:
    feat(loader): add BroadcastLoader for channels.php
    fix(manifest): prevent data loss on concurrent writes
    refactor(registry): extract ModuleCollection value object
    docs: update module lifecycle documentation
    test(arch): add Octane-safety architecture tests
    chore(deps): bump larastan to v3
-->

## Описание

<!-- Опишите что изменилось и зачем. Сфокусируйтесь на мотивации, а не на перечислении файлов — diff покажет что именно изменилось. -->

## Тип изменения

- [ ] Bug fix — исправление ошибки
- [ ] New feature — новая функциональность
- [ ] Refactoring — рефакторинг без изменения поведения
- [ ] Breaking change — обратно несовместимое изменение
- [ ] Documentation — только документация
- [ ] Chore — зависимости, CI, тулинг

## Чеклист

- [ ] `composer test` проходит (Pest 3/4 arch + PHPUnit 11/12 unit/feature)
- [ ] `composer phpstan` проходит (level max)
- [ ] `composer format:dry` проходит (PHP-CS-Fixer)
- [ ] `composer rector:dry` не показывает новых замечаний
- [ ] `declare(strict_types=1)` в каждом новом `.php`-файле
- [ ] Обратная совместимость сохранена (или breaking change описан выше)
- [ ] Документация обновлена (если применимо)
