<?php

namespace App\Services\Site;

/**
 * Last line of defence for "never invent facts": scans AI-written text for things that are
 * easy to hallucinate (numbers, emails, URLs, superlatives, credentials) and reports any
 * that do not appear in the confirmed facts.
 */
class GroundingGuard
{
    private const BOASTS = ['award-winning', 'award winning', 'best', '#1', 'number one', 'no. 1', 'leading', 'top-rated', 'top rated', 'certified', 'guaranteed', 'guarantee', 'trusted by', 'years of experience', 'since '];

    /** @return array<int,string> human-readable warnings */
    public function check(string $text, string $corpus): array
    {
        $warn = [];
        $hay = mb_strtolower($corpus);
        $hayDigits = preg_replace('/\D/', '', $corpus);

        preg_match_all('/\d[\d,.]*/u', $text, $nums);
        foreach (array_unique($nums[0]) as $n) {
            $d = preg_replace('/\D/', '', $n);
            if ($d === '' || str_contains($hayDigits, $d)) continue;
            $warn[] = "The number “".rtrim($n, '.,')."” is not in your confirmed facts.";
        }

        preg_match_all('/[\w.+-]+@[\w-]+\.[\w.-]+/u', $text, $mails);
        foreach ($mails[0] as $m) {
            if (! str_contains($hay, mb_strtolower($m))) $warn[] = "The email “{$m}” is not in your confirmed facts.";
        }
        preg_match_all('#(?:https?://|www\.)[^\s)]+#iu', $text, $urls);
        foreach ($urls[0] as $u) {
            if (! str_contains($hay, mb_strtolower(preg_replace('#^https?://(www\.)?#i', '', $u)))) $warn[] = "The link “{$u}” is not in your confirmed facts.";
        }

        $low = mb_strtolower($text);
        foreach (self::BOASTS as $b) {
            if (preg_match('/(?<![\w])'.preg_quote($b, '/').'/u', $low) && ! str_contains($hay, $b)) {
                $warn[] = "The claim “".trim($b)."” is not backed by your facts. Edit it or confirm it.";
            }
        }
        return array_values(array_unique($warn));
    }
}
