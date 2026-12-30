@use('App\View\ItemPresenter')
@use('App\View\Img')
@use('App\Domain\Seo\Urls')
<x-layouts.public :seo="$meta" body-class="page-compare">
    <div class="wrap" style="padding-block:var(--s-5) var(--s-8)">
        <h1 class="h1" style="margin-bottom:var(--s-5)">{{ __('Compară modele') }}</h1>
        @if($items->isEmpty())
            <div class="notice stack">
                <p><strong>{{ __('Nu ai ales încă modele de comparat.') }}</strong></p>
                <p>{{ __('Apasă „Compară” pe cel mult trei modele, apoi revino aici.') }} <a href="{{ Urls::system('projects') }}">{{ __('Vezi proiectele') }}</a></p>
            </div>
        @else
            <div class="table-wrap" tabindex="0" role="region" aria-label="{{ __('Tabel comparativ') }}">
                <table class="table">
                    <thead>
                    <tr>
                        <td></td>
                        @foreach($items as $i)
                            <th scope="col" style="min-width:13rem">
                                <x-pic :img="Img::cover($i)" ratio="3x2" sizes="240px" />
                                <a href="{{ Urls::url($i) }}" style="display:block;margin-top:.5rem">{{ $i->t('title') }}</a>
                            </th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    <tr><th scope="row">{{ __('Tip construcție') }}</th>@foreach($items as $i)<td>{{ $i->construction_type ? __($i->construction_type->label()) : '—' }}</td>@endforeach</tr>
                    <tr><th scope="row">{{ __('Stadiu livrare') }}</th>@foreach($items as $i)<td>{{ $i->delivery_stage ? __($i->delivery_stage->label()) : '—' }}</td>@endforeach</tr>
                    <tr><th scope="row">{{ __('Preț') }}</th>
                        @foreach($items as $i)
                            @php $p = ItemPresenter::price($i); @endphp
                            <td>@if($p['state'] === 'public')<strong class="nums">{{ $p['label'] }}</strong><br><span class="small muted">{{ $p['vat'] }}@if($p['terms']), {{ $p['terms'] }}@endif</span>@else{{ $p['label'] }}@endif</td>
                        @endforeach
                    </tr>
                    @foreach($keys as $key => $label)
                        <tr><th scope="row">{{ $label }}</th>
                            @foreach($items as $i)
                                @php $row = collect(ItemPresenter::specs($i))->firstWhere('key', $key); @endphp
                                <td>{{ $row['value'] ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="small muted" style="margin-top:var(--s-4)">{{ __('„—” înseamnă că valoarea nu este confirmată încă; nu o estimăm.') }}</p>
        @endif
    </div>
</x-layouts.public>
