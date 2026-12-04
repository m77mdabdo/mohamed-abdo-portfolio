@php($switchHref = $alternates[$other] ?? route('home', ['locale' => $other]))
<header class="top wrap landing-top">
    <span class="logo">© {{ tr($identity['name']) }} <i class="keep">{{ tr($header['logo_tagline']) }}</i></span>
    <nav class="links" aria-label="{{ $site->ui('a11y.main_nav') }}">
        <a class="lang" href="{{ $switchHref }}" hreflang="{{ $other }}" lang="{{ $other }}" data-magnetic aria-label="{{ tr($header['switch_label']) }}">{{ $other === 'en' ? 'EN' : 'ع' }}</a>
    </nav>
</header>
