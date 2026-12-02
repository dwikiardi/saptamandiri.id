<?php

namespace App\Models;

use App\Enums\HasilPengiriman;
use App\Enums\Role;
use App\Enums\StatusPengiriman;
use App\Support\KodeBuffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Dokumen pengiriman ekspedisi — satu baris = satu kirim ke client.
 */
#[Fillable([
    'no', 'tanggal', 'gudang_id', 'customer_id',
    'status', 'catatan', 'user_id',
])]
class Pengiriman extends Model
{
    protected $table = 'pengirimans';
    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Pengiriman $p): void {
            if (blank($p->user_id)) {
                $p->user_id = Auth::id();
            }
        });

        static::created(function (Pengiriman $p): void {
            if (blank($p->no)) {
                $p->no = KodeBuffer::format((int) $p->id, 'PK');
                $p->saveQuietly();
            }
        });
    }

    /** Batasi query ke gudang user (admin/supervisor lihat semua). */
    public function scopeUntukPengguna(Builder $query, ?User $user = null): Builder
    {
        $user ??= Auth::user();

        if (! $user instanceof User
            || $user->bolehLihatSemua()
            || $user->role === Role::Admin
        ) {
            return $query;
        }

        if ($user->gudang_id === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('gudang_id', $user->gudang_id);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PengirimanItem::class);
    }

    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function totalLaku(): int
    {
        return (int) $this->items()->where('status', HasilPengiriman::Laku->value)->count();
    }

    public function totalDikirim(): int
    {
        return (int) $this->items()->count();
    }

    /**
     * Dokumen dianggap selesai hanya kalau TIDAK ada unit yang masih di jalan
     * (`dikirim`) atau masih dipinjam. Unit dipinjam bukan laporan final —
     * ekspedisi masih harus melaporkannya lagi nanti, jadi dokumennya tetap
     * terbuka dan tetap bisa dilaporkan.
     */
    public function sudahDilaporkan(): bool
    {
        return (int) $this->items()
            ->whereIn('status', [HasilPengiriman::Dikirim->value, HasilPengiriman::Dipinjam->value])
            ->count() === 0;
    }

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'status' => StatusPengiriman::class,
        ];
    }
}
