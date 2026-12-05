<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\Response;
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

    public function __construct(private string $apiKey, private string $model)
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

        $res = $this->call($body);
        $sources = [];
        foreach (data_get($res, 'candidates.0.groundingMetadata.groundingChunks', []) as $chunk) {
            if ($uri = data_get($chunk, 'web.uri')) {
                $sources[] = ['title' => data_get($chunk, 'web.title', $uri), 'url' => $uri];
            }
        }

        return ['text' => $this->extractText($res), 'sources' => $sources];
    }

    private function call(array $body): array
    {
        $attempt = 0;
        while (true) {
            $attempt++;
            /** @var Response $r */
            $r = Http::timeout(120)
                ->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->post(self::BASE.$this->model.':generateContent', $body);

            if ($r->successful()) {
                return $r->json();
            }
            // Free tier: back off on rate limits / overload and try again.
            if (in_array($r->status(), [429, 500, 503], true) && $attempt < 4) {
                sleep(2 ** $attempt);
                continue;
            }
            Log::warning('Gemini error', ['status' => $r->status(), 'body' => mb_substr($r->body(), 0, 500)]);
            throw new RuntimeException('Gemini request failed ('.$r->status().'): '.mb_substr(data_get($r->json(), 'error.message', $r->body()), 0, 300));
        }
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
