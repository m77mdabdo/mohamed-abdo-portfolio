<?php

namespace App\Filament\Ads\Widgets;

use App\Ads\Reports\AdReports;
use App\Filament\Ads\Pages\AdsDashboard;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class VisitsLeadsChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    public function getHeading(): ?string
    {
        return __('Visits and leads per day');
    }

    protected function getData(): array
    {
        [$from, $to] = AdsDashboard::range($this->pageFilters);
        $d = app(AdReports::class)->daily($from, $to);

        return [
            'labels' => $d['labels'],
            'datasets' => [
                ['label' => __('Visits'), 'data' => $d['visits'], 'borderColor' => '#2FB8BF', 'backgroundColor' => 'rgba(47,184,191,.15)', 'fill' => true, 'tension' => .3, 'yAxisID' => 'y'],
                ['label' => __('Leads'), 'data' => $d['leads'], 'borderColor' => '#C15B46', 'backgroundColor' => '#C15B46', 'tension' => .3, 'yAxisID' => 'y1'],
            ],
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => ['beginAtZero' => true, 'position' => 'left', 'ticks' => ['precision' => 0]],
                'y1' => ['beginAtZero' => true, 'position' => 'right', 'grid' => ['drawOnChartArea' => false], 'ticks' => ['precision' => 0]],
            ],
            'interaction' => ['mode' => 'index', 'intersect' => false],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
