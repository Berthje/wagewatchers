<?php

declare(strict_types=1);

namespace App\Domain\Entries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class EntrySeries extends Model
{
    use HasUuids;

    protected $table = 'entry_series';

    public $timestamps = false;

    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class, 'series_id');
    }
}
