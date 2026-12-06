@php
    $names = ['hero' => 'Hero', 'about' => 'About', 'services' => 'Services & prices', 'gallery' => 'Gallery', 'testimonials' => 'Testimonials', 'contact' => 'Contact & hours'];
    $aiTypes = \App\Services\Site\SiteGenerator::AI_TYPES;
    $present = $p->sections->pluck('type')->all();
    $addable = array_values(array_diff(\App\Services\Site\SiteGenerator::ORDER, $present));
    $open = session('open');
    $lines = fn ($arr) => implode("\n", (array) $arr);
    $in = 'mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';
    $anyWarn = $p->sections->contains(fn ($s) => !empty($s->warnings));
@endphp

<div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-white p-4 shadow-sm">
    <div class="text-sm">
        @if ($p->publicUrl())
            <div class="font-medium text-green-700">Published</div>
            <a href="{{ $p->publicUrl() }}" target="_blank" class="text-indigo-600 hover:underline">{{ $p->publicUrl() }}</a>
            <div class="text-xs text-slate-500">Live version from {{ $p->published_at->diffForHumans() }}. Publish again to push your latest edits.</div>
        @else
            <div class="font-medium">Draft: not public yet</div>
            <div class="text-xs text-slate-500">Check the preview, edit anything, then publish to get a public link.</div>
        @endif
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <form method="POST" action="{{ route('projects.theme', $p) }}" class="flex items-center gap-1 text-sm">
            @csrf
            <select name="theme" onchange="this.form.submit()" class="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                @foreach ($themes as $k => $t)<option value="{{ $k }}" @selected($p->theme === $k)>{{ $t['label'] }} theme</option>@endforeach
            </select>
        </form>
        <form method="POST" action="{{ route('projects.publish', $p) }}">@csrf
            <button @disabled($anyWarn) class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700 disabled:cursor-not-allowed disabled:opacity-40">{{ $p->published_at ? 'Publish changes' : 'Publish' }}</button>
        </form>
        @if ($p->published_at)
            <form method="POST" action="{{ route('projects.unpublish', $p) }}" onsubmit="return confirm('Take the site offline?')">@csrf<button class="rounded-lg border px-3 py-2 text-sm">Unpublish</button></form>
        @endif
    </div>
</div>
@if ($anyWarn)
    <div class="mb-5 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">Some text makes claims your facts don’t support (marked ⚠ below). Edit it or regenerate that section. Publishing unlocks once they’re cleared.</div>
@endif

<div class="grid gap-6 lg:grid-cols-5">
    <div class="space-y-3 lg:col-span-2">
        @foreach ($p->sections as $s)
            @php $c = $s->content; @endphp
            <details class="rounded-xl border bg-white shadow-sm" @if ($open === $s->id || ($loop->first && !$open)) open @endif>
                <summary class="flex items-center justify-between px-4 py-3">
                    <span class="font-medium">{{ $names[$s->type] ?? $s->type }} @if ($s->warnings)<span class="ml-1 text-amber-600" title="Unsupported claims">⚠</span>@endif</span>
                    <span class="text-xs text-slate-400">edit ▾</span>
                </summary>
                <div class="space-y-3 border-t px-4 py-4">
                    @if ($s->warnings)
                        <ul class="rounded-lg bg-amber-50 p-2 text-xs text-amber-900">@foreach ($s->warnings as $w)<li>⚠ {{ $w }}</li>@endforeach</ul>
                    @endif

                    <form method="POST" action="{{ route('sections.update', [$p, $s]) }}" class="space-y-3">
                        @csrf @method('PUT')
                        @switch($s->type)
                            @case('hero')
                                <label class="block text-xs font-medium">Business name<input name="f[business_name]" value="{{ $c['business_name'] }}" class="{{ $in }}"></label>
                                <label class="block text-xs font-medium">Headline<input name="f[headline]" value="{{ $c['headline'] }}" class="{{ $in }}"></label>
                                <label class="block text-xs font-medium">Sub-headline<textarea name="f[subheadline]" rows="2" class="{{ $in }}">{{ $c['subheadline'] }}</textarea></label>
                                <label class="block text-xs font-medium">Button text<input name="f[cta_label]" value="{{ $c['cta_label'] }}" class="{{ $in }}"></label>
                                @break
                            @case('about')
                                <label class="block text-xs font-medium">Title<input name="f[title]" value="{{ $c['title'] }}" class="{{ $in }}"></label>
                                <label class="block text-xs font-medium">Text<textarea name="f[body]" rows="6" class="{{ $in }}">{{ $c['body'] }}</textarea></label>
                                @break
                            @case('services')
                                <label class="block text-xs font-medium">Title<input name="f[title]" value="{{ $c['title'] }}" class="{{ $in }}"></label>
                                <label class="block text-xs font-medium">Intro<input name="f[intro]" value="{{ $c['intro'] }}" class="{{ $in }}"></label>
                                <label class="block text-xs font-medium">Items <span class="font-normal text-slate-500">one per line: Name | Description | Price</span>
                                    <textarea name="f[items]" rows="8" class="{{ $in }} font-mono text-xs">@foreach ($c['items'] as $it){{ $it['name'] }} | {{ $it['description'] }} | {{ $it['price'] }}
