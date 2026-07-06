<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Tests\Fixtures\MoonShineModules\Alpha\MoonShine\Resources;

use MoonShine\Crud\Resources\CrudResource;

/**
 * Abstract on purpose: discovery must filter it out even though it implements
 * ResourceContract through the vendor base class.
 */
abstract class AbstractAlphaResource extends CrudResource {}
