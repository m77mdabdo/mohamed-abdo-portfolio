{{-- Ads dashboard: campaigns, sources and A/B tests for the chosen period. --}}
<x-filament-widgets::widget>
    <div class="ma-ads-grid">
        <x-filament::section :heading="__('Campaigns')" :description="__('Cost per lead turns green when it is at or under the campaign\'s target.')">
            @if($campaigns)
                <div class="ma-ads-scroll">
                    <table class="ma-ads-table">
                        <thead><tr>
                            <th>{{ __('Campaign') }}</th><th>{{ __('Status') }}</th><th>{{ __('Visits') }}</th><th>{{ __('Leads') }}</th>
                            <th>{{ __('Conv. rate') }}</th><th>{{ __('Spend') }}</th><th>{{ __('Cost per lead') }}</th><th>CTR</th><th>{{ __('Won') }}</th>
                        </tr></thead>
                        <tbody>
                        @foreach($campaigns as $c)
                            <tr>
                                <td><a href="{{ route('filament.ads.resources.campaigns.edit', ['record' => $c['id']]) }}" style="font-weight:600">{{ $c['name'] }}</a><br><small style="opacity:.65">{{ $c['platform'] }}</small></td>
                                <td><x-filament::badge :color="$c['status']->color()">{{ $c['status']->label() }}</x-filament::badge></td>
                                <td>{{ number_format($c['visits']) }}</td>
                                <td>{{ number_format($c['leads']) }}</td>
                                <td>{{ $c['cr'] !== null ? $c['cr'].'%' : '—' }}</td>
                                <td>{{ $c['spend'] > 0 ? number_format($c['spend'], 2).' '.$c['currency'] : '—' }}</td>
                                <td @if($c['cpl'] !== null && $c['target_cpl'] !== null) style="color:{{ $c['cpl'] <= $c['target_cpl'] ? '#16a34a' : '#dc2626' }};font-weight:600" @endif>{{ $c['cpl'] !== null ? number_format($c['cpl'], 2) : '—' }}</td>
                                <td>{{ $c['ctr'] !== null ? $c['ctr'].'%' : '—' }}</td>
                                <td>{{ $c['won'] ?: '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p style="opacity:.7">{{ __('No campaign activity in this period yet. Create a campaign, build its link and use it in your ads.') }}</p>
            @endif
        </x-filament::section>

        <div class="ma-ads-grid ma-ads-grid-2">
            <x-filament::section :heading="__('Sources')">
                @if($sources)
                    <div class="ma-ads-scroll"><table class="ma-ads-table">
                        <thead><tr><th>{{ __('Source / medium') }}</th><th>{{ __('Visits') }}</th><th>{{ __('Leads') }}</th><th>{{ __('Conv. rate') }}</th></tr></thead>
                        <tbody>
                        @foreach($sources as $s)
                            <tr><td dir="ltr" style="text-align:start">{{ $s['source'] }} / {{ $s['medium'] }}</td><td>{{ number_format($s['visits']) }}</td><td>{{ number_format($s['leads']) }}</td><td>{{ $s['cr'] !== null ? $s['cr'].'%' : '—' }}</td></tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @else
                    <p style="opacity:.7">{{ __('No visits or leads in this period yet.') }}</p>
                @endif
            </x-filament::section>

            <x-filament::section :heading="__('A/B tests')">
                @forelse($tests as $t)
                    <p style="font-weight:600;margin:0 0 .5rem">{{ $t['title'] }} <small dir="ltr" style="opacity:.6">/lp/{{ $t['slug'] }}</small></p>
                    <div class="ma-ads-scroll" style="margin-bottom:1rem"><table class="ma-ads-table">
                        <thead><tr><th>{{ __('Version') }}</th><th>{{ __('Share') }}</th><th>{{ __('Visits') }}</th><th>{{ __('Leads') }}</th><th>{{ __('Conv. rate') }}</th></tr></thead>
                        <tbody>
                        @php($best = collect($t['versions'])->where('visits', '>=', 30)->sortByDesc('cr')->first())
                        @foreach($t['versions'] as $v)
                            <tr @if(! $v['active']) style="opacity:.5" @endif>
                                <td>{{ $v['label'] }} @if($best && $best['label'] === $v['label'] && $best['cr'] !== null)<x-filament::badge color="success" size="sm">{{ __('Leading') }}</x-filament::badge>@endif</td>
                                <td>{{ $v['active'] ? $v['weight'].'%' : __('Stopped') }}</td>
                                <td>{{ number_format($v['visits']) }}</td><td>{{ number_format($v['leads']) }}</td><td>{{ $v['cr'] !== null ? $v['cr'].'%' : '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @empty
                    <p style="opacity:.7">{{ __('No A/B test yet. Open a landing page and choose "Create A/B variant".') }}</p>
                @endforelse
                <p style="opacity:.6;font-size:.8rem;margin:0">{{ __('"Leading" appears once a version has at least 30 visits. Wait for enough leads before deciding.') }}</p>
            </x-filament::section>
        </div>
    </div>
    <style>
        .ma-ads-grid { display: grid; gap: 1.5rem; grid-template-columns: minmax(0, 1fr); }
        .ma-ads-grid-2 { grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); }
        .ma-ads-grid > * { min-width: 0; }
        .ma-ads-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .ma-ads-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .ma-ads-table th { text-align: start; font-weight: 600; opacity: .7; padding: .5rem .6rem; border-bottom: 1px solid rgba(127,127,127,.25); white-space: nowrap; }
        .ma-ads-table td { padding: .6rem; border-bottom: 1px solid rgba(127,127,127,.12); vertical-align: top; }
    </style>
</x-filament-widgets::widget>
