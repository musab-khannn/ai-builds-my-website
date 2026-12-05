<?php

namespace App\Services\Research;

use App\Services\Ai\AiClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Web search with a free fallback.
 *  1. Gemini + Google Search grounding (best results, but the free tier often has no grounding quota).
 *  2. Fallback: OpenStreetMap Nominatim (official free API: real places with addresses - great for
 *     spotting several businesses with the same name) + DuckDuckGo's HTML results (titles, links, snippets).
 * The fallback returns raw snippets; the model then only organises them, it does not add to them.
 */
class WebSearch
{
    private const UA = 'AIBuildsMyWebsite/1.0 (Laravel demo; contact via GitHub musab-khannn)';

    public function __construct(private AiClient $ai) {}

    /** @return array{text:string, sources:array<int,array{title:string,url:string}>, engine:string} */
    public function find(string $name, ?string $city, string $hintText): array
    {
        $where = $city ? " in or near {$city}" : '';

        if (! Cache::get('gemini_grounding_unavailable')) {
            try {
                $r = $this->ai->search(
                    "Find the local business named \"{$name}\"{$where}. There may be several different businesses with this name - list each one separately. "
                    ."For each give: exact name, full address, phone numbers, website, opening hours, Google rating and what it sells or does. "
                    ."Only report what the search results say; write 'not found' for anything missing.\nOwner-provided hints:\n{$hintText}"
                );
                if (trim($r['text']) !== '') {
                    return $r + ['engine' => 'Gemini + Google Search'];
                }
            } catch (Throwable $e) {
                // No grounding quota on this key: remember for an hour and use the free engines.
                if (preg_match('/\((429|403|400)\)/', $e->getMessage())) {
                    Cache::put('gemini_grounding_unavailable', true, now()->addHour());
                }
                Log::info('Grounded search unavailable, using free search', ['error' => mb_substr($e->getMessage(), 0, 200)]);
            }
        }

        return $this->freeSearch($name, $city);
    }

    private function freeSearch(string $name, ?string $city): array
    {
        $lines = [];
        $sources = [];

        // OpenStreetMap: each match is a real, separate place.
        try {
            $places = Http::timeout(20)->withHeaders(['User-Agent' => self::UA])
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => trim($name.($city ? ', '.$city : '')), 'format' => 'jsonv2', 'limit' => 6, 'extratags' => 1,
                ])->json() ?? [];
            foreach ($places as $i => $p) {
                $tags = $p['extratags'] ?? [];
                $extra = collect(['phone' => $tags['phone'] ?? $tags['contact:phone'] ?? null, 'website' => $tags['website'] ?? $tags['contact:website'] ?? null,
                    'opening hours' => $tags['opening_hours'] ?? null, 'type' => ($p['type'] ?? null)])
                    ->filter()->map(fn ($v, $k) => "{$k}: {$v}")->implode('; ');
                $lines[] = 'Map place '.($i + 1).': '.($p['name'] ?? $name).' - address: '.$p['display_name'].($extra ? " ({$extra})" : '');
                $sources[] = ['title' => 'OpenStreetMap: '.mb_substr($p['display_name'], 0, 80), 'url' => 'https://www.openstreetmap.org/'.($p['osm_type'] ?? 'node').'/'.($p['osm_id'] ?? '')];
            }
        } catch (Throwable) {
            // keep going with the other engine
        }

        // DuckDuckGo HTML results.
        try {
            $res = Http::timeout(20)->asForm()
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126 Safari/537.36'])
                ->post('https://html.duckduckgo.com/html/', ['q' => "\"{$name}\" ".($city ?? '')]);
            if ($res->status() === 202 || str_contains($res->body(), 'anomaly')) {
                Log::info('DuckDuckGo is challenging automated requests; skipping it for now');
            }
            $html = $res->body();
            preg_match_all('#<a[^>]+class="result__a"[^>]+href="([^"]+)"[^>]*>(.*?)</a>.*?class="result__snippet"[^>]*>(.*?)</a>#s', $html, $m, PREG_SET_ORDER);
            foreach (array_slice($m, 0, 8) as $row) {
                $url = $row[1];
                if (preg_match('/uddg=([^&]+)/', $url, $u)) {
                    $url = urldecode($u[1]);
                }
                if (str_contains($url, 'duckduckgo.com/y.js')) {
                    continue; // ad
                }
                $title = trim(html_entity_decode(strip_tags($row[2])));
                $snippet = trim(html_entity_decode(strip_tags($row[3])));
                $lines[] = "Web result: {$title} ({$url}) - {$snippet}";
                $sources[] = ['title' => $title, 'url' => $url];
            }
        } catch (Throwable) {
            //
        }

        return ['text' => implode("\n", $lines), 'sources' => $sources, 'engine' => 'OpenStreetMap + DuckDuckGo (free)'];
    }
}
