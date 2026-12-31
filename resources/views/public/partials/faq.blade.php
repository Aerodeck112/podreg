{{-- Întrebări și răspunsuri vizibile. $answers = list<{q,a}> compuse din fișă; $faqs = Collection<Faq> scrise în panou. --}}
@use('App\Domain\Cms\HtmlSanitizer')
@if($answers || $faqs->isNotEmpty())
    <section class="faq stack" aria-labelledby="faq-title" id="intrebari">
        <h2 class="h2" id="faq-title">{{ __('Întrebări frecvente') }}</h2>
        @foreach($answers as $qa)
            <details><summary>{{ $qa['q'] }}</summary><div class="prose"><p>{{ $qa['a'] }}</p></div></details>
        @endforeach
        @foreach($faqs as $faq)
            <details><summary>{{ $faq->t('question') }}</summary><div class="prose">{!! HtmlSanitizer::clean($faq->t('answer')) !!}</div></details>
        @endforeach
    </section>
@endif
