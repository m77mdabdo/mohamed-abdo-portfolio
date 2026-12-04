<?php

namespace App\Filament\Ads\Widgets;

use App\Ads\Reports\AdReports;
use App\Filament\Ads\Pages\AdsDashboard;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AdsStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 0;

    protected function getStats(): array
    {
        [$from, $to] = AdsDashboard::range($this->pageFilters);
        $t = app(AdReports::class)->totals($from, $to);
        $leadsUrl = route('filament.ads.resources.leads.index');

        return [
            Stat::make(__('Visits from campaigns & landing pages'), number_format($t['visits']))->icon('heroicon-o-cursor-arrow-ripple'),
            Stat::make(__('Leads'), number_format($t['leads']))->url($leadsUrl)->icon('heroicon-o-user-group')
                ->description($t['won'] ? __(':n won', ['n' => $t['won']]) : null),
            Stat::make(__('Conversion rate'), $t['cr'] !== null ? $t['cr'].'%' : '—')->icon('heroicon-o-arrow-trending-up')
                ->description(__('Leads ÷ visits')),
            Stat::make(__('Spend'), $t['spend'] > 0 ? number_format($t['spend'], 2) : '—')->icon('heroicon-o-banknotes')
                ->description(__('From daily figures in campaigns')),
            Stat::make(__('Cost per lead'), $t['cpl'] !== null ? number_format($t['cpl'], 2) : '—')->icon('heroicon-o-calculator'),
            Stat::make(__('Click-through rate'), $t['ctr'] !== null ? $t['ctr'].'%' : '—')->icon('heroicon-o-eye')
                ->description($t['cpc'] !== null ? __('Cost per click: :v', ['v' => number_format($t['cpc'], 2)]) : null),
        ];
    }
}
