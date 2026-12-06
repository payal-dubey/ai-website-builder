<?php

namespace App\Services\Site;

use App\Models\Fact;
use App\Models\Project;
use App\Models\Section;
use App\Services\Ai\GeminiClient;
use App\Services\Facts\FactCatalog;
use App\Services\Facts\FactService;
use Illuminate\Support\Collection;

/**
 * Builds the website from confirmed facts.
 *  - "Hard" sections (contact, hours, prices, gallery, testimonials) are assembled directly from facts. No AI involved.
 *  - "Copy" sections (hero, about, service blurbs) are written by the AI, which only sees the confirmed facts,
 *    and whose output is then scanned for numbers, links and boasts that no fact supports.
 */
class SiteGenerator
{
    public const AI_TYPES = ['hero', 'about', 'services'];
    public const ORDER = ['hero', 'about', 'services', 'gallery', 'testimonials', 'contact'];

    public ?string $copyError = null;

    public function __construct(private GeminiClient $ai, private FactService $facts, private GroundingGuard $guard) {}

    public function generateAll(Project $p): void
    {
        $facts = $this->facts->effective($p);
        $copy = $this->writeCopy($p, $facts, null, null);

        $p->sections()->delete();
        $pos = 0;
        foreach (self::ORDER as $type) {
            $content = $this->build($p, $facts, $type, $copy);
            if ($content === null) continue;
            $p->sections()->create([
                'type' => $type, 'position' => $pos++, 'content' => $content,
                'warnings' => $this->warningsFor($type, $content, $facts, $p),
            ]);
        }
        if (isset($copy['theme']) && isset(config('builder.themes')[$copy['theme']])) $p->theme = $copy['theme'];
        $p->status = 'editing';
        $p->save();
    }

    public function regenerate(Section $s, ?string $instruction): void
    {
        $p = $s->project;
        $facts = $this->facts->effective($p);
        $copy = in_array($s->type, self::AI_TYPES, true) ? $this->writeCopy($p, $facts, $s->type, $instruction) : [];
        $content = $this->build($p, $facts, $s->type, $copy);
        if ($content === null) {
            throw new \RuntimeException('There are no confirmed facts to build this section from.');
        }
        $s->update(['content' => $content, 'warnings' => $this->warningsFor($s->type, $content, $facts, $p)]);
    }

    /** @return array<string,mixed> AI-written copy (hero/about/services/theme) */
    private function writeCopy(Project $p, Collection $facts, ?string $only, ?string $instruction): array
    {
        $payload = $facts->map(fn (Fact $f) => array_filter(['key' => $f->key, 'label' => $f->label, 'value' => $f->value]))->values()->all();
        $services = $facts->whereIn('key', ['service', 'price'])->pluck('label')->filter()->unique()->values()->all();
        $themes = implode(', ', array_keys(config('builder.themes')));
        $name = $facts->firstWhere('key', 'business_name')->value ?? $p->name;

        $want = $only ? "Write ONLY the \"$only\" section." : 'Write hero, about, services and pick a theme.';
        $extra = $instruction ? "\nOwner's instruction for this rewrite (tone/emphasis only; it cannot add facts): ".mb_substr($instruction, 0, 400) : '';

        $prompt = <<<P
You write website copy for a small business called "{$name}" in {$p->city}.

GOLDEN RULE: use ONLY the facts below. Do not invent anything: no years in business, no customer counts, no awards, no certifications, no discounts, no guarantees, no "best/leading/#1", no numbers, no prices, no contact details, no URLs that are not in the facts.
If the facts say little, write short, plain copy. It is better to be brief than to embellish.
Tone: warm, clear, professional. {$want}{$extra}

FACTS (JSON):
{$this->json($payload)}

Services you may describe (use these names EXACTLY, no others): {$this->json($services)}

Return ONLY JSON in this shape (omit a key if there are not enough facts for it):
{
 "theme": one of [{$themes}],
 "hero": {"headline": string (max 9 words), "subheadline": string (max 25 words), "cta_label": string (max 3 words)},
 "about": {"title": string, "body": string (max 90 words, plain paragraphs)},
 "services": {"title": string, "intro": string (max 25 words), "items": [{"name": string, "description": string (max 18 words, only restating the facts)}]}
}
P;
        try {
            return $this->ai->json($prompt, ['temperature' => 0.5]);
        } catch (\App\Services\Ai\AiException $e) {
            if ($only) throw $e;
            $this->copyError = $e->getMessage();
            return []; // first build still works: sections fall back to plain fact text
        }
    }

