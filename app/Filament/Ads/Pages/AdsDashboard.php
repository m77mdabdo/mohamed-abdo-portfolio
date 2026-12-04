<?php

namespace App\Filament\Ads\Pages;

use Filament\Pages\Dashboard;
use Illuminate\Contracts\Support\Htmlable;

/** Home of the ads dashboard: the performance overview (widgets in App\Filament\Ads\Widgets). */
class AdsDashboard extends Dashboard
{
    public function getTitle(): string|Htmlable
    {
        return __('Performance overview');
    }

    public static function getNavigationLabel(): string
    {
        return __('Overview');
    }
}
