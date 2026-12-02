<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\TimMarketing;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name', 'username', 'email', 'password',
    'role', 'gudang_id', 'marketing_id', 'aktif', 'avatar',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    /**
     * WAJIB di produksi: tanpa implementasi FilamentUser, Filament hanya
     * mengizinkan akses panel bila config('app.env') === 'local'.
     * Di produksi middleware Authenticate melakukan abort(403) — login
     * tampak berhasil lalu langsung ditolak.
     *
     * F1: user non-aktif tidak boleh masuk sama sekali.
     */
    /**
     * Foto profil untuk topbar & menu user Filament.
     *
     * Disimpan di disk `public` (storage/app/public/avatar) dan disajikan
     * lewat symlink public/storage. Null = Filament memakai inisial nama.
     */
    public function getFilamentAvatarUrl(): ?string
    {
        return filled($this->avatar)
            ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->avatar)
            : null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->bolehMasukPanel();
    }

    /**
     * Jaga tautan akun marketing ↔ baris master `marketings`.
     *
     * Ditaruh di model, bukan di form, supaya SEMUA jalur tulis ikut aturan
     * yang sama: panel, seeder, import, CLI. Kalau hanya di form, akun yang
     * dibuat lewat seeder atau perintah artisan bisa lolos tanpa tautan dan
     * diam-diam melihat nol unit.
     *
     * Aturannya:
     * - role bukan marketing → lepaskan tautan, supaya satu baris master tidak
     *   dipakai dua akun;
     * - marketing tanpa tautan → cari baris master yang namanya cocok; bila
     *   belum ada, buatkan.
     *
     * Nama di baris master SENGAJA tidak pernah diubah dari sini. Nama itu
     * data hasil impor Excel yang dipakai untuk mencocokkan unit dan laporan;
     * menggantinya otomatis akan memutus pencocokan impor berikutnya. Nama
     * akun boleh berbeda huruf besar-kecilnya — pencocokannya tidak peka.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->role !== Role::Marketing) {
                // Satu baris master tidak boleh dipakai dua akun, jadi tautan
                // dilepas begitu akunnya bukan marketing lagi.
                $user->marketing_id = null;

                return;
            }

            if ($user->marketing_id === null) {
                $user->marketing_id = static::masterMarketingUntuk($user)?->id;
            }
        });

        static::saved(function (User $user): void {
            // Sinkronkan peran Spatie untuk akun yang dibuat/diubah lewat panel.
            $nama = $user->role instanceof Role ? $user->role->value : (string) $user->role;

            if (in_array($nama, ['super_admin', 'admin', 'supervisor', 'gudang', 'marketing', 'logistik'], true)) {
                $user->assignRole($nama);
            }
        });
    }

    /**
     * Cari baris master untuk sebuah akun marketing, buat bila belum ada.
     *
     * Pencocokan memakai nama apa adanya, lalu versi case-insensitive sebagai
     * cadangan — data master hasil impor Excel memakai huruf kecil semua,
     * sementara nama akun biasanya ditulis dengan huruf besar di awal.
     */
    protected static function masterMarketingUntuk(User $user): ?Marketing
    {
        $nama = trim((string) $user->name);

        if ($nama === '') {
            return null;
        }

        $adaSebelumnya = Marketing::query()->whereRaw('LOWER(nama) = ?', [Str::lower($nama)])->first();

        if ($adaSebelumnya instanceof Marketing) {
            return $adaSebelumnya;
        }

        return Marketing::query()->create([
            'nama' => $nama,
            'tim' => TimMarketing::Barat,
            'aktif' => true,
        ]);
    }

    /**
     * @return BelongsTo<Gudang, $this>
     */
    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    /**
     * @return BelongsTo<Marketing, $this>
     */
    public function marketing(): BelongsTo
    {
        return $this->belongsTo(Marketing::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    /**
     * Admin & supervisor melihat seluruh data; role lain dibatasi gudangnya.
     */
    public function bolehLihatSemua(): bool
    {
        return $this->role instanceof Role && $this->role->melihatSemua();
    }

    /** Alur verifikasi pembayaran dan finalisasi status barang. */
    public function bolehVerifikasiPembayaran(): bool
    {
        return $this->role instanceof Role && in_array(
            $this->role,
            [Role::SuperAdmin, Role::Admin],
            true
        );
    }

    /**
     * Apakah user ini boleh masuk ke panel.
     *
     * Role `marketing` mengikuti setelan `config('smi.marketing.akses_panel')`.
     * Selama klien belum mengonfirmasi, akun marketing tidak bisa login —
     * jadi arsitekturnya siap tanpa membuka akses lebih awal (PLAN §7b).
     *
     * Dipakai `canAccessPanel()` DAN middleware login, supaya user yang sudah
     * punya sesi ikut tertolak begitu setelannya dimatikan.
     */
    public function bolehMasukPanel(): bool
    {
        if (! $this->aktif) {
            return false;
        }

        if ($this->role === Role::Marketing) {
            return (bool) config('smi.marketing.akses_panel');
        }

        return true;
    }

    /**
     * Scope data milik user ini sendiri, tanpa memandang peran.
     *
     * Untuk role `marketing` ini WAJIB: mereka tidak punya `gudang_id`, jadi
     * kalau memakai batas gudang mereka akan melihat nol data. Dipakai bersama
     * `scopeUntukPengguna()` — lihat komentar di sana.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUntukMarketing(Builder $query, ?self $user = null): Builder
    {
        $user ??= Auth::user();

        if (! $user instanceof self || $user->marketing_id === null) {
            return $query;
        }

        return $query->where('marketing_id', $user->marketing_id);
    }

    /**
     * Apakah menu sidebar ini boleh dilihat user?
     *
     * Nama permission = `menu:<slug>` (lihat App\Support\MenuAkses).
     * Diperiksa bersamaan dengan gate kode resource: menu tampil hanya bila
     * kode mengizinkan DAN setelan peran mengizinkan.
     */
    public function bolehMenu(string $slug): bool
    {
        if (! $this->exists) {
            return true;
        }

        return $this->can('menu:'.$slug);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'aktif' => 'boolean',
        ];
    }
}
