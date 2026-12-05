@php
    $by = collect($sections)->keyBy('type');
    $contact = $by['contact']['content'] ?? [];
    $phone = $contact['phones'][0] ?? null;
    $wa = $contact['whatsapp'][0] ?? null;
    $email = $contact['emails'][0] ?? null;
    $address = $contact['address'] ?? null;
    $digits = fn ($n) => preg_replace('/\D/', '', $n);
    $waLink = $wa ? 'https://wa.me/'.(strlen($digits($wa)) === 10 ? '91'.$digits($wa) : $digits($wa)) : null;
    $cta = $phone ? 'tel:'.$digits($phone) : ($waLink ?: ($email ? 'mailto:'.$email : ($address ? '#contact' : null)));
    $aboutText = $by['about']['content']['body'] ?? ($by['hero']['content']['subheadline'] ?? '');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $b->name }}{{ $b->city ? ' - '.$b->city : '' }}</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit($aboutText, 155) }}">
    @if ($preview)<meta name="robots" content="noindex">@endif
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root { --p: {{ $theme['primary'] }}; --a: {{ $theme['accent'] }}; --bg: {{ $theme['bg'] }}; }
        .bg-p { background: var(--p); } .text-p { color: var(--p); } .bg-a { background: var(--a); } .border-p { border-color: var(--p); }
        body { background: var(--bg); }
    </style>
    {{-- schema.org data built only from what is on the page --}}
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@context' => 'https://schema.org', '@type' => 'LocalBusiness', 'name' => $b->name,
        'telephone' => $phone, 'email' => $email, 'address' => $address,
        'openingHours' => $by['hours']['content']['lines'] ?? null, 'sameAs' => $contact['socials'] ?? null,
    ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
</head>
<body class="text-slate-800 antialiased">
@if ($preview)
    <div class="bg-amber-400 text-amber-950 text-center text-xs py-1">Preview - not live until you press Publish</div>
@endif

<nav class="bg-white/90 backdrop-blur sticky top-0 z-10 border-b">
    <div class="max-w-5xl mx-auto px-4 py-3 flex items-center justify-between">
        <span class="font-bold text-lg text-p">{{ $b->name }}</span>
        <div class="hidden sm:flex gap-5 text-sm">
            @foreach (['about' => 'About', 'services' => 'Services', 'pricing' => 'Prices', 'gallery' => 'Gallery', 'contact' => 'Contact'] as $t => $l)
                @if ($by->has($t)) <a href="#{{ $t }}" class="hover:text-p">{{ $l }}</a> @endif
            @endforeach
        </div>
    </div>
</nav>

