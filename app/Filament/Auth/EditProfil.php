<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Profil milik sendiri — setiap user yang bisa login berhak membukanya.
 *
 * Menimpa EditProfile bawaan Filament untuk tiga hal yang khas aplikasi ini:
 *
 * 1. Kredensial login adalah `username`, bukan `email`. Field email tetap ada
 *    tapi OPSIONAL — sebagian akun (mis. sales hasil impor) tidak punya email,
 *    dan field wajib akan mengunci mereka dari halaman ini.
 * 2. Ada unggahan foto profil.
 * 3. Ada field username supaya user bisa menggantinya sendiri.
 *
 * Password dikosongkan = tidak diubah (bawaan Filament). Ganti password tetap
 * menuntut password lama.
 */
class EditProfil extends EditProfile
{
    protected static bool $isDiscovered = false;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas')
                    ->columns(2)
                    ->schema([
                        FileUpload::make('avatar')
                            ->label('Foto Profil')
                            ->image()
                            ->avatar()
                            ->disk('public')
                            ->directory('avatar')
                            ->maxSize(2048)
                            ->imageEditor()
                            ->columnSpanFull(),
                        TextInput::make('name')
                            ->label('Nama')
                            ->required()
                            ->maxLength(255)
                            ->autofocus(),
                        TextInput::make('username')
                            ->label('Username')
                            ->required()
                            ->maxLength(255)
                            ->alphaDash()
                            ->unique(ignoreRecord: true)
                            ->helperText('Dipakai untuk login.'),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->helperText('Opsional.'),
                    ]),
                Section::make('Ganti Password')
                    ->columns(2)
                    ->schema([
                        $this->getPasswordFormComponent(),
                        $this->getPasswordConfirmationFormComponent(),
                        $this->getCurrentPasswordFormComponent(),
                    ]),
            ]);
    }
}
