@php($tracking = app(\App\Ads\Tracking\TrackingSettings::class))
@if(! $site->isPreview() && $tracking->anyActive())
    {{-- Advertising pixels (Ads dashboard › Pixels & tags). Only IDs and event names are printed here. --}}
    <script type="application/json" id="tracking-config" nonce="{{ Vite::cspNonce() }}">{!! json_encode($tracking->browserConfig($locale), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @vite('resources/ts/tracking.ts')
@endif
