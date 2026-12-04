<section class="faq wrap" id="{{ $s->domId() }}" data-module="reveal">
    @if($s->filled('eyebrow'))<p class="mono eyebrow">{{ $s->t('eyebrow') }}</p>@endif
    @if($s->filled('title'))<h2 class="split">{{ $s->words('title', true) }}</h2>@endif
    <div class="faq-list">
        @foreach($s->items('items') as $item)
            @if($q = $s->itemText($item, 'q'))
                <details class="faq-item">
                    <summary>{{ $q }}<span class="faq-plus" aria-hidden="true"></span></summary>
                    <div class="prose">@foreach(array_filter(preg_split('/\n\s*\n/u', $s->itemText($item, 'a')) ?: []) as $p)<p>{!! nl2br(e(trim($p)), false) !!}</p>@endforeach</div>
                </details>
            @endif
        @endforeach
    </div>
</section>
