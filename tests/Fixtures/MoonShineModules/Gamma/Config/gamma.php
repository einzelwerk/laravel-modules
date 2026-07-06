<?php

declare(strict_types=1);

// Trap file, same contract as Routes/web.php: a class_exists() probe on a
// lowercase segment would include this file via PSR-4.
throw new RuntimeException('Module config files must never be included by MoonShine discovery.');
