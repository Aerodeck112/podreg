@php
    /** @var \App\Models\Revision $revision */
    /** @var array $changes */
@endphp
<div style="font-size:.9rem;">
    <p style="color:#68746B; margin-bottom:.75rem;">
        Versiunea din {{ $revision->created_at?->timezone(config('podreg.display_timezone'))->format('d.m.Y H:i') }}
        @if ($revision->user) · {{ $revision->user->name }} @endif
        @if ($revision->note) · {{ $revision->note }} @endif
    </p>
    <p style="margin-bottom:.75rem;"><del style="background:#fde8e8; color:#8a1c1c; text-decoration:line-through; padding:0 .15rem;">roșu tăiat</del> = textul actual care ar dispărea ·
        <ins style="background:#e3f4e8; color:#17502f; text-decoration:none; padding:0 .15rem;">verde</ins> = textul din această versiune</p>
    @if ($changes === [])
        <p><strong>Nicio diferență:</strong> conținutul actual este identic cu această versiune.</p>
    @else
        <div class="cms-diff" style="display:grid; gap:.75rem;">
            @foreach ($changes as $change)
                <div style="border:1px solid #DCE5DD; border-radius:.5rem; padding:.6rem .75rem;">
                    <div style="font-weight:600; margin-bottom:.25rem;">{{ $change['label'] }}</div>
                    <div style="line-height:1.6; overflow-wrap:anywhere;">{!! $change['html'] !!}</div>
                </div>
            @endforeach
        </div>
        <style>
            .cms-diff del { background:#fde8e8; color:#8a1c1c; text-decoration:line-through; padding:0 .15rem; border-radius:.2rem; }
            .cms-diff ins { background:#e3f4e8; color:#17502f; text-decoration:none; padding:0 .15rem; border-radius:.2rem; }
        </style>
    @endif
</div>
