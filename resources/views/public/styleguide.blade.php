@use('App\View\Contrast')
@use('App\View\Img')
<x-layouts.public :seo="$meta" body-class="page-styleguide" :action-bar="false">
    <div class="wrap stack-lg" style="padding-block:var(--s-6) var(--s-8)">
        <header class="stack">
            <h1 class="h1">Ghid de stil PODREG</h1>
            <p class="lead muted">Pagină internă (noindex). Tokens: <code>resources/css/tokens.css</code>. Proveniența valorilor: <code>docs/DESIGN.md</code>.</p>
        </header>

        <section class="stack" aria-labelledby="sg-culori">
            <h2 class="h2" id="sg-culori">Culori</h2>
            <div class="swatches">
                @foreach(Contrast::TOKENS as $name => $hex)
                    <div class="swatch"><i style="background:{{ $hex }}"></i><div><strong>{{ $name }}</strong><br>{{ $hex }}<br><code>--c-{{ $name }}</code></div></div>
                @endforeach
            </div>
        </section>

        <section class="stack" aria-labelledby="sg-contrast">
            <h2 class="h2" id="sg-contrast">Contrast WCAG 2.2 (calculat)</h2>
            <p class="muted small">Text normal: minimum 4,5:1. Text mare (≥ 24 px sau ≥ 18,66 px bold) și elemente non-text: minimum 3:1.</p>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Tabel contrast">
                <table class="table">
                    <thead><tr><th scope="col">Mostră</th><th scope="col">Text</th><th scope="col">Fundal</th><th scope="col">Raport</th><th scope="col">AA text</th><th scope="col">AA mare / non-text</th><th scope="col">Folosire</th></tr></thead>
                    <tbody>
                    @foreach($pairs as $p)
                        <tr>
                            <td><span class="sample" style="color:{{ $p['fgHex'] }};background:{{ $p['bgHex'] }}">Lemn masiv</span></td>
                            <td>{{ $p['fg'] }}<br><span class="xs muted">{{ $p['fgHex'] }}</span></td>
                            <td>{{ $p['bg'] }}<br><span class="xs muted">{{ $p['bgHex'] }}</span></td>
                            <td class="nums"><strong>{{ number_format($p['ratio'], 2, ',', '') }}:1</strong></td>
                            <td>{{ $p['aa'] ? '✓ trece' : '✗ pică' }}</td>
                            <td>{{ $p['aaLarge'] ? '✓ trece' : '✗ pică' }}</td>
                            <td>{{ $p['use'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="stack" aria-labelledby="sg-tipo">
            <h2 class="h2" id="sg-tipo">Tipografie: DM Sans (variabil, găzduit local)</h2>
            <p class="display">Case din lemn masiv</p>
            <p class="h1">Titlu de pagină (h1) ăâîșț ĂÂÎȘȚ</p>
            <p class="h3">Titlu de secțiune mică (h3)</p>
            <p class="lead">Paragraf introductiv: alege un proiect pe care îl adaptăm terenului tău.</p>
            <p>Text de bază, 17 px, interlinie 1,6. Lățimea rândului rămâne sub 68 de caractere în blocurile de text.</p>
            <p class="small muted">Text secundar mic, 15 px. <span class="xs">Notă, 13 px.</span></p>
            <p class="nums">Cifre tabulare: 56.960 EUR · 114 m² · 4.100 EUR</p>
            <p lang="bg">Кирилица (fallback de sistem): Дървени къщи от масивно дърво</p>
        </section>

        <section class="stack" aria-labelledby="sg-butoane">
            <h2 class="h2" id="sg-butoane">Butoane și stări</h2>
            <div class="state-row">
                <button class="btn" type="button">Implicit</button>
                <button class="btn is-hover" type="button">Hover</button>
                <button class="btn is-active" type="button">Active</button>
                <button class="btn is-focus" type="button">Focus</button>
                <button class="btn" type="button" aria-disabled="true">Se trimite…</button>
            </div>
            <div class="state-row">
                <button class="btn btn--ghost" type="button">Secundar</button>
                <button class="btn btn--ghost is-focus" type="button">Secundar focus</button>
                <button class="btn btn--lime" type="button">Accent</button>
                <a class="btn" href="#sg-butoane">Link ca buton</a>
                <a href="#sg-butoane">Link în text</a>
                <button class="link-btn" type="button">Buton ca link</button>
            </div>
            <div class="state-row on-dark" style="background:var(--c-forest);padding:var(--s-4)">
                <button class="btn btn--on-dark" type="button">Pe fundal închis</button>
                <button class="btn btn--lime" type="button">Accent pe închis</button>
                <a href="#sg-butoane" style="color:var(--c-on-dark)">Link pe închis</a>
            </div>
            <div class="state-row">
                <span class="chip">Cabană</span><span class="chip chip--stage">Kit pentru automontaj</span><span class="chip chip--amber">de confirmat</span><span class="needs-offer">Necesită ofertă</span>
                <a class="filter" href="#sg-butoane">Filtru</a><a class="filter" href="#sg-butoane" aria-current="true">Filtru activ</a>
            </div>
        </section>

        <section class="stack" aria-labelledby="sg-form">
            <h2 class="h2" id="sg-form">Câmpuri</h2>
            <div class="form-grid form-grid--2 panel">
                <div class="field"><label for="sg-a">Nume</label><input class="input" id="sg-a" value="Exemplu"></div>
                <div class="field"><label for="sg-b">E-mail</label><input class="input" id="sg-b" aria-invalid="true" aria-describedby="sg-b-e" value="nume@"><p class="error" id="sg-b-e">Adresa de e-mail nu pare completă. Verifică formatul: nume@domeniu.ro</p></div>
                <div class="field"><label for="sg-c">Stadiu</label><select class="select" id="sg-c"><option>Alege</option></select><p class="hint">Text ajutător.</p></div>
                <fieldset class="choices"><legend class="legend">Canal</legend>
                    <label class="choice"><input type="radio" name="sg-ch" checked><span>Telefon</span></label>
                    <label class="choice"><input type="radio" name="sg-ch"><span>E-mail</span></label></fieldset>
                <label class="check span-2"><input type="checkbox" checked><span>Am citit informarea privind datele personale.</span></label>
            </div>
            <div class="notice">Notă informativă.</div>
            <div class="notice notice--ok">Cererea a fost înregistrată. Referință: POD-2027-00001</div>
            <div class="notice notice--warn">Prețul s-a schimbat. Verifică devizul actualizat.</div>
            <div class="notice notice--error">Cererea nu a putut fi trimisă.</div>
        </section>

        <section class="stack" aria-labelledby="sg-comp">
            <h2 class="h2" id="sg-comp">Imagini și marcaje</h2>
            <div class="grid-cards">
                <x-pic :img="Img::fromStatic('cabana-iarna', 'Cabană din lemn masiv, iarna')" ratio="3x2" />
                <x-pic :img="null" ratio="3x2" />
            </div>
            <p class="small muted">Marcajul „fotografie în curs de import” apare doar în afara producției. În producție, fără fotografie reală nu se afișează nimic.</p>
        </section>

        <section class="stack" aria-labelledby="sg-tok">
            <h2 class="h2" id="sg-tok">Spațiere, raze, mișcare, straturi</h2>
            <table class="table">
                <tbody>
                <tr><th scope="row">Spațiere</th><td>--s-1 4 · --s-2 8 · --s-3 12 · --s-4 16 · --s-5 24 · --s-6 32 · --s-7 48 · --s-8 72 · --s-9 112 px</td></tr>
                <tr><th scope="row">Raze</th><td>--r-1 3 px (implicit) · --r-2 6 px · --r-3 12 px</td></tr>
                <tr><th scope="row">Mișcare</th><td>--dur-1 140 ms · --dur-2 260 ms · --dur-3 520 ms · --ease cubic-bezier(.2,.7,.2,1). Doar transform și opacity. Cu „reduce motion”: 1 ms.</td></tr>
                <tr><th scope="row">Straturi</th><td>antet 40 · bară mobilă 50 · plutitoare (chat) 60 · banner cookies 70 · overlay 80 · dialog 90. JS: <code>window.PodregSurfaces</code>.</td></tr>
                <tr><th scope="row">Țintă tactilă</th><td>minimum 44 × 44 px (--tap)</td></tr>
                </tbody>
            </table>
        </section>
    </div>
</x-layouts.public>
