<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Support\MenuAkses;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Halaman "Akses Menu" (Sistem) — centang menu mana yang boleh dilihat tiap peran.
 *
 * Satu section per peran, tiap section berisi daftar menu. Yang dicentang =
 * menu itu TAMPIL untuk peran tersebut. Super Admin tidak tampil di sini karena
 * selalu melihat semua menu (fail-safe, jangan sampai admin bisa mengunci diri).
 *
 * Penyimpanan memakai permission Spatie `menu:<slug>` yang di-assign ke role.
 * Untuk menyembunyikan/menampilkan menu di sidebar, lihat
 * App\Support\MenuAkses::boleh() yang dipanggil dari hook NavigationItem.
 */
class AksesMenu extends Page
{
    protected static ?string $title = 'Akses Menu';

    protected static ?string $navigationLabel = 'Akses Menu';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 3;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill($this->muatData());
    }

    /** @return array<string, array<int, string>> */
    private function muatData(): array
    {
        $this->tanamPermission();

        $data = [];
        foreach ($this->peran() as $role) {
            $data[$role->name] = $role->permissions
                ->pluck('name')
                ->filter(fn (string $name): bool => str_starts_with($name, MenuAkses::PREFIX))
                ->map(fn (string $name): string => substr($name, strlen(MenuAkses::PREFIX)))
                ->values()
                ->all();
        }

        return $data;
    }

    /** Pastikan seluruh permission menu ada sebelum form dibuka. */
    private function tanamPermission(): void
    {
        foreach (array_keys(MenuAkses::MENUS) as $slug) {
            Permission::firstOrCreate([
                'name' => MenuAkses::permission($slug),
                'guard_name' => 'web',
            ]);
        }

        MenuAkses::lupakanCache();
    }

    /** Label ramah untuk nama peran (mis. `admin` → "Admin (Finance)"). */
    private static function labelPeran(string $nama): string
    {
        $enum = \App\Enums\Role::tryFrom($nama);

        return $enum?->getLabel() ?? $nama;
    }

    /** @return array<int, Role> */
    private function peran(): array
    {
        return Role::query()
            ->where('name', '!=', 'super_admin')
            ->orderBy('name')
            ->get()
            ->all();
    }

    public function form(Schema $schema): Schema
    {
        $section = [];

        foreach ($this->peran() as $role) {
            $section[] = Section::make(self::labelPeran($role->name))
                ->description('Menu yang boleh dilihat peran ini.')
                ->schema([
                    CheckboxList::make($role->name)
                        ->label('Menu')
                        ->options(MenuAkses::MENUS)
                        ->columns(2),
                ]);
        }

        return $schema
            ->components($section)
            ->statePath('data');
    }

    public function simpan(): void
    {
        $data = $this->form->getState();

        foreach ($data as $roleName => $slugs) {
            $role = Role::query()->where('name', $roleName)->first();

            if (! $role instanceof Role) {
                continue;
            }

            $permission = Permission::query()
                ->whereIn('name', array_map(MenuAkses::permission(...), (array) $slugs))
                ->where('guard_name', 'web')
                ->get();

            $role->syncPermissions($permission);
        }

        MenuAkses::lupakanCache();

        Notification::make()
            ->title('Akses menu disimpan')
            ->success()
            ->send();
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('simpan')
                    ->footer([
                        Actions::make([
                            Action::make('simpan')
                                ->label('Simpan')
                                ->submit('simpan')
                                ->keyBindings(['mod+s']),
                        ]),
                    ]),
            ]);
    }

    /** Halaman ini hanya untuk Super Admin. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isAdmin();
    }
}