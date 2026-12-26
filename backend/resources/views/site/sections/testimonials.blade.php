@if ($testimonials->isNotEmpty())
    <section class="section section--sage" data-tone="sage">
        <div class="container">
            <div class="section-head">
                <div>
                    @if (! empty($content['eyebrow']))
                        <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                    @endif
                    <h2 class="display-md" data-line>
                        <span class="line-mask"><span>{{ $content['heading'] ?? 'Danışan deneyimleri' }}</span></span>
                    </h2>
                </div>
            </div>

            <div class="quote-grid" data-stagger>
                @foreach ($testimonials as $testimonial)
                    <article class="quote-card" data-reveal>
                        <blockquote>“{{ $testimonial->quote }}”</blockquote>
                        <cite>{{ $testimonial->name }}@if ($testimonial->title) · {{ $testimonial->title }}@endif</cite>
                    </article>
                @endforeach
            </div>
        </div>
    </section>
@endif
