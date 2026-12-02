<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['setoran_id', 'unit_id', 'nilai'])]
class SetoranItem extends Model
{
    public function setoran(): BelongsTo
    {
        return $this->belongsTo(Setoran::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
