<?php

declare(strict_types=1);

namespace Ewk\LaravelModules\Support;

final readonly class ModuleConfigKeys
{
    public const string DIRECTORIES = 'modules.paths.directories';

    public const string STATE_ROOT = 'modules.paths.state';

    public const string BACKUP_ROOT = 'modules.paths.backup';

    public const string ARCHIVE = 'modules.archive';

    private function __construct() {}
}
