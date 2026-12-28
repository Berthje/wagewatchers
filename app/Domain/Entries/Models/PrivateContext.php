<?php

declare(strict_types=1);

namespace App\Domain\Entries\Models;

use Illuminate\Database\Eloquent\Model;

/** Optional private context is read only through the revision's owner history. */
final class PrivateContext extends Model
{
    public const array FIELDS = [
        'working_days', 'remote_days', 'work_life', 'agreement', 'pay_scale', 'director_gross_month',
    ];

    protected $table = 'entry_private_context';

    protected $primaryKey = 'revision_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['revision_id', 'track', ...self::FIELDS];

    protected $hidden = ['revision_id', 'track', ...self::FIELDS];

    protected function casts(): array
    {
        return [
            'agreement' => 'encrypted',
            'pay_scale' => 'encrypted',
        ];
    }
}
