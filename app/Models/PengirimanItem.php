<?php

namespace App\Models;

use App\Enums\HasilPengiriman;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pengiriman_id', 'unit_id', 'status', 'catatan'])]
class PengirimanItem extends Model
{
    public function pengiriman(): BelongsTo
    {
        return $this->belongsTo(Pengiriman::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    protected function casts(): array
    {
        return [
            'status' => HasilPengiriman::class,
        ];
    }
}
