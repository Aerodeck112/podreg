{{-- Imagine reală (Media sau fallback local descărcat de pe podreg.ro). Fără sursă: în local apare un marcaj vizibil; în producție nu se afișează nimic fals. --}}
@props(['img' => null, 'ratio' => '3x2', 'sizes' => '(min-width: 64rem) 33vw, 100vw', 'eager' => false, 'contain' => false, 'alt' => null])
@if($img)
    <picture {{ $attributes->class(['pic', 'ratio-'.$ratio => $ratio, 'pic--contain' => $contain]) }}>
        @if($img->webpSrcset)<source type="image/webp" srcset="{{ $img->webpSrcset }}" sizes="{{ $sizes }}">@endif
        <img src="{{ $img->src }}" @if($img->srcset) srcset="{{ $img->srcset }}" sizes="{{ $sizes }}" @endif
             alt="{{ $alt ?? $img->alt }}" @if($img->key) data-m="{{ $img->key }}" @endif @if($img->w && $img->h) width="{{ $img->w }}" height="{{ $img->h }}" @endif
             @if($img->position) style="object-position: {{ $img->position }}" @endif
             @if($eager) fetchpriority="high" decoding="sync" @else loading="lazy" decoding="async" @endif>
    </picture>
@elseif(! app()->environment('production'))
    <div {{ $attributes->class(['pic', 'pic--missing', 'ratio-'.$ratio => $ratio]) }} role="img" aria-label="{{ __('Fotografie în curs de import') }}"><span>{{ __('fotografie în curs de import') }}</span></div>
@endif
