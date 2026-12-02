<?php

namespace App\Models;

use App\Enums\TimMarketing;
use Database\Factories\MarketingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nama', 'tim', 'area', 'aktif'])]
class Marketing extends Model
{
    /** @use HasFactory<MarketingFactory> */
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
            'tim' => TimMarketing::class,
            'aktif' => 'boolean',
        ];
    }
}
