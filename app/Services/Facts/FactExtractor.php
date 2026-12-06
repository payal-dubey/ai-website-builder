<?php

namespace App\Services\Facts;

use App\Models\Project;
use App\Models\Source;
use App\Services\Ai\GeminiClient;

/**
 * Pulls atomic facts out of source text. The model must quote the exact snippet each fact came from;
 * we then check the quote (and the digits/emails inside the value) really occur in that source.
 * Facts that fail the check are stored as "unverified" and never reach the website unless the owner confirms them.
 */
class FactExtractor
{
    public function __construct(private GeminiClient $ai, private FactService $facts) {}

    /** @param iterable<Source> $sources */
    public function extract(Project $p, iterable $sources, bool $ownerProvided = false): int
    {
        $sources = collect($sources)->filter(fn (Source $s) => filled($s->text) && in_array($s->status, ['ok', 'partial'], true))->values();
        if ($sources->isEmpty()) return 0;

        $added = 0;
        // Deterministic facts first: machine-readable data on the page needs no AI.
        foreach ($sources as $s) $added += $this->structured($p, $s, $ownerProvided);

        if (! $this->ai->configured()) return $added;

        $blocks = []; $budget = 60000;
        foreach ($sources as $s) {
            $t = mb_substr($s->text, 0, min(15000, $budget));
            $budget -= mb_strlen($t);
            $blocks[] = "=== SOURCE {$s->id} ({$s->type}: {$s->label}) ===\n{$t}";
            if ($budget <= 0) break;
        }
        $keys = collect(FactCatalog::KEYS)->map(fn ($v, $k) => "- $k: {$v[0]}")->implode("\n");

        $prompt = "Business the owner says they run: \"{$p->name}\" in {$p->city}.\n\nExtract facts about THIS business only from the sources below.\n\nALLOWED KEYS:\n{$keys}\n\n".
            "RULES:\n".
            "- Every fact needs source_id and a \"quote\": the exact words copied from that source (max 160 chars).\n".
            "- Copy values as written (prices with currency symbol, phone numbers as printed). Never infer, round, translate or complete anything.\n".
            "- If two sources give different values, output BOTH as separate facts. Do not pick a winner.\n".
            "- \"service\": label = name of the product/service, value = its description if the source gives one, else \"\".\n".
            "- \"price\": label = the item name exactly matching a service label where possible, value = the price text.\n".
            "- \"testimonial\": label = author as written, value = the review text. \"social\": label = platform, value = URL.\n".
            "- Ignore facts that clearly belong to a different business (other branch, competitor, directory ads).\n".
            "- If nothing is stated, output fewer facts. Empty list is fine.\n\n".
            "Return ONLY JSON: {\"facts\":[{\"key\":string,\"label\":string|null,\"value\":string,\"source_id\":number,\"quote\":string}]}\n\n".
            implode("\n\n", $blocks);

        $r = $this->ai->json($prompt, ['temperature' => 0]);
        $byId = $sources->keyBy('id');

        foreach ($r['facts'] ?? [] as $f) {
            if (! is_array($f) || ! isset($f['key'], $f['value'])) continue;
            $src = $byId[(int) ($f['source_id'] ?? 0)] ?? null;
            if (! $src) continue;
            $key = (string) $f['key'];
            $value = trim((string) $f['value']);
            $quote = trim((string) ($f['quote'] ?? ''));
            $ok = $this->verified($key, $value, $quote, $src->text);
            $status = ! $ok ? 'unverified' : 'pending';
            if ($this->facts->add($p, $key, $f['label'] ?? null, $value, $quote ?: null, $src->id, 'ai', $status)) $added++;
        }
        return $added;
    }

    /** Facts taken straight from JSON-LD / tel: / mailto: markup. */
    private function structured(Project $p, Source $s, bool $owner): int
    {
        $n = 0;
        $add = function (string $key, ?string $label, $value, string $quote) use ($p, $s, &$n, $owner) {
            if (! is_string($value) || trim($value) === '') return;
            if ($this->facts->add($p, $key, $label, $value, $quote, $s->id, 'ai', 'pending')) $n++;
        };
        foreach ($s->meta['structured'] ?? [] as $node) {
            $add('phone', null, $node['telephone'] ?? null, 'telephone: '.($node['telephone'] ?? ''));
            $add('email', null, $node['email'] ?? null, 'email: '.($node['email'] ?? ''));
            $addr = $node['address'] ?? null;
            if (is_array($addr)) {
                $addr = implode(', ', array_filter([$addr['streetAddress'] ?? null, $addr['addressLocality'] ?? null, $addr['addressRegion'] ?? null, $addr['postalCode'] ?? null]));
            }
            $add('address', null, $addr, 'address: '.$addr);
            $h = $node['openingHours'] ?? null;
            $add('hours', null, is_array($h) ? implode('; ', $h) : $h, 'openingHours');
        }
        foreach (explode("\n", (string) $s->text) as $line) {
            if (preg_match('/^Phone: (.+)$/', $line, $m)) $add('phone', null, $m[1], $line);
            if (preg_match('/^Email: (.+)$/', $line, $m)) $add('email', null, $m[1], $line);
        }
        return $n;
    }

    public function verified(string $key, string $value, string $quote, string $text): bool
    {
        $norm = fn (string $s) => preg_replace('/\s+/u', ' ', mb_strtolower(trim($s)));
        $hay = $norm($text);
        if ($quote === '' || ! str_contains($hay, $norm($quote))) return false;

        $digits = fn (string $s) => preg_replace('/\D/', '', $s);
        if (in_array($key, ['phone', 'whatsapp', 'price', 'established_year'], true)) {
            $d = $digits($value);
            if ($d !== '' && ! str_contains($digits($text), $d)) return false;
        }
        if ($key === 'email' && ! str_contains($hay, $norm($value))) return false;
        return true;
    }
}
