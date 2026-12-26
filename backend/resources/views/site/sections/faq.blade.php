@if ($faqs->isNotEmpty())
    <section class="section" id="sss" data-tone="ivory">
        <div class="container">
            <div class="section-head">
                <div>
                    @if (! empty($content['eyebrow']))
                        <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                    @endif
                    <h2 class="display-md" data-line>
                        <span class="line-mask"><span>{{ $content['heading'] ?? 'Sık sorulan sorular' }}</span></span>
                    </h2>
                    @if (! empty($content['subheading']))
                        <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                    @endif
                </div>
            </div>

            <div class="faq-list" data-reveal>
                @foreach ($faqs as $faq)
                    <details class="faq-item">
                        <summary>{{ $faq->question }}</summary>
                        <div class="faq-answer">{{ $faq->answer }}</div>
                    </details>
                @endforeach
            </div>
        </div>
    </section>
@endif
