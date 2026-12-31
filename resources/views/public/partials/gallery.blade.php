{{-- Galerie cu lightbox accesibil: păstrează ordinea primită; filele apar doar când există mai multe colecții. --}}
@php
    $collections = $images->pluck('collection')->map(fn ($c) => in_array($c, ['interior', 'plan'], true) ? $c : 'exterior')->unique()->values();
    $colLabel = ['exterior' => __('Exterior'), 'interior' => __('Interior'), 'plan' => __('Plan')];
    $colOf = fn ($img) => in_array($img->collection, ['interior', 'plan'], true) ? $img->collection : 'exterior';
    $tabs = $tabs ?? true;
@endphp
<section class="gallery" data-gallery aria-label="{{ __('Fotografii și plan') }}"
         data-txt-dialog="{{ __('Galerie foto') }}: {{ $title }}" data-txt-prev="{{ __('Fotografia anterioară') }}" data-txt-next="{{ __('Fotografia următoare') }}"
         data-txt-zoom="{{ __('Mărește') }}" data-txt-zoom-out="{{ __('Micșorează') }}" data-txt-close="{{ __('Închide') }}">
    @if($images->isNotEmpty())
        @if($tabs && $collections->count() > 1)
            <div class="gallery__tabs" role="group" aria-label="{{ __('Alege ce vezi') }}" data-gallery-tabs hidden>
                <button type="button" class="filter" data-tab="all" aria-pressed="true">{{ __('Toate') }}</button>
                @foreach($collections as $c)<button type="button" class="filter" data-tab="{{ $c }}" aria-pressed="false">{{ $colLabel[$c] }}</button>@endforeach
            </div>
        @endif
        @php $first = $images->first(); @endphp
        <div class="gallery__main {{ $colOf($first) === 'plan' ? 'is-plan' : '' }}" data-gallery-main>
            <a href="{{ $first->full ?? $first->src }}" aria-label="{{ __('Mărește fotografia') }}" data-caption="{{ $first->caption }}" @if($images->count() === 1 && $first->key) data-m="{{ $first->key }}" @endif>
                <picture>
                    @if($first->webpSrcset)<source type="image/webp" srcset="{{ $first->webpSrcset }}" sizes="(min-width: 64rem) 60vw, 100vw">@endif
                    <img src="{{ $first->src }}" alt="{{ $first->alt }}" @if($first->w) width="{{ $first->w }}" height="{{ $first->h }}" @endif @if($eager ?? false) fetchpriority="high" @else loading="lazy" decoding="async" @endif>
                </picture>
            </a>
            <span class="gallery__zoom" aria-hidden="true">{{ __('Mărește') }}</span>
        </div>
        @if($images->count() > 1)
            <ul class="gallery__thumbs" data-gallery-thumbs>
                @foreach($images as $img)
                    @php
                        $sets = array_filter(array_map('trim', explode(',', (string) $img->webpSrcset)));
                        $thumb = $sets ? explode(' ', $sets[0])[0] : $img->src;
                    @endphp
                    <li>
                        <a href="{{ $img->full ?? $img->src }}" data-collection="{{ $colOf($img) }}" data-src="{{ $img->full ?? $img->src }}" data-srcset="{{ $img->webpSrcset }}" data-alt="{{ $img->alt }}" data-caption="{{ $img->caption }}" @if($img->key) data-m="{{ $img->key }}" @endif
                           aria-current="{{ $loop->first ? 'true' : 'false' }}" aria-label="{{ $colLabel[$colOf($img)] }}: {{ $img->alt ?: __('fotografia :n', ['n' => $loop->iteration]) }}">
                            <img src="{{ $thumb }}" alt="" width="176" height="132" loading="lazy" decoding="async">
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    @elseif($placeholder ?? true)
        <x-pic :img="null" ratio="3x2" />
    @endif
</section>
