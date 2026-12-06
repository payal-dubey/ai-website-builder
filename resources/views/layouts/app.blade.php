<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'AI Builds My Website')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .busy-overlay{display:none}
        .busy .busy-overlay{display:flex}
        details>summary{list-style:none;cursor:pointer}
        details>summary::-webkit-details-marker{display:none}
    </style>
</head>
<body class="bg-slate-50 text-slate-800 antialiased">
<header class="border-b bg-white">
    <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
        <a href="{{ route('home') }}" class="flex items-center gap-2 font-semibold text-slate-900">
            <span class="grid h-8 w-8 place-items-center rounded-lg bg-indigo-600 text-white">✦</span> AI Builds My Website
        </a>
        <span class="text-xs text-slate-500">Never invents facts · asks when unsure</span>
    </div>
</header>

<main class="mx-auto max-w-6xl px-4 py-6">
    @if (session('ok'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('ok') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>

<div id="busy" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60">
    <div class="rounded-xl bg-white px-6 py-5 text-center shadow-xl">
        <div class="mx-auto mb-3 h-8 w-8 animate-spin rounded-full border-4 border-indigo-200 border-t-indigo-600"></div>
        <p id="busy-msg" class="text-sm font-medium">Working…</p>
        <p class="mt-1 text-xs text-slate-500">This can take up to a minute.</p>
    </div>
</div>
<script>
    document.addEventListener('submit', function (e) {
        var m = e.target.getAttribute('data-busy');
        if (!m) return;
        document.getElementById('busy-msg').textContent = m;
        var b = document.getElementById('busy'); b.classList.remove('hidden'); b.classList.add('flex');
    });
    window.addEventListener('pageshow', function () { var b = document.getElementById('busy'); b.classList.add('hidden'); b.classList.remove('flex'); });
</script>
</body>
</html>
