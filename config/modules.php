<?php

return [
    'paths' => [
        'directories' => [
            'app/Modules',
            'app/Integrations',
            'app/Subsystems',
        ],
        'backup' => storage_path('app/module-backups'),
        'state' => storage_path('app/private/modules'),
    ],
    'archive' => [
        'max_entries' => 10_000,
        'max_entry_uncompressed_bytes' => 67_108_864,
        'max_total_uncompressed_bytes' => 268_435_456,
        'max_compression_ratio' => 100,
    ],
    // Map module group codes (meta.group) to human-readable labels.
    // Format: 'code' => 'Human Label'. Labels are rendered in `modules:list`
    // as "Human Label (code)" and are reserved for future module UI.
    // Modules whose group has no entry here fall back to the bare code.
    'groups' => [
        // 'content' => 'Content Management',
        // 'e-commerce' => 'E-Commerce',
    ],
    // Optional MoonShine admin UI. Requires the full MoonShine v4 stack
    // (moonshine/moonshine) in the host; without it the package core loads
    // normally and this section is simply ignored. `enabled` gates registration
    // of the `ModulesResource` and its Index/Form/Detail pages. The `menu`
    // section shapes the auto-loaded menu item:
    //   - `visible`    show the item in MoonShine's auto-loaded menu
    //                  (re-evaluated per request via `#[CanSee]`); when false
    //                  the resource stays routable, so the host may add its own
    //                  `MenuItem::make(ModulesResource::class)` to its Layout;
    //   - `title`      menu label, null falls back to 'Modules';
    //   - `icon`       MoonShine icon name (e.g. 'squares-2x2'), null = no icon;
    //   - `group`      menu group label, null keeps the item outside groups;
    //   - `group_icon` icon of that group (used only when `group` is set);
    //   - `order`      integer position in the menu, null keeps the default.
    // See docs/moonshine.md.
    'moonshine' => [
        'enabled' => true,
        'menu' => [
            'visible' => true,
            'title' => null,
            'icon' => null,
            'group' => null,
            'group_icon' => null,
            'order' => null,
        ],
    ],
    // Opt-in diagnostic logging for module discovery, caching, the loader
    // pipeline and lifecycle operations. Off by default: the package core stays
    // silent unless the host explicitly enables it (typically for field
    // diagnostics of shipped modules). When enabled, events are written to the
    // host-configured channel (null = default channel) and gated by a global
    // severity threshold plus per-category toggles. See docs/logging.md.
    'logging' => [
        'enabled' => env('MODULES_LOGGING', false),
        'channel' => env('MODULES_LOG_CHANNEL'),
        'level' => env('MODULES_LOG_LEVEL', 'debug'),
        'events' => [
            'discovery' => true,
            'cache' => true,
            'pipeline' => true,
            'lifecycle' => true,
        ],
    ],
    'routing' => [
        'types' => [
            'api' => [
                'prefix' => 'api',
                'middleware' => ['api'],
            ],
            'web' => [
                'prefix' => null,
                'middleware' => ['web'],
            ],
            'inertia' => [
                'prefix' => null,
                'middleware' => ['web'],
            ],
            // Versioned API is just another config-driven type. Uncomment to load
            // `Routes/api_v1.php` under the `api/v1` prefix with a dedicated
            // `api_v1` middleware group (declare that group in the host app's
            // bootstrap/app.php).
            // 'api_v1' => [
            //     'prefix' => 'api/v1',
            //     'middleware' => ['api_v1'],
            // ],
        ],
    ],
];
