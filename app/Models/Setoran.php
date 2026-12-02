<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\StatusSetoran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Tagihan setoran sales per periode (Senin–Jumat).
 */
#[Fillable([
    'no', 'marketing_id', 'periode_mulai', 'periode_akhir',
    'total', 'jumlah_gb', 'status', 'bukti_transfer', 'tgl_setor',
    'catatan', 'user_id',
])]
class Setoran extends Model
{
    protected $table = 'setorans';
    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Setoran $s): void {
            if (blank($s->user_id)) {
                $s->user_id = Auth::id();
            }
        });

        static::created(function (Setoran $s): void {
            if (blank($s->no)) {
                //Dokumen baru memakai TRX-0001 (4 digit, seperti TRJ-0001).
                //Dokumen lama tetap membawa nomor ST-00001 yang sudah tersimpan.
                $s->no = 'TRX-'.str_pad((string) $s->id, 4, '0', STR_PAD_LEFT);
                $s->saveQuietly();
            }
        });
    }

    /** Admin/supervisor lihat semua; marketing hanya miliknya. */
    public function scopeUntukPengguna(Builder $query, ?User $user = null): Builder
    {
        $user ??= Auth::user();

        if (! $user instanceof User
            || $user->bolehLihatSemua()
            || $user->role === Role::Admin
        ) {
            return $query;
        }

        if ($user->role === Role::Marketing && $user->marketing_id !== null) {
            return $query->where('marketing_id', $user->marketing_id);
        }

        return $query->whereRaw('1 = 0');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SetoranItem::class);
    }

    public function marketing(): BelongsTo
    {
        return $this->belongsTo(Marketing::class);
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected function casts(): array
    {
        return [
            'periode_mulai' => 'date',
            'periode_akhir' => 'date',
            'tgl_setor' => 'date',
            'status' => StatusSetoran::class,
        ];
    }
}
