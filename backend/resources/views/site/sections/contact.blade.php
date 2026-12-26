@php
    $phone = $settings['site.phone'] ?? '';
    $phoneDigits = preg_replace('/[^0-9+]/', '', $phone);
    $whatsapp = $settings['site.whatsapp'] ?? '';
    $mapUrl = $settings['site.map_url'] ?? '';
@endphp

<section class="section section--cream" id="iletisim" data-tone="cream">
    <div class="container">
        <div class="section-head">
            <div>
                @if (! empty($content['eyebrow']))
                    <p class="eyebrow">{{ $content['eyebrow'] }}</p>
                @endif
                <h2 class="display-md" data-line>
                    <span class="line-mask"><span>{{ $content['heading'] ?? 'Bize ulaşın' }}</span></span>
                </h2>
                @if (! empty($content['subheading']))
                    <p class="lede" data-reveal>{{ $content['subheading'] }}</p>
                @endif
            </div>
        </div>

        <div class="contact-grid">
            <div class="contact-details" data-reveal>
                @if ($phone)
                    <div class="contact-detail">
                        <h3>Telefon</h3>
                        <a href="tel:{{ $phoneDigits }}">{{ $phone }}</a>
                    </div>
                @endif

                @if ($whatsapp)
                    <div class="contact-detail">
                        <h3>WhatsApp</h3>
                        <a href="{{ \App\Shared\Support\WhatsApp::url((string) $whatsapp) }}" target="_blank" rel="noopener">{{ $whatsapp }}</a>
                    </div>
                @endif

                @if (! empty($settings['site.email']))
                    <div class="contact-detail">
                        <h3>E-posta</h3>
                        <a href="mailto:{{ $settings['site.email'] }}">{{ $settings['site.email'] }}</a>
                    </div>
                @endif

                @if (! empty($settings['site.address']))
                    <div class="contact-detail">
                        <h3>Adres</h3>
                        <p>{{ $settings['site.address'] }}</p>
                        @if ($mapUrl)
                            <p style="margin-top: 8px"><a class="link-arrow" href="{{ $mapUrl }}" target="_blank" rel="noopener">Haritada görün ↗</a></p>
                        @endif
                    </div>
                @endif
            </div>

            <form class="site-form" method="POST" action="{{ route('site.contact') }}" novalidate data-reveal>
                @csrf

                @if (session('contact_status'))
                    <div class="form-status" role="status">{{ session('contact_status') }}</div>
                @endif

                @if ($errors->any())
                    <div class="form-status form-status--error" role="alert">
                        Lütfen işaretli alanları kontrol edin.
                    </div>
                @endif

                <div class="form-row">
                    <div class="field">
                        <label for="contact-name">Ad soyad</label>
                        <input id="contact-name" type="text" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name" placeholder="Adınız ve soyadınız" @error('name') aria-invalid="true" @enderror>
                        @error('name')<span class="field-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="field">
                        <label for="contact-email">E-posta</label>
                        <input id="contact-email" type="email" name="email" value="{{ old('email') }}" required maxlength="160" autocomplete="email" placeholder="ornek@eposta.com" @error('email') aria-invalid="true" @enderror>
                        @error('email')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                <div class="field">
                    <label for="contact-phone">Telefon (opsiyonel)</label>
                    <input id="contact-phone" type="tel" name="phone" value="{{ old('phone') }}" maxlength="30" autocomplete="tel" placeholder="05xx xxx xx xx" @error('phone') aria-invalid="true" @enderror>
                    @error('phone')<span class="field-error">{{ $message }}</span>@enderror
                </div>

                <div class="field">
                    <label for="contact-message">Mesajınız</label>
                    <textarea id="contact-message" name="message" rows="5" required maxlength="5000" placeholder="Size nasıl yardımcı olabiliriz?" @error('message') aria-invalid="true" @enderror>{{ old('message') }}</textarea>
                    @error('message')<span class="field-error">{{ $message }}</span>@enderror
                </div>

                <div class="field" aria-hidden="true" style="position:absolute;left:-9999px;opacity:0">
                    <label for="contact-website">Web sitesi</label>
                    <input id="contact-website" type="text" name="website" tabindex="-1" autocomplete="off">
                </div>

                <p class="form-consent">
                    Gönderdiğiniz bilgiler talebinizi yanıtlamak için işlenir. Ayrıntılar için
                    <a href="{{ url(config('cms.public_prefix') ? '/'.config('cms.public_prefix') : '/') }}/kvkk">KVKK aydınlatma metnini</a> inceleyebilirsiniz.
                </p>

                <div>
                    <button class="btn btn--primary" type="submit">Mesajı gönder <span class="arrow" aria-hidden="true">↗</span></button>
                </div>
            </form>
        </div>
    </div>
</section>
