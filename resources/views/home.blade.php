@extends('layouts.app')
@section('content')
<div class="grid gap-8 lg:grid-cols-5">
    <section class="lg:col-span-3">
        <h1 class="text-3xl font-bold tracking-tight text-slate-900">Tell us what you have. We’ll build the website.</h1>
        <p class="mt-2 text-slate-600">Share any mix of a business name, social links, a Google listing, a PDF or photos. We read them, search the web, and draft a site. If anything is unclear, we ask you instead of guessing.</p>

        @unless ($aiReady)
            <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                <b>No AI key configured.</b> Set <code>GEMINI_API_KEY</code> in <code>.env</code> (free key at aistudio.google.com/apikey). Without it only link/file reading works, and the site can’t be written.
            </div>
        @endunless

        <form method="POST" action="{{ route('projects.store') }}" enctype="multipart/form-data" class="mt-6 space-y-4 rounded-xl border bg-white p-5 shadow-sm">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block text-sm font-medium">Business name *
                    <input name="name" value="{{ old('name') }}" required maxlength="120" class="mt-1 w-full rounded-lg border-slate-300 border px-3 py-2" placeholder="e.g. Sharma Dental Clinic">
                </label>
                <label class="block text-sm font-medium">City *
                    <input name="city" value="{{ old('city') }}" required maxlength="80" class="mt-1 w-full rounded-lg border-slate-300 border px-3 py-2" placeholder="e.g. Pune">
                </label>
            </div>
            <label class="block text-sm font-medium">Website / social media links <span class="font-normal text-slate-500">(one per line)</span>
                <textarea name="links" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" placeholder="https://instagram.com/yourbusiness&#10;https://facebook.com/yourbusiness">{{ old('links') }}</textarea>
            </label>
            <label class="block text-sm font-medium">Google Business / Maps listing link
                <input name="gmb_url" value="{{ old('gmb_url') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" placeholder="https://maps.app.goo.gl/…">
            </label>
            <label class="block text-sm font-medium">Anything else we should know <span class="font-normal text-slate-500">(optional)</span>
                <textarea name="notes" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" placeholder="Services, prices, opening hours, what makes you different…">{{ old('notes') }}</textarea>
            </label>
            <label class="block text-sm font-medium">Files: PDF, price list, photos <span class="font-normal text-slate-500">(PDF, TXT, CSV, JPG, PNG, WEBP · up to {{ config('builder.max_files') }} files)</span>
                <input type="file" name="files[]" multiple accept=".pdf,.txt,.csv,.md,.json,.jpg,.jpeg,.png,.webp,.gif,.html" class="mt-1 block w-full text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-indigo-700">
            </label>
            <button class="rounded-lg bg-indigo-600 px-5 py-2.5 font-medium text-white hover:bg-indigo-700">Continue →</button>
        </form>
    </section>

    <aside class="lg:col-span-2">
        <div class="rounded-xl border bg-white p-5 shadow-sm">
            <h2 class="font-semibold">How it works</h2>
            <ol class="mt-3 space-y-3 text-sm text-slate-600">
                <li><b class="text-slate-900">1. Read</b> your files and links, and search the web for the business.</li>
                <li><b class="text-slate-900">2. Review</b> what was found. Pick the right business if several share the name, and settle any disagreement (two phone numbers…).</li>
                <li><b class="text-slate-900">3. Generate</b> a site using only confirmed facts. Edit anything, regenerate a section, then publish to a public link.</li>
            </ol>
        </div>

        @if ($projects->isNotEmpty())
            <div class="mt-6 rounded-xl border bg-white p-5 shadow-sm">
                <h2 class="font-semibold">Your projects</h2>
                <ul class="mt-3 divide-y text-sm">
                    @foreach ($projects as $pr)
                        <li class="flex items-center justify-between py-2">
                            <a class="font-medium text-indigo-700 hover:underline" href="{{ route('projects.show', $pr) }}">{{ $pr->name }}, {{ $pr->city }}</a>
                            <span class="text-xs text-slate-500">{{ $pr->published_at ? 'published' : $pr->status }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </aside>
</div>
@endsection
