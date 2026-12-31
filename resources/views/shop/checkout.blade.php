@use('App\Http\Requests\Shop\DeliveryCheckRequest')
@php
    $l = app()->getLocale();
    $choices = $plan->choices();
    $choice = old('payment_choice', count($choices) === 1 ? $choices[0] : null);
    $type = old('customer_type', 'person');
    $err = fn ($k) => $errors->has($k) ? 'aria-invalid=true aria-describedby='.str_replace('.', '-', $k).'-e' : '';
    $tz = config('podreg.display_timezone');
@endphp
<x-layouts.public :action-bar="false" :title="__('Finalizare comandă')" :noindex="true" body-class="shop-page shop-checkout">
    <x-slot:head>@include('shop.partials.head')</x-slot:head>
    <div class="shop">
    <section class="section section--paper section--tight">
        <div class="wrap stack-lg">
            <div class="stack">
                <p class="small"><a href="{{ lpath('cos/') }}">← {{ __('Înapoi la coș') }}</a></p>
                <h1 class="shop-h1">{{ __('Finalizare comandă') }}</h1>
                <p class="muted">{{ __('Fără cont. Nu plătești nimic pe site: după plasare primești datele pentru transfer bancar.') }}</p>
            </div>
            @if(session('shop_reconfirm'))<div class="notice notice--warn" role="alert" tabindex="-1" data-error-summary><p><strong>{{ session('shop_reconfirm') }}</strong></p></div>@endif
            @include('shop.partials.errors')

            <form method="post" action="{{ lpath('finalizare-comanda/') }}" class="shop-grid-2" data-once novalidate>
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ $idem }}">
                <input type="hidden" name="price_hash" value="{{ $totals->priceHash }}">
                <input type="hidden" name="terms_version_id" value="{{ $terms->id }}">

                <div class="shop-form">
                    <fieldset>
                        <legend>1. {{ __('Cine comandă') }}</legend>
                        <div class="shop-radio shop-row shop-row--2">
                            <label><input type="radio" name="customer_type" value="person" @checked($type === 'person')><span>{{ __('Persoană fizică') }}</span></label>
                            <label><input type="radio" name="customer_type" value="company" @checked($type === 'company')><span>{{ __('Persoană juridică') }}</span></label>
                        </div>
                        <div class="field">
                            <label for="name">{{ __('Nume și prenume') }}</label>
                            <input class="input" id="name" name="name" type="text" autocomplete="name" required maxlength="120" value="{{ old('name') }}" {{ $err('name') }}>
                            @error('name')<p class="shop-err" id="name-e">{{ $message }}</p>@enderror
                        </div>
                        <div class="shop-row shop-row--2">
                            <div class="field">
                                <label for="email">{{ __('E-mail') }}</label>
                                <input class="input" id="email" name="email" type="email" autocomplete="email" inputmode="email" required maxlength="190" value="{{ old('email') }}" {{ $err('email') }}>
                                <p class="hint">{{ __('Aici trimitem instrucțiunile de plată.') }}</p>
                                @error('email')<p class="shop-err" id="email-e">{{ $message }}</p>@enderror
                            </div>
                            <div class="field">
                                <label for="phone">{{ __('Telefon') }}</label>
                                <input class="input" id="phone" name="phone" type="tel" autocomplete="tel" inputmode="tel" required maxlength="40" value="{{ old('phone') }}" {{ $err('phone') }}>
                                @error('phone')<p class="shop-err" id="phone-e">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <div class="shop-row" data-company-fields>
                            <p class="hint">{{ __('Doar pentru persoane juridice:') }}</p>
                            <div class="field">
                                <label for="company_name">{{ __('Denumirea firmei') }}</label>
                                <input class="input" id="company_name" name="company_name" type="text" autocomplete="organization" maxlength="190" value="{{ old('company_name') }}" {{ $err('company_name') }}>
                                @error('company_name')<p class="shop-err" id="company_name-e">{{ $message }}</p>@enderror
                            </div>
                            <div class="shop-row shop-row--2">
                                <div class="field">
                                    <label for="company_tax_id">{{ __('Cod fiscal (CUI)') }}</label>
                                    <input class="input" id="company_tax_id" name="company_tax_id" type="text" maxlength="40" value="{{ old('company_tax_id') }}" {{ $err('company_tax_id') }}>
                                    @error('company_tax_id')<p class="shop-err" id="company_tax_id-e">{{ $message }}</p>@enderror
                                </div>
                                <div class="field">
                                    <label for="company_reg_no">{{ __('Nr. Registrul Comerțului') }} <span class="optional">({{ __('opțional') }})</span></label>
                                    <input class="input" id="company_reg_no" name="company_reg_no" type="text" maxlength="40" value="{{ old('company_reg_no') }}">
                                </div>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>2. {{ __('Adresa de facturare') }}</legend>
                        <div class="field">
                            <label for="billing-street">{{ __('Strada și numărul') }}</label>
                            <input class="input" id="billing-street" name="billing[street]" type="text" autocomplete="billing street-address" required maxlength="190" value="{{ old('billing.street') }}" {{ $err('billing.street') }}>
                            @error('billing.street')<p class="shop-err" id="billing-street-e">{{ $message }}</p>@enderror
                        </div>
                        <div class="shop-row shop-row--2">
                            <div class="field">
                                <label for="billing-city">{{ __('Localitatea') }}</label>
                                <input class="input" id="billing-city" name="billing[city]" type="text" autocomplete="billing address-level2" required maxlength="120" value="{{ old('billing.city') }}" {{ $err('billing.city') }}>
                                @error('billing.city')<p class="shop-err" id="billing-city-e">{{ $message }}</p>@enderror
                            </div>
                            <div class="field">
                                <label for="billing-county">{{ __('Județul / regiunea') }}</label>
                                <input class="input" id="billing-county" name="billing[county]" type="text" autocomplete="billing address-level1" required maxlength="120" value="{{ old('billing.county') }}" {{ $err('billing.county') }}>
                                @error('billing.county')<p class="shop-err" id="billing-county-e">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <div class="shop-row shop-row--2">
                            <div class="field">
                                <label for="billing-postal">{{ __('Cod poștal') }} <span class="optional">({{ __('opțional') }})</span></label>
                                <input class="input" id="billing-postal" name="billing[postal_code]" type="text" autocomplete="billing postal-code" maxlength="12" value="{{ old('billing.postal_code') }}">
                            </div>
                            <div class="field">
                                <label for="billing-country">{{ __('Țara') }}</label>
                                <select class="select" id="billing-country" name="billing[country]" autocomplete="billing country" required>
                                    @foreach(DeliveryCheckRequest::COUNTRIES as $code => $label)<option value="{{ $code }}" @selected(old('billing.country', $check?->country ?? 'RO') === $code)>{{ __($label) }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>3. {{ __('Amplasamentul casei') }}</legend>
                        @if($totals->deliverySeparate)
                        <p class="notice">{{ __('Transportul și descărcarea nu sunt incluse în această comandă. Se calculează separat, în funcție de locație, și ți le confirmăm înainte de a le plăti.') }}</p>
                        <div class="shop-row shop-row--3">
                            <div class="field">
                                <label for="site-locality">{{ __('Localitatea') }}</label>
                                <input class="input" id="site-locality" name="site[locality]" type="text" required maxlength="120" value="{{ old('site.locality') }}" {{ $err('site.locality') }}>
                                @error('site.locality')<p class="shop-err" id="site-locality-e">{{ $message }}</p>@enderror
                            </div>
                            <div class="field">
                                <label for="site-postal">{{ __('Cod poștal') }} <span class="optional">({{ __('opțional') }})</span></label>
                                <input class="input" id="site-postal" name="site[postal_code]" type="text" maxlength="12" value="{{ old('site.postal_code') }}">
                            </div>
                            <div class="field">
                                <label for="site-country">{{ __('Țara') }}</label>
                                <select class="select" id="site-country" name="site[country]" required>
                                    @foreach(DeliveryCheckRequest::COUNTRIES as $code => $label)<option value="{{ $code }}" @selected(old('site.country', 'RO') === $code)>{{ __($label) }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <div class="field">
                            <span class="shop-label" id="site-placement-l">{{ __('Cum va fi amplasată casa') }}</span>
                            <div class="shop-radio shop-row shop-row--2" role="radiogroup" aria-labelledby="site-placement-l">
                                @foreach(\App\Models\Shop\Sku::PLACEMENTS as $code => $label)
                                <label><input type="radio" name="site[placement]" value="{{ $code }}" @checked(old('site.placement') === $code) required><span>{{ __($label) }}</span></label>
                                @endforeach
                            </div>
                            <p class="hint">{{ __('Alegerea nu schimbă prețul: soluția se stabilește împreună, în funcție de condițiile terenului.') }}</p>
                            @error('site.placement')<p class="shop-err" id="site-placement-e">{{ $message }}</p>@enderror
                        </div>
                        @else
                        <p class="notice">{{ __('Livrare verificată pentru') }} <strong>{{ $check->locality }}@if($check->postal_code), {{ $check->postal_code }}@endif, {{ __(DeliveryCheckRequest::COUNTRIES[$check->country] ?? $check->country) }}</strong>. <a href="{{ lpath('tiny-house-22/livrare/') }}">{{ __('Schimbă locul') }}</a></p>
                        @endif
                        <div class="field">
                            <label for="site-address">{{ __('Adresa sau reperele terenului') }}</label>
                            <input class="input" id="site-address" name="site[address]" type="text" required maxlength="255" value="{{ old('site.address') }}" {{ $err('site.address') }}>
                            <p class="hint">{{ __('Stradă și număr, număr cadastral sau repere clare.') }}</p>
                            @error('site.address')<p class="shop-err" id="site-address-e">{{ $message }}</p>@enderror
                        </div>
                        <div class="field">
                            <label for="site-county">{{ __('Județul / regiunea') }} <span class="optional">({{ __('opțional') }})</span></label>
                            <input class="input" id="site-county" name="site[county]" type="text" maxlength="120" value="{{ old('site.county') }}">
                        </div>
                        <div class="field">
                            <label for="site-notes">{{ __('Ce ar trebui să știe șoferul') }} <span class="optional">({{ __('opțional') }})</span></label>
                            <textarea class="textarea" id="site-notes" name="site[notes]" maxlength="1000" rows="3">{{ old('site.notes') }}</textarea>
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend>4. {{ __('Cum plătești') }}</legend>
                        <div class="shop-radio">
                            @if($plan->balanceByContract)
                            <label><input type="radio" name="payment_choice" value="deposit" checked required>
                                <span><strong>{{ __('Avans') }} {{ $plan->deposit->format($l, true) }}</strong> {{ __('prin transfer bancar') }}
                                <small>{{ __('De virat acum: :sum, în contul în :cur.', ['sum' => $plan->deposit->format($l, true), 'cur' => $plan->deposit->currency]) }} {{ __('Restul de plată se achită conform contractului, după scăderea avansului.') }}</small></span></label>
                            @elseif(in_array('deposit', $choices, true))
                            <label><input type="radio" name="payment_choice" value="deposit" @checked($choice === 'deposit') required>
                                <span><strong>{{ __('Avans') }} {{ $plan->deposit->format($l) }}</strong> {{ __('prin transfer bancar') }}
                                <small>{{ __('Restul de :rest se achită conform termenilor.', ['rest' => $plan->total->minus($plan->deposit)->format($l)]) }}</small></span></label>
                            @endif
                            @if(in_array('full', $choices, true))
                            <label><input type="radio" name="payment_choice" value="full" @checked($choice === 'full') required>
                                <span><strong>{{ __('Integral') }} {{ $plan->total->format($l) }}</strong> {{ __('prin transfer bancar') }}
                                <small>{{ __('O singură plată, fără rest.') }}</small></span></label>
                            @endif
                        </div>
                        @error('payment_choice')<p class="shop-err">{{ $message }}</p>@enderror
                        @if($plan->fx)
                            <p class="small notice">{{ __('Prețul este în :from, iar plata în :to, la cursul :rate (:source, din :date).', ['from' => $plan->fx['from'], 'to' => $plan->fx['to'], 'rate' => $plan->fx['rate'], 'source' => $plan->fx['source'], 'date' => \Illuminate\Support\Carbon::parse($plan->fx['rate_date'])->format('d.m.Y')]) }}</p>
                        @endif
                        @if($sku->reservationOpenEnded())
                        <p class="small muted">{{ __('Rezervarea rămâne valabilă până la confirmarea plății; o putem anula doar după ce te contactăm.') }}</p>
                        @elseif($totals->supply === 'made_to_order')
                        <p class="small muted">{{ __('Comanda rămâne rezervată :h ore de la plasare. Dacă plata nu este confirmată în acest interval, comanda expiră.', ['h' => $sku->reservation_hours]) }}</p>
                        @else
                        <p class="small muted">{{ __('Produsul se rezervă pentru tine :h ore de la plasarea comenzii. Dacă plata nu este confirmată în acest interval, rezervarea expiră.', ['h' => $sku->reservation_hours]) }}</p>
                        @endif
                    </fieldset>

                    <fieldset>
                        <legend>5. {{ __('Termeni și condiții') }}</legend>
                        <p class="small muted">{{ $terms->title }} — {{ __('versiunea') }} {{ $terms->version }}@if($terms->approved_at), {{ $terms->approved_at->timezone($tz)->format('d.m.Y') }}@endif</p>
                        <div class="shop-terms" tabindex="0" role="region" aria-label="{{ __('Textul termenilor și condițiilor') }}">{{ $terms->body }}</div>
                        <label class="check">
                            <input type="checkbox" name="terms_accepted" value="1" required @error('terms_accepted') aria-invalid="true" aria-describedby="err-terms-accepted" @enderror>
                            <span>{{ __('Am citit și accept termenii și condițiile, versiunea :v.', ['v' => $terms->version]) }}</span>
                        </label>
                        @error('terms_accepted')<p class="shop-err" id="err-terms-accepted">{{ $message }}</p>@enderror
                    </fieldset>
                </div>

                <aside class="shop-sticky stack" id="rezumat">
                    <div class="shop-box stack">
                        <h2 class="shop-h3">{{ __('Rezumatul comenzii') }}</h2>
                        @include('shop.partials.breakdown')
                        @if($availability)<p class="small"><strong>{{ __('Disponibilitate') }}:</strong> {{ $availability }}</p>@endif
                        @if($plan->fx)<p class="small"><strong>{{ __('Total de plată') }}: {{ $plan->total->format($l) }}</strong></p>@endif
                        @if($plan->balanceByContract)
                        <dl class="shop-facts" data-due-now>
                            <div><dt>{{ __('De virat acum') }}</dt><dd class="nums"><strong>{{ $plan->deposit->format($l, true) }}</strong></dd></div>
                            <div><dt>{{ __('Restul de plată') }}</dt><dd>{{ __('Conform contractului, după scăderea avansului') }}</dd></div>
                        </dl>
                        @endif
                    </div>
                    <button type="submit" class="btn btn--block">{{ __('Comandă cu obligație de plată') }}</button>
                    <p class="small muted">{{ __('Datele tale sunt folosite pentru încheierea și derularea comenzii.') }} {{ __('Primești pe e-mail beneficiarul, IBAN-ul și referința de trecut pe ordinul de plată.') }}</p>
                </aside>
            </form>
        </div>
    </section>
    </div>
    @include('shop.partials.foot')
</x-layouts.public>
