{{--
  Formular contextual unic. $form: model | contact | configurator. Funcționează fără JS (POST clasic + redirect cu mesaj)
  și păstrează starea la eroare (old()). Cheia de idempotență rămâne aceeași la retrimitere.
  `novalidate`: validarea o face serverul (mesaje în limba paginii, lângă câmp, cu aria-invalid + aria-describedby și un
  rezumat role="alert"), nu baloanele native ale browserului, care apar în limba browserului (QA m9).
--}}
@use('App\Enums\ProjectStage')
@use('App\Http\Requests\Public\LeadRequest')
@php
    $form ??= 'contact';
    $item ??= null;
    $ok = session('lead_ok');
    $fid = 'cerere-'.$form;
    $err = fn (string $f) => $errors->first($f);
    $invalid = fn (string $f) => $errors->has($f) ? 'aria-invalid=true aria-describedby=err-'.$fid.'-'.$f : '';
    $intent = old('intent', request('intent') === 'modify' ? 'modify' : 'send_quote');
    $timelines = ['under_90_days' => __('În mai puțin de 3 luni'), '3_6_months' => __('În 3–6 luni'), '6_12_months' => __('În 6–12 luni'), 'later' => __('Peste un an'), 'unknown' => __('Încă nu știu')];
    $lands = ['confirmed' => __('Am teren'), 'searching' => __('Caut teren'), 'none' => __('Nu am teren'), 'unknown' => __('Încă nu știu')];
    $utilities = ['electricity' => __('Curent electric'), 'water' => __('Apă'), 'sewage' => __('Canalizare sau fosă'), 'road_access' => __('Drum de acces pentru camion')];
    $structures = ['lemn_masiv' => __('Lemn masiv (grinzi)'), 'lemn_profilat' => __('Lemn profilat'), 'structura_lemn' => __('Structură din lemn cu izolație'), 'nu_stiu' => __('Nu știu încă')];
    $channels = ['phone' => __('Telefon'), 'email' => __('E-mail'), 'whatsapp' => __('WhatsApp')];
    $countries = ['RO' => 'România', 'FR' => 'Franța', 'BG' => 'Bulgaria', 'AT' => 'Austria', 'RS' => 'Serbia', 'DE' => 'Germania', 'IT' => 'Italia', 'CH' => 'Elveția', 'BE' => 'Belgia', 'HU' => 'Ungaria', 'MD' => 'Republica Moldova', 'GB' => 'Regatul Unit', 'ES' => 'Spania', 'NL' => 'Țările de Jos'];
    $privacyUrl = setting('legal.privacy_url');
@endphp

@if($ok && ($ok['form'] ?? null) === $form)
    <div class="notice notice--ok stack" role="status" id="{{ $fid }}" tabindex="-1">
        <h3 class="h3">{{ __('Cererea a fost înregistrată.') }} {{ __('Referință') }}: {{ $ok['reference'] }}</h3>
        <p>{{ $ok['message'] }}</p>
        @if($ok['note'])<p class="small">{{ $ok['note'] }}</p>@endif
    </div>
