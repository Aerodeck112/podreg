@php
    /** @var \App\Models\CatalogItem|null $record */
    $rows = $record ? app(\App\Domain\Cms\PublishChecklist::class)->for($record) : [];
    $open = collect($rows)->where('ok', false);
@endphp
@if ($record)
    <section aria-label="Ce mai lipsește pentru publicare"
        style="border:1px solid {{ $open->isEmpty() ? '#b7d7c4' : '#e7d9a8' }}; background:{{ $open->isEmpty() ? '#f1f8f4' : '#fffaeb' }}; border-radius:.75rem; padding:.85rem 1rem;"
        class="cms-checklist">
        <details @if($open->isNotEmpty()) open @endif>
            <summary style="cursor:pointer; font-weight:600; font-size:.95rem;">
                @if ($open->isEmpty())
                    Gata de publicare — toate punctele sunt bifate
                @else
                    Ce mai lipsește pentru publicare ({{ $open->count() }})
                @endif
            </summary>
            <ul style="margin:.6rem 0 0; padding:0; list-style:none; display:grid; gap:.35rem; grid-template-columns:repeat(auto-fit, minmax(16rem, 1fr));">
                @foreach ($rows as $row)
                    <li style="display:flex; gap:.5rem; align-items:flex-start; font-size:.875rem;">
                        <span aria-hidden="true" style="flex:none; width:1.25rem; height:1.25rem; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-size:.75rem; color:#fff; background:{{ $row['ok'] ? '#2D6548' : ($row['blocking'] ? '#b42318' : '#b7791f') }};">{{ $row['ok'] ? '✓' : '!' }}</span>
                        <span>
                            <span @if(! $row['ok']) style="font-weight:600" @endif>{{ $row['label'] }}</span>
                            <span class="sr-only">{{ $row['ok'] ? ' — în regulă' : ' — de rezolvat' }}</span>
                            @if ($row['hint'])<br><span style="color:#68746B;">{{ $row['hint'] }}</span>@endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </details>
    </section>
@endif
