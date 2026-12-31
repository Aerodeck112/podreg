@php
    $l = app()->getLocale();
    $tz = config('podreg.display_timezone');
    $bank = $order->bank_snapshot;
    $open = in_array($order->fulfillment_status, ['reserved', 'confirmed', 'in_production', 'ready', 'transport_scheduled', 'delivered'], true) && ! in_array($order->financial_status, ['paid', 'deposit_paid'], true);
    $byContract = $order->balanceByContract();
    $openEnded = $order->fulfillment_status === 'reserved' && ! $order->reserved_until;
    $ps = $order->price_snapshot ?? [];
    $pm = fn (?int $minor) => $minor === null ? null : \App\Support\Money::of($minor, $order->price_currency)->format($l, true);
    $showInstructions = $order->fulfillment_status !== 'cancelled' && $order->fulfillment_status !== 'expired' && $order->balance()->minor > 0;
    $due = $order->dueNow()->minor > 0 ? $order->dueNow() : $order->balance();
    $iban = trim(chunk_split($bank['iban'], 4, ' '));
    $copied = __('Copiat');
@endphp
<x-layouts.public :tracking="false" :action-bar="false" :title="__('Comanda').' '.$order->number" :noindex="true" body-class="shop-page shop-order">
    <x-slot:head>@include('shop.partials.head')<meta name="referrer" content="no-referrer"></x-slot:head>
    <div class="shop">
    <section class="section section--paper section--tight">
        <div class="wrap stack-lg">
            <div class="stack">
                @if($justPlaced)
                    <div class="notice notice--ok" role="status" tabindex="-1" data-error-summary><p><strong>{{ __('Comanda a fost înregistrată.') }}</strong> {{ __('Păstrează adresa acestei pagini: aici vezi oricând starea comenzii și datele de plată.') }}</p></div>
                @endif
                <p class="shop-eyebrow">{{ __('Comanda') }}</p>
                <h1 class="shop-h1 nums">{{ $order->number }}</h1>
                <p>{{ $order->product_snapshot['title'] }}@if($order->qty > 1) × {{ $order->qty }}@endif · {{ __('plasată la') }} {{ $order->created_at->timezone($tz)->format('d.m.Y H:i') }}</p>
                <p class="shop-status"><span class="chip">{{ __('Plată') }}: {{ $order->financialLabel() }}</span> <span class="chip chip--stage">{{ __('Comandă') }}: {{ $order->fulfillmentLabel() }}</span></p>
            </div>

            @if($order->fulfillment_status === 'expired')
                <div class="notice notice--warn stack"><p><strong>{{ __('Rezervarea a expirat.') }}</strong> {{ __('Nu am confirmat nicio încasare în termenul de rezervare, așa că produsul a fost eliberat.') }}</p>
                <p>{{ __('Dacă ai făcut deja transferul, nu îl repeta. Sună-ne: verificăm extrasul și stocul și îți spunem ce urmează.') }} <a href="tel:{{ config('podreg.company.phone') }}">{{ config('podreg.company.phone_display') }}</a></p></div>
            @elseif($order->fulfillment_status === 'cancelled')
                <div class="notice notice--warn"><p><strong>{{ __('Comanda a fost anulată.') }}</strong> @if($order->paid_minor > 0){{ __('Suma încasată se tratează conform termenilor; te contactăm pentru detalii.') }}@else{{ __('Nu este necesară nicio plată.') }}@endif</p></div>
            @endif

            <div class="shop-grid-2">
                <div class="stack-lg">
                    @if($showInstructions)
                    <div class="shop-box shop-box--accent stack" id="plata">
                        <h2 class="shop-h2">{{ __('Datele pentru transfer bancar') }}</h2>
                        @if($order->financial_status === 'in_verification')<p class="notice">{{ __('Am primit dovada ta. Încasarea se confirmă după ce suma apare în extrasul bancar.') }}</p>@endif
                        <dl class="shop-kv">
                            <div><dt>{{ __('Beneficiar') }}</dt><dd>{{ $bank['beneficiary'] }} <button type="button" class="shop-copy" data-copy="{{ $bank['beneficiary'] }}" data-copied="{{ $copied }}" data-label="{{ __('Beneficiar') }}">{{ __('Copiază') }}</button></dd></div>
                            <div><dt>{{ __('Banca') }}</dt><dd>{{ $bank['bank_name'] }}</dd></div>
                            <div><dt>IBAN</dt><dd><span class="shop-mono">{{ $iban }}</span> <button type="button" class="shop-copy" data-copy="{{ $bank['iban'] }}" data-copied="{{ $copied }}" data-label="IBAN">{{ __('Copiază IBAN') }}</button></dd></div>
                            @if(!empty($bank['swift']))<div><dt>SWIFT / BIC</dt><dd><span class="shop-mono">{{ $bank['swift'] }}</span></dd></div>@endif
                            <div><dt>{{ __('Moneda') }}</dt><dd>{{ $order->currency }}</dd></div>
                            <div><dt>{{ __('Suma de virat acum') }}</dt><dd><span class="shop-total">{{ $due->format($l, true) }}</span> <button type="button" class="shop-copy" data-copy="{{ $due->decimal() }}" data-copied="{{ $copied }}" data-label="{{ __('Suma') }}">{{ __('Copiază suma') }}</button></dd></div>
                            <div><dt>{{ __('Referința obligatorie') }}</dt><dd><span class="shop-mono">{{ $order->payment_reference }}</span> <button type="button" class="shop-copy" data-copy="{{ $order->payment_reference }}" data-copied="{{ $copied }}" data-label="{{ __('Referința') }}">{{ __('Copiază referința') }}</button></dd></div>
                            @if($order->fulfillment_status === 'reserved' && $order->reserved_until)<div><dt>{{ __('Scadența') }}</dt><dd>{{ $order->reserved_until->timezone($tz)->format('d.m.Y, H:i') }} <span class="small muted" style="font-weight:400">({{ __('ora României') }})</span></dd></div>@endif
                            @if($byContract)
                            <div><dt>{{ __('Restul de plată') }}</dt><dd data-rest="contract">{{ __('Se achită conform contractului, după scăderea avansului.') }}</dd></div>
                            @else
                            <div><dt>{{ __('Sold după această plată') }}</dt><dd>{{ \App\Support\Money::of(max(0, $order->balance()->minor - $due->minor), $order->currency)->format($l) }}</dd></div>
                            @endif
                        </dl>
                        <p class="small"><strong>{{ __('Scrie referința exact așa la „detalii plată”.') }}</strong> {{ __('Fără ea nu putem asocia transferul cu comanda ta.') }}</p>
                        @if($openEnded)<p class="small muted">{{ __('Rezervarea rămâne valabilă până la confirmarea plății; o putem anula doar după ce te contactăm.') }} {{ __('Rezervarea devine fermă după ce confirmăm încasarea în extras.') }}</p>
                        @elseif($order->fulfillment_status === 'reserved')<p class="small muted">{{ __('Produsul este rezervat pentru tine până la scadență. Rezervarea devine fermă după ce confirmăm încasarea în extras.') }}</p>@endif
                        <p><a class="btn btn--ghost" href="{{ $order->accessPath('instructiuni-plata.pdf') }}">{{ __('Descarcă instrucțiunile de plată (PDF)') }}</a></p>
                    </div>

                    <div class="shop-box stack" id="dovada">
                        <h2 class="shop-h3">{{ __('Am făcut transferul') }}</h2>
                        <p class="small">{{ __('Încarcă dovada (ordinul de plată sau o captură). Ne ajută să găsim mai repede transferul, dar încasarea se confirmă numai din extrasul bancar.') }}</p>
                        @if(session('proof_uploaded'))<div class="notice notice--ok" role="status" tabindex="-1" data-error-summary><p><strong>{{ __('Am primit fișierul.') }}</strong> {{ __('Starea plății este acum „În verificare”.') }}</p></div>@endif
                        <form method="post" action="{{ $order->accessPath('dovada/') }}" enctype="multipart/form-data" class="shop-form" data-once>
                            @csrf
                            <div class="field">
                                <label for="proof">{{ __('Fișierul cu dovada') }}</label>
                                <input class="input" id="proof" name="proof" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*" required @error('proof') aria-invalid="true" aria-describedby="proof-e" @enderror>
                                <p class="hint">{{ __('PDF, JPG, PNG sau WEBP, cel mult 8 MB.') }}</p>
                                @error('proof')<p class="shop-err" id="proof-e" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div><button class="btn" type="submit">{{ __('Trimite dovada') }}</button></div>
                        </form>
                        @if($order->proofs->count())
                            <ul class="small" style="margin:0;padding-left:1.1rem">
                                @foreach($order->proofs as $p)<li>{{ $p->original_name }} — {{ $p->created_at->timezone($tz)->format('d.m.Y H:i') }} · {{ $p->status === 'reviewed' ? __('verificată') : __('în verificare') }}</li>@endforeach
                            </ul>
                        @endif
                    </div>
                    @elseif($order->financial_status === 'deposit_paid')
                        <div class="notice notice--ok"><p><strong>{{ __('Avansul este încasat și confirmat.') }}</strong> {{ __('Restul de plată se achită conform contractului, după scăderea avansului.') }}</p></div>
                    @elseif($order->financial_status === 'paid')
                        <div class="notice notice--ok"><p><strong>{{ __('Comanda este plătită integral.') }}</strong> {{ __('Mulțumim! Te ținem la curent cu pregătirea și livrarea.') }}</p></div>
                    @endif
                </div>

                <aside class="shop-sticky stack">
                    <div class="shop-box stack">
                        <h2 class="shop-h3">{{ __('Situația plăților') }}</h2>
                        <dl class="shop-facts">
                            @if($byContract)
                            @if(isset($ps['net_minor'], $ps['vat_minor']))
                            <div><dt>{{ __('Preț fără TVA') }}</dt><dd class="nums">{{ $pm($ps['net_minor']) }}</dd></div>
                            <div><dt>{{ __('TVA') }}@if(!empty($ps['vat_rate_bp'])) ({{ rtrim(rtrim(number_format($ps['vat_rate_bp'] / 100, 2, ',', ''), '0'), ',') }}%)@endif</dt><dd class="nums">{{ $pm($ps['vat_minor']) }}</dd></div>
                            @endif
                            <div><dt>{{ __('Total cu TVA') }}</dt><dd class="nums"><strong>{{ $order->totalPrice()->format($l, true) }}</strong></dd></div>
                            <div><dt>{{ __('Avans') }}</dt><dd class="nums">{{ $order->deposit()->format($l, true) }}</dd></div>
                            <div><dt>{{ __('Încasat confirmat') }}</dt><dd class="nums">{{ $order->paid()->format($l, true) }}</dd></div>
                            <div><dt>{{ __('Restul de plată') }}</dt><dd>{{ __('Conform contractului, după scăderea avansului') }}</dd></div>
                            @else
                            <div><dt>{{ __('Total comandă') }}</dt><dd class="nums">{{ $order->total()->format($l) }}</dd></div>
                            <div><dt>{{ __('Încasat confirmat') }}</dt><dd class="nums">{{ $order->paid()->format($l) }}</dd></div>
                            <div><dt>{{ __('Sold') }}</dt><dd class="nums">{{ $order->balance()->format($l) }}</dd></div>
                            @endif
                            @if($order->supply === 'made_to_order' && $order->lead_time_days)<div><dt>{{ __('Disponibilitate') }}</dt><dd>{{ __('La comandă — termen de execuție :days', ['days' => \App\Models\Shop\Sku::daysLabel($order->lead_time_days)]) }}</dd></div>
                            @elseif(($order->delivery_snapshot['mode'] ?? null) === 'separate')<div><dt>{{ __('Disponibilitate') }}</dt><dd>{{ __('În stoc') }}</dd></div>@endif
                        </dl>
                        @if(($order->delivery_snapshot['mode'] ?? null) === 'separate')<p class="small muted">{{ __('Transportul și descărcarea nu sunt incluse în acest total: se calculează separat, în funcție de locație.') }}</p>@endif
