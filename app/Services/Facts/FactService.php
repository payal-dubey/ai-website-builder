<?php

namespace App\Services\Facts;

use App\Models\Fact;
use App\Models\Project;
use Illuminate\Support\Collection;

class FactService
{
    /** Add a fact unless an equivalent one already exists. */
    public function add(Project $p, string $key, ?string $label, string $value, ?string $quote, ?int $sourceId, string $origin = 'ai', string $status = 'pending'): ?Fact
    {
        $value = trim($value);
        if ($value === '' && $key !== 'service') return null;
        if (! in_array($key, FactCatalog::keys(), true)) return null;

        $norm = FactCatalog::normalize($key, $value);
        $existing = $p->facts()->where('key', $key)->get()->first(function (Fact $f) use ($key, $label, $norm) {
            return FactCatalog::groupKey($key, $f->label) === FactCatalog::groupKey($key, $label)
                && FactCatalog::normalize($key, $f->value) === $norm;
        });

        if ($existing) {
            // Re-finding a rejected fact from a new source does not resurrect it; an owner-typed value does.
            if ($origin === 'user') $existing->update(['status' => 'confirmed', 'origin' => 'user']);
            return $existing;
        }

        return $p->facts()->create([
            'source_id' => $sourceId, 'key' => $key, 'label' => $label, 'value' => $value,
            'quote' => $quote, 'origin' => $origin, 'status' => $status,
        ]);
    }

    /** Facts that are live (not rejected, not awaiting verification). */
    public function active(Project $p): Collection
    {
        return $p->facts()->with('source')->whereIn('status', ['pending', 'confirmed'])->get();
    }

    /**
     * Groups of facts that disagree (e.g. two different phone numbers) and that the owner has not settled.
     * A group is settled when the owner confirmed every value ("keep both") or rejected all but one.
     * @return array<int,array{key:string,label:?string,title:string,facts:Collection}>
     */
    public function conflicts(Project $p): array
    {
        $out = [];
        $groups = $this->active($p)->filter(fn (Fact $f) => FactCatalog::checksConflicts($f->key))
            ->groupBy(fn (Fact $f) => FactCatalog::groupKey($f->key, $f->label));

        foreach ($groups as $facts) {
            $distinct = $facts->map(fn (Fact $f) => FactCatalog::normalize($f->key, $f->value))->unique();
            if ($distinct->count() < 2) continue;
            if ($facts->every(fn (Fact $f) => $f->status === 'confirmed')) continue;
            $first = $facts->first();
            $out[] = [
                'key' => $first->key, 'label' => $first->label,
                'title' => FactCatalog::title($first->key).($first->label ? ': '.$first->label : ''),
                'facts' => $facts->values(),
            ];
        }
        return $out;
    }

    /** Facts safe to put on the website: confirmed, or pending and uncontested. */
    public function effective(Project $p): Collection
    {
        $conflicted = collect($this->conflicts($p))->flatMap(fn ($g) => $g['facts']->pluck('id'))->all();
        return $this->active($p)->filter(fn (Fact $f) => $f->status === 'confirmed' || ! in_array($f->id, $conflicted, true))->values();
    }

    /** @return array<string,array{question:string,multi:bool}> keyed by fact key */
    public function missing(Project $p): array
    {
        $have = $this->effective($p)->pluck('key')->unique()->all();
        $skipped = $p->skipped_keys ?? [];
        $out = [];
        foreach (FactCatalog::QUESTIONS as $key => [$q, $multi]) {
            if (in_array($key, $have, true) || in_array($key, $skipped, true)) continue;
            $out[$key] = ['question' => $q, 'multi' => $multi];
        }
        return $out;
    }

    /** What still blocks generation. Empty array = ready. */
    public function blockers(Project $p): array
    {
        $b = [];
        if ($p->candidates && $p->selected_candidate === null) {
            $b[] = 'Tell us which business from the web search is yours (or "none of these").';
        }
        if ($n = count($this->conflicts($p))) {
            $b[] = "$n conflicting detail".($n > 1 ? 's' : '').' to resolve.';
        }
        $eff = $this->effective($p);
        if ($eff->where('key', 'business_name')->isEmpty()) $b[] = 'A business name is required.';
        if ($eff->whereIn('key', ['phone', 'email', 'address', 'whatsapp'])->isEmpty()) {
            $b[] = 'Add at least one way for customers to reach the business (phone, email or address).';
        }
        return $b;
    }
}
