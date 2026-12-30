{{-- Built-in draft preview (fallback while the public controller does not expose preview()). Tokens from the PODREG palette. --}}
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Previzualizare: {{ $title ?: '(fără titlu)' }}</title>
    <style>
        :root { --ink:#1E2C23; --green:#2D6548; --deep:#173F2D; --paper:#F4F0E7; --mist:#DCE5DD; --muted:#68746B; }
        * { box-sizing: border-box; }
        body { margin:0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color:var(--ink); background:#fff; line-height:1.55; }
        img, video { max-width:100%; height:auto; display:block; }
        .bar { background:var(--deep); color:#fff; font-size:.8rem; padding:.45rem 1rem; display:flex; gap:.75rem; flex-wrap:wrap; }
        .bar strong { letter-spacing:.04em; }
        .warn { background:#FFF4D6; color:#5c4300; padding:.6rem 1rem; font-size:.9rem; }
        .wrap { max-width:1100px; margin:0 auto; padding:1rem; }
        h1 { font-size:clamp(1.6rem, 4vw, 2.6rem); line-height:1.15; margin:.6rem 0 .4rem; }
        h2 { font-size:1.3rem; margin:2rem 0 .6rem; }
        .lead { font-size:1.1rem; color:var(--muted); max-width:60ch; }
        .hero img { width:100%; aspect-ratio:16/9; object-fit:cover; border-radius:.75rem; }
        .price { display:inline-block; background:var(--paper); border-radius:.6rem; padding:.7rem 1rem; margin:.8rem 0; font-weight:600; }
        .price small { display:block; font-weight:400; color:var(--muted); }
        .grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:.5rem; }
        .grid img { aspect-ratio:4/3; object-fit:cover; border-radius:.5rem; width:100%; }
        table { border-collapse:collapse; width:100%; }
        th, td { text-align:left; padding:.5rem .6rem; border-bottom:1px solid var(--mist); vertical-align:top; }
        th { color:var(--muted); font-weight:500; width:40%; }
        .cta { background:var(--paper); border-radius:.75rem; padding:1.25rem; margin:1.5rem 0; }
        .btn { display:inline-block; background:var(--green); color:#fff; padding:.7rem 1.1rem; border-radius:.5rem; text-decoration:none; font-weight:600; }
        .btn.secondary { background:#fff; color:var(--green); border:2px solid var(--green); }
        details { border-bottom:1px solid var(--mist); padding:.6rem 0; }
        summary { cursor:pointer; font-weight:600; }
        .embed { position:relative; aspect-ratio:16/9; }
        .embed iframe { position:absolute; inset:0; width:100%; height:100%; border:0; border-radius:.5rem; }
        .note { color:var(--muted); font-size:.95rem; border-left:3px solid var(--mist); padding-left:.8rem; }
        .ph { border:2px dashed var(--mist); border-radius:.6rem; padding:1rem; color:var(--muted); text-align:center; }
        ul.list { padding-left:1.2rem; }
    </style>
</head>
<body>
<div class="bar"><strong>PREVIZUALIZARE</strong><span>{{ strtoupper($locale) }}</span><span>{{ $entity->status === 'published' && in_array($locale, $entity->published_locales ?? [], true) ? 'publicat' : 'ciornă — vizibil doar ție' }}</span></div>
@if ($missingTranslation)
    <div class="warn">Această limbă nu are încă titlu. Pagina nu poate fi publicată în {{ strtoupper($locale) }} până nu este tradusă complet.</div>
@endif
<main class="wrap">
    @if ($hero)
        <div class="hero"><img src="{{ $hero->url(isset($hero->variants['1600']) ? 1600 : null) }}" alt="{{ $hero->t('alt', $locale) }}"
            @if($hero->focal_x !== null) style="object-position: {{ $hero->focal_x * 100 }}% {{ $hero->focal_y * 100 }}%" @endif></div>
    @endif
    <h1>{{ $title ?: '(fără titlu în această limbă)' }}</h1>
    @if ($summary)<p class="lead">{{ $summary }}</p>@endif

    @if ($isItem)
        @if ($entity->price_display === 'public' && $price && $price->blockReason() === null && $price->is_public)
            <div class="price">{{ $price->is_from ? 'de la ' : '' }}{{ $price->money()->format($locale) }}
                <small>{{ ['excluded' => 'fără TVA', 'included' => 'TVA inclus', 'unknown' => ''][$price->vat_mode] }}{{ $price->delivery_terms ? ' · '.$price->delivery_terms : '' }}</small></div>
        @elseif ($entity->price_display === 'email_only')
            <div class="price">Devizul se trimite prin e-mail</div>
        @else
            <div class="price">Necesită ofertă @if($entity->price_display === 'public')<small>prețul nu este încă aprobat</small>@endif</div>
        @endif

        @php
            $specs = array_filter([
                'Suprafață utilă' => $entity->area_useful_m2 !== null ? rtrim(rtrim($entity->area_useful_m2, '0'), '.').' m²' : null,
                'Suprafață construită' => $entity->area_built_m2 !== null ? rtrim(rtrim($entity->area_built_m2, '0'), '.').' m²' : null,
                'Suprafață desfășurată' => $entity->area_gross_m2 !== null ? rtrim(rtrim($entity->area_gross_m2, '0'), '.').' m²' : null,
                'Terasă' => $entity->area_terrace_m2 !== null ? rtrim(rtrim($entity->area_terrace_m2, '0'), '.').' m²'.($entity->terrace_is_optional ? ' (opțională)' : '') : null,
                'Niveluri' => $entity->levels, 'Camere' => $entity->rooms, 'Dimensiuni' => $entity->dimensions,
                'Esența lemnului' => $entity->wood_species, 'Secțiuni' => $entity->wood_sections,
                'Pereți' => $entity->t('walls', $locale, false), 'Izolație' => $entity->t('insulation', $locale, false),
                'Tâmplărie' => $entity->t('joinery', $locale, false), 'Finisaje' => $entity->t('finishes', $locale, false),
                'Destinație' => $entity->t('destination', $locale, false),
                'Lucrare' => trim(($entity->project_location ?? '').' '.($entity->project_country ?? '').' '.($entity->project_year ?? '')) ?: null,
            ], fn ($v) => $v !== null && $v !== '');
        @endphp
        @if ($specs)
            <h2>Date tehnice</h2>
            <table>@foreach ($specs as $label => $value)<tr><th scope="row">{{ $label }}</th><td>{{ $value }}</td></tr>@endforeach</table>
        @endif

        @if ($description)<h2>Descriere</h2><div>{!! $description !!}</div>@endif

        @foreach (['exterior', 'interior', 'gallery', 'plan'] as $c)
            @if (($collections[$c] ?? collect())->isNotEmpty())
                <h2>{{ $collectionLabels[$c] }}</h2>
                <div class="grid">
                    @foreach ($collections[$c] as $m)
                        @if (str_starts_with((string) $m->mime, 'image/'))
                            <img src="{{ $m->url(isset($m->variants['480']) ? 480 : null) }}" alt="{{ $m->t('alt', $locale) }}" loading="lazy">
                        @else
                            <a class="ph" href="{{ $m->url() }}">{{ $m->original_name }}</a>
                        @endif
                    @endforeach
                </div>
            @endif
        @endforeach
        @foreach (($collections['video'] ?? collect()) as $v)
            <h2>Video</h2>
            <video controls preload="none" @if($v->poster) poster="{{ $v->poster->url() }}" @endif><source src="{{ $v->url() }}" type="{{ $v->mime }}"></video>
        @endforeach

        @foreach (['includes' => 'Ce este inclus', 'excludes' => 'Ce nu este inclus', 'conditions' => 'Condiții'] as $f => $label)
            @if ($list = $entity->t($f, $locale, false))
                <h2>{{ $label }}</h2><ul class="list">@foreach ((array) $list as $li)<li>{{ $li }}</li>@endforeach</ul>
            @endif
        @endforeach
        @if ($options = $entity->options->where('is_active', true))
            @if ($options->isNotEmpty())
                <h2>Opțiuni</h2>
                <ul class="list">@foreach ($options as $o)<li>{{ $o->t('title', $locale) }} — {{ ['included' => 'inclus', 'optional' => 'opțional', 'quote_required' => 'necesită ofertă'][$o->kind] ?? $o->kind }}</li>@endforeach</ul>
            @endif
        @endif
    @endif

    @foreach ($blocks as $block)
        @php $d = $block['data']; @endphp
        @switch($block['type'])
            @case('rich_text') <div>{!! $d['html'] !!}</div> @break
            @case('gallery')
                <div class="grid" style="margin:1rem 0">@foreach ($d['media_ids'] as $mid) @if ($m = $blockMedia[$mid] ?? null)
                    <img src="{{ $m->url(isset($m->variants['480']) ? 480 : null) }}" alt="{{ $m->t('alt', $locale) }}" loading="lazy"> @endif @endforeach</div> @break
            @case('specs_table')
                <table style="margin:1rem 0">@foreach ($d['rows'] as $r)<tr><th scope="row">{{ $r[0] }}</th><td>{{ $r[1] }}</td></tr>@endforeach</table> @break
            @case('table')
                <div style="overflow-x:auto; margin:1rem 0"><table>
                    @if ($d['head'])<thead><tr>@foreach ($d['head'] as $h)<th scope="col" style="width:auto">{{ $h }}</th>@endforeach</tr></thead>@endif
                    <tbody>@foreach ($d['rows'] as $r)<tr>@foreach ($r as $c)<td>{{ $c }}</td>@endforeach</tr>@endforeach</tbody></table></div> @break
            @case('faq')
                <div style="margin:1rem 0">@foreach ($d['items'] as $it)<details><summary>{{ $it['q'] }}</summary><div>{!! $it['a'] !!}</div></details>@endforeach</div> @break
            @case('cta')
                <div class="cta"><h2 style="margin-top:0">{{ $d['title'] }}</h2>@if ($d['text'])<p>{{ $d['text'] }}</p>@endif
                    <a class="btn {{ $d['style'] === 'secondary' ? 'secondary' : '' }}" href="{{ $d['button_url'] }}" target="_top">{{ $d['button_label'] }}</a></div> @break
            @case('video')
                @if ($d['media_id'] && ($m = $blockMedia[$d['media_id']] ?? null))
                    @php $poster = $blockMedia[$d['poster_media_id']] ?? $m->poster; @endphp
                    <video controls preload="none" title="{{ $d['title'] }}" @if($poster) poster="{{ $poster->url() }}" @endif><source src="{{ $m->url() }}" type="{{ $m->mime }}"></video>
                @elseif ($d['embed_url'] && ($src = \App\Domain\Cms\BlockRegistry::embedSrc((string) \App\Domain\Cms\BlockRegistry::detectProvider($d['embed_url']), $d['embed_url'])))
                    <div class="embed"><iframe src="{{ $src }}" title="{{ $d['title'] }}" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
                @endif @break
            @case('embed')
                @if ($src = \App\Domain\Cms\BlockRegistry::embedSrc((string) $d['provider'], $d['url']))
                    <div class="embed" style="margin:1rem 0"><iframe src="{{ $src }}" title="Video" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
                @endif @break
            @case('reviews')
                @foreach ($d['review_ids'] as $rid) @if ($r = $reviews[$rid] ?? null)
                    <blockquote class="note" style="margin:1rem 0">{{ $r->t('body', $locale) }}<br><strong>{{ $r->author_name }}</strong></blockquote> @endif @endforeach @break
            @case('banner')
                <div class="cta">@if ($d['media_id'] && ($m = $blockMedia[$d['media_id']] ?? null))<img src="{{ $m->url(isset($m->variants['960']) ? 960 : null) }}" alt="{{ $m->t('alt', $locale) }}" style="border-radius:.5rem; margin-bottom:.8rem">@endif
                    <strong>{{ $d['title'] }}</strong>@if ($d['text'])<p>{{ $d['text'] }}</p>@endif</div> @break
            @case('price_note') <p class="note">{{ $d['text'] }}</p> @break
            @case('form') <div class="ph">Aici apare formularul: {{ \App\Domain\Cms\BlockRegistry::FORMS[$d['form']] ?? $d['form'] }}</div> @break
        @endswitch
    @endforeach
</main>
</body>
</html>
