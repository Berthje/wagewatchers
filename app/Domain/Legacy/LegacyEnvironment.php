<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use Illuminate\Database\Connection;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/** Explicit two-database boundary. No credentials or source are resolved on application boot. */
final readonly class LegacyEnvironment
{
    private function __construct(
        public string $namespace,
        public string $target,
        public string $schema,
        public string $directory,
        public string $policyFile,
        public bool $writable,
        #[SensitiveParameter] private string $key,
    ) {}

    public static function configured(bool $write): self
    {
        LegacyFailure::unless(config('legacy.enabled') === true, 'disabled');
        LegacyFailure::unless(app()->environment(['local', 'testing', 'staging', 'migration'])
            && ! config('app.preview'), 'isolated_environment_required');
        LegacyFailure::unless(! $write || config('legacy.allow_shadow_writes') === true, 'shadow_writes_disabled');

        $namespace = (string) config('legacy.namespace');
        $target = (string) config('legacy.shadow_database');
        $schema = (string) config('legacy.source_schema');
        $directory = (string) config('legacy.directory');
        $file = (string) config('legacy.policy_file');
        $key = (string) config('legacy.manifest_key');

        LegacyFailure::unless((bool) preg_match('/\A[a-z][a-z0-9_]{1,63}\z/', $namespace), 'namespace_required');
        LegacyFailure::unless((bool) preg_match('/\A[a-z][a-z0-9_]{0,62}\z/', $schema), 'invalid_source_schema');
        LegacyFailure::unless((bool) preg_match('/\Aww_(legacy|shadow_[a-z0-9_]{1,48})\z/', $target)
            || (app()->runningUnitTests() && $target === 'ww_test' && config('legacy.fixture_connection') === 'legacy_fixture'), 'shadow_name_required');
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true) ?: '';
        }
        LegacyFailure::unless(strlen($key) >= 32, 'manifest_key_required');
        LegacyFailure::unless(DB::connection()->getDriverName() === 'pgsql'
            && DB::connection()->getDatabaseName() === $target
            && DB::selectOne('SELECT current_database() AS name', [], false)->name === $target, 'shadow_mismatch');

        $env = new self($namespace, $target, $schema, $directory, $file, $write, $key);
        $identity = DB::table('legacy_runs')->value('identity_digest');
        LegacyFailure::unless($identity === null || hash_equals($identity, $env->identity()), 'origin_namespace_or_key_changed');

        return $env;
    }

    public function identity(): string
    {
        return $this->digest('source_identity', $this->namespace);
    }

    public function source(): Connection
    {
        // Test fixtures live on an independent connection in its own pg_temp schema.
        if (app()->runningUnitTests() && config('legacy.fixture_connection') === 'legacy_fixture') {
            $source = DB::connection('legacy_fixture');
            $temporary = $source->selectOne('SELECT nspname FROM pg_namespace WHERE oid = pg_my_temp_schema()');
            LegacyFailure::unless($source !== DB::connection() && $temporary?->nspname === $this->schema, 'invalid_fixture');

            return $source;
        }

        $url = (string) config('legacy.source_url');
        LegacyFailure::unless((bool) preg_match('~\A(?:postgres(?:ql)?|pgsql)://~', $url), 'source_required');
        $settings = (new ConfigurationUrlParser)->parseConfiguration(['url' => $url]);
        LegacyFailure::unless(($settings['driver'] ?? null) === 'pgsql'
            && isset($settings['database'], $settings['host'], $settings['username'])
            && $settings['database'] !== $this->target, 'source_must_be_separate');
        $source = DB::build([
            'name' => 'legacy_snapshot',
            'charset' => 'utf8',
            'search_path' => 'pg_catalog',
            'sslmode' => $settings['sslmode'] ?? 'verify-full',
        ] + array_intersect_key($settings, array_flip(['driver', 'database', 'host', 'port', 'username', 'password', 'sslrootcert'])));

        LegacyFailure::unless($source->selectOne('SELECT current_database() AS name')->name !== $this->target, 'source_must_be_separate');

        return $source;
    }

    public function digest(string $purpose, #[SensitiveParameter] mixed $data): string
    {
        return hash_hmac('sha256', $this->namespace."\0".$purpose."\0".self::encode($data), $this->key);
    }

    public function sourceKey(string $table, int $id): string
    {
        return $this->digest('origin', [$table, $id]);
    }

    public static function encode(#[SensitiveParameter] mixed $value): string
    {
        return json_encode(self::ordered($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function ordered(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::ordered(...), $value);
    }
}
