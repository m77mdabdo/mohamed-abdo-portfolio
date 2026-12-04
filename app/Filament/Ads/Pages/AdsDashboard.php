<?php

namespace App\Filament\Ads\Pages;

use Carbon\CarbonImmutable;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/** Home of the ads dashboard: performance for a chosen period (widgets in App\Filament\Ads\Widgets). */
class AdsDashboard extends Dashboard
{
    use HasFiltersForm;

    public function getTitle(): string|Htmlable
    {
        return __('Performance overview');
    }

    public static function getNavigationLabel(): string
    {
        return __('Overview');
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')->label(__('Period'))->native(false)->selectablePlaceholder(false)->default('30')
                ->options(['7' => __('Last 7 days'), '30' => __('Last 30 days'), '90' => __('Last 90 days'), 'month' => __('This month')]),
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function range(?array $filters): array
    {
        $to = CarbonImmutable::now();
        $period = (string) ($filters['period'] ?? '30');

        return [$period === 'month' ? $to->startOfMonth() : $to->subDays(max(1, (int) $period) - 1)->startOfDay(), $to];
    }
}
