<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use JsonException;

/** Only protected files directly under the configured directory can be opened. */
final readonly class ManifestFiles
{
    public function __construct(private LegacyEnvironment $env) {}

    public function policy(string $cutoff): Conventions
    {
        $path = $this->path($this->env->policyFile);

        return new Conventions(file_exists($path) ? $this->load($path) : [], $cutoff);
    }

    public function read(string $name): array
    {
        $envelope = $this->load($this->path($name));
        LegacyFailure::unless(isset($envelope['run'], $envelope['manifest']) && is_string($envelope['run'])
            && is_array($envelope['manifest']) && ($envelope['manifest']['mode'] ?? null) === 'dry-run'
            && hash_equals($this->env->digest('manifest', $envelope['manifest']), $envelope['run']), 'invalid_manifest');

        return $envelope;
    }

    public function write(array $manifest, ?string $requestedName = null): array
    {
        $id = $this->env->digest('manifest', $manifest);
        $name = $requestedName ?: $manifest['mode'].'-'.$id.'.json';
        LegacyFailure::unless($name !== $this->env->policyFile, 'reserved_file');
        $file = $this->path($name);
        $bytes = LegacyEnvironment::encode(['manifest' => $manifest, 'run' => $id])."\n";

        if (file_exists($file)) {
            LegacyFailure::unless(is_file($file) && file_get_contents($file) === $bytes, 'file_already_exists');
        } else {
            $previous = umask(0077);
            try {
                $handle = fopen($file, 'xb');
                LegacyFailure::unless($handle !== false, 'manifest_unwritable');
                try {
                    LegacyFailure::unless(fwrite($handle, $bytes) === strlen($bytes) && fflush($handle), 'manifest_unwritable');
                } finally {
                    fclose($handle);
                }
            } finally {
                umask($previous);
            }
        }

        return ['run' => $id, 'file' => $name];
    }

    private function path(string $name): string
    {
        LegacyFailure::unless((bool) preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,110}\.json\z/', $name), 'invalid_filename');
        $directory = $this->env->directory;
        LegacyFailure::unless(! is_link($directory) && (is_dir($directory) || mkdir($directory, 0700, true)), 'invalid_directory');
        $real = realpath($directory);
        $web = realpath(public_path());
        LegacyFailure::unless($real !== false && $web !== false && ! str_starts_with($real.'/', $web.'/'), 'invalid_directory');
        $path = $real.DIRECTORY_SEPARATOR.$name;
        LegacyFailure::unless(! is_link($path), 'invalid_filename');

        return $path;
    }

    private function load(string $path): array
    {
        LegacyFailure::unless(is_file($path) && is_readable($path), 'file_unavailable');

        try {
            $values = json_decode(file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new LegacyFailure('invalid_private_json');
        }
        LegacyFailure::unless(is_array($values), 'invalid_private_json');

        return $values;
    }
}
