<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/** Dokumen TRJ-xxxxx; satu kali Tandai Terjual = satu dokumen unik. */
#[Fillable(['no', 'marketing_id', 'tgl_terjual', 'jumlah_gb', 'catatan', 'user_id'])]
class Penjualan extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Penjualan $p): void {
            if (blank($p->user_id)) {
                $p->user_id = Auth::id();
            }
        });

        static::created(function (Penjualan $p): void {
            if (blank($p->no)) {
                $p->no = 'TRJ-'.str_pad((string) $p->id, 4, '0', STR_PAD_LEFT);
                $p->saveQuietly();
            }
        });
    }

    /** SuperAdmin/Admin/Supervisor see all; Marketing sees own documents. */
    public function scopeUntukPengguna(Builder $query, ?User $user = null): Builder
    {
        $user ??= Auth::user();

        if (! $user instanceof User
            || $user->bolehLihatSemua()
            || in_array($user->role, [\App\Enums\Role::Admin, \App\Enums\Role::Supervisor], true)
        ) {
            return $query;
        }

        if ($user->role === \App\Enums\Role::Marketing && $user->marketing_id !== null) {
            return $query->where('marketing_id', $user->marketing_id);
        }

        return $query->whereRaw('1 = 0');
    }

    /** @return HasMany<Unit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    /** @return BelongsTo<Marketing, $this> */
    public function marketing(): BelongsTo
    {
        return $this->belongsTo(Marketing::class);
    }

    /** @return BelongsTo<User, $this> */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected function casts(): array
    {
        return ['tgl_terjual' => 'date'];
    }
}
