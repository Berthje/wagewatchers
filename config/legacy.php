<?php

declare(strict_types=1);

return [
    // Only the explicit CLI command resolves the source connection.
    'enabled' => env('LEGACY_ENABLED', false),
    'source_url' => env('LEGACY_SOURCE_URL'),
    'source_schema' => env('LEGACY_SOURCE_SCHEMA', 'public'),
    'namespace' => env('LEGACY_NAMESPACE'),
    'shadow_database' => env('LEGACY_SHADOW_DATABASE'),
    'allow_shadow_writes' => env('LEGACY_ALLOW_SHADOW_WRITES', false),
    'manifest_key' => env('LEGACY_MANIFEST_KEY'),
    'directory' => env('LEGACY_DIRECTORY') ?: storage_path('app/private/legacy'),
    'policy_file' => env('LEGACY_POLICY_FILE') ?: 'conventions.json',
];
