<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around Google's Gemini REST API (free key from aistudio.google.com).
 * The key is read from the environment only; it is never stored in the repo or the database.
 */
class GeminiClient
{
    public function configured(): bool
    {
        return filled(config('services.gemini.key'));
    }

    /**
     * @param array{system?:string, images?:array<int,array{mime:string,data:string}>, search?:bool, temperature?:float, json?:bool} $opts
     * @return array{text:string, sources:array<int,array{uri:string,title:string}>}
     */
    public function generate(string $prompt, array $opts = []): array
    {
        if (! $this->configured()) {
            throw new AiException('GEMINI_API_KEY is not set. Add a free key to your .env file (see README).');
        }

        $parts = [['text' => $prompt]];
        foreach ($opts['images'] ?? [] as $img) {
            $parts[] = ['inline_data' => ['mime_type' => $img['mime'], 'data' => $img['data']]];
        }

        $body = [
            'contents' => [['role' => 'user', 'parts' => $parts]],
            'generationConfig' => ['temperature' => $opts['temperature'] ?? 0.2],
        ];
        if (! empty($opts['system'])) {
            $body['systemInstruction'] = ['parts' => [['text' => $opts['system']]]];
        }
        if (! empty($opts['search'])) {
            // Google Search grounding cannot be combined with JSON mode, so the caller parses the text.
            $body['tools'] = [['google_search' => new \stdClass()]];
        } elseif (! empty($opts['json'])) {
            $body['generationConfig']['responseMimeType'] = 'application/json';
        }

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.config('services.gemini.model').':generateContent';

        $res = null;
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $res = Http::withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                ->timeout(120)->acceptJson()->post($url, $body);
            if (! in_array($res->status(), [429, 500, 502, 503, 504], true)) break;
            if ($attempt < 3) sleep($attempt * 3);
        }

        if ($res->failed()) {
            $msg = $res->json('error.message') ?? ('HTTP '.$res->status());
            if ($res->status() === 429) $msg = 'Gemini rate limit reached (free tier). Wait a minute and retry. '.$msg;
            throw new AiException('Gemini request failed: '.$msg);
        }

        $cand = $res->json('candidates.0');
        $text = collect($cand['content']['parts'] ?? [])->pluck('text')->filter()->implode("\n");
        if ($text === '') {
            throw new AiException('Gemini returned no text ('.($cand['finishReason'] ?? 'blocked').').');
        }

        $sources = collect($cand['groundingMetadata']['groundingChunks'] ?? [])
            ->map(fn ($c) => ['uri' => $c['web']['uri'] ?? null, 'title' => $c['web']['title'] ?? ''])
            ->filter(fn ($s) => $s['uri'])->unique('uri')->values()->all();

        return ['text' => $text, 'sources' => $sources];
    }

    /** Like generate() but returns decoded JSON. */
    public function json(string $prompt, array $opts = []): array
    {
        $opts['json'] = ! ($opts['search'] ?? false);
        $out = $this->generate($prompt, $opts);
        $data = self::decodeJson($out['text']);
        if ($data === null) {
            throw new AiException('The AI response was not valid JSON. Please retry.');
        }
        $data['_sources'] = $out['sources'];
        return $data;
    }

    public static function decodeJson(string $text): ?array
    {
        $text = trim(preg_replace('/^```(?:json)?|```$/mi', '', trim($text)));
        $d = json_decode($text, true);
        if (is_array($d)) return $d;
        $s = strpos($text, '{'); $e = strrpos($text, '}');
        if ($s !== false && $e > $s) {
            $d = json_decode(substr($text, $s, $e - $s + 1), true);
            if (is_array($d)) return $d;
        }
        return null;
    }
}
