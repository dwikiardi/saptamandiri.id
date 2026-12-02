<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Target penjualan per marketing / bulan / tahun.
 *
 * `bulan` null berarti target setahun penuh.
 */
#[Fillable(['marketing_id', 'tahun', 'bulan', 'nilai'])]
class Target extends Model
{
    /**
     * @return BelongsTo<Marketing, $this>
     */
    public function marketing(): BelongsTo
    {
        return $this->belongsTo(Marketing::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'bulan' => 'integer',
            'nilai' => 'decimal:2',
        ];
    }
}
