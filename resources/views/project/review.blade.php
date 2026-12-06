@php
    $badge = ['ok' => 'bg-green-100 text-green-800', 'partial' => 'bg-amber-100 text-amber-800', 'blocked' => 'bg-red-100 text-red-800', 'failed' => 'bg-red-100 text-red-800', 'pending' => 'bg-slate-100 text-slate-600'];
    $unreadable = $p->sources->filter(fn ($s) => in_array($s->status, ['blocked', 'failed', 'partial'], true) && in_array($s->type, ['url', 'file']));
    $factLine = function ($f) {
        return ($f->label ? $f->label.': ' : '').($f->value !== '' ? $f->value : '(listed, no description)');
    };
@endphp

<div class="grid gap-6 lg:grid-cols-3">
<div class="space-y-6 lg:col-span-2">

    {{-- Candidates --}}
    @if ($p->candidates)
        <section class="rounded-xl border bg-white p-5 shadow-sm {{ $p->selected_candidate === null ? 'ring-2 ring-amber-400' : '' }}">
            <h2 class="font-semibold">Which business is yours?</h2>
            <p class="text-sm text-slate-600">The web search found {{ count($p->candidates) }} possible match{{ count($p->candidates) > 1 ? 'es' : '' }}. We won’t use any of it until you choose.</p>
            <div class="mt-3 space-y-3">
                @foreach ($p->candidates as $i => $c)
                    <form method="POST" action="{{ route('projects.candidate', $p) }}" class="rounded-lg border p-3 {{ $p->selected_candidate === $i ? 'border-green-500 bg-green-50' : '' }}">
                        @csrf <input type="hidden" name="index" value="{{ $i }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="text-sm">
                                <div class="font-medium">{{ $c['name'] }} @if ($c['category'])<span class="font-normal text-slate-500">· {{ $c['category'] }}</span>@endif</div>
                                @foreach (['address' => 'Address', 'phone' => 'Phone', 'email' => 'Email', 'website' => 'Website'] as $k => $l)
                                    @if (!empty($c[$k]))<div class="text-slate-600">{{ $l }}: {{ $c[$k] }}</div>@endif
                                @endforeach
                                @if (!empty($c['summary']))<div class="mt-1 text-xs text-slate-500">{{ $c['summary'] }}</div>@endif
                                @foreach (array_slice($c['source_urls'] ?? [], 0, 2) as $u)<div class="truncate text-xs text-indigo-600">{{ $u }}</div>@endforeach
                            </div>
                            <button class="shrink-0 rounded-lg px-3 py-1.5 text-sm font-medium {{ $p->selected_candidate === $i ? 'bg-green-600 text-white' : 'bg-indigo-600 text-white hover:bg-indigo-700' }}">{{ $p->selected_candidate === $i ? '✓ Selected' : 'This is mine' }}</button>
                        </div>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('projects.candidate', $p) }}">
                    @csrf <input type="hidden" name="index" value="-1">
                    <button class="rounded-lg border px-3 py-1.5 text-sm {{ $p->selected_candidate === -1 ? 'border-green-500 bg-green-50' : 'hover:bg-slate-50' }}">None of these · don’t use web results</button>
                </form>
            </div>
        </section>
    @endif

    {{-- Conflicts --}}
    @if ($conflicts)
        <section class="rounded-xl border bg-white p-5 shadow-sm ring-2 ring-amber-400">
            <h2 class="font-semibold">Your sources disagree</h2>
            <p class="text-sm text-slate-600">Pick the value that is correct. Keep several if all are valid (e.g. two phone lines).</p>
            <div class="mt-3 space-y-4">
                @foreach ($conflicts as $g)
                    <form method="POST" action="{{ route('projects.facts.resolve', $p) }}" class="rounded-lg border p-3">
                        @csrf
                        <div class="mb-2 text-sm font-medium">{{ $g['title'] }}</div>
                        @foreach ($g['facts'] as $f)
                            <input type="hidden" name="ids[]" value="{{ $f->id }}">
                            <label class="mb-1 flex cursor-pointer items-start gap-2 rounded p-2 text-sm hover:bg-slate-50">
                                <input type="radio" name="keep" value="{{ $f->id }}" required class="mt-1">
                                <span><b>{{ $f->value }}</b>
                                    <span class="block text-xs text-slate-500">from {{ $f->source?->label ?? 'you' }}@if($f->quote) — “{{ \Illuminate\Support\Str::limit($f->quote, 100) }}”@endif</span></span>
                            </label>
                        @endforeach
                        <label class="flex cursor-pointer items-center gap-2 rounded p-2 text-sm hover:bg-slate-50"><input type="radio" name="keep" value="all" required> Keep all of them</label>
                        <button class="mt-2 rounded-lg bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Confirm choice</button>
                    </form>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Unreadable sources --}}
    @if ($unreadable->isNotEmpty())
        <section class="rounded-xl border bg-white p-5 shadow-sm">
            <h2 class="font-semibold">We couldn’t fully read some sources</h2>
            <p class="text-sm text-slate-600">Social sites often block automated reading. Open the page yourself, copy the useful text (bio, address, phone, hours, prices) and paste it here.</p>
            <div class="mt-3 space-y-3">
                @foreach ($unreadable as $s)
                    <form method="POST" action="{{ route('projects.sources.paste', [$p, $s]) }}" data-busy="Reading your text…" class="rounded-lg border p-3">
                        @csrf
                        <div class="flex items-center justify-between gap-2 text-sm">
                            <span class="truncate font-medium">{{ $s->url ?: $s->label }}</span>
                            <span class="rounded px-2 py-0.5 text-xs {{ $badge[$s->status] }}">{{ $s->status }}</span>
                        </div>
                        <div class="mt-1 text-xs text-slate-500">{{ $s->error }}</div>
                        <textarea name="text" rows="3" required minlength="5" class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Paste text from this page…"></textarea>
                        <button class="mt-2 rounded-lg bg-slate-800 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-900">Use this text</button>
                    </form>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Missing --}}
    @if ($missing)
        <section class="rounded-xl border bg-white p-5 shadow-sm">
            <h2 class="font-semibold">We couldn’t find these. Can you tell us?</h2>
            <p class="text-sm text-slate-600">Skipped items simply won’t appear on the site. We never fill gaps ourselves.</p>
            <form method="POST" action="{{ route('projects.answers', $p) }}" class="mt-3 space-y-3">
                @csrf
                @foreach ($missing as $key => $q)
                    <div class="text-sm">
                        <label class="font-medium">{{ $q['question'] }}</label>
                        @if ($q['multi'])
                            <textarea name="answers[{{ $key }}]" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2"></textarea>
                        @else
                            <input name="answers[{{ $key }}]" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2">
                        @endif
                        <label class="mt-1 flex items-center gap-2 text-xs text-slate-500"><input type="checkbox" name="skip[{{ $key }}]" value="1"> Skip / not applicable</label>
                    </div>
                @endforeach
                <button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Save answers</button>
            </form>
        </section>
    @endif

    {{-- Facts --}}
    <section class="rounded-xl border bg-white p-5 shadow-sm">
        <h2 class="font-semibold">Facts the website will use <span class="font-normal text-slate-500">({{ $facts->count() }})</span></h2>
        <p class="text-sm text-slate-600">Remove anything wrong. Each fact shows where it came from.</p>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs uppercase text-slate-500"><tr><th class="py-1 pr-2">Type</th><th class="pr-2">Value</th><th class="pr-2">Source</th><th></th></tr></thead>
                <tbody class="divide-y">
                @forelse ($facts as $f)
                    <tr>
                        <td class="py-2 pr-2 align-top text-xs text-slate-500">{{ $catalog[$f->key][0] ?? $f->key }}</td>
                        <td class="pr-2 align-top">{{ $factLine($f) }}</td>
                        <td class="pr-2 align-top text-xs text-slate-500" @if($f->quote) title="{{ $f->quote }}" @endif>
                            {{ $f->origin === 'user' ? 'You' : ($f->source?->label ?? '—') }}
                            @if ($f->status === 'confirmed')<span class="ml-1 rounded bg-green-100 px-1 text-green-700">confirmed</span>@endif
                        </td>
                        <td class="text-right align-top">
                            <form method="POST" action="{{ route('projects.facts.action', [$p, $f, 'reject']) }}">@csrf<button class="text-xs text-red-600 hover:underline">remove</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-3 text-slate-500">Nothing yet. Answer the questions above or add details below.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($unverified->isNotEmpty())
            <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3">
                <div class="text-sm font-medium text-amber-900">Needs your check: not found verbatim in the source</div>
                <p class="text-xs text-amber-800">The AI proposed these but the exact text isn’t in the source. They stay off the site unless you confirm.</p>
                @foreach ($unverified as $f)
                    <div class="mt-2 flex items-center justify-between gap-2 text-sm">
                        <span>{{ $catalog[$f->key][0] ?? $f->key }}: <b>{{ $factLine($f) }}</b> <span class="text-xs text-slate-500">({{ $f->source?->label }})</span></span>
                        <span class="flex gap-2 text-xs">
                            <form method="POST" action="{{ route('projects.facts.action', [$p, $f, 'confirm']) }}">@csrf<button class="rounded bg-green-600 px-2 py-1 text-white">It’s correct</button></form>
                            <form method="POST" action="{{ route('projects.facts.action', [$p, $f, 'reject']) }}">@csrf<button class="rounded border px-2 py-1">Discard</button></form>
                        </span>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($rejected->isNotEmpty())
            <details class="mt-4 text-sm"><summary class="text-xs text-slate-500">{{ $rejected->count() }} removed fact(s)</summary>
                @foreach ($rejected as $f)
                    <form method="POST" action="{{ route('projects.facts.action', [$p, $f, 'restore']) }}" class="mt-1 flex items-center justify-between text-xs text-slate-500">
                        @csrf <span class="line-through">{{ $catalog[$f->key][0] ?? $f->key }}: {{ $factLine($f) }}</span><button class="text-indigo-600 hover:underline">restore</button>
                    </form>
                @endforeach
            </details>
        @endif

        <form method="POST" action="{{ route('projects.facts.add', $p) }}" class="mt-5 grid gap-2 border-t pt-4 sm:grid-cols-12">
            @csrf
            <select name="key" class="rounded-lg border border-slate-300 px-2 py-2 text-sm sm:col-span-3">
                @foreach ($catalog as $k => $c)<option value="{{ $k }}">{{ $c[0] }}</option>@endforeach
            </select>
            <input name="label" placeholder="Name / label (for services, prices…)" class="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:col-span-3">
            <input name="value" required placeholder="Value" class="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:col-span-4">
            <button class="rounded-lg bg-slate-800 px-3 py-2 text-sm font-medium text-white sm:col-span-2">Add fact</button>
        </form>
    </section>
