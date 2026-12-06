@php
    $t = config('builder.themes')[$site['theme']] ?? config('builder.themes')['ocean'];
    $first = collect($site['sections'])->pluck('type')->all();
    $nav = ['about' => 'About', 'services' => 'Services', 'gallery' => 'Gallery', 'testimonials' => 'Reviews', 'contact' => 'Contact'];
    $heroSec = collect($site['sections'])->firstWhere('type', 'hero');
    $about = collect($site['sections'])->firstWhere('type', 'about');
    $desc = \Illuminate\Support\Str::limit(strip_tags(($heroSec['content']['subheadline'] ?? '') ?: ($about['content']['body'] ?? '')), 155);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $site['name'] }} · {{ $site['city'] }}</title>
    <meta name="description" content="{{ $desc }}">
    <meta property="og:title" content="{{ $site['name'] }}">
    <meta property="og:description" content="{{ $desc }}">
    @if (!$preview)<meta name="robots" content="index,follow">@else<meta name="robots" content="noindex">@endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700&family=Playfair+Display:wght@500;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root{--p:{{ $t['primary'] }};--a:{{ $t['accent'] }};--soft:{{ $t['soft'] }};--ink:{{ $t['ink'] }}}
        html{scroll-behavior:smooth}
        body{font-family:{!! $t['font'] !!};color:var(--ink)}
        .bg-p{background:var(--p)} .text-p{color:var(--p)} .bg-a{background:var(--a)} .bg-soft{background:var(--soft)} .border-p{border-color:var(--p)}
    </style>
</head>
<body class="antialiased">
<header class="sticky top-0 z-20 border-b bg-white/90 backdrop-blur">
    <div class="mx-auto flex max-w-5xl items-center justify-between px-5 py-3">
        <a href="#top" class="text-lg font-bold text-p">{{ $site['name'] }}</a>
        <nav class="hidden gap-5 text-sm font-medium sm:flex">
            @foreach ($nav as $k => $label)@if (in_array($k, $first))<a href="#{{ $k }}" class="hover:text-p">{{ $label }}</a>@endif @endforeach
        </nav>
    </div>
</header>

