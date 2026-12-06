<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Source;
use App\Services\Ai\AiException;
use App\Services\Facts\FactExtractor;
use App\Services\Facts\FactService;
use App\Services\Ingest\FileIngestor;
use App\Services\Ingest\UrlFetcher;
use App\Services\Ingest\WebSearcher;

/** Step 1 of the pipeline: read everything the owner gave us and collect facts (never a website yet). */
class Analyzer
{
    public function __construct(
        private FileIngestor $files, private UrlFetcher $urls, private WebSearcher $search,
        private FactExtractor $extractor, private FactService $facts,
    ) {}

    public function run(Project $p): void
    {
        $old = $p->sources()->where('type', 'search')->pluck('id');
        $p->facts()->whereIn('source_id', $old)->delete();
        $p->sources()->whereIn('id', $old)->delete();
        $p->update(['log' => [], 'candidates' => null, 'selected_candidate' => null]);

        // 1. Files
        foreach ($p->sources()->whereIn('type', ['file', 'image'])->where('status', 'pending')->get() as $s) {
            $p->log("Reading file {$s->label}…");
            $this->files->ingest($s);
            $this->logSource($p, $s);
        }

        // 2. Links (only fetch the ones not yet fetched)
        foreach ($p->sources()->where('type', 'url')->where('status', 'pending')->get() as $s) {
            $p->log("Fetching {$s->url}…");
            $this->urls->fetch($s);
            $this->logSource($p, $s);
        }

        // 3. Extract facts from everything the owner gave us
        try {
            $n = $this->extractor->extract($p, $p->sources()->whereNotIn('type', ['search'])->get(), true);
            $p->log("Found $n fact(s) in your files, links and notes.");
        } catch (AiException $e) {
            $p->log('AI extraction failed: '.$e->getMessage());
        }

        // 4. Web search for candidate businesses
        $this->searchWeb($p);

        $p->update(['status' => 'review', 'analyzed_at' => now()]);
    }

    /** Owner added another link/file after the first analysis: read just those. */
    public function addSources(Project $p, iterable $sources): void
    {
        foreach ($sources as $s) {
            $s->type === 'url' ? $this->urls->fetch($s) : $this->files->ingest($s);
            $this->logSource($p, $s->fresh());
        }
        try {
            $this->extractor->extract($p, collect($sources)->map->fresh(), true);
        } catch (AiException $e) {
            $p->log('AI extraction failed: '.$e->getMessage());
        }
    }

    private function searchWeb(Project $p): void
    {
        $hints = $p->sources()->where('type', 'url')->pluck('url')->all();
        try {
            $p->log("Searching the web for “{$p->name}” in {$p->city}…");
            $res = $this->search->findCandidates($p->name, $p->city, $hints);
        } catch (AiException $e) {
            $p->log('Web search skipped: '.$e->getMessage());
            return;
        }
        $c = $res['candidates'];
        if (! $c) {
            $p->log('Web search found no matching business. Nothing was assumed.');
            return;
        }
        $p->candidates = collect($c)->map(fn ($x) => $x + ['grounding' => array_slice($res['sources'], 0, 6)])->all();
        $p->save();
        $p->log(count($c).' possible business'.(count($c) > 1 ? 'es' : '').' found on the web.');

        // Auto-resolve only when the match is unambiguous: one candidate whose website/phone matches what the owner gave us.
        if (count($c) === 1 && $this->matchesOwnerData($p, $c[0])) {
            $this->acceptCandidate($p, 0);
            $p->log('The web result matches your links/details, so it was used.');
        }
    }

    private function matchesOwnerData(Project $p, array $cand): bool
    {
        $hosts = $p->sources()->where('type', 'url')->pluck('url')
            ->map(fn ($u) => preg_replace('#^www\.#', '', strtolower((string) parse_url(UrlFetcher::normalizeUrl($u), PHP_URL_HOST))))->filter()->all();
        $cw = preg_replace('#^www\.#', '', strtolower((string) parse_url(UrlFetcher::normalizeUrl((string) ($cand['website'] ?? '')), PHP_URL_HOST)));
        if ($cw !== '' && in_array($cw, $hosts, true)) return true;

        if ($cand['phone'] ?? null) {
            $mine = $p->facts()->where('key', 'phone')->pluck('value')->map(fn ($v) => \App\Services\Facts\FactCatalog::normalize('phone', $v));
            return $mine->contains(\App\Services\Facts\FactCatalog::normalize('phone', $cand['phone']));
        }
        return false;
    }

    /** Called when the owner (or the auto-match) picks one of the web candidates. -1 = none of them. */
    public function acceptCandidate(Project $p, int $index): void
    {
        // Changing your mind: drop everything that came from the previously chosen web result.
        $old = $p->sources()->where('type', 'search')->pluck('id');
        if ($old->isNotEmpty()) {
            $p->facts()->whereIn('source_id', $old)->delete();
            $p->sources()->whereIn('id', $old)->delete();
        }
        $p->update(['selected_candidate' => $index]);
        $c = $p->candidates[$index] ?? null;
        if ($index < 0 || ! $c) return;

        $text = collect(['name' => 'Name', 'category' => 'Category', 'address' => 'Address', 'phone' => 'Phone', 'email' => 'Email', 'website' => 'Website', 'summary' => 'Summary'])
            ->map(fn ($l, $k) => filled($c[$k] ?? null) ? "$l: {$c[$k]}" : null)->filter()->implode("\n");

        $src = $p->sources()->updateOrCreate(
            ['type' => 'search', 'label' => 'Web search: '.$c['name']],
            ['status' => 'ok', 'text' => $text, 'url' => $c['source_urls'][0] ?? ($c['website'] ?? null), 'meta' => ['source_urls' => $c['source_urls'] ?? [], 'grounding' => $c['grounding'] ?? []]]
        );

        // Straight field-to-fact mapping: no extra AI step that could embellish.
        $map = ['address' => 'address', 'phone' => 'phone', 'email' => 'email', 'website' => 'website', 'category' => 'category', 'summary' => 'about'];
        foreach ($map as $field => $key) {
            if (filled($c[$field] ?? null)) {
                $this->facts->add($p, $key, null, (string) $c[$field], ucfirst($field).': '.$c[$field], $src->id, 'ai', 'pending');
            }
        }
    }

    private function logSource(Project $p, Source $s): void
    {
        $name = $s->url ?: $s->label;
        $p->log(match ($s->status) {
            'ok' => "✓ Read $name",
            'partial' => "◐ Partly read $name — {$s->error}",
            default => "✗ Could not read $name — {$s->error}",
        });
    }
}
