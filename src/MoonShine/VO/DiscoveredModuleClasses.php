<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\MoonShine\VO;

use MoonShine\Contracts\Core\PageContract;
use MoonShine\Contracts\Core\ResourceContract;

final readonly class DiscoveredModuleClasses
{
    /**
     * @param list<class-string<ResourceContract>> $resources
     * @param list<class-string<PageContract>>     $pages
     */
    public function __construct(
        public array $resources,
        public array $pages,
    ) {}

    public static function empty(): self
    {
        return new self(resources: [], pages: []);
    }
}
