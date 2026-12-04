<?php

namespace App\Ads\Reports;

use App\Ads\Enums\LeadStage;
use App\Models\Campaign;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for the ads dashboard. Every report is a handful of grouped queries over indexed columns
 * (ad_daily_stats by date, contact_messages by created_at / campaign_id, campaign_spends by date) — never a
 * query per row. Results are memoised for the request, so tables and widgets can share them.
 * Spam leads are left out of every count.
 */
final class AdReports
{
    /** @var array<string, mixed> */
    private array $memo = [];

    /** @return array{visits: int, leads: int, won: int, spend: float, clicks: int, impressions: int, cr: ?float, cpl: ?float, ctr: ?float, cpc: ?float} */
    public function totals(CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->memo['totals:'.$from->toDateString().':'.$to->toDateString()] ??= (function () use ($from, $to) {
            $visits = (int) DB::table('ad_daily_stats')->whereBetween('date', self::days($from, $to))->sum('visits');
            $leads = $this->leads($from, $to)->selectRaw('count(*) as n, sum(case when lead_stage = ? then 1 else 0 end) as won', [LeadStage::Won->value])->first();
            $spend = DB::table('campaign_spends')->whereBetween('date', self::days($from, $to))
                ->selectRaw('coalesce(sum(amount), 0) as amount, coalesce(sum(clicks), 0) as clicks, coalesce(sum(impressions), 0) as impressions')->first();

            return self::ratios([
                'visits' => $visits,
                'leads' => (int) ($leads->n ?? 0),
                'won' => (int) ($leads->won ?? 0),
                'spend' => (float) ($spend->amount ?? 0),
                'clicks' => (int) ($spend->clicks ?? 0),
                'impressions' => (int) ($spend->impressions ?? 0),
            ]);
        })();
    }

    /**
     * One row per campaign that has activity in the range (or is running).
     *
     * @return array<int, array<string, mixed>> keyed by campaign id
     */
    public function byCampaign(CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->memo['campaigns:'.$from->toDateString().':'.$to->toDateString()] ??= (function () use ($from, $to) {
            $range = self::days($from, $to);
            $campaigns = Campaign::query()->orderByDesc('id')->get(['id', 'name', 'platform', 'status', 'utm_campaign', 'currency', 'target_cpl']);
            $visits = DB::table('ad_daily_stats')->whereBetween('date', $range)->where('campaign', '!=', '')
                ->groupBy('campaign')->selectRaw('campaign, sum(visits) as n')->pluck('n', 'campaign');
            $leads = $this->leads($from, $to)->whereNotNull('campaign_id')->groupBy('campaign_id')
                ->selectRaw('campaign_id, count(*) as n, sum(case when lead_stage = ? then 1 else 0 end) as won', [LeadStage::Won->value])->get()->keyBy('campaign_id');
            $spend = DB::table('campaign_spends')->whereBetween('date', $range)->groupBy('campaign_id')
                ->selectRaw('campaign_id, sum(amount) as amount, sum(clicks) as clicks, sum(impressions) as impressions')->get()->keyBy('campaign_id');

            $out = [];
            foreach ($campaigns as $c) {
                $row = self::ratios([
                    'visits' => (int) ($visits[$c->utm_campaign] ?? 0),
                    'leads' => (int) ($leads[$c->id]->n ?? 0),
                    'won' => (int) ($leads[$c->id]->won ?? 0),
                    'spend' => (float) ($spend[$c->id]->amount ?? 0),
                    'clicks' => (int) ($spend[$c->id]->clicks ?? 0),
                    'impressions' => (int) ($spend[$c->id]->impressions ?? 0),
                ]);
                if ($row['visits'] + $row['leads'] + $row['spend'] > 0 || $c->status->value === 'active') {
                    $out[$c->id] = ['id' => $c->id, 'name' => $c->name, 'platform' => $c->platform->label(), 'status' => $c->status, 'currency' => $c->currency,
                        'target_cpl' => $c->target_cpl !== null ? (float) $c->target_cpl : null] + $row;
                }
            }

            return $out;
        })();
    }

