<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AksesTerbatas;
use App\Models\BarangVarian;
use App\Models\Setting;
use App\Models\User;
use App\Support\MenuAkses;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Pengaturan tarif SMI (Plan §F1 & §8).
 *
 * Semua persentase yang sebelumnya "tertanam" di Excel dipindahkan ke sini,
 * sehingga bisa diubah tanpa deploy ulang. Nilai awalnya sama persis dengan
 * Excel: PPN 11%, setor SMI 40%, tim leader 10%.
 */
class Pengaturan extends Page
{
    use AksesTerbatas;

    /**
     * Tarif & persentase = admin saja.
     *
     * Menimpa default trait yang mengizinkan supervisor. Gerbang asli halaman
     * ini `isAdmin()`, dan test lama (AksesPanelTest) menuntut supervisor
     * ditolak — jangan dilonggarkan tanpa keputusan klien.
     *
     * @return array<int, \App\Enums\Role>
     */
    protected static function roleYangBoleh(): array
    {
        return [\App\Enums\Role::SuperAdmin];
    }

    protected string $view = 'filament.pages.pengaturan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|\UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Pengaturan Tarif';

    protected static ?string $navigationLabel = 'Pengaturan Tarif';

    /**
     * @var array<string, mixed> | null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            Setting::PPN_PERSEN => Setting::get(Setting::PPN_PERSEN),
            Setting::PERSEN_SETOR_SMI => Setting::get(Setting::PERSEN_SETOR_SMI),
            Setting::PERSEN_TIM_LEADER => Setting::get(Setting::PERSEN_TIM_LEADER),
            Setting::KURS_USD_IDR => Setting::get(Setting::KURS_USD_IDR),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Tarif & Persentase')
                    ->description('Dipakai untuk menghitung setor SMI, profit SMI, PPN, dan komisi tim leader.')
                    ->schema([
                        TextInput::make(Setting::PPN_PERSEN)
                            ->label('PPN')
                            ->numeric()
                            ->suffix('%')
                            ->required()
                            ->minValue(0)
                            ->maxValue(100)
                            ->default(Setting::DEFAULTS[Setting::PPN_PERSEN]),
                        TextInput::make(Setting::PERSEN_SETOR_SMI)
                            ->label('Persentase Setor SMI')
                            ->numeric()
                            ->suffix('%')
                            ->required()
                            ->minValue(0)
                            ->maxValue(100)
                            ->default(Setting::DEFAULTS[Setting::PERSEN_SETOR_SMI])
                            ->helperText('Setor SMI = Price List − (Price List × persentase ini).'),
                        TextInput::make(Setting::PERSEN_TIM_LEADER)
                            ->label('Persentase Tim Leader')
                            ->numeric()
                            ->suffix('%')
                            ->required()
                            ->minValue(0)
                            ->maxValue(100)
                            ->default(Setting::DEFAULTS[Setting::PERSEN_TIM_LEADER]),
                        TextInput::make(Setting::KURS_USD_IDR)
                            ->label('Kurs USD → IDR')
                            ->numeric()
                            ->prefix('Rp')
                            ->required()
                            ->minValue(1)
                            ->default(Setting::DEFAULTS[Setting::KURS_USD_IDR])
                            ->helperText('Dipakai hanya untuk nilai setara Rupiah dari harga dolar.'),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public function simpan(): void
    {
        /** @var array<string, mixed> $data */
        $data = $this->form->getState();

        foreach ($data as $key => $value) {
            Setting::set($key, is_scalar($value) ? $value : null);
        }

        Notification::make()
            ->title('Pengaturan tarif tersimpan')
            ->success()
            ->send();
    }

    /**
     * Setor SMI & profit SMI tersimpan di tiap varian. Setelah tarif diubah,
     * tombol ini menyamakan seluruh varian dengan tarif terbaru.
     */
    public function hitungUlangSemuaVarian(): void
    {
        $jumlah = 0;

        BarangVarian::query()->chunkById(200, function ($varians) use (&$jumlah): void {
            foreach ($varians as $varian) {
                $varian->save();
                $jumlah++;
            }
        });

        Notification::make()
            ->title("{$jumlah} varian dihitung ulang")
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
                            Action::make('hitungUlang')
                                ->label('Hitung ulang semua varian')
                                ->color('gray')
                                ->action(fn () => $this->hitungUlangSemuaVarian()),
                        ]),
                    ]),
            ]);
    }

    /**
     * Halaman ini hanya untuk Admin — atau peran yang diberi menu
     * "Pengaturan Tarif" di halaman Akses Menu.
     *
     * Catatan: menyimpan tarif di sini menghitung ulang SEMUA varian, jadi
     * beri menu ini hanya ke peran yang memang mengurus harga.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->isAdmin() || MenuAkses::boleh($user, 'Pengaturan Tarif'));
    }
}
