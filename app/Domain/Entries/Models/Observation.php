<?php

declare(strict_types=1);

namespace App\Domain\Entries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Observation extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'current_revision_id', 'source', 'submitted_at', 'effective_month', 'ends_before', 'is_initial',
    ];

    public function revisions(): HasMany
    {
        return $this->hasMany(Revision::class);
    }

    public function currentRevision(): BelongsTo
    {
        return $this->belongsTo(Revision::class, 'current_revision_id');
    }
}
