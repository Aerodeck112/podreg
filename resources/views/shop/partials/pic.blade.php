{{--
  Imagine din biblioteca Media, cu dimensiuni rezervate și WebP unde există variantă potrivită.
  $m: App\Models\Media · $sizes · $eager (bool) · $fixed (lățimea unei singure variante, pentru miniaturi) · $class · $alt
--}}
@php
    $variants = collect($m->variants ?? []);
    $fixed = isset($fixed) && $variants->has((string) $fixed) ? (int) $fixed : null;
    $webpMax = $variants->keys()->filter(fn ($k) => str_starts_with((string) $k, 'webp_'))->map(fn ($k) => (int) substr((string) $k, 5))->max();
    $jpeg = $m->srcset();
    if ($jpeg && $m->width && $m->width <= 1600) {
        $jpeg .= ', '.$m->url().' '.$m->width.'w'; // originalul este cea mai mare variantă (biblioteca nu mărește imagini)
    }
    $pos = $m->focal_y !== null ? 'style="object-position: '.round(($m->focal_x ?? 0.5) * 100).'% '.round($m->focal_y * 100).'%"' : '';
    $altText = $alt ?? ($m->t('alt') ?? '');
@endphp
<picture class="pic {{ $class ?? '' }}">
    @if($fixed)
        @if($variants->has('webp_'.$fixed))<source type="image/webp" srcset="{{ $m->url($fixed, true) }}">@endif
        <img src="{{ $m->url($fixed) }}" alt="{{ $altText }}" @if($m->width) width="{{ $fixed }}" height="{{ (int) round($m->height * $fixed / $m->width) }}" @endif {!! $pos !!} loading="lazy" decoding="async">
    @else
        @if($webpMax && $webpMax >= 960)<source type="image/webp" srcset="{{ $m->srcset(true) }}" sizes="{{ $sizes ?? '100vw' }}">@endif
        <img src="{{ $m->width && $m->width <= 1600 ? $m->url() : $m->url(1600) }}" @if($jpeg) srcset="{{ $jpeg }}" sizes="{{ $sizes ?? '100vw' }}" @endif alt="{{ $altText }}"
             @if($m->width) width="{{ $m->width }}" height="{{ $m->height }}" @endif
             {!! $pos !!} @if($eager ?? false) fetchpriority="high" decoding="async" @else loading="lazy" decoding="async" @endif>
    @endif
</picture>
