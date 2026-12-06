<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Section;
use App\Services\Facts\FactService;
use App\Services\Site\SiteGenerator;
use Illuminate\Http\Request;

class SectionController extends Controller
{
    public function __construct(private SiteGenerator $gen, private FactService $facts) {}

    public function update(Request $r, Project $project, Section $section)
    {
        $in = $r->input('f', []);
        $lines = fn ($v) => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $v))));
        $pipe = fn ($line, $n) => array_pad(array_map('trim', explode('|', $line, $n)), $n, '');
        $c = $section->content;

        switch ($section->type) {
            case 'hero':
                foreach (['business_name', 'headline', 'subheadline', 'cta_label'] as $k) $c[$k] = trim((string) ($in[$k] ?? ''));
                break;
            case 'about':
                $c['title'] = trim((string) ($in['title'] ?? ''));
                $c['body'] = trim((string) ($in['body'] ?? ''));
                break;
            case 'services':
                $c['title'] = trim((string) ($in['title'] ?? ''));
                $c['intro'] = trim((string) ($in['intro'] ?? ''));
                $c['items'] = array_map(function ($l) use ($pipe) {
                    [$n, $d, $p] = $pipe($l, 3);
                    return ['name' => $n, 'description' => $d, 'price' => $p];
                }, array_filter($lines($in['items'] ?? ''), fn ($l) => trim(explode('|', $l)[0]) !== ''));
                $c['items'] = array_values($c['items']);
                break;
            case 'gallery':
                $c['title'] = trim((string) ($in['title'] ?? ''));
                $keep = array_map('intval', array_keys(array_filter((array) ($in['keep'] ?? []))));
                $c['images'] = collect($c['images'])->filter(fn ($i) => in_array($i['source_id'], $keep, true))
                    ->map(fn ($i) => ['source_id' => $i['source_id'], 'alt' => trim((string) ($in['alt'][$i['source_id']] ?? $i['alt']))])->values()->all();
                break;
            case 'testimonials':
                $c['title'] = trim((string) ($in['title'] ?? ''));
                $c['items'] = array_values(array_map(function ($l) use ($pipe) {
                    [$q, $a] = $pipe($l, 2);
                    return ['quote' => $q, 'author' => $a];
                }, array_filter($lines($in['items'] ?? ''), fn ($l) => trim(explode('|', $l)[0]) !== '')));
                break;
            case 'contact':
                $c['title'] = trim((string) ($in['title'] ?? ''));
                $c['phones'] = $lines($in['phones'] ?? '');
                $c['emails'] = $lines($in['emails'] ?? '');
                $c['whatsapp'] = $lines($in['whatsapp'] ?? '');
                $c['address'] = trim((string) ($in['address'] ?? ''));
                $c['hours'] = trim((string) ($in['hours'] ?? ''));
                $c['socials'] = array_values(array_map(function ($l) use ($pipe) {
                    [$pl, $u] = $pipe($l, 2);
                    return ['platform' => $pl, 'url' => $u];
                }, array_filter($lines($in['socials'] ?? ''), fn ($l) => str_contains($l, '|'))));
                break;
        }

        // The owner has read and edited this text, so they vouch for it: warnings are cleared.
        $section->update(['content' => $c, 'warnings' => []]);
        return back()->with('ok', ucfirst($section->type).' saved.')->with('open', $section->id);
    }

    public function regenerate(Request $r, Project $project, Section $section)
    {
        $d = $r->validate(['instruction' => 'nullable|string|max:400']);
        @set_time_limit(180);
        try {
            $this->gen->regenerate($section, $d['instruction'] ?? null);
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not regenerate: '.$e->getMessage())->with('open', $section->id);
        }
        return back()->with('ok', ucfirst($section->type).' regenerated.')->with('open', $section->id);
    }

    public function add(Request $r, Project $project)
    {
        $d = $r->validate(['type' => 'required|in:'.implode(',', SiteGenerator::ORDER)]);
        if ($project->sections()->where('type', $d['type'])->exists()) return back();
        $facts = $this->facts->effective($project);
        $content = $this->gen->build($project, $facts, $d['type'], []);
        if ($content === null) return back()->with('error', 'There are no confirmed facts for that section yet. Add some in the review step.');
        $s = $project->sections()->create(['type' => $d['type'], 'position' => 0, 'content' => $content, 'warnings' => []]);
        $this->renumber($project, $s);
        return back()->with('ok', 'Section added.')->with('open', $s->id);
    }

    public function move(Project $project, Section $section, string $dir)
    {
        $list = $project->sections()->get()->values();
        $i = $list->search(fn ($s) => $s->id === $section->id);
        $j = $dir === 'up' ? $i - 1 : $i + 1;
        if ($j >= 0 && $j < $list->count()) {
            $order = $list->all();
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
            foreach ($order as $pos => $s) $s->update(['position' => $pos]);
        }
        return back();
    }

    public function destroy(Project $project, Section $section)
    {
        $section->delete();
        return back()->with('ok', 'Section removed. You can add it back from "Add a section".');
    }

    /** Put sections in canonical order after adding one. */
    private function renumber(Project $p, Section $new): void
    {
        $sections = $p->sections()->get()->sortBy(fn ($s) => array_search($s->type, SiteGenerator::ORDER))->values();
        foreach ($sections as $pos => $s) $s->update(['position' => $pos]);
    }
}
