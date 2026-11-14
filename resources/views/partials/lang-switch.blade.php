{{-- Language switch: links to the /en twin on public pages, else to /lang/{locale}.
     $short = true adds a compact code (EN/EL) shown on small screens by the public header CSS. --}}
@php
    $alternates = locale_alternates();
    $isEn = app()->getLocale() === 'en';
    $target = $isEn ? 'el' : 'en';
    $href = $alternates[$target] ?? route('locale.switch', $target);
    $label = $isEn ? 'Ελληνικά' : 'English';
@endphp
@if(!empty($short))
<a href="{{ $href }}" hreflang="{{ $target }}" lang="{{ $target }}" class="{{ $class ?? '' }}" style="{{ $style ?? '' }}" aria-label="{{ $label }}"><span class="topbar-lang__long">{{ $label }}</span><span class="topbar-lang__short">{{ strtoupper($target) }}</span></a>
@else
<a href="{{ $href }}" hreflang="{{ $target }}" lang="{{ $target }}" class="{{ $class ?? '' }}" style="{{ $style ?? '' }}">{{ $label }}</a>
@endif
