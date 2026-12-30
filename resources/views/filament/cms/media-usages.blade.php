@php /** @var array $usages */ @endphp
<div style="font-size:.875rem; border:1px solid #DCE5DD; border-radius:.5rem; padding:.6rem .8rem;">
    <strong>Unde este folosită</strong>
    @if ($usages === [])
        <p style="color:#68746B; margin:.25rem 0 0;">Nu este folosită nicăieri.</p>
    @else
        <ul style="margin:.25rem 0 0; padding-left:1.1rem; list-style:disc;">
            @foreach ($usages as $u)
                <li>{{ $u['type'] }}: {{ $u['label'] }} <span style="color:#68746B;">— {{ $u['where'] }}</span></li>
            @endforeach
        </ul>
    @endif
    <p style="color:#68746B; margin:.4rem 0 0; overflow-wrap:anywhere;">{{ $media->mime }} · {{ $media->path }}</p>
</div>
