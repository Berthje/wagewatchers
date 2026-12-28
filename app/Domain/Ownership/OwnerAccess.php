<?php

declare(strict_types=1);

namespace App\Domain\Ownership;

use App\Domain\Entries\EntryService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Session slots hold unrelated, random per-series grants. Every use checks the
 * grant in PostgreSQL under the same series lock as the read or mutation.
 */
final readonly class OwnerAccess
{
    private const DEVICES = 'ww_devices';

    /** Always take the series lock before locking its keys, grants or invitations. */
    public static function lockSeries(string $series): bool
    {
        return Str::isUuid($series)
            && DB::table('entry_series')->where('id', $series)->lockForUpdate()->first(['id']) !== null;
    }

    private function current(string $series): ?object
    {
        $secret = request()->session()->get('entry_grants', [])[$series] ?? null;
        if (! $secret || ! self::lockSeries($series)) {
            return null;
        }

        $query = DB::table('entry_grants')->where('series_id', $series)
            ->where('digest', Capabilities::digest('grant', $secret));
        $grant = $query->where('last_used_at', '>', now()->subMinutes(30))
            ->where('expires_at', '>', now())->lockForUpdate()->first();
        if (! $grant) {
            request()->session()->forget('entry_grants.'.$series);

            return null;
        }

        $query->update(['last_used_at' => now()]);

        return $grant;
    }

    public static function fresh(object $grant): bool
    {
        return $grant->mode === 'owner' && $grant->fresh_until && Carbon::parse($grant->fresh_until)->isFuture();
    }

    public function requireGrant(string $series, string $permission = 'view'): object
    {
        $grant = $this->current($series) ?? PrivateRequest::deny();
        if ($permission !== 'view' && $grant->mode !== 'owner') {
            PrivateRequest::deny(403, 'temporary_access');
        }

        if ($permission === 'fresh' && ! self::fresh($grant)) {
            PrivateRequest::deny(403, 'fresh_proof_required');
        }

        return $grant;
    }

    /** Caller holds the series lock and has verified a root, device or one-use pairing proof. */
    public function issue(string $series, string $mode = 'owner', ?Carbon $freshUntil = null): object
    {
        $previous = request()->session()->get('entry_grants', [])[$series] ?? null;
        if ($previous) {
            $digest = Capabilities::digest('grant', $previous);
            DB::table('device_pairings')->where('approver_digest', $digest)->delete();
            DB::table('entry_grants')->where('series_id', $series)->where('digest', $digest)->delete();
        }

        $secret = Capabilities::secret();
        $grant = [
            'series_id' => $series,
            'digest' => Capabilities::digest('grant', $secret),
            'mode' => $mode,
            'fresh_until' => $mode === 'owner' ? $freshUntil : null,
            'last_used_at' => now(),
            'expires_at' => $mode === 'owner' ? now()->addHours(8) : now()->addMinutes(15),
        ];
        DB::table('entry_grants')->insert($grant);
        request()->session()->put('entry_grants.'.$series, $secret);

        return (object) $grant;
    }

    public static function issueKey(string $series): string
    {
        DB::table('recovery_keys')->where('series_id', $series)->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
        $generation = DB::table('recovery_keys')->where('series_id', $series)->max('generation') + 1;
        [$code, $fields] = Capabilities::issue(Capabilities::ENTRY);
        DB::table('recovery_keys')->insert($fields + [
            'series_id' => $series, 'generation' => $generation, 'created_at' => now(),
        ]);

        return $code;
    }

    public static function acknowledge(string $series): void
    {
        DB::table('submission_receipts')->where('series_id', $series)->whereNull('acknowledged_at')
            ->update(['acknowledged_at' => now()]);
    }

    /** Erase the local selector as well as revoking all connected browsers. */
    public function revokeAll(string $series): void
    {
        foreach (['entry_grants', 'remembered_devices', 'device_pairings'] as $table) {
            DB::table($table)->where('series_id', $series)->delete();
        }
        request()->session()->forget('entry_grants.'.$series);
        $devices = $this->devices();
        if (isset($devices[$series])) {
            unset($devices[$series]);
            $this->setDevices($devices);
        }
    }

    private function devices(): array
    {
        $value = request()->cookie(self::DEVICES);
        $devices = is_string($value) ? json_decode($value, true) : null;

        return is_array($devices) ? $devices : [];
    }

    private function setDevices(array $devices): void
    {
        if (! $devices) {
            PrivateRequest::cookie(request(), self::DEVICES, null);

            return;
        }

        PrivateRequest::cookie(request(), self::DEVICES, json_encode($devices, JSON_THROW_ON_ERROR),
            max(array_column($devices, 'expiry')));
    }

    private function device(string $series, array $devices): ?object
    {
        if (! isset($devices[$series])) {
            return null;
        }

        return DB::table('remembered_devices')->where('series_id', $series)
            ->where('digest', Capabilities::digest('device', $devices[$series]['token']))
            ->where('expires_at', '>', now())->lockForUpdate()->first();
    }

    public function remember(string $series): Carbon
    {
        $devices = $this->devices();
        $old = $this->device($series, $devices);
        if ($old) {
            DB::table('remembered_devices')->where('digest', $old->digest)->delete();
        }

        $expiry = now()->addDays(90);
        $devices[$series] = ['token' => Capabilities::secret(), 'expiry' => $expiry->timestamp];
        if (count($devices) > 10) {
            PrivateRequest::deny(409, 'remember_limit');
        }

        DB::table('remembered_devices')->insert([
            'digest' => Capabilities::digest('device', $devices[$series]['token']),
            'series_id' => $series,
            'expires_at' => $expiry,
        ]);
        $this->setDevices($devices);

        return $expiry;
    }

    private function description(object $grant, ?object $device): array
    {
        return [
            'mode' => $grant->mode,
            'fresh_until' => self::fresh($grant) ? Carbon::parse($grant->fresh_until)->toIso8601String() : null,
            'expires_at' => Carbon::parse($grant->expires_at)->min(now()->addMinutes(30))->toIso8601String(),
            'remembered_until' => $device ? Carbon::parse($device->expires_at)->toIso8601String() : null,
        ];
    }

    public function entry(array $entry, object $grant): array
    {
        $entry['access'] = $this->description($grant, $this->device($grant->series_id, $this->devices()));

        return $entry;
    }

    public function history(EntryService $entries, object $grant, ?object $device = null): array
    {
        $device ??= $this->device($grant->series_id, $this->devices());
        $access = $this->description($grant, $device);

        return array_map(fn ($entry) => $entry + ['access' => $access], $entries->history($grant->series_id));
    }

    /** Exchange each valid remembered proof once on resume, without extending its absolute life. */
    public function all(EntryService $entries): array
    {
        $devices = $original = $this->devices();
        $series = array_unique([...array_keys(request()->session()->get('entry_grants', [])), ...array_keys($devices)]);
        sort($series);

        $result = [];
        $resumed = false;
        foreach ($series as $id) {
            $grant = $this->current($id);
            if (! $grant && ! self::lockSeries($id)) {
                request()->session()->forget('entry_grants.'.$id);
                unset($devices[$id]);

                continue;
            }

            $device = $this->device($id, $devices);
            if (! $device) {
                unset($devices[$id]);
            } elseif (! $grant || $grant->mode === 'temporary') {
                $devices[$id]['token'] = Capabilities::secret();
                DB::table('remembered_devices')->where('digest', $device->digest)->update([
                    'digest' => Capabilities::digest('device', $devices[$id]['token']),
                ]);
                $grant = $this->issue($id);
                $resumed = true;
            }

            if ($grant) {
                array_push($result, ...$this->history($entries, $grant, $device));
            }
        }

        if ($devices !== $original) {
            $this->setDevices($devices);
        }
        if ($resumed) {
            request()->session()->regenerate(true);
        }

        return $result;
    }

    public function disconnectBrowser(): void
    {
        $devices = $this->devices();
        $grants = request()->session()->get('entry_grants', []);
        $series = array_unique([...array_keys($grants), ...array_keys($devices)]);
        sort($series);

        foreach ($series as $id) {
            if (! self::lockSeries($id)) {
                continue;
            }

            if (isset($grants[$id])) {
                $digest = Capabilities::digest('grant', $grants[$id]);
                if (DB::table('entry_grants')->where('series_id', $id)->where('digest', $digest)->delete()) {
                    DB::table('device_pairings')->where('approver_digest', $digest)->delete();
                    self::acknowledge($id);
                }
            }

            if ($device = $this->device($id, $devices)) {
                DB::table('remembered_devices')->where('digest', $device->digest)->delete();
            }
        }

        $this->setDevices([]);
    }
}