@foreach ($sections as $s)
    @php $c = $s['content']; @endphp
    @switch($s['type'])
        @case('hero')
            <header class="bg-p text-white">
                <div class="max-w-5xl mx-auto px-4 py-20 sm:py-28">
                    <h1 class="text-4xl sm:text-5xl font-extrabold leading-tight max-w-3xl">{{ $c['headline'] ?? $b->name }}</h1>
                    @if (! empty($c['subheadline']))<p class="mt-4 text-lg sm:text-xl text-white/85 max-w-2xl">{{ $c['subheadline'] }}</p>@endif
                    @if ($cta && ! empty($c['cta_label']))
                        <a href="{{ $cta }}" class="inline-block mt-8 bg-a text-slate-900 font-semibold rounded-lg px-6 py-3 shadow">{{ $c['cta_label'] }}</a>
                    @endif
                </div>
            </header>
            @break

        @case('about')
            <section id="about" class="max-w-5xl mx-auto px-4 py-16">
                <h2 class="text-3xl font-bold text-p mb-4">{{ $c['title'] ?? 'About us' }}</h2>
                <p class="text-lg leading-relaxed max-w-3xl whitespace-pre-line">{{ $c['body'] ?? '' }}</p>
            </section>
            @break

        @case('services')
            <section id="services" class="bg-white">
                <div class="max-w-5xl mx-auto px-4 py-16">
                    <h2 class="text-3xl font-bold text-p mb-8">{{ $c['title'] ?? 'What we offer' }}</h2>
                    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
                        @foreach ($c['items'] ?? [] as $item)
                            <div class="rounded-xl border-t-4 border-p bg-slate-50 p-5">
                                <h3 class="font-semibold text-lg">{{ $item['name'] ?? '' }}</h3>
                                @if (! empty($item['description']))<p class="mt-2 text-slate-600">{{ $item['description'] }}</p>@endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
            @break

        @case('pricing')
            <section id="pricing" class="max-w-5xl mx-auto px-4 py-16">
                <h2 class="text-3xl font-bold text-p mb-8">{{ $c['title'] ?? 'Prices' }}</h2>
                <div class="bg-white rounded-xl shadow-sm divide-y max-w-2xl">
                    @foreach ($c['items'] ?? [] as $item)
                        <div class="flex justify-between gap-4 px-5 py-3">
                            <span>{{ $item['name'] ?? '' }} @if(! empty($item['note']))<span class="text-sm text-slate-500">· {{ $item['note'] }}</span>@endif</span>
                            <span class="font-semibold text-p whitespace-nowrap">{{ $item['price'] ?? '' }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
            @break

        @case('gallery')
            <section id="gallery" class="bg-white">
                <div class="max-w-5xl mx-auto px-4 py-16">
                    <h2 class="text-3xl font-bold text-p mb-8">{{ $c['title'] ?? 'Gallery' }}</h2>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        @foreach ($c['images'] ?? [] as $id)
                            <img src="{{ route('uploads.show', $id) }}" alt="{{ $b->name }} photo" loading="lazy" class="rounded-lg aspect-square object-cover w-full">
                        @endforeach
                    </div>
                </div>
            </section>
            @break

        @case('hours')
            <section class="max-w-5xl mx-auto px-4 py-16">
                <h2 class="text-3xl font-bold text-p mb-4">{{ $c['title'] ?? 'Opening hours' }}</h2>
                <ul class="text-lg space-y-1">@foreach ($c['lines'] ?? [] as $l)<li>🕒 {{ $l }}</li>@endforeach</ul>
            </section>
            @break

        @case('faq')
            <section class="bg-white">
                <div class="max-w-5xl mx-auto px-4 py-16">
                    <h2 class="text-3xl font-bold text-p mb-6">{{ $c['title'] ?? 'Questions' }}</h2>
                    @foreach ($c['items'] ?? [] as $item)
                        <details class="border-b py-3"><summary class="font-semibold cursor-pointer">{{ $item['q'] ?? '' }}</summary><p class="mt-2 text-slate-600">{{ $item['a'] ?? '' }}</p></details>
                    @endforeach
                </div>
            </section>
            @break

        @case('contact')
            <section id="contact" class="bg-p text-white">
                <div class="max-w-5xl mx-auto px-4 py-16 grid md:grid-cols-2 gap-8">
                    <div>
                        <h2 class="text-3xl font-bold mb-6">{{ $c['title'] ?? 'Contact' }}</h2>
                        <ul class="space-y-3 text-lg">
                            @foreach ($c['phones'] ?? [] as $p)<li>📞 <a class="underline" href="tel:{{ $digits($p) }}">{{ $p }}</a></li>@endforeach
                            @foreach ($c['whatsapp'] ?? [] as $w)<li>💬 <a class="underline" href="https://wa.me/{{ strlen($digits($w)) === 10 ? '91'.$digits($w) : $digits($w) }}">WhatsApp {{ $w }}</a></li>@endforeach
                            @foreach ($c['emails'] ?? [] as $e)<li>✉️ <a class="underline" href="mailto:{{ $e }}">{{ $e }}</a></li>@endforeach
                            @if (! empty($c['address']))<li>📍 {{ $c['address'] }}</li>@endif
                            @foreach ($c['socials'] ?? [] as $so)<li>🔗 <a class="underline break-all" href="{{ $so }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://(www\.)?#', '', $so) }}</a></li>@endforeach
                        </ul>
                    </div>
                    @if (! empty($c['address']) && strtolower($c['address']) !== 'online only')
                        <iframe class="w-full h-72 rounded-xl" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                            src="https://maps.google.com/maps?q={{ urlencode($c['address']) }}&output=embed"></iframe>
                    @endif
                </div>
            </section>
            @break
    @endswitch
@endforeach

<footer class="text-center text-sm text-slate-500 py-6">© {{ date('Y') }} {{ $b->name }}</footer>
</body>
</html>
