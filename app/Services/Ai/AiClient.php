<?php

namespace App\Services\Ai;

interface AiClient
{
    /**
     * Ask the model for a JSON answer.
     *
     * @param  string  $task     short task id (lets the offline fake answer deterministically)
     * @param  array   $context  structured data the prompt was built from (used by the fake)
     * @param  array   $images   list of ['mime' => ..., 'path' => absolute path]
     */
    public function json(string $task, string $system, string $prompt, array $context = [], array $images = []): array;

    /**
     * Search the web. Returns ['text' => summary written by the model, 'sources' => [['title' => .., 'url' => ..], ...]].
     */
    public function search(string $query): array;

    public function name(): string;
}
