<?php

namespace App\Providers\Filament;

use App\Models\Setting;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Enums\ThemeMode;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName(fn () => self::shop()['name'])
            ->brandLogo(fn () => new HtmlString(view('filament.brand', self::shop())->render()))
            ->brandLogoHeight('2.75rem')
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.loading-bar'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => view('filament.login-intro', self::shop()))
            ->colors([
                'primary' => Color::Indigo,
                'gray' => Color::Slate,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
            ])
            ->font('Mukta')
            ->defaultThemeMode(ThemeMode::Light)
            ->spa()
            ->globalSearchKeyBindings(['ctrl+k', 'command+k'])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => '<link rel="stylesheet" href="' . asset('css/shop.css') . '?v=' . (@filemtime(public_path('css/shop.css')) ?: 1) . '"><meta name="theme-color" content="#4f46e5">' . (self::shop()['logo'] ? '<link rel="icon" href="' . e(self::shop()['logo']) . '">' : ''))
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->navigationGroups([
                NavigationGroup::make('बिक्री'),
                NavigationGroup::make('खरिद'),
                NavigationGroup::make('सामान र Stock'),
                NavigationGroup::make('ग्राहक / Supplier'),
                NavigationGroup::make('हिसाब'),
                NavigationGroup::make('Report'),
                NavigationGroup::make('सेटिङ')->collapsed(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([Dashboard::class])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /** सेटिङबाट पसलको नाम / logo (database तयार नभए पनि नबिग्रने) */
    public static function shop(): array
    {
        static $cache = null;
        if ($cache !== null && app()->isBooted()) {
            return $cache;
        }
        try {
            $logo = Setting::get('shop_logo');
            if (is_array($logo)) {
                $logo = reset($logo) ?: null;
            }

            return $cache = [
                'name' => Setting::get('shop_name_np') ?: Setting::get('shop_name', 'स्टेशनरी पसल'),
                'sub' => Setting::get('shop_name_np') ? Setting::get('shop_name') : null,
                'logo' => $logo ? asset('storage/' . ltrim($logo, '/')) : null,
                'address' => Setting::get('shop_address'),
                'phone' => Setting::get('shop_phone'),
            ];
        } catch (\Throwable) {
            return ['name' => 'स्टेशनरी पसल', 'sub' => null, 'logo' => null, 'address' => null, 'phone' => null];
        }
    }
}
