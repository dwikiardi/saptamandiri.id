<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Login;
use App\Support\MenuAkses;
use Filament\Navigation\NavigationItem;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Leek\FilamentRightClick\FilamentRightClickPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        // Semua item sidebar melewati satu titik ini: menu yang labelnya
        // terdaftar di MenuAkses disembunyikan bila peran pengguna tidak
        // punya permission `menu:<slug>`-nya. Menu tak terdaftar (mis. Profil)
        // dibiarkan apa adanya. Fail-open: sebelum seeder jalan, semua tampil.
        NavigationItem::configureUsing(function (NavigationItem $item): void {
            $item->visible(fn (): bool => MenuAkses::boleh(
                auth()->user() instanceof \App\Models\User ? auth()->user() : null,
                $item->getLabel(),
            ));
        });

        return $panel
            ->default()
            ->id('app')
            ->path('app')
            ->maxContentWidth(Width::Full)
            ->sidebarFullyCollapsibleOnDesktop()
            ->databaseNotifications()
            ->databaseNotificationsPolling("30s")
            ->login(Login::class)
            // Halaman "Profil" di menu user (kanan atas): nama, username,
            // email, foto, dan ganti password. Terbuka untuk SEMUA role yang
            // bisa masuk panel — masing-masing hanya mengubah akunnya sendiri.
            ->profile(\App\Filament\Auth\EditProfil::class, isSimple: false)
            // Item "Profil" juga di sidebar supaya mudah ditemukan (bukan
            // hanya di menu user kanan atas). Url diambil dari route profil
            // panel supaya tidak ada URL hard-coded.
            ->navigationGroups(['Gudang & Stok', 'Penjualan', 'Data Referensi', 'Laporan', 'Sistem', 'Akun'])
            ->navigationItems([
                \Filament\Navigation\NavigationItem::make('Profil')
                    ->url(fn (): string => \Filament\Facades\Filament::getProfileUrl() ?? '#')
                    ->icon(\Filament\Support\Icons\Heroicon::OutlinedUserCircle)
                    // Grup sendiri: grup tak terdaftar muncul SETELAH semua
                    // grup terdaftar, jadi "Profil" selalu paling bawah sidebar.
                    ->group('Akun')
                    ->sort(9999),
            ])
            ->colors([
                'primary' => Color::Amber,
            ])
            // Tema custom WAJIB: blade halaman Laporan memakai kelas Tailwind
            // (tabel + kartu ringkasan). Tanpa ->viteTheme(), kelas itu tidak
            // pernah dibangun sehingga tabel dirender tanpa CSS sama sekali.
            ->viteTheme('resources/css/filament/app/theme.css')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                \App\Filament\Widgets\RingkasanAset::class,
                \App\Filament\Widgets\AntreanAdmin::class,
                \App\Filament\Widgets\DashboardGudangSiapEdar::class,
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                // Diperiksa setiap request, bukan hanya saat login: kalau
                // setelan akses marketing dimatikan, sesi yang masih hidup
                // ikut tertolak begitu setelannya dimatikan (PastikanBolehMasukPanel).
                \App\Http\Middleware\PastikanBolehMasukPanel::class,
            ])
            // Klik-kanan (desktop) + long-press (HP) untuk aksi baris tabel.
            // Plugin hanya menambah atribut data-* ke tabel; aksinya tetap
            // dijalankan di server lewat contextMenuActions().
            ->plugin(FilamentRightClickPlugin::make())
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('filament-right-click-long-press'),
            );
    }
}
