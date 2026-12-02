<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\Role;
use App\Models\Marketing;
use App\Models\User;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * Form akun pengguna.
 *
 * TIDAK ada dropdown "pilih marketing" di sini — dan itu disengaja.
 *
 * Satu orang marketing = satu akun, dan akunnya sudah dibuatkan otomatis
 * (MarketingUserSeeder) berikut tautan ke baris master `marketings`. Dropdown
 * lama menampilkan nama marketing yang sudah punya akun, jadi admin yang
 * sedang menautkan mengira sedang membuat orang baru. Nama pun jadi punya dua
 * tempat (Nama Lengkap + dropdown master) yang bisa saling menyimpang.
 *
 * Untuk menambah marketing baru: pilih role Marketing, ketik namanya di Nama
 * Lengkap. Baris master dibuatkan otomatis oleh User::saving() dan langsung
 * tertaut — satu tempat mengetik nama, satu sumber kebenaran.
 */
class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Akun')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Lengkap')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set, string $operation): void {
                                // Isikan username dari nama supaya admin tidak
                                // mengetik hal yang sama dua kali. Hanya saat
                                // membuat akun, dan hanya bila masih kosong.
                                if ($operation === 'create' && blank($get('username')) && filled($state)) {
                                    $set('username', Str::slug($state));
                                }
                            })
                            ->rule(fn (Get $get): Closure => self::namaMarketingBelumDipakai($get))
                            ->helperText(fn (Get $get): string => $get('role') === Role::Marketing
                                ? 'Nama orang marketing. Baris data marketingnya dibuatkan otomatis bila belum ada.'
                                : 'Nama pengguna panel.'),
                        TextInput::make('username')
                            ->label('Username')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->helperText('Dipakai untuk login, bukan email.'),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->helperText('Opsional — boleh dikosongkan.'),
                        TextInput::make('password')
                            ->label('Password')
                            ->password()
                            ->revealable()
                            ->maxLength(255)
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText('Kosongkan bila tidak ingin mengubah password.'),
                    ])
                    ->columns(2),
                Section::make('Peran & Penempatan')
                    ->schema([
                        Select::make('role')
                            ->label('Role')
                            ->options(Role::class)
                            ->default(Role::Gudang->value)
                            ->required()
                            ->live()
                            ->native(false),
                        Toggle::make('aktif')
                            ->label('Aktif')
                            ->default(true)
                            ->helperText('Pengguna non-aktif tidak bisa login ke panel.'),
                        Select::make('gudang_id')
                            ->label('Gudang')
                            ->relationship('gudang', 'nama')
                            ->searchable()
                            ->preload()
                            ->required(fn (Get $get): bool => in_array($get('role'), [Role::Gudang, Role::Logistik], true))
                            ->visible(fn (Get $get): bool => in_array($get('role'), [Role::Gudang, Role::Logistik], true))
                            ->helperText('Wajib: akun gudang tanpa gudang tidak bisa melihat aset apa pun.'),
                    ])
                    ->columns(2),
            ]);
    }

    /**
     * Satu orang marketing hanya boleh punya satu akun.
     *
     * Tanpa ini, dua akun bisa menunjuk baris master yang sama dan keduanya
     * melihat data yang identik — selisih angka jadi sulit dilacak.
     */
    private static function namaMarketingBelumDipakai(Get $get): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get): void {
            if ($get('role') !== Role::Marketing || blank($value)) {
                return;
            }

            $nama = trim((string) $value);

            $master = Marketing::query()
                ->whereRaw('LOWER(nama) = ?', [Str::lower($nama)])
                ->first();

            if (! $master instanceof Marketing) {
                return;
            }

            $sudahPunyaAkun = User::query()
                ->where('marketing_id', $master->id)
                ->when(filled($get('id')), fn ($q) => $q->whereKeyNot($get('id')))
                ->exists();

            if ($sudahPunyaAkun) {
                $fail("Marketing \"{$master->nama}\" sudah punya akun. Satu marketing hanya boleh satu akun.");
            }
        };
    }
}
