@php($tracking = app(\App\Ads\Tracking\TrackingSettings::class))
@if(! $site->isPreview() && $tracking->anyActive() && $tracking->consentRequired())
    @php($consent = $tracking->all()['consent'])
    <div class="consent mono" id="consent" role="dialog" aria-live="polite" aria-label="{{ $consent['accept'][$locale] ?? '' }}" hidden>
        <p>{{ $consent['text'][$locale] ?? '' }}</p>
        <div class="consent-actions">
            <button class="pill" type="button" data-consent="reject">{{ $consent['reject'][$locale] ?? '' }}</button>
            <button class="btn solid" type="button" data-consent="accept">{{ $consent['accept'][$locale] ?? '' }}</button>
        </div>
    </div>
@endif
