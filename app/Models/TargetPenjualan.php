<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TargetPenjualan extends Model
{
    use HasFactory;

    protected $fillable = ['marketing_id', 'tahun', 'target_tahunan', 'target_bulanan', 'aktif'];

    /** @return BelongsTo<Marketing, $this> */
    public function marketing(): BelongsTo
    {
        return $this->belongsTo(Marketing::class);
    }

    public function targetBulananEfektif(): int
    {
        return (int) ($this->target_bulanan ?? floor($this->target_tahunan / 12));
    }

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'target_tahunan' => 'integer',
            'target_bulanan' => 'integer',
        ];
    }
}