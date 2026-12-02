<?php

namespace App\Models;

use App\Enums\GudangTipe;
use Database\Factories\GudangFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'pic', 'cabang', 'tipe', 'aktif'])]
class Gudang extends Model
{
    /** @use HasFactory<GudangFactory> */
    use HasFactory;

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipe' => GudangTipe::class,
            'aktif' => 'boolean',
        ];
    }
}
