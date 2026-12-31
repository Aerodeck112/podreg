{{-- Formular de contact al magazinului. $action, $kind (info|b2b|logistics), $submit, $idem, $disabled --}}
@php $p = 'cf-'.$kind; @endphp
<form method="post" action="{{ $action }}" class="shop-form" data-once novalidate @if($disabled ?? false) onsubmit="return false" @endif>
    @csrf
    <input type="hidden" name="kind" value="{{ $kind }}">
    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idem) }}">
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <div class="shop-row shop-row--2">
        <div class="field">
            <label for="{{ $p }}-name">{{ __('Nume și prenume') }}</label>
            <input class="input" id="{{ $p }}-name" name="name" type="text" autocomplete="name" required maxlength="120" value="{{ old('name') }}" @error('name') aria-invalid="true" aria-describedby="{{ $p }}-name-e" @enderror>
            @error('name')<p class="shop-err" id="{{ $p }}-name-e">{{ $message }}</p>@enderror
        </div>
        @if($kind === 'b2b')
        <div class="field">
            <label for="{{ $p }}-company">{{ __('Pensiunea / firma') }} <span class="optional">({{ __('opțional') }})</span></label>
            <input class="input" id="{{ $p }}-company" name="company_name" type="text" autocomplete="organization" maxlength="190" value="{{ old('company_name') }}">
        </div>
        @endif
    </div>
    <div class="shop-row shop-row--2">
        <div class="field">
            <label for="{{ $p }}-email">{{ __('E-mail') }}</label>
            <input class="input" id="{{ $p }}-email" name="email" type="email" autocomplete="email" inputmode="email" maxlength="190" value="{{ old('email') }}" @error('email') aria-invalid="true" aria-describedby="{{ $p }}-email-e" @enderror>
            @error('email')<p class="shop-err" id="{{ $p }}-email-e">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="{{ $p }}-phone">{{ __('Telefon') }}</label>
            <input class="input" id="{{ $p }}-phone" name="phone" type="tel" autocomplete="tel" inputmode="tel" maxlength="40" value="{{ old('phone') }}" @error('phone') aria-invalid="true" aria-describedby="{{ $p }}-phone-e" @enderror>
            @error('phone')<p class="shop-err" id="{{ $p }}-phone-e">{{ $message }}</p>@enderror
        </div>
    </div>
    <p class="hint">{{ __('Este suficient un e-mail sau un telefon.') }}</p>
    @if($kind === 'b2b')
    <div class="shop-row shop-row--2">
        <div class="field">
            <label for="{{ $p }}-units">{{ __('Câte case te interesează?') }} <span class="optional">({{ __('opțional') }})</span></label>
            <input class="input" id="{{ $p }}-units" name="units" type="number" min="2" max="500" inputmode="numeric" value="{{ old('units') }}" @error('units') aria-invalid="true" @enderror>
            @error('units')<p class="shop-err">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="{{ $p }}-locality">{{ __('Localitatea amplasamentului') }} <span class="optional">({{ __('opțional') }})</span></label>
            <input class="input" id="{{ $p }}-locality" name="locality" type="text" maxlength="120" value="{{ old('locality') }}">
        </div>
    </div>
    @endif
    @if(($site ?? false) && $kind === 'info')
    <div class="shop-row shop-row--2">
        <div class="field">
            <label for="{{ $p }}-locality">{{ __('Localitatea amplasamentului') }} <span class="optional">({{ __('opțional') }})</span></label>
            <input class="input" id="{{ $p }}-locality" name="locality" type="text" autocomplete="address-level2" maxlength="120" value="{{ old('locality') }}">
            <p class="hint">{{ __('Ne ajută să calculăm transportul și descărcarea.') }}</p>
        </div>
        <div class="field">
            <label for="{{ $p }}-placement">{{ __('Amplasare') }} <span class="optional">({{ __('opțional') }})</span></label>
            <select class="select" id="{{ $p }}-placement" name="placement">
                <option value="">{{ __('Alege') }}</option>
                @foreach(\App\Models\Shop\Sku::PLACEMENTS as $code => $label)<option value="{{ $code }}" @selected(old('placement') === $code)>{{ __($label) }}</option>@endforeach
            </select>
        </div>
    </div>
    @endif
    <div class="field">
        <label for="{{ $p }}-message">{{ $messageLabel ?? __('Ce vrei să afli?') }} <span class="optional">({{ __('opțional') }})</span></label>
        <textarea class="textarea" id="{{ $p }}-message" name="message" maxlength="3000" rows="4">{{ old('message') }}</textarea>
    </div>
    <label class="check">
        <input type="checkbox" name="privacy" value="1" @checked(old('privacy')) required @error('privacy') aria-invalid="true" @enderror>
        <span>{{ __('Am citit informarea despre prelucrarea datelor. PODREG folosește datele doar ca să îmi răspundă la această cerere.') }}</span>
    </label>
    @error('privacy')<p class="shop-err">{{ $message }}</p>@enderror
    <div><button type="submit" class="btn" @disabled($disabled ?? false)>{{ $submit }}</button></div>
</form>
