<?php

namespace App\Providers\Filament;

use App\Filament\Widgets\ImportStatus;
use App\Filament\Widgets\NeedsAttention;
use App\Filament\Widgets\ProfileDetailsProgress;
use App\Filament\Widgets\RecentActivityWidget;
use App\Filament\Widgets\RecentlyImportedAnime;
use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\TranslationProgress;
use App\Filament\Widgets\TranslationUsage;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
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
            ->favicon(asset('images/favicon.svg'))
            ->colors([
                'primary' => Color::Amber,
                'cyan' => Color::Cyan,
                'emerald' => Color::Emerald,
                'fuchsia' => Color::Fuchsia,
                'indigo' => Color::Indigo,
                'lime' => Color::Lime,
                'orange' => Color::Orange,
                'purple' => Color::Purple,
                'sky' => Color::Sky,
                'slate' => Color::Slate,
                'teal' => Color::Teal,
                'violet' => Color::Violet,
                'yellow' => Color::Yellow,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                NeedsAttention::class,
                ImportStatus::class,
                ProfileDetailsProgress::class,
                StatsOverview::class,
                TranslationProgress::class,
                TranslationUsage::class,
                RecentlyImportedAnime::class,
                RecentActivityWidget::class,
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
            ]);
    }
}