    private function json(mixed $v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string,mixed>|null content for one section type, or null when no facts support it */
    public function build(Project $p, Collection $facts, string $type, array $copy): ?array
    {
        $val = fn (string $k) => $facts->where('key', $k)->pluck('value')->values()->all();
        $name = $val('business_name')[0] ?? $p->name;
        $about = $val('about');

        return match ($type) {
            'hero' => [
                'business_name' => $name,
                'headline' => $copy['hero']['headline'] ?? $name,
                'subheadline' => $copy['hero']['subheadline'] ?? ($about[0] ?? ($val('category')[0] ?? $p->city)),
                'cta_label' => $copy['hero']['cta_label'] ?? 'Contact us',
                'image_source_id' => $this->images($p)->first()?->id,
            ],
            'about' => $about || isset($copy['about']['body']) ? [
                'title' => $copy['about']['title'] ?? 'About us',
                'body' => $copy['about']['body'] ?? implode("\n\n", $about),
            ] : null,
            'services' => $this->servicesSection($facts, $copy),
            'gallery' => ($imgs = $this->images($p))->count() > 1 ? [
                'title' => 'Gallery',
                'images' => $imgs->map(fn ($s) => ['source_id' => $s->id, 'alt' => $s->meta['alt'] ?? $name])->values()->all(),
            ] : null,
            'testimonials' => ($t = $facts->where('key', 'testimonial'))->isNotEmpty() ? [
                'title' => 'What customers say',
                'items' => $t->map(fn ($f) => ['quote' => $f->value, 'author' => $f->label ?: ''])->values()->all(),
            ] : null,
            'contact' => $this->contactSection($facts),
            default => null,
        };
    }

    private function servicesSection(Collection $facts, array $copy): ?array
    {
        $names = $facts->whereIn('key', ['service', 'price'])->pluck('label')->filter()
            ->unique(fn ($l) => mb_strtolower(trim($l)))->values();
        if ($names->isEmpty()) return null;

        $aiDesc = collect($copy['services']['items'] ?? [])->filter(fn ($i) => isset($i['name']))
            ->keyBy(fn ($i) => mb_strtolower(trim($i['name'])));

        $items = $names->map(function ($n) use ($facts, $aiDesc) {
            $k = mb_strtolower(trim($n));
            $svc = $facts->first(fn ($f) => $f->key === 'service' && mb_strtolower(trim((string) $f->label)) === $k);
            $price = $facts->first(fn ($f) => $f->key === 'price' && mb_strtolower(trim((string) $f->label)) === $k);
            return [
                'name' => $n,
                // Owner/source text wins; AI blurb only fills the gap.
                'description' => ($svc && trim($svc->value) !== '') ? $svc->value : ($aiDesc[$k]['description'] ?? ''),
                'price' => $price?->value ?? '',
            ];
        })->all();

        return ['title' => $copy['services']['title'] ?? 'Our services', 'intro' => $copy['services']['intro'] ?? '', 'items' => $items];
    }

    private function contactSection(Collection $facts): ?array
    {
        $v = fn (string $k) => $facts->where('key', $k)->pluck('value')->values()->all();
        $c = [
            'title' => 'Get in touch',
            'phones' => $v('phone'), 'emails' => $v('email'), 'whatsapp' => $v('whatsapp'),
            'address' => implode("\n", $v('address')), 'hours' => implode("\n", $v('hours')),
            'socials' => $facts->whereIn('key', ['social', 'website'])->map(fn ($f) => ['platform' => $f->label ?: 'Website', 'url' => $f->value])->values()->all(),
        ];
        $has = $c['phones'] || $c['emails'] || $c['whatsapp'] || $c['address'] || $c['hours'] || $c['socials'];
        return $has ? $c : null;
    }

    private function images(Project $p): Collection
    {
        return $p->sources()->where('type', 'image')->get()->filter(fn ($s) => ! ($s->meta['is_document'] ?? false))->values();
    }

    /** Text the AI wrote must not contain claims the facts do not support. */
    private function warningsFor(string $type, array $content, Collection $facts, Project $p): array
    {
        if (! in_array($type, self::AI_TYPES, true)) return [];
        $text = match ($type) {
            'hero' => ($content['headline'] ?? '').' '.($content['subheadline'] ?? ''),
            'about' => ($content['title'] ?? '').' '.($content['body'] ?? ''),
            'services' => ($content['intro'] ?? '').' '.collect($content['items'] ?? [])->pluck('description')->implode(' '),
        };
        $corpus = $facts->map(fn ($f) => $f->label.' '.$f->value)->implode(' ').' '.$p->name.' '.$p->city;
        return $this->guard->check($text, $corpus);
    }

    public function recheck(Section $s): void
    {
        $facts = $this->facts->effective($s->project);
        $s->update(['warnings' => $this->warningsFor($s->type, $s->content, $facts, $s->project)]);
    }
}