@unless($byContract)
                        <table class="breakdown">
                            <caption class="sr-only">{{ __('Etape de plată') }}</caption>
                            <tbody>
                            @foreach($order->installments as $i)
                                <tr><th scope="row">{{ $i->label() }} <span class="tag">{{ ['paid' => __('achitat'), 'partial' => __('achitat parțial'), 'due' => $i->due_at ? __('scadent la').' '.$i->due_at->timezone($tz)->format('d.m.Y') : __('conform termenilor')][$i->status] }}</span></th><td>{{ $i->amount()->format($l) }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                        @endunless
                    </div>
                    <div class="panel stack">
                        <h2 class="shop-h3">{{ __('Ce urmează') }}</h2>
                        {{-- pașii urmează starea reală: nu cerem un transfer pentru o comandă plătită, expirată sau anulată (QA m4) --}}
                        @if(in_array($order->fulfillment_status, ['expired', 'cancelled'], true))
                            <p class="small" data-next="closed">{{ __('Comanda nu mai este activă: nu este de făcut nicio plată. Pentru o comandă nouă sau pentru lămuriri, sună-ne.') }}</p>
                        @elseif($order->financial_status === 'deposit_paid')
                            <ol class="small" style="margin:0;padding-left:1.2rem" data-next="deposit-paid">
                                <li>{{ __('Avansul este confirmat: prin această comandă nu mai ai nimic de virat.') }}</li>
                                <li>{{ __('Restul de plată se achită conform contractului, după scăderea avansului.') }}</li>
                                <li>{{ __('Stabilim împreună pregătirea terenului și data transportului.') }}</li>
                            </ol>
                        @elseif($order->financial_status === 'paid')
                            <ol class="small" style="margin:0;padding-left:1.2rem" data-next="paid">
                                <li>{{ __('Plata este confirmată: nu mai ai nimic de virat.') }}</li>
                                <li>{{ __('Stabilim împreună pregătirea terenului și data transportului.') }}</li>
                            </ol>
                        @else
                            <ol class="small" style="margin:0;padding-left:1.2rem" data-next="pay">
                                <li>{{ __('Faci transferul cu referința comenzii.') }}</li>
                                <li>{{ __('Confirmăm încasarea din extras și îți scriem.') }}</li>
                                <li>{{ __('Stabilim împreună pregătirea terenului și data transportului.') }}</li>
                            </ol>
                        @endif
                        <p class="small"><a href="tel:{{ config('podreg.company.phone') }}">{{ __('Sună') }} {{ config('podreg.company.phone_display') }}</a></p>
                    </div>
                </aside>
            </div>
        </div>
    </section>
    </div>
    @include('shop.partials.foot')
</x-layouts.public>
