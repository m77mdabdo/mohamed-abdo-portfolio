<section class="features wrap tone-{{ $s->preset ?: 'dark' }}" id="{{ $s->domId() }}" data-module="reveal">
    @if($s->filled('eyebrow'))<p class="mono eyebrow">{{ $s->t('eyebrow') }}</p>@endif
    @if($s->filled('title'))<h2 class="split">{{ $s->words('title', true) }}</h2>@endif
    @if($s->filled('intro'))<p class="features-intro">{{ $s->t('intro') }}</p>@endif
    <ol class="features-grid">
        @foreach($s->items('items') as $i => $item)
            @if($title = $s->itemText($item, 'title'))
                <li class="q"><span class="mono features-n">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span><h3>{{ $title }}</h3>@if($text = $s->itemText($item, 'text'))<p>{{ $text }}</p>@endif</li>
            @endif
        @endforeach
    </ol>
    @if($buttons = $s->buttons())<div class="hero-cta">@foreach($buttons as $button)<x-btn :button="$button" />@endforeach</div>@endif
</section>
