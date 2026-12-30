{{-- Randarea blocurilor CMS (contract: App\Domain\Cms\BlockRegistry). Doar blocurile active; HTML-ul e re-sanitizat la afișare. --}}
@use('App\Domain\Cms\BlockRegistry')
@use('App\Domain\Cms\HtmlSanitizer')
@use('App\Models\Media')
@use('App\Models\Review')
@use('App\View\Img')
@use('App\Domain\Seo\Urls')
@php
    $clean = fn ($html) => class_exists(HtmlSanitizer::class) ? HtmlSanitizer::clean((string) $html) : e(strip_tags((string) $html));
    $safeUrl = fn ($u) => class_exists(HtmlSanitizer::class) ? HtmlSanitizer::safeUrl((string) $u) : (preg_match('#^(/|https?://)#', (string) $u) ? $u : null);
    $ids = [];
    foreach ($blocks as $b) { foreach (class_exists(BlockRegistry::class) ? BlockRegistry::mediaIds([$b]) : [] as $id) { $ids[] = $id; } }
    $media = $ids ? Media::query()->with('poster')->whereIn('id', $ids)->get()->keyBy('id') : collect();
@endphp
@foreach($blocks as $block)
    @php $d = $block['data'] ?? []; @endphp
    @switch($block['type'])
        @case('rich_text')
            <div class="prose">{!! $clean($d['html'] ?? '') !!}</div>
            @break

        @case('gallery')
            @php $imgs = collect($d['media_ids'] ?? [])->map(fn ($id) => $media->get($id))->filter(fn ($m) => $m && in_array($m->kind, ['image', 'plan'], true)); @endphp
            @if($imgs->isNotEmpty())
                <ul class="gallery__list">
                    @foreach($imgs as $m)
                        <li><a href="{{ $m->url() }}"><x-pic :img="Img::fromMedia($m, 'gallery')" ratio="4x3" sizes="(min-width: 48rem) 25vw, 50vw" /></a></li>
                    @endforeach
                </ul>
            @endif
            @break

        @case('specs_table')
            <table class="specs"><tbody>
                @foreach($d['rows'] ?? [] as $row)<tr><th scope="row">{{ $row[0] ?? '' }}</th><td>{{ $row[1] ?? '' }}</td></tr>@endforeach
            </tbody></table>
            @break

        @case('table')
            <div class="table-wrap" tabindex="0" role="region" aria-label="{{ __('Tabel') }}">
                <table class="table">
                    @if(array_filter($d['head'] ?? []))<thead><tr>@foreach($d['head'] as $h)<th scope="col">{{ $h }}</th>@endforeach</tr></thead>@endif
                    <tbody>@foreach($d['rows'] ?? [] as $row)<tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
            @break

        @case('faq')
            <div class="faq">
                @foreach($d['items'] ?? [] as $it)
                    <details><summary>{{ $it['q'] ?? '' }}</summary><div class="prose">{!! $clean($it['a'] ?? '') !!}</div></details>
                @endforeach
            </div>
            @break

        @case('cta')
            @if($url = $safeUrl($d['button_url'] ?? ''))
                <div class="cta-block on-dark">
                    <div class="stack"><h2 class="h3">{{ $d['title'] ?? '' }}</h2>@if(! empty($d['text']))<p>{{ $d['text'] }}</p>@endif</div>
                    <a class="btn {{ ($d['style'] ?? 'primary') === 'secondary' ? 'btn--on-dark' : 'btn--lime' }}" href="{{ $url }}">{{ $d['button_label'] ?? '' }}</a>
                </div>
            @endif
            @break

        @case('video')
        @case('embed')
            @php
                $m = ! empty($d['media_id']) ? $media->get($d['media_id']) : null;
                $posterM = ! empty($d['poster_media_id']) ? $media->get($d['poster_media_id']) : $m?->poster;
                $embedUrl = $block['type'] === 'embed' ? ($d['url'] ?? null) : ($d['embed_url'] ?? null);
                $provider = $block['type'] === 'embed' ? ($d['provider'] ?? null) : BlockRegistry::detectProvider($embedUrl);
                $embed = $embedUrl && $provider ? BlockRegistry::embedSrc($provider, $embedUrl) : null;
                $vTitle = $d['title'] ?? __('Video');
            @endphp
            @if($embed || $m)
                <div class="video" data-video data-title="{{ $vTitle }}" @if($embed) data-embed="{{ $embed }}" @else data-src="{{ $m->url() }}" @endif>
                    <button type="button" data-video-play aria-label="{{ __('Pornește filmul') }}: {{ $vTitle }}">
                        @if($posterM)<img src="{{ $posterM->url() }}" alt="" loading="lazy">@endif
                        <span class="video__play">▶ {{ __('Pornește filmul') }}</span>
                    </button>
                    <noscript><a href="{{ $embed ? $embedUrl : $m->url() }}">{{ $vTitle }}</a></noscript>
                </div>
            @endif
            @break

        @case('reviews')
            @php $reviews = Review::query()->whereIn('id', $d['review_ids'] ?? [])->where('is_approved', true)->get(); @endphp
            @if($reviews->isNotEmpty())
                <div class="two-col">
                    @foreach($reviews as $r)
                        <figure class="quote-card stack">
                            <blockquote>{{ $r->t('body') }}</blockquote>
                            <figcaption class="small muted">{{ $r->author_name }}@if($r->reviewed_on), {{ $r->reviewed_on->format('m.Y') }}@endif
                                @if($src = $safeUrl($r->source_url)) · <a href="{{ $src }}" rel="nofollow noopener">{{ __('sursa') }}</a>@endif</figcaption>
                        </figure>
                    @endforeach
                </div>
            @endif
            @break

        @case('banner')
            @php $bm = ! empty($d['media_id']) ? $media->get($d['media_id']) : null; $link = $safeUrl($d['link'] ?? ''); @endphp
            <div class="cta-block on-dark">
                <div class="stack"><h2 class="h3">{{ $d['title'] ?? '' }}</h2>@if(! empty($d['text']))<p>{{ $d['text'] }}</p>@endif
                    @if($link)<p><a href="{{ $link }}">{{ __('Află mai mult') }}</a></p>@endif</div>
                @if($bm)<x-pic :img="Img::fromMedia($bm, 'gallery')" ratio="16x9" style="width:min(100%,20rem)" />@endif
            </div>
            @break

        @case('price_note')
            <p class="notice small">{{ $d['text'] ?? '' }}</p>
            @break

        @case('form')
            @if(($d['form'] ?? null) === 'contact' && isset($formKey))
                @include('public.partials.lead-form', ['form' => 'contact', 'item' => null])
            @else
                <p><a class="btn" href="{{ Urls::system('contact') }}">{{ __('Scrie-ne') }}</a></p>
            @endif
            @break
    @endswitch
@endforeach
