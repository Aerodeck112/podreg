{{-- Verificare livrare: fără date personale. $check (opțional) preîncarcă ultimele răspunsuri. --}}
@use('App\Domain\Shop\DeliveryResolver')
@use('App\Http\Requests\Shop\DeliveryCheckRequest')
@php
    $v = fn ($k, $d = null) => old($k, $check?->{$k} ?? $d);
@endphp
<form method="post" action="{{ lpath('tiny-house-22/livrare/') }}" class="shop-form" novalidate @if($disabled ?? false) onsubmit="return false" @endif>
    @csrf
    <div class="shop-row shop-row--3">
        <div class="field">
            <label for="dl-locality">{{ __('Localitatea') }}</label>
            <input class="input" id="dl-locality" name="locality" type="text" autocomplete="address-level2" required maxlength="120" value="{{ $v('locality') }}" @error('locality') aria-invalid="true" aria-describedby="dl-locality-e" @enderror>
            @error('locality')<p class="shop-err" id="dl-locality-e">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="dl-postal">{{ __('Cod poștal') }} <span class="optional">({{ __('dacă îl știi') }})</span></label>
            <input class="input" id="dl-postal" name="postal_code" type="text" inputmode="text" autocomplete="postal-code" maxlength="12" value="{{ $v('postal_code') }}" @error('postal_code') aria-invalid="true" aria-describedby="dl-postal-e" @enderror>
            @error('postal_code')<p class="shop-err" id="dl-postal-e">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="dl-country">{{ __('Țara') }}</label>
            <select class="select" id="dl-country" name="country" autocomplete="country" required>
                @foreach(DeliveryCheckRequest::COUNTRIES as $code => $label)
                    <option value="{{ $code }}" @selected($v('country', 'RO') === $code)>{{ __($label) }}</option>
                @endforeach
            </select>
            @error('country')<p class="shop-err">{{ $message }}</p>@enderror
        </div>
    </div>
    <div class="shop-row shop-row--2">
        <fieldset>
            <legend style="font-size:var(--fs-base,1.0625rem)">{{ __('Poate ajunge un camion cu macara lângă locul casei?') }}</legend>
            <div class="shop-radio">
                @foreach(DeliveryResolver::ACCESS as $k => $label)
                    <label><input type="radio" name="access" value="{{ $k }}" @checked($v('access') === $k) required><span>{{ __($label) }}</span></label>
                @endforeach
            </div>
            @error('access')<p class="shop-err">{{ $message }}</p>@enderror
        </fieldset>
        <fieldset>
            <legend style="font-size:var(--fs-base,1.0625rem)">{{ __('În ce stare este terenul?') }}</legend>
            <div class="shop-radio">
                @foreach(DeliveryResolver::GROUND as $k => $label)
                    <label><input type="radio" name="ground" value="{{ $k }}" @checked($v('ground') === $k) required><span>{{ __($label) }}</span></label>
                @endforeach
            </div>
            @error('ground')<p class="shop-err">{{ $message }}</p>@enderror
        </fieldset>
    </div>
    <div>
        <button type="submit" class="btn" @disabled($disabled ?? false)>{{ __('Verifică livrarea') }}</button>
        <p class="hint" style="margin-top:.5rem">{{ __('Nu îți cerem numele sau telefonul pentru această verificare.') }}</p>
    </div>
</form>
