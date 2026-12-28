<?php

declare(strict_types=1);

namespace App\Domain\Entries\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class Revision extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'id', 'revision', 'effective_month', 'country', 'track', 'currency', 'pack_version', 'calculation_version', 'created_at',
    ];
}
