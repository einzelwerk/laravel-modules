<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Beta\MoonShine\Resources;

use MoonShine\Contracts\Core\DependencyInjection\FieldsContract;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Crud\Resources\CrudResource;

final class BetaFirstResource extends CrudResource
{
    protected ?string $alias = 'beta-first';

    protected function pages(): array
    {
        return [];
    }

    public function getItems(): iterable
    {
        return [];
    }

    public function findItem(bool $orFail = false): ?DataWrapperContract
    {
        return null;
    }

    public function save(DataWrapperContract $item, ?FieldsContract $fields = null): DataWrapperContract
    {
        return $item;
    }

    public function delete(DataWrapperContract $item, ?FieldsContract $fields = null): bool
    {
        return false;
    }

    public function massDelete(array $ids): void {}
}
