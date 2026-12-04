@php
    $status = session('contact_status');
    $points = array_values(array_filter(array_map(fn ($p) => $s->itemText($p, 'text'), $s->items('points'))));
    $interests = array_values(array_filter(array_map(fn ($t) => $s->itemText($t, 'label'), $s->items('interests'))));
@endphp
<section class="lead-form wrap tone-{{ $s->preset ?: 'dark' }}" id="{{ $s->domId() }}" data-module="contact">
    <div class="lf-grid">
        <div class="lf-pitch">
            @if($s->filled('eyebrow'))<p class="mono eyebrow">{{ $s->t('eyebrow') }}</p>@endif
            <h2 class="split">{{ $s->words('title', true) }}</h2>
            @if($s->filled('text'))<p class="lf-text">{{ $s->t('text') }}</p>@endif
            @if($points)
                <ul class="lf-points">@foreach($points as $point)<li>{{ $point }}</li>@endforeach</ul>
            @endif
        </div>
        <form class="f lf-form" method="post" action="{{ route('contact.store', ['locale' => $locale]) }}" data-contact-form novalidate
              data-success="{{ $s->t('success_message') }}" data-error="{{ $s->t('error_message') }}">
            @csrf
            <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
            @if($landingId)<input type="hidden" name="landing_page" value="{{ $landingId }}">@endif
            @if($s->on('show_phone') && $s->on('phone_required'))<input type="hidden" name="require_phone" value="1">@endif
            <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <label for="lf-name-{{ $s->uid }}">{{ $s->t('name_label') }}
                <input id="lf-name-{{ $s->uid }}" name="name" required maxlength="120" autocomplete="name" value="{{ old('name') }}" @error('name') aria-invalid="true" @enderror>
                @error('name')<span class="err">{{ $message }}</span>@enderror
            </label>
            <label for="lf-email-{{ $s->uid }}">{{ $s->t('email_label') }}
                <input id="lf-email-{{ $s->uid }}" name="email" type="email" required maxlength="190" autocomplete="email" dir="ltr" value="{{ old('email') }}" @error('email') aria-invalid="true" @enderror>
                @error('email')<span class="err">{{ $message }}</span>@enderror
            </label>
            @if($s->on('show_phone'))
                <label for="lf-phone-{{ $s->uid }}">{{ $s->t('phone_label') }}
                    <input id="lf-phone-{{ $s->uid }}" name="phone" type="tel" inputmode="tel" maxlength="40" autocomplete="tel" dir="ltr" value="{{ old('phone') }}" @if($s->on('phone_required')) required @endif @error('phone') aria-invalid="true" @enderror>
                    @error('phone')<span class="err">{{ $message }}</span>@enderror
                </label>
            @endif
            @if($interests)
                <label for="lf-type-{{ $s->uid }}">{{ $s->t('interest_label') }}
                    <select id="lf-type-{{ $s->uid }}" name="project_type">@foreach($interests as $interest)<option @selected(old('project_type') === $interest)>{{ $interest }}</option>@endforeach</select>
                </label>
            @endif
            @if($s->on('show_message'))
                <label for="lf-msg-{{ $s->uid }}">{{ $s->t('message_label') }}
                    <textarea id="lf-msg-{{ $s->uid }}" name="message" rows="3" maxlength="5000">{{ old('message') }}</textarea>
                </label>
            @endif
            <div class="f-actions">
                <button class="btn solid" type="submit">{{ $s->t('submit_label') }} <span class="arr" aria-hidden="true">→</span></button>
                @if($s->filled('note'))<p class="note">{{ $s->t('note') }}</p>@endif
            </div>
            <p class="f-status {{ $status ? ($status['ok'] ? 'ok' : 'bad') : '' }}" role="status" aria-live="polite" data-form-status>{{ $status['message'] ?? '' }}</p>
        </form>
    </div>
</section>
