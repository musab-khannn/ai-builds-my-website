<?php

namespace App\Services\Research;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Downloads a public page and turns it into plain text.
 * Detects pages we are not allowed / able to read (login walls, bot blocks, JS-only apps)
 * so the app can ask the owner instead of guessing.
 */
class LinkFetcher
{
    /** Sites that almost always block anonymous scraping. We still try, but expect a wall. */
    private const WALLED = ['instagram.com', 'facebook.com', 'fb.com', 'linkedin.com', 'x.com', 'twitter.com', 'tiktok.com', 'threads.net'];

    /** Google Maps / Business pages are rendered by JavaScript; a plain fetch returns nothing useful. */
    private const GOOGLE_MAPS = ['maps.google.', 'google.com/maps', 'goo.gl/maps', 'maps.app.goo.gl', 'g.page', 'business.google.com', 'share.google'];

    /**
     * @return array{status:string, reason:?string, text:string, final_url:string}
     */
    public function fetch(string $url): array
    {
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }
        if (! $this->isPublicHttpUrl($url)) {
            return $this->result('failed', 'Not a public web address', '', $url);
        }

        if ($this->isGoogleMaps($url)) {
            return $this->googleMaps($url);
        }

        try {
            $res = Http::timeout(15)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126 Safari/537.36 AIBuildsMyWebsite/1.0',
                    'Accept-Language' => 'en-IN,en;q=0.9',
                ])
                ->withOptions(['allow_redirects' => ['max' => 5, 'track_redirects' => true]])
                ->get($url);
        } catch (Throwable $e) {
            return $this->result('failed', 'Could not connect ('.class_basename($e).')', '', $url);
        }

        $finalUrl = last($res->header('X-Guzzle-Redirect-History') ? explode(', ', $res->header('X-Guzzle-Redirect-History')) : [$url]);

        if (in_array($res->status(), [401, 403, 429, 999], true)) {
            return $this->result('blocked', 'The site refused automated reading (HTTP '.$res->status().')', '', $finalUrl);
        }
        if (! $res->successful()) {
            return $this->result('failed', 'Page returned HTTP '.$res->status(), '', $finalUrl);
        }

        $text = $this->htmlToText((string) $res->body());
        $host = strtolower(parse_url($finalUrl, PHP_URL_HOST) ?? '');
        $walled = collect(self::WALLED)->contains(fn ($d) => str_ends_with($host, $d));
        $looksLikeLogin = preg_match('/\b(log ?in|sign ?up|create an account|captcha|verify you are human)\b/i', mb_substr($text, 0, 1500));

        if (mb_strlen($text) < 200 || ($walled && $looksLikeLogin && mb_strlen($text) < 3000)) {
            return $this->result('blocked', $walled
                ? 'This social site shows a login wall to automated readers'
                : 'The page has almost no readable text (probably built with JavaScript)', $text, $finalUrl);
        }

        return $this->result('ok', null, mb_substr($text, 0, 20000), $finalUrl);
    }

    public function isGoogleMaps(string $url): bool
    {
        return collect(self::GOOGLE_MAPS)->contains(fn ($p) => str_contains(strtolower($url), $p));
    }

    /** Pull whatever the URL itself tells us (place name, coordinates); the page body is JS-only. */
    private function googleMaps(string $url): array
    {
        $decoded = urldecode($url);
        $bits = [];
        if (preg_match('#/place/([^/@?]+)#', $decoded, $m)) {
            $bits[] = 'Place name in the link: '.str_replace('+', ' ', $m[1]);
        }
        if (preg_match('#@(-?\d+\.\d+),(-?\d+\.\d+)#', $decoded, $m)) {
            $bits[] = "Map coordinates in the link: {$m[1]}, {$m[2]}";
        }

        return $this->result('blocked', 'Google Maps pages cannot be read directly; the listing is looked up with web search instead', implode("\n", $bits), $url);
    }

    public function htmlToText(string $html): string
    {
        $extra = [];

        // Structured data (schema.org LocalBusiness) is the most reliable part of a business page.
        if (preg_match_all('#<script[^>]+application/ld\+json[^>]*>(.*?)</script>#is', $html, $m)) {
            foreach ($m[1] as $json) {
                $json = trim($json);
                if (strlen($json) < 8000) {
                    $extra[] = 'Structured data: '.$json;
                }
            }
        }
        foreach (['description', 'og:title', 'og:description'] as $meta) {
            if (preg_match('#<meta[^>]+(?:name|property)=["\']'.preg_quote($meta, '#').'["\'][^>]+content=["\']([^"\']+)#i', $html, $m)) {
                $extra[] = ucfirst($meta).': '.html_entity_decode($m[1]);
            }
        }
        if (preg_match('#<title>(.*?)</title>#is', $html, $m)) {
            array_unshift($extra, 'Page title: '.trim(html_entity_decode($m[1])));
        }

        $html = preg_replace('#<(script|style|noscript|svg|iframe)[^>]*>.*?</\1>#is', ' ', $html);
        $html = preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr)[^>]*>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text);
        $text = preg_replace("/\n\s*\n+/", "\n", $text);

        return trim(implode("\n", $extra)."\n".trim($text));
    }

    private function isPublicHttpUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! $host) {
            return false;
        }
        // Basic SSRF guard: don't let the server fetch localhost / private network addresses.
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if ($ip === $host && ! filter_var($host, FILTER_VALIDATE_IP)) {
            return true; // could not resolve here; let the HTTP call fail naturally
        }

        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    private function result(string $status, ?string $reason, string $text, string $url): array
    {
        return ['status' => $status, 'reason' => $reason, 'text' => $text, 'final_url' => $url];
    }
}
