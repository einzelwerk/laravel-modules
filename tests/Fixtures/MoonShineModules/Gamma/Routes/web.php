<?php

declare(strict_types=1);

// Trap file: lowercase basename means discovery must never derive an FQCN for
// it. If a class_exists() probe ever reaches this file, Composer's PSR-4
// loader includes it and the throw below fails the suite loudly.
throw new RuntimeException('Module route files must never be included by MoonShine discovery.');