@endforeach</textarea></label>
                                @break
                            @case('gallery')
                                <label class="block text-xs font-medium">Title<input name="f[title]" value="{{ $c['title'] }}" class="{{ $in }}"></label>
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach ($c['images'] as $img)
                                        <div class="rounded-lg border p-2 text-xs">
                                            <img src="{{ route('site.media', [$p, $img['source_id']]) }}" class="h-24 w-full rounded object-cover" alt="">
                                            <input name="f[alt][{{ $img['source_id'] }}]" value="{{ $img['alt'] }}" class="mt-1 w-full rounded border px-1 py-1">
                                            <label class="mt-1 flex items-center gap-1"><input type="checkbox" name="f[keep][{{ $img['source_id'] }}]" value="1" checked> show</label>
                                        </div>
                                    @endforeach
                                </div>
                                @break
                            @case('testimonials')
                                <label class="block text-xs font-medium">Title<input name="f[title]" value="{{ $c['title'] }}" class="{{ $in }}"></label>
                                <label class="block text-xs font-medium">One per line: Quote | Author
                                    <textarea name="f[items]" rows="5" class="{{ $in }} font-mono text-xs">@foreach ($c['items'] as $it){{ $it['quote'] }} | {{ $it['author'] }}
@endforeach</textarea></label>
                                @break
                            @case('contact')
                                <label class="block text-xs font-medium">Title<input name="f[title]" value="{{ $c['title'] }}" class="{{ $in }}"></label>
                                <label class="block text-xs font-medium">Phone numbers (one per line)<textarea name="f[phones]" rows="2" class="{{ $in }}">{{ $lines($c['phones']) }}</textarea></label>
                                <label class="block text-xs font-medium">WhatsApp (one per line)<textarea name="f[whatsapp]" rows="1" class="{{ $in }}">{{ $lines($c['whatsapp'] ?? []) }}</textarea></label>
                                <label class="block text-xs font-medium">Emails (one per line)<textarea name="f[emails]" rows="2" class="{{ $in }}">{{ $lines($c['emails']) }}</textarea></label>
                                <label class="block text-xs font-medium">Address<textarea name="f[address]" rows="2" class="{{ $in }}">{{ $c['address'] }}</textarea></label>
                                <label class="block text-xs font-medium">Opening hours<textarea name="f[hours]" rows="2" class="{{ $in }}">{{ $c['hours'] }}</textarea></label>
                                <label class="block text-xs font-medium">Links, one per line: Platform | URL
                                    <textarea name="f[socials]" rows="3" class="{{ $in }} font-mono text-xs">@foreach ($c['socials'] as $so){{ $so['platform'] }} | {{ $so['url'] }}
@endforeach</textarea></label>
                                @break
                        @endswitch
                        <button class="rounded-lg bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-700">Save</button>
                    </form>

                    <div class="flex flex-wrap items-center gap-2 border-t pt-3">
                        <form method="POST" action="{{ route('sections.regenerate', [$p, $s]) }}" data-busy="Regenerating this section…" class="flex flex-1 items-center gap-2">
                            @csrf
                            @if (in_array($s->type, $aiTypes))
                                <input name="instruction" placeholder="Optional: e.g. shorter, more formal" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                            @endif
                            <button class="whitespace-nowrap rounded-lg border px-3 py-1.5 text-xs font-medium hover:bg-slate-50" title="{{ in_array($s->type, $aiTypes) ? 'Ask the AI to rewrite this section' : 'Rebuild from your confirmed facts' }}">↻ Regenerate</button>
                        </form>
                        <form method="POST" action="{{ route('sections.move', [$p, $s, 'up']) }}">@csrf<button class="rounded border px-2 py-1 text-xs" @disabled($loop->first)>↑</button></form>
                        <form method="POST" action="{{ route('sections.move', [$p, $s, 'down']) }}">@csrf<button class="rounded border px-2 py-1 text-xs" @disabled($loop->last)>↓</button></form>
                        <form method="POST" action="{{ route('sections.destroy', [$p, $s]) }}" onsubmit="return confirm('Remove this section?')">@csrf @method('DELETE')<button class="rounded border px-2 py-1 text-xs text-red-600">Remove</button></form>
                    </div>
                </div>
            </details>
        @endforeach

        @if ($addable)
            <form method="POST" action="{{ route('sections.add', $p) }}" class="flex items-center gap-2 rounded-xl border border-dashed bg-white p-3 text-sm">
                @csrf
                <select name="type" class="flex-1 rounded-lg border border-slate-300 px-2 py-1.5">@foreach ($addable as $t)<option value="{{ $t }}">{{ $names[$t] }}</option>@endforeach</select>
                <button class="rounded-lg border px-3 py-1.5 font-medium hover:bg-slate-50">+ Add a section</button>
            </form>
        @endif
        <p class="text-xs text-slate-500">Facts wrong? <a class="text-indigo-600 hover:underline" href="{{ route('projects.show', [$p, 'step' => 'review']) }}">Go back to review</a>.</p>
    </div>

    <div class="lg:col-span-3">
        <div class="sticky top-4 overflow-hidden rounded-xl border bg-white shadow-sm">
            <div class="flex items-center justify-between border-b bg-slate-50 px-3 py-2 text-xs text-slate-500">
                <span>Live preview (draft)</span>
                <a href="{{ route('site.preview', $p) }}" target="_blank" class="text-indigo-600 hover:underline">open full page ↗</a>
            </div>
            <iframe src="{{ route('site.preview', $p) }}" class="h-[78vh] w-full" title="Preview"></iframe>
        </div>
    </div>
</div>
