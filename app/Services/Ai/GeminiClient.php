<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Thin wrapper over the Gemini REST API (no SDK, so the dependency list stays small).
 * The key is sent in a header, never in the URL, so it does not end up in logs.
 */
class GeminiClient implements AiClient
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

    public function __construct(private string $apiKey, private string $model, private array $fallbacks = [])
    {
        if ($apiKey === '') {
            throw new RuntimeException('GEMINI_API_KEY is empty. Add it to .env or set AI_DRIVER=fake.');
        }
    }

    public function name(): string
    {
        return 'Gemini ('.$this->model.')';
    }

    public function json(string $task, string $system, string $prompt, array $context = [], array $images = []): array
    {
        $parts = [['text' => $prompt]];
        foreach ($images as $img) {
            if (is_file($img['path']) && filesize($img['path']) < 15_000_000) {
                $parts[] = ['inline_data' => ['mime_type' => $img['mime'], 'data' => base64_encode(file_get_contents($img['path']))]];
            }
        }

        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => $parts]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature' => 0.2,
            ],
        ];

        $text = $this->extractText($this->call($body));

        return $this->decodeJson($text, $task);
    }

    public function search(string $query): array
    {
        $body = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $query]]]],
            'tools' => [['google_search' => (object) []]],
            'generationConfig' => ['temperature' => 0.1],
        ];

        $res = $this->call($body, false);
        $sources = [];
        foreach (data_get($res, 'candidates.0.groundingMetadata.groundingChunks', []) as $chunk) {
            if ($uri = data_get($chunk, 'web.uri')) {
                $sources[] = ['title' => data_get($chunk, 'web.title', $uri), 'url' => $uri];
            }
        }

        return ['text' => $this->extractText($res), 'sources' => $sources];
    }

    /**
     * Free-tier keys get a small *daily* request quota per model (e.g. 20/day). When one model's
     * daily quota is used up, move on to the next model in GEMINI_FALLBACK_MODELS and remember
     * the exhausted one for 12 hours. Grounded search only uses the main model.
     */
    private function call(array $body, bool $allowFallback = true): array
    {
        $models = $allowFallback ? array_values(array_unique(array_merge([$this->model], $this->fallbacks))) : [$this->model];
        $models = array_values(array_filter($models, fn ($m) => ! Cache::get('gemini_exhausted:'.$m))) ?: [$this->model];
        $lastError = null;

        foreach ($models as $model) {
            $attempt = 0;
            while (true) {
                $attempt++;
                /** @var Response $r */
                $r = Http::timeout(120)
                    ->withHeaders(['x-goog-api-key' => $this->apiKey])
                    ->post(self::BASE.$model.':generateContent', $body);

                if ($r->successful()) {
                    return $r->json();
                }
                $dailyQuotaGone = $r->status() === 429 && str_contains($r->body(), 'per day');
                $quotaGone = $r->status() === 429 && str_contains($r->body(), 'exceeded your current quota');
                // Per-minute limits and overload clear up quickly: back off and retry the same model.
                if (in_array($r->status(), [429, 500, 503], true) && $attempt < 4 && ! $quotaGone) {
                    sleep(2 ** $attempt);
                    continue;
                }
                Log::warning('Gemini error', ['model' => $model, 'status' => $r->status(), 'body' => mb_substr($r->body(), 0, 500)]);
                $lastError = 'Gemini request failed ('.$r->status().'): '.mb_substr(data_get($r->json(), 'error.message', $r->body()), 0, 300);
                if ($dailyQuotaGone && $allowFallback) {
                    Cache::put('gemini_exhausted:'.$model, true, now()->addHours(12));
                    break; // try the next model
                }
                throw new RuntimeException($lastError);
            }
        }

        throw new RuntimeException($lastError ?? 'Gemini request failed.');
    }

    private function extractText(array $res): string
    {
        $text = '';
        foreach (data_get($res, 'candidates.0.content.parts', []) as $p) {
            $text .= $p['text'] ?? '';
        }
        if ($text === '') {
            $reason = data_get($res, 'candidates.0.finishReason') ?? data_get($res, 'promptFeedback.blockReason', 'empty');
            throw new RuntimeException('Gemini returned no text (reason: '.$reason.').');
        }

        return $text;
    }

    private function decodeJson(string $text, string $task): array
    {
        $clean = trim($text);
        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $clean);
        $data = json_decode($clean, true);
        if (! is_array($data)) {
            throw new RuntimeException("Gemini returned invalid JSON for task {$task}.");
        }

        return $data;
    }
}