    /** @return array<int, array{source: string, medium: string, visits: int, leads: int, cr: ?float}> sorted by leads */
    public function bySource(CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->memo['sources:'.$from->toDateString().':'.$to->toDateString()] ??= (function () use ($from, $to) {
            $rows = [];
            DB::table('ad_daily_stats')->whereBetween('date', self::days($from, $to))
                ->groupBy('source', 'medium')->selectRaw('source, medium, sum(visits) as n')->get()
                ->each(function ($r) use (&$rows) {
                    $rows[$r->source."\0".$r->medium] = ['source' => $r->source, 'medium' => $r->medium, 'visits' => (int) $r->n, 'leads' => 0];
                });
            $this->leads($from, $to)->groupBy('utm_source', 'utm_medium')->selectRaw('utm_source, utm_medium, count(*) as n')->get()
                ->each(function ($r) use (&$rows) {
                    $source = $r->utm_source ?? '(direct)';
                    $medium = $r->utm_medium ?? '(none)';
                    $rows[$source."\0".$medium] ??= ['source' => $source, 'medium' => $medium, 'visits' => 0, 'leads' => 0];
                    $rows[$source."\0".$medium]['leads'] += (int) $r->n;
                });
            $rows = array_map(fn ($r) => $r + ['cr' => $r['visits'] > 0 ? round($r['leads'] / $r['visits'] * 100, 2) : null], array_values($rows));
            usort($rows, fn ($a, $b) => [$b['leads'], $b['visits']] <=> [$a['leads'], $a['visits']]);

            return $rows;
        })();
    }

    /** @return array<int, array{visits: int, leads: int}> keyed by landing page id */
    public function landingTotals(CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->memo['landing:'.$from->toDateString().':'.$to->toDateString()] ??= (function () use ($from, $to) {
            $out = [];
            DB::table('ad_daily_stats')->whereBetween('date', self::days($from, $to))->where('landing_page_id', '>', 0)
                ->groupBy('landing_page_id')->selectRaw('landing_page_id, sum(visits) as n')->get()
                ->each(function ($r) use (&$out) {
                    $out[(int) $r->landing_page_id] = ['visits' => (int) $r->n, 'leads' => 0];
                });
            $this->leads($from, $to)->whereNotNull('landing_page_id')->groupBy('landing_page_id')->selectRaw('landing_page_id, count(*) as n')->get()
                ->each(function ($r) use (&$out) {
                    $out[(int) $r->landing_page_id] ??= ['visits' => 0, 'leads' => 0];
                    $out[(int) $r->landing_page_id]['leads'] = (int) $r->n;
                });

            return $out;
        })();
    }

    /** @return array{labels: array<int, string>, visits: array<int, int>, leads: array<int, int>} one point per day */
    public function daily(CarbonInterface $from, CarbonInterface $to): array
    {
        $visits = DB::table('ad_daily_stats')->whereBetween('date', self::days($from, $to))
            ->groupBy('date')->selectRaw('date, sum(visits) as n')->pluck('n', 'date')
            ->mapWithKeys(fn ($n, $d) => [substr((string) $d, 0, 10) => (int) $n]);
        $leads = $this->leads($from, $to)->selectRaw('date(created_at) as d, count(*) as n')->groupByRaw('date(created_at)')->pluck('n', 'd')
            ->mapWithKeys(fn ($n, $d) => [substr((string) $d, 0, 10) => (int) $n]);

        $out = ['labels' => [], 'visits' => [], 'leads' => []];
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day = $day->addDay()) {
            $key = $day->toDateString();
            $out['labels'][] = $day->locale(app()->getLocale())->isoFormat('D MMM');
            $out['visits'][] = $visits[$key] ?? 0;
            $out['leads'][] = $leads[$key] ?? 0;
        }

        return $out;
    }

    /** Date-column range that works whether the database stores "Y-m-d" or "Y-m-d 00:00:00" (SQLite via Eloquent). */
    private static function days(CarbonInterface $from, CarbonInterface $to): array
    {
        return [$from->toDateString(), $to->toDateString().' 23:59:59'];
    }

    private function leads(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return DB::table('contact_messages')
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->where('lead_stage', '!=', LeadStage::Spam->value);
    }

    /** Adds conversion rate (leads / visits), cost per lead, click-through rate and cost per click. */
    private static function ratios(array $r): array
    {
        return $r + [
            'cr' => $r['visits'] > 0 ? round($r['leads'] / $r['visits'] * 100, 2) : null,
            'cpl' => $r['leads'] > 0 && $r['spend'] > 0 ? round($r['spend'] / $r['leads'], 2) : null,
            'ctr' => $r['impressions'] > 0 ? round($r['clicks'] / $r['impressions'] * 100, 2) : null,
            'cpc' => $r['clicks'] > 0 && $r['spend'] > 0 ? round($r['spend'] / $r['clicks'], 2) : null,
        ];
    }
}