@else
<form id="{{ $fid }}" class="stack-lg" method="post" action="{{ lpath('cerere/') }}" enctype="multipart/form-data" data-lead-form novalidate
      data-txt-sending="{{ __('Se trimite…') }}" data-txt-done="{{ __('Cererea a fost înregistrată.') }}" data-txt-ref="{{ __('Referință') }}"
      data-txt-fix="{{ __('Verifică câmpurile marcate.') }}" data-txt-fail="{{ __('Cererea nu a putut fi trimisă. Încearcă din nou sau sună la :phone.', ['phone' => config('podreg.company.phone_display')]) }}"
      data-txt-offline="{{ __('Nu există conexiune. Datele au rămas în formular: încearcă din nou.') }}"
      data-txt-expired="{{ __('Sesiunea a expirat. Reîncarcă pagina și trimite din nou.') }}" data-txt-throttle="{{ __('Prea multe încercări. Așteaptă un minut și trimite din nou.') }}">
    @csrf
    <input type="hidden" name="form" value="{{ $form }}">
    <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
    <input type="hidden" name="idempotency_key" value="{{ $formKey }}">
    <input type="hidden" name="_t" value="{{ $formToken }}">
    <input type="hidden" name="page_url" value="{{ url()->current() }}">
    @if($item)
        <input type="hidden" name="item_id" value="{{ $item->id }}">
        <input type="hidden" name="price_hash" value="{{ $quote['price_hash'] }}">
        @foreach($selected as $id)<input type="hidden" name="option_ids[]" value="{{ $id }}">@endforeach
    @endif
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

    <div data-form-status role="alert" @if(! session('lead_price_changed') && ! $errors->any()) hidden @endif class="notice {{ session('lead_price_changed') ? 'notice--warn' : 'notice--error' }}">
        @if(session('lead_price_changed')){{ session('lead_price_changed') }}
        @elseif($errors->any()){{ __('Verifică câmpurile marcate.') }} @foreach(['item_id', 'idempotency_key'] as $f)@if($err($f)) {{ $err($f) }}@endif @endforeach
        @endif
    </div>

    @if($form === 'model')
        <fieldset class="choices">
            <legend class="legend" style="margin-bottom:.4rem">{{ __('Cu ce te ajutăm?') }}</legend>
            <label class="choice"><input type="radio" name="intent" value="send_quote" @checked($intent === 'send_quote')><span>{{ __('Trimite-mi devizul') }}</span></label>
            <label class="choice"><input type="radio" name="intent" value="modify" @checked($intent === 'modify')><span>{{ __('Vreau să modific proiectul') }}</span></label>
        </fieldset>
    @endif

    @if($form === 'configurator')
        <div class="stack" data-sqm>
            <div class="field">
                <label for="{{ $fid }}-sqm">{{ __('Suprafața construită') }}</label>
                <div class="sqm-readout">
                    <input id="{{ $fid }}-sqm" type="number" name="sqm" inputmode="decimal" min="{{ $cfg['generic_min_sqm'] }}" max="{{ $cfg['generic_max_sqm'] }}" step="1" required
                           value="{{ old('sqm', $cfg['generic_default_sqm']) }}" {{ $invalid('sqm') }}>
                    <small>m²</small>
                </div>
                <input class="range" type="range" min="{{ $cfg['generic_min_sqm'] }}" max="{{ $cfg['generic_max_sqm'] }}" step="1" value="{{ old('sqm', $cfg['generic_default_sqm']) }}" aria-label="{{ __('Suprafața construită, cursor') }}" hidden>
                <div class="range-scale" aria-hidden="true"><span>{{ $cfg['generic_min_sqm'] }} m²</span><span>{{ $cfg['generic_max_sqm'] }} m²</span></div>
                <p class="hint">{{ __('Între :min și :max m². Pentru suprafețe mai mari, scrie-ne la Contact.', ['min' => $cfg['generic_min_sqm'], 'max' => $cfg['generic_max_sqm']]) }}</p>
                @if($err('sqm'))<p class="error" id="err-{{ $fid }}-sqm">{{ $err('sqm') }}</p>@endif
            </div>
        </div>
        <div class="form-grid form-grid--2">
            <fieldset class="choices">
                <legend class="legend" style="margin-bottom:.4rem">{{ __('Niveluri') }} <span class="optional">({{ __('opțional') }})</span></legend>
                @foreach([1 => __('Parter'), 2 => __('Parter + mansardă sau etaj'), 3 => __('Trei niveluri')] as $v => $label)
                    <label class="choice"><input type="radio" name="levels" value="{{ $v }}" @checked((string) old('levels') === (string) $v)><span>{{ $label }}</span></label>
                @endforeach
            </fieldset>
            <div class="field">
                <label for="{{ $fid }}-structure">{{ __('Tip de structură') }} <span class="optional">({{ __('opțional') }})</span></label>
                <select class="select" id="{{ $fid }}-structure" name="structure_type">
                    <option value="">{{ __('Alege') }}</option>
                    @foreach($structures as $v => $label)<option value="{{ $v }}" @selected(old('structure_type') === $v)>{{ $label }}</option>@endforeach
                </select>
                <p class="hint">{{ __('Nivelurile și structura nu schimbă automat estimarea. Le folosim la analiza tehnică, unde contează cu adevărat.') }}</p>
            </div>
        </div>
    @endif

    <div class="form-grid form-grid--2">
        <div class="field span-2">
            <label for="{{ $fid }}-message">{{ $form === 'model' ? __('Ce ai vrea să schimbi sau să afli?') : ($form === 'configurator' ? __('Detalii despre proiect') : __('Mesajul tău')) }}
                @if($form !== 'contact')<span class="optional" data-message-optional @if($form === 'model' && $intent === 'modify') hidden @endif>({{ __('opțional') }})</span>@endif</label>
            <textarea class="textarea" id="{{ $fid }}-message" name="message" maxlength="5000" @if($form === 'contact') required @endif {{ $invalid('message') }}>{{ old('message') }}</textarea>
            @if($err('message'))<p class="error" id="err-{{ $fid }}-message">{{ $err('message') }}</p>@endif
        </div>

        <div class="field">
            <label for="{{ $fid }}-name">{{ __('Nume') }}</label>
            <input class="input" id="{{ $fid }}-name" name="name" required maxlength="120" autocomplete="name" value="{{ old('name') }}" {{ $invalid('name') }}>
            @if($err('name'))<p class="error" id="err-{{ $fid }}-name">{{ $err('name') }}</p>@endif
        </div>
        <fieldset class="choices" style="align-content:start">
            <legend class="legend" style="margin-bottom:.4rem">{{ __('Cum preferi să te contactăm?') }}</legend>
            @foreach($channels as $v => $label)
                <label class="choice"><input type="radio" name="preferred_channel" value="{{ $v }}" @checked(old('preferred_channel', $form === 'configurator' ? 'email' : 'phone') === $v)><span>{{ $label }}</span></label>
            @endforeach
        </fieldset>
        <div class="field">
            <label for="{{ $fid }}-phone">{{ __('Telefon') }}</label>
            <input class="input" id="{{ $fid }}-phone" name="phone" type="tel" maxlength="40" autocomplete="tel" inputmode="tel" value="{{ old('phone') }}" {{ $invalid('phone') }}>
            @if($err('phone'))<p class="error" id="err-{{ $fid }}-phone">{{ $err('phone') }}</p>@endif
        </div>
        <div class="field">
            <label for="{{ $fid }}-email">{{ __('E-mail') }}</label>
            <input class="input" id="{{ $fid }}-email" name="email" type="email" maxlength="190" autocomplete="email" value="{{ old('email') }}" @if($form === 'configurator') required @endif {{ $invalid('email') }}>
            <p class="hint">{{ $form === 'configurator' ? __('Aici trimitem estimarea.') : __('Lasă cel puțin un telefon sau un e-mail.') }}</p>
            @if($err('email'))<p class="error" id="err-{{ $fid }}-email">{{ $err('email') }}</p>@endif
        </div>
        <div class="field">
            <label for="{{ $fid }}-location">{{ __('Localitate') }} <span class="optional">({{ __('opțional') }})</span></label>
            <input class="input" id="{{ $fid }}-location" name="location" maxlength="190" autocomplete="address-level2" value="{{ old('location') }}">
        </div>
        <div class="field">
            <label for="{{ $fid }}-country">{{ __('Țară') }} <span class="optional">({{ __('opțional') }})</span></label>
            <select class="select" id="{{ $fid }}-country" name="country" autocomplete="country">
                <option value="">{{ __('Alege') }}</option>
                @foreach($countries as $code => $label)<option value="{{ $code }}" @selected(old('country', app()->getLocale() === 'ro' ? 'RO' : '') === $code)>{{ __($label) }}</option>@endforeach
            </select>
            @if($err('country'))<p class="error" id="err-{{ $fid }}-country">{{ $err('country') }}</p>@endif
        </div>
        <div class="field span-2">
            <label for="{{ $fid }}-stage">{{ __('Stadiul proiectului') }} @if($form !== 'configurator')<span class="optional">({{ __('opțional') }})</span>@endif</label>
            <select class="select" id="{{ $fid }}-stage" name="project_stage" @if($form === 'configurator') required @endif {{ $invalid('project_stage') }}>
                <option value="">{{ __('Alege') }}</option>
                @foreach(ProjectStage::cases() as $stage)<option value="{{ $stage->value }}" @selected(old('project_stage') === $stage->value)>{{ __($stage->label()) }}</option>@endforeach
            </select>
            @if($err('project_stage'))<p class="error" id="err-{{ $fid }}-project_stage">{{ $err('project_stage') }}</p>@endif
        </div>
        @if($form !== 'configurator')
            <div class="field span-2">
                <label for="{{ $fid }}-attachment">{{ __('Schiță, plan sau fotografie') }} <span class="optional">({{ __('opțional') }})</span></label>
                <input class="input" id="{{ $fid }}-attachment" name="attachment" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" {{ $invalid('attachment') }}>
                <p class="hint">{{ __('PDF, JPG, PNG sau WebP, cel mult 10 MB. Fișierul rămâne privat: îl vede doar echipa PODREG.') }}</p>
                @if($err('attachment'))<p class="error" id="err-{{ $fid }}-attachment">{{ $err('attachment') }}</p>@endif
            </div>
        @endif
    </div>

    <details class="more" @if(old('budget') || old('timeline') || old('land_status') || old('access_notes') || old('utilities') || old('budget_unknown')) open @endif>
        <summary><span>{{ __('Buget, termen și teren') }} <span class="optional">({{ __('opțional') }})</span></span></summary>
        <div class="stack-lg" style="margin-top:var(--s-4)">
            {{-- diferența kit / cost complet apare ÎNAINTE de întrebările despre buget --}}
            <div class="notice small">
                <strong>{{ __('Înainte de buget: prețul kitului nu este costul complet al casei.') }}</strong>
                {{ __('Kitul înseamnă elementele din lemn pregătite în atelier. Fundația, transportul, montajul pe teren, acoperișul finit, tâmplăria, instalațiile și finisajele se adaugă, în funcție de proiect. Spune-ne bugetul pentru toată lucrarea, nu doar pentru kit.') }}
            </div>
            <div class="form-grid form-grid--2">
                <div class="field">
                    <label for="{{ $fid }}-budget">{{ __('Buget pentru toată lucrarea') }}</label>
                    <select class="select" id="{{ $fid }}-budget" name="budget">
                        <option value="">{{ __('Alege un interval') }}</option>
                        @foreach(['EUR' => __('În euro'), 'RON' => __('În lei')] as $cur => $group)
                            <optgroup label="{{ $group }}">
                                @foreach(LeadRequest::budgetOptions() as $v => $label)@if(str_starts_with($v, $cur))<option value="{{ $v }}" @selected(old('budget') === $v)>{{ $label }}</option>@endif @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <p class="hint">{{ __('Îl folosim doar ca să îți recomandăm un pachet potrivit. Îți răspundem și fără el.') }}</p>
                    <label class="check"><input type="checkbox" name="budget_unknown" value="1" @checked(old('budget_unknown'))><span>{{ __('Încă nu știu') }}</span></label>
                </div>
                <div class="field">
                    <label for="{{ $fid }}-timeline">{{ __('Când ai vrea să începi?') }}</label>
                    <select class="select" id="{{ $fid }}-timeline" name="timeline">
                        <option value="">{{ __('Alege') }}</option>
                        @foreach($timelines as $v => $label)<option value="{{ $v }}" @selected(old('timeline') === $v)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="{{ $fid }}-land">{{ __('Teren') }}</label>
                    <select class="select" id="{{ $fid }}-land" name="land_status">
                        <option value="">{{ __('Alege') }}</option>
                        @foreach($lands as $v => $label)<option value="{{ $v }}" @selected(old('land_status') === $v)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <fieldset style="border:0;padding:0;margin:0">
                    <legend class="legend">{{ __('Ce există deja pe teren?') }}</legend>
                    @foreach($utilities as $v => $label)
                        <label class="check"><input type="checkbox" name="utilities[]" value="{{ $v }}" @checked(in_array($v, (array) old('utilities', []), true))><span>{{ $label }}</span></label>
                    @endforeach
                </fieldset>
                <div class="field span-2">
                    <label for="{{ $fid }}-access">{{ __('Acces la teren') }}</label>
                    <input class="input" id="{{ $fid }}-access" name="access_notes" maxlength="1000" value="{{ old('access_notes') }}">
                    <p class="hint">{{ __('De exemplu: drum pietruit, pantă, pod cu limită de tonaj.') }}</p>
                </div>
            </div>
            <label class="check"><input type="checkbox" name="wants_call" value="1" @checked(old('wants_call'))><span>{{ __('Vreau să discut la telefon cu un consultant.') }}</span></label>
        </div>
    </details>

    <div>
        <label class="check">
            <input type="checkbox" name="privacy" value="1" required @checked(old('privacy')) {{ $invalid('privacy') }}>
            <span>{{ __('Am citit informarea: PODREG folosește datele de mai sus doar ca să răspundă la această cerere.') }}
                @if($privacyUrl)<a href="{{ $privacyUrl }}">{{ __('Politica de confidențialitate') }}</a>@endif</span>
        </label>
        @if($err('privacy'))<p class="error" id="err-{{ $fid }}-privacy">{{ $err('privacy') }}</p>@endif
        <label class="check">
            <input type="checkbox" name="marketing" value="1" @checked(old('marketing'))>
            <span>{{ __('Vreau să primesc ocazional noutăți PODREG pe e-mail.') }} <span class="optional">{{ __('Opțional. Răspunsul la cerere nu depinde de această bifă.') }}</span></span>
        </label>
    </div>

    <div>
        <button type="submit" class="btn">{{ $form === 'configurator' ? __('Trimite-mi estimarea pe e-mail') : __('Trimite cererea') }}</button>
    </div>
</form>
@endif