<main id="top">
@foreach ($site['sections'] as $s)
    @php $c = $s['content']; @endphp
    @switch($s['type'])

    @case('hero')
        <section class="relative overflow-hidden text-white {{ !empty($c['image_source_id']) ? '' : 'bg-p' }}" @if (!empty($c['image_source_id'])) style="background:var(--p)" @endif>
            @if (!empty($c['image_source_id']))
                <img src="{{ route('site.media', [$site['uuid'], $c['image_source_id']]) }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-40">
            @endif
            <div class="relative mx-auto max-w-5xl px-5 py-24 sm:py-32">
                <p class="mb-3 text-sm font-medium uppercase tracking-widest opacity-80">{{ $c['business_name'] }} · {{ $site['city'] }}</p>
                <h1 class="max-w-3xl text-4xl font-bold leading-tight sm:text-6xl">{{ $c['headline'] }}</h1>
                @if (!empty($c['subheadline']))<p class="mt-5 max-w-2xl text-lg opacity-90">{{ $c['subheadline'] }}</p>@endif
                @if (in_array('contact', $first))
                    <a href="#contact" class="mt-8 inline-block rounded-full bg-white px-7 py-3 font-semibold text-p shadow-lg hover:opacity-90">{{ $c['cta_label'] ?: 'Contact us' }}</a>
                @endif
            </div>
        </section>
        @break

    @case('about')
        <section id="about" class="mx-auto max-w-3xl px-5 py-16">
            <h2 class="text-3xl font-bold text-p">{{ $c['title'] }}</h2>
            <div class="mt-4 space-y-4 text-lg leading-relaxed">@foreach (preg_split('/\R{2,}|\R/', trim($c['body'])) as $para)@if(trim($para))<p>{{ $para }}</p>@endif @endforeach</div>
        </section>
        @break

    @case('services')
        <section id="services" class="bg-soft py-16">
            <div class="mx-auto max-w-5xl px-5">
                <h2 class="text-3xl font-bold text-p">{{ $c['title'] }}</h2>
                @if (!empty($c['intro']))<p class="mt-2 max-w-2xl text-lg opacity-80">{{ $c['intro'] }}</p>@endif
                <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($c['items'] as $it)
                        <div class="flex flex-col rounded-2xl bg-white p-6 shadow-sm ring-1 ring-black/5">
                            <h3 class="text-lg font-semibold">{{ $it['name'] }}</h3>
                            @if (!empty($it['description']))<p class="mt-2 flex-1 text-sm opacity-80">{{ $it['description'] }}</p>@endif
                            @if (!empty($it['price']))<p class="mt-4 text-xl font-bold text-p">{{ $it['price'] }}</p>@endif
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
        @break

    @case('gallery')
        <section id="gallery" class="mx-auto max-w-5xl px-5 py-16">
            <h2 class="text-3xl font-bold text-p">{{ $c['title'] }}</h2>
            <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3">
                @foreach ($c['images'] as $img)
                    <img src="{{ route('site.media', [$site['uuid'], $img['source_id']]) }}" alt="{{ $img['alt'] }}" loading="lazy" class="aspect-square w-full rounded-xl object-cover">
                @endforeach
            </div>
        </section>
        @break

    @case('testimonials')
        <section id="testimonials" class="bg-soft py-16">
            <div class="mx-auto max-w-5xl px-5">
                <h2 class="text-3xl font-bold text-p">{{ $c['title'] }}</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    @foreach ($c['items'] as $it)
                        <figure class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-black/5">
                            <blockquote class="text-lg">“{{ $it['quote'] }}”</blockquote>
                            @if (!empty($it['author']))<figcaption class="mt-3 text-sm font-medium opacity-70">— {{ $it['author'] }}</figcaption>@endif
                        </figure>
                    @endforeach
                </div>
            </div>
        </section>
        @break

    @case('contact')
        <section id="contact" class="mx-auto max-w-5xl px-5 py-16">
            <h2 class="text-3xl font-bold text-p">{{ $c['title'] }}</h2>
            <div class="mt-6 grid gap-6 sm:grid-cols-2">
                <div class="space-y-4 text-lg">
                    @foreach ($c['phones'] as $ph)<p>📞 <a class="font-medium hover:underline" href="tel:{{ preg_replace('/[^\d+]/', '', $ph) }}">{{ $ph }}</a></p>@endforeach
                    @foreach (($c['whatsapp'] ?? []) as $wa)<p>💬 <a class="font-medium hover:underline" href="https://wa.me/{{ preg_replace('/\D/', '', $wa) }}" rel="noopener">WhatsApp {{ $wa }}</a></p>@endforeach
                    @foreach ($c['emails'] as $em)<p>✉️ <a class="font-medium hover:underline" href="mailto:{{ $em }}">{{ $em }}</a></p>@endforeach
                    @if (!empty($c['address']))
                        <p>📍 {!! nl2br(e($c['address'])) !!}<br>
                           <a class="text-sm text-p underline" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query={{ urlencode(str_replace("\n", ', ', $c['address'])) }}">Open in Google Maps</a></p>
                    @endif
                    @if (!empty($c['socials']))
                        <p class="flex flex-wrap gap-2 text-sm">
                            @foreach ($c['socials'] as $so)
                                @if (preg_match('#^https?://#i', $so['url']))
                                    <a href="{{ $so['url'] }}" target="_blank" rel="noopener nofollow" class="rounded-full border border-p px-3 py-1 text-p hover:bg-soft">{{ $so['platform'] }}</a>
                                @endif
                            @endforeach
                        </p>
                    @endif
                </div>
                @if (!empty($c['hours']))
                    <div class="rounded-2xl bg-soft p-6">
                        <h3 class="font-semibold">Opening hours</h3>
                        <p class="mt-2 whitespace-pre-line">{{ $c['hours'] }}</p>
                    </div>
                @endif
            </div>
        </section>
        @break
    @endswitch
@endforeach
</main>

<footer class="border-t py-8 text-center text-sm opacity-70">© {{ date('Y') }} {{ $site['name'] }} · {{ $site['city'] }}</footer>
@if ($preview)<div class="fixed bottom-3 right-3 rounded-full bg-slate-900 px-3 py-1 text-xs text-white opacity-80">Draft preview</div>@endif
</body>
</html>
