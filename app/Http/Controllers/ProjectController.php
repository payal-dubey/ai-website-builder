<?php

namespace App\Http\Controllers;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Source;
use App\Services\Ai\AiException;
use App\Services\Ai\GeminiClient;
use App\Services\Analyzer;
use App\Services\Facts\FactCatalog;
use App\Services\Facts\FactExtractor;
use App\Services\Facts\FactService;
use App\Services\Ingest\UrlFetcher;
use App\Services\Site\SiteGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProjectController extends Controller
{
    public function __construct(private FactService $facts, private Analyzer $analyzer, private SiteGenerator $generator, private GeminiClient $ai) {}

    public function home(Request $r)
    {
        $uuids = $r->session()->get('projects', []);
        return view('home', [
            'projects' => Project::whereIn('uuid', $uuids)->latest()->get(),
            'aiReady' => $this->ai->configured(),
        ]);
    }

    public function store(Request $r): RedirectResponse
    {
        $data = $r->validate([
            'name' => 'required|string|max:120',
            'city' => 'required|string|max:80',
            'links' => 'nullable|string|max:3000',
            'gmb_url' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:8000',
            'files' => 'nullable|array|max:'.config('builder.max_files'),
            'files.*' => 'file|max:'.config('builder.max_upload_kb').'|mimes:pdf,txt,csv,md,json,jpg,jpeg,png,webp,gif,html,htm',
        ]);

        $p = Project::create([
            'name' => trim($data['name']), 'city' => trim($data['city']),
            'gmb_url' => $data['gmb_url'] ?? null, 'notes' => $data['notes'] ?? null,
            'social_links' => $this->parseLinks($data['links'] ?? ''),
        ]);
        $r->session()->push('projects', $p->uuid);

        // What the owner typed is the one thing we trust without a source document.
        $this->facts->add($p, 'business_name', null, $p->name, 'Entered by the owner', null, 'user', 'confirmed');

        foreach ($p->social_links ?? [] as $url) {
            $p->sources()->create(['type' => 'url', 'label' => $url, 'url' => $url]);
            $this->facts->add($p, 'social', $this->platform($url), UrlFetcher::normalizeUrl($url), 'Link given by the owner', null, 'user', 'confirmed');
        }
        if (filled($p->gmb_url)) {
            $p->sources()->create(['type' => 'url', 'label' => 'Google Business listing', 'url' => $p->gmb_url]);
        }
        if (filled($p->notes)) {
            $p->sources()->create(['type' => 'manual', 'label' => 'Notes from the owner', 'text' => $p->notes, 'status' => 'ok']);
        }
        foreach ($r->file('files', []) as $f) $this->storeFile($p, $f);

        return redirect()->route('projects.show', $p);
    }

    public function show(Project $project)
    {
        $p = $project->load(['sources', 'sections']);
        $all = $p->facts()->with('source')->get();
        $conflicts = $this->facts->conflicts($p);
        $conflictIds = collect($conflicts)->flatMap(fn ($g) => $g['facts']->pluck('id'))->all();

        return view('project.show', [
            'p' => $p,
            'conflicts' => $conflicts,
            'conflictIds' => $conflictIds,
            'facts' => $all->whereNotIn('id', $conflictIds)->whereIn('status', ['pending', 'confirmed'])->sortBy('key')->values(),
            'unverified' => $all->where('status', 'unverified')->values(),
            'rejected' => $all->where('status', 'rejected')->values(),
            'missing' => $this->facts->missing($p),
            'blockers' => $this->facts->blockers($p),
            'catalog' => FactCatalog::KEYS,
            'themes' => config('builder.themes'),
            'aiReady' => $this->ai->configured(),
        ]);
    }

    public function analyze(Project $project): RedirectResponse
    {
        @set_time_limit(300);
        try {
            $this->analyzer->run($project);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'Analysis stopped: '.$e->getMessage());
        }
        return redirect()->route('projects.show', $project)->with('ok', 'Analysis finished. Please review what was found.');
    }

    public function addSource(Request $r, Project $project): RedirectResponse
    {
        $r->validate([
            'url' => 'nullable|string|max:1000',
            'file' => 'nullable|file|max:'.config('builder.max_upload_kb').'|mimes:pdf,txt,csv,md,json,jpg,jpeg,png,webp,gif,html,htm',
        ]);
        @set_time_limit(300);
        $new = collect();
        if (filled($r->url)) {
            $url = trim($r->url);
            $new->push($project->sources()->create(['type' => 'url', 'label' => $url, 'url' => $url]));
        }
        if ($r->hasFile('file')) $new->push($this->storeFile($project, $r->file('file')));
        if ($new->isEmpty()) return back()->with('error', 'Add a link or choose a file.');

        $this->analyzer->addSources($project, $new);
        return back()->with('ok', 'Added. New findings are listed below.');
    }

    /** Owner pastes the text of a page we could not read (Instagram, Facebook, Google Maps...). */
    public function pasteSource(Request $r, Project $project, Source $source): RedirectResponse
    {
        $data = $r->validate(['text' => 'required|string|min:5|max:20000']);
        $source->update(['text' => $data['text'], 'status' => 'ok', 'error' => null, 'meta' => ($source->meta ?? []) + ['pasted' => true]]);
        try {
            $n = app(FactExtractor::class)->extract($project, [$source], true);
        } catch (AiException $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('ok', "Read your pasted text: $n fact(s) found.");
    }

    public function chooseCandidate(Request $r, Project $project): RedirectResponse
    {
        $data = $r->validate(['index' => 'required|integer|min:-1|max:10']);
        $this->analyzer->acceptCandidate($project, (int) $data['index']);
        return back()->with('ok', $data['index'] < 0 ? 'Nothing from the web search will be used.' : 'Web details added. Check them below.');
    }

    public function addFact(Request $r, Project $project): RedirectResponse
    {
        $d = $r->validate(['key' => 'required|in:'.implode(',', FactCatalog::keys()), 'label' => 'nullable|string|max:160', 'value' => 'required|string|max:2000']);
        $this->facts->add($project, $d['key'], $d['label'] ?? null, $d['value'], 'Entered by the owner', null, 'user', 'confirmed');
        return back()->with('ok', 'Added.');
    }

    public function resolveConflict(Request $r, Project $project): RedirectResponse
    {
        $d = $r->validate(['ids' => 'required|array', 'ids.*' => 'integer', 'keep' => 'required|string']);
        $facts = $project->facts()->whereIn('id', $d['ids'])->get();
        if ($d['keep'] === 'all') {
            $facts->each->update(['status' => 'confirmed']);
        } else {
            foreach ($facts as $f) $f->update(['status' => (string) $f->id === $d['keep'] ? 'confirmed' : 'rejected']);
        }
        return back()->with('ok', 'Resolved.');
    }

    public function factAction(Project $project, Fact $fact, string $action): RedirectResponse
    {
        $fact->update(['status' => ['confirm' => 'confirmed', 'reject' => 'rejected', 'restore' => 'pending'][$action]]);
        return back();
    }

    public function answers(Request $r, Project $project): RedirectResponse
    {
        $answers = (array) $r->input('answers', []);
        foreach ($answers as $key => $text) {
            if (! isset(FactCatalog::QUESTIONS[$key]) || trim((string) $text) === '') continue;
            $lines = FactCatalog::QUESTIONS[$key][1] ? preg_split('/\R/', (string) $text) : [(string) $text];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') continue;
                $label = $key === 'service' ? $line : null;
                $this->facts->add($project, $key, $label, $key === 'service' ? '' : $line, 'Entered by the owner', null, 'user', 'confirmed');
            }
        }
        $skip = array_values(array_unique(array_merge($project->skipped_keys ?? [], array_keys(array_filter((array) $r->input('skip', []))))));
        $project->update(['skipped_keys' => $skip]);
        return back()->with('ok', 'Saved.');
    }

    public function generate(Project $project): RedirectResponse
    {
        if ($blockers = $this->facts->blockers($project)) {
            return back()->with('error', 'Not ready yet: '.implode(' ', $blockers));
        }
        @set_time_limit(300);
        try {
            $this->generator->generateAll($project);
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'Could not build the site: '.$e->getMessage());
        }
        if ($this->generator->copyError) {
            return redirect()->route('projects.show', $project)->with('error', 'Draft built from your facts, but the AI could not write the copy: '.$this->generator->copyError);
        }
        return redirect()->route('projects.show', $project)->with('ok', 'Your website draft is ready.');
    }

    public function theme(Request $r, Project $project): RedirectResponse
    {
        $d = $r->validate(['theme' => 'required|in:'.implode(',', array_keys(config('builder.themes')))]);
        $project->update(['theme' => $d['theme']]);
        return back();
    }

    public function publish(Project $project): RedirectResponse
    {
        $project->load('sections');
        if ($project->sections->isEmpty()) return back()->with('error', 'Generate the site first.');
        $dirty = $project->sections->filter(fn ($s) => ! empty($s->warnings));
        if ($dirty->isNotEmpty()) {
            return back()->with('error', 'Fix the flagged claims first (edit the text or regenerate): '.$dirty->pluck('type')->implode(', ').'.');
        }
        $project->update([
            'slug' => $project->makeSlug(),
            'published_at' => now(),
            'published_json' => json_encode(SiteController::snapshot($project), JSON_UNESCAPED_UNICODE),
        ]);
        return back()->with('ok', 'Published! Public link: '.$project->publicUrl());
    }

    public function unpublish(Project $project): RedirectResponse
    {
        $project->update(['published_at' => null, 'published_json' => null]);
        return back()->with('ok', 'The site is no longer public.');
    }

    public function destroy(Request $r, Project $project): RedirectResponse
    {
        Storage::disk('local')->deleteDirectory('projects/'.$project->uuid);
        $project->delete();
        return redirect()->route('home')->with('ok', 'Project deleted.');
    }

    // ---------------------------------------------------------------- helpers

    private function storeFile(Project $p, \Illuminate\Http\UploadedFile $f): Source
    {
        $mime = $f->getMimeType() ?: 'application/octet-stream';
        $isImage = str_starts_with($mime, 'image/');
        return $p->sources()->create([
            'type' => $isImage ? 'image' : 'file',
            'label' => Str::limit($f->getClientOriginalName(), 120, ''),
            'path' => $f->store('projects/'.$p->uuid, 'local'),
            'mime' => $mime,
        ]);
    }

    private function parseLinks(string $raw): array
    {
        return collect(preg_split('/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY))->map(fn ($u) => trim($u))
            ->filter(fn ($u) => preg_match('#^(https?://)?([\w-]+\.)+([a-z]{2,}|\d{1,3})(:\d+)?(/\S*)?$#i', $u))->unique()->take(10)->values()->all();
    }

    private function platform(string $url): string
    {
        $h = strtolower(preg_replace('/^www\./', '', (string) parse_url(UrlFetcher::normalizeUrl($url), PHP_URL_HOST)));
        foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'twitter' => 'X', 'x.com' => 'X', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'justdial' => 'JustDial', 'wa.me' => 'WhatsApp'] as $needle => $name) {
            if (str_contains($h, $needle)) return $name;
        }
        return $h ?: 'Website';
    }
}
