<?php

namespace App\Services\Ingest;

use App\Models\Source;
use Illuminate\Support\Facades\Http;

/**
 * Fetches a public web page and reduces it to readable text + a few structured hints.
 * Social networks usually refuse bots; in that case the source is marked "blocked" (or "partial"
 * when only the public preview tags came back) and the UI asks the owner to paste the details.
 */
class UrlFetcher
{
    private const SOCIAL = ['facebook.com', 'instagram.com', 'linkedin.com', 'twitter.com', 'x.com', 'tiktok.com', 'threads.net', 'justdial.com', 'indiamart.com'];
    private const WALL = '/log in to (continue|see)|login to (continue|see)|sign up to see|create an account|enable javascript|are you a robot|captcha|verify you are human/i';

    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        return preg_match('#^https?://#i', $url) ? $url : 'https://'.$url;
    }

    public function fetch(Source $s): void
    {
        $url = self::normalizeUrl($s->url);
        $host = strtolower(preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)));
        $social = collect(self::SOCIAL)->contains(fn ($d) => $host === $d || str_ends_with($host, '.'.$d));
        $isMaps = str_contains($host, 'maps.app.goo.gl') || (str_contains($host, 'google.') && str_contains($url, '/maps')) || $host === 'goo.gl';

        try {
            [$status, $html, $finalUrl] = $this->get($url);
        } catch (\Throwable $e) {
            $s->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);
            return;
        }

        $doc = $this->parse($html);
        $text = $doc['text'];
        $meta = ['final_url' => $finalUrl, 'http' => $status, 'structured' => $doc['structured'], 'social' => $social];
        $walled = preg_match(self::WALL, $text) && mb_strlen($text) < 1500;

        if ($status >= 400) {
            $this->finish($s, 'blocked', $text, $meta, "The site refused automated access (HTTP $status).");
        } elseif ($social || $isMaps) {
            // Public preview tags are all we can legitimately rely on.
            $preview = trim(implode("\n", array_filter([$doc['og_title'], $doc['og_description']])));
            if ($preview === '' || $walled) {
                $this->finish($s, 'blocked', '', $meta, 'This site blocks automated reading and shows a login wall.');
            } else {
                $this->finish($s, 'partial', $preview."\n".implode("\n", $doc['contacts']), $meta, 'Only the public preview could be read; details may be missing.');
            }
        } elseif ($walled || mb_strlen($text) < 80) {
            $this->finish($s, 'blocked', $text, $meta, 'The page had almost no readable content (JavaScript-only or login wall).');
        } else {
            $this->finish($s, 'ok', $text, $meta, null);
        }
    }

    private function finish(Source $s, string $status, string $text, array $meta, ?string $error): void
    {
        $s->update(['status' => $status, 'text' => mb_substr($text, 0, 30000) ?: null, 'meta' => $meta, 'error' => $error]);
    }

    /** @return array{0:int,1:string,2:string} */
    private function get(string $url): array
    {
        for ($hop = 0; $hop < 5; $hop++) {
            $this->assertPublic($url);
            $res = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; SiteBuilderBot/1.0; owner-requested)',
                'Accept' => 'text/html,application/xhtml+xml',
                'Accept-Language' => 'en',
            ])->withOptions(['allow_redirects' => false])->timeout(15)->get($url);

            if (in_array($res->status(), [301, 302, 303, 307, 308], true) && $loc = $res->header('Location')) {
                $url = $this->absolute($loc, $url);
                continue;
            }
            return [$res->status(), mb_substr($res->body(), 0, 1_500_000), $url];
        }
        throw new \RuntimeException('Too many redirects.');
    }

    private function absolute(string $loc, string $base): string
    {
        if (preg_match('#^https?://#i', $loc)) return $loc;
        $p = parse_url($base);
        return $p['scheme'].'://'.$p['host'].(str_starts_with($loc, '/') ? $loc : '/'.$loc);
    }

    /** SSRF guard: only fetch public internet hosts. */
    private function assertPublic(string $url): void
    {
        $p = parse_url($url);
        if (! in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host'])) {
            throw new \RuntimeException('Not a valid http(s) URL.');
        }
        $ip = filter_var($p['host'], FILTER_VALIDATE_IP) ? $p['host'] : gethostbyname($p['host']);
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new \RuntimeException('That address is not a public website.');
        }
    }

    /** @return array{text:string,og_title:string,og_description:string,contacts:array,structured:array} */
    private function parse(string $html): array
    {
        $out = ['text' => '', 'og_title' => '', 'og_description' => '', 'contacts' => [], 'structured' => []];
        if (trim($html) === '') return $out;

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        $xp = new \DOMXPath($dom);

        foreach ($xp->query('//meta[@property or @name]') as $m) {
            $k = strtolower($m->getAttribute('property') ?: $m->getAttribute('name'));
            if ($k === 'og:title') $out['og_title'] = trim($m->getAttribute('content'));
            if (in_array($k, ['og:description', 'description'], true) && ! $out['og_description']) $out['og_description'] = trim($m->getAttribute('content'));
        }
        foreach ($xp->query('//a[starts-with(@href,"tel:") or starts-with(@href,"mailto:")]') as $a) {
            $h = trim($a->getAttribute('href'));
            $out['contacts'][] = str_starts_with($h, 'tel:') ? 'Phone: '.substr($h, 4) : 'Email: '.preg_replace('/\?.*/', '', substr($h, 7));
        }
        foreach ($xp->query('//script[@type="application/ld+json"]') as $j) {
            $d = json_decode(trim($j->textContent), true);
            foreach ($this->flattenLd($d) as $node) {
                if (isset($node['name']) || isset($node['telephone'])) {
                    $out['structured'][] = array_intersect_key($node, array_flip(['@type', 'name', 'telephone', 'email', 'address', 'openingHours', 'description', 'url', 'sameAs']));
                }
            }
        }
        foreach (iterator_to_array($xp->query('//script|//style|//noscript|//svg|//iframe|//template')) as $n) {
            $n->parentNode?->removeChild($n);
        }
        $text = trim(preg_replace('/\s+/', ' ', $dom->textContent ?? ''));

        $header = array_filter([$out['og_title'] ? 'Title: '.$out['og_title'] : '', $out['og_description'] ? 'Description: '.$out['og_description'] : '']);
        $out['text'] = trim(implode("\n", $header)."\n".implode("\n", array_unique($out['contacts']))."\n".$text);
        if ($out['structured']) {
            $out['text'] .= "\nStructured data: ".json_encode($out['structured'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return $out;
    }

    private function flattenLd(mixed $d): array
    {
        if (! is_array($d)) return [];
        if (isset($d['@graph'])) return $this->flattenLd($d['@graph']);
        if (array_is_list($d)) {
            $all = [];
            foreach ($d as $x) $all = array_merge($all, $this->flattenLd($x));
            return $all;
        }
        return [$d];
    }
}
