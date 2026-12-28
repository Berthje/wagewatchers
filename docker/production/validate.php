<?php

declare(strict_types=1);

function validSecret(mixed $value): bool
{
    return is_string($value) && str_starts_with($value, 'base64:')
        && strlen((string) base64_decode(substr($value, 7), true)) === 32;
}

$previous = json_decode((string) getenv('OWNERSHIP_PREVIOUS_KEYS'), true);
$operators = json_decode(getenv('WW_TRIAGE_OPERATORS') ?: '{}', true);
$version = filter_var(getenv('OWNERSHIP_KEY_VERSION'), FILTER_VALIDATE_INT);
$valid = validSecret(getenv('APP_KEY')) && validSecret(getenv('OWNERSHIP_KEY'))
    && getenv('APP_KEY') !== getenv('OWNERSHIP_KEY')
    && is_array($operators) && is_array($previous)
    && $version > 0 && ! isset($previous[$version])
    && preg_match('/^ww_[a-z][a-z0-9_]{0,50}$/D', (string) getenv('DB_DATABASE'))
    && preg_match('/^https:\/\/[a-z0-9.-]+(:[0-9]{1,5})?$/D', (string) getenv('APP_URL'))
    && (int) getenv('WW_FPM_CHILDREN') >= 2;

foreach (($previous ?: []) as $id => $key) {
    $valid = $valid && is_int($id) && $id > 0 && validSecret($key);
}
foreach (array_filter(explode(',', (string) getenv('APP_PREVIOUS_KEYS'))) as $key) {
    $valid = $valid && validSecret($key);
}
foreach (['REDIS_PASSWORD', 'REDIS_CACHE_PASSWORD', 'DB_PASSWORD'] as $name) {
    $valid = $valid && preg_match('/^[0-9a-f]{64}$/D', (string) getenv($name));
}

if (! $valid) {
    fwrite(STDERR, "Invalid release configuration or secret format.\n");
    exit(1);
}