</div>

<aside class="space-y-6">
    {{-- Generate --}}
    <section class="rounded-xl border bg-white p-5 shadow-sm">
        <h2 class="font-semibold">Build the website</h2>
        @if ($blockers)
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-amber-800">@foreach ($blockers as $b)<li>{{ $b }}</li>@endforeach</ul>
        @else
            <p class="mt-1 text-sm text-green-700">Everything needed is confirmed.</p>
        @endif
        <form method="POST" action="{{ route('projects.generate', $p) }}" data-busy="Writing your website from the confirmed facts…" class="mt-3"
              @if ($p->sections->isNotEmpty()) onsubmit="return confirm('This rebuilds the whole site and replaces your manual edits. Continue?')" @endif>
            @csrf
            <button @disabled($blockers) class="w-full rounded-lg bg-indigo-600 px-4 py-2.5 font-medium text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-40">{{ $p->sections->isNotEmpty() ? 'Rebuild website' : 'Generate website' }}</button>
        </form>
    </section>

    {{-- Sources --}}
    <section class="rounded-xl border bg-white p-5 shadow-sm">
        <h2 class="font-semibold">Sources</h2>
        <ul class="mt-2 space-y-2 text-sm">
            @foreach ($p->sources as $s)
                <li>
                    <div class="flex items-center justify-between gap-2">
                        <span class="truncate" title="{{ $s->url ?: $s->label }}">{{ $s->url ?: $s->label }}</span>
                        <span class="rounded px-1.5 py-0.5 text-xs {{ $badge[$s->status] ?? '' }}">{{ $s->status }}</span>
                    </div>
                    @if ($s->error)<div class="text-xs text-slate-500">{{ $s->error }}</div>@endif
                </li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('projects.sources.add', $p) }}" enctype="multipart/form-data" data-busy="Reading…" class="mt-4 space-y-2 border-t pt-4 text-sm">
            @csrf
            <div class="font-medium">Add another source</div>
            <input name="url" placeholder="https://…" class="w-full rounded-lg border border-slate-300 px-3 py-2">
            <input type="file" name="file" class="block w-full text-xs file:mr-2 file:rounded file:border-0 file:bg-slate-100 file:px-2 file:py-1.5">
            <button class="rounded-lg bg-slate-800 px-3 py-1.5 font-medium text-white">Read it</button>
        </form>
    </section>

    @if ($p->log)
        <section class="rounded-xl border bg-white p-5 shadow-sm">
            <details><summary class="font-semibold">Analysis log</summary>
                <ul class="mt-2 space-y-1 text-xs text-slate-600">@foreach ($p->log as $l)<li><span class="text-slate-400">{{ $l['t'] }}</span> {{ $l['m'] }}</li>@endforeach</ul>
            </details>
            <form method="POST" action="{{ route('projects.analyze', $p) }}" data-busy="Reading sources and searching the web again…" class="mt-3">@csrf<button class="text-xs text-indigo-600 hover:underline">Re-run analysis & web search</button></form>
        </section>
    @endif

    <form method="POST" action="{{ route('projects.destroy', $p) }}" onsubmit="return confirm('Delete this project and all its files?')">@csrf @method('DELETE')<button class="text-xs text-red-600 hover:underline">Delete project</button></form>
</aside>
</div>
