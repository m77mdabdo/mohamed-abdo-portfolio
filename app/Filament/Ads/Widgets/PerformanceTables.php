<?php

namespace App\Filament\Ads\Widgets;

use App\Ads\Reports\AdReports;
use App\Filament\Ads\Pages\AdsDashboard;
use App\Models\LandingPage;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/** Campaigns, sources and A/B tests side by side for the chosen period. */
class PerformanceTables extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.ads.performance-tables';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    protected function getViewData(): array
    {
        [$from, $to] = AdsDashboard::range($this->pageFilters);
        $reports = app(AdReports::class);
        $landing = $reports->landingTotals($from, $to);

        // A/B tests: each main landing page with variants, every version with its conversion rate.
        $tests = LandingPage::query()->whereNull('parent_id')->whereHas('variants')->with('variants')->orderByDesc('id')->limit(20)->get()
            ->map(fn (LandingPage $p) => [
                'title' => $p->tr('title'),
                'slug' => $p->slug,
                'versions' => collect([$p, ...$p->variants])->map(function (LandingPage $v) use ($landing) {
                    $n = $landing[$v->id] ?? ['visits' => 0, 'leads' => 0];

                    return ['label' => $v->variant_label, 'active' => $v->is_active, 'weight' => $v->weight] + $n
                        + ['cr' => $n['visits'] > 0 ? round($n['leads'] / $n['visits'] * 100, 2) : null];
                })->all(),
            ])->all();

        return [
            'campaigns' => $reports->byCampaign($from, $to),
            'sources' => array_slice($reports->bySource($from, $to), 0, 15),
            'tests' => $tests,
        ];
    }
}
