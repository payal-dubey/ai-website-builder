<?php

namespace App\Services\Ingest;

use App\Services\Ai\GeminiClient;

/** Uses Gemini with Google Search grounding to find which real businesses match a name + city. */
class WebSearcher
{
    public function __construct(private GeminiClient $ai) {}

    /**
     * @return array{candidates:array<int,array>, sources:array<int,array>}
     */
    public function findCandidates(string $name, string $city, array $hintUrls = []): array
    {
        $hints = $hintUrls ? 'The owner also gave these links (use them to disambiguate): '.implode(', ', $hintUrls).".\n" : '';
        $prompt = <<<P
Use web search to find real businesses called "{$name}" located in or near "{$city}".
{$hints}
Rules:
- Different branches, or different businesses that share the same name, are SEPARATE candidates.
- Only report facts that appear in search results. Use null when something is not found. Never guess or infer a phone number, address or email.
- Maximum 5 candidates, best match first.

Reply with ONLY JSON:
{"candidates":[{"name":string,"category":string|null,"address":string|null,"phone":string|null,"email":string|null,"website":string|null,"summary":string|null,"source_urls":[string]}]}
P;
        $r = $this->ai->json($prompt, ['search' => true, 'temperature' => 0]);
        $cands = collect($r['candidates'] ?? [])->filter(fn ($c) => is_array($c) && filled($c['name'] ?? null))
            ->map(fn ($c) => [
                'name' => (string) $c['name'],
                'category' => $c['category'] ?? null,
                'address' => $c['address'] ?? null,
                'phone' => $c['phone'] ?? null,
                'email' => $c['email'] ?? null,
                'website' => $c['website'] ?? null,
                'summary' => $c['summary'] ?? null,
                'source_urls' => array_values(array_filter((array) ($c['source_urls'] ?? []), 'is_string')),
            ])->take(5)->values()->all();

        return ['candidates' => $cands, 'sources' => $r['_sources'] ?? []];
    }
}
