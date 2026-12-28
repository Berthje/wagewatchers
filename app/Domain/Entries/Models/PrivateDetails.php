<?php

declare(strict_types=1);

namespace App\Domain\Entries\Models;

use Illuminate\Database\Eloquent\Model;

/** Never include these fields in an automatically serialised model or an analytical fact. */
final class PrivateDetails extends Model
{
    public const array FIELDS = ['raw_title', 'company_name', 'notes'];

    protected $table = 'entry_private_details';

    protected $primaryKey = 'revision_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['revision_id', ...self::FIELDS];

    protected $hidden = self::FIELDS;

    protected function casts(): array
    {
        return array_fill_keys(self::FIELDS, 'encrypted');
    }
}
