# Базовые правила проекта

> Общие архитектурные границы, правила документации и quality gates. Специализированные требования находятся в соответствующих area-файлах, а подробный дизайн и runtime flow — в `.ai-factory/ARCHITECTURE.md`.

## Границы и DI

- `Console/Commands` остаются тонкими adapters: вызывают `Application/UseCases` или публичные `Contracts`, не оркестрируют runtime напрямую.
- `Application/UseCases` оркестрируют операции и не зависят от `Loaders`, `Providers`, `MoonShine`.
- `Contracts` не импортируют реализации.
- Конструкторы сервисов не должны делать side effects.

## Документация и roadmap

- Сверяй фактический runtime с `.ai-factory/DESCRIPTION.md`, а будущие возможности — с `.ai-factory/ROADMAP.md`; не представляй roadmap как реализованное поведение.
- Не дублируй подробные контракты между AI-context файлами: `.ai-factory/ARCHITECTURE.md` хранит дизайн и runtime flow, `.ai-factory/DESCRIPTION.md` — product/runtime summary, `.ai-factory/ROADMAP.md` — будущие milestones, а `AGENTS.md` — карту проекта.

## Quality gates

- Перед PR или коммитом отдельно запускай `composer format`, `composer phpstan` и `composer test`.
- Для review запускай read-only проверки `composer format:dry` и `composer rector:dry`.
