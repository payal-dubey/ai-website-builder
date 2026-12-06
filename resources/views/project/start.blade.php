<div class="rounded-xl border bg-white p-6 shadow-sm">
    <h2 class="text-lg font-semibold">Ready to read your material</h2>
    <p class="mt-1 text-sm text-slate-600">We’ll read each source below, search the web for “{{ $p->name }}” in {{ $p->city }}, and list everything we found for you to check. Nothing is published or written yet.</p>

    <ul class="mt-4 divide-y rounded-lg border text-sm">
        @forelse ($p->sources as $s)
            <li class="flex items-center justify-between gap-3 px-3 py-2">
                <span class="truncate"><span class="mr-2 rounded bg-slate-100 px-1.5 py-0.5 text-xs uppercase text-slate-600">{{ $s->type }}</span>{{ $s->url ?: $s->label }}</span>
                <span class="text-xs text-slate-400">queued</span>
            </li>
        @empty
            <li class="px-3 py-2 text-slate-500">Only the business name and city. We’ll rely on the web search and ask you questions.</li>
        @endforelse
    </ul>

    @unless ($aiReady)
        <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">Set <code>GEMINI_API_KEY</code> in <code>.env</code> and restart the server first, or the AI steps will fail.</div>
    @endunless

    <form method="POST" action="{{ route('projects.analyze', $p) }}" data-busy="Reading your sources and searching the web…" class="mt-5 flex items-center gap-3">
        @csrf
        <button class="rounded-lg bg-indigo-600 px-5 py-2.5 font-medium text-white hover:bg-indigo-700">Read sources & search the web</button>
    </form>
</div>
