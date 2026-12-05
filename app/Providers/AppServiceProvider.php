<?php

namespace App\Providers;

use App\Services\Ai\AiClient;
use App\Services\Ai\FakeAiClient;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiClient::class, function () {
            return config('services.ai.driver') === 'fake'
                ? new FakeAiClient
                : new GeminiClient((string) config('services.gemini.key'), (string) config('services.gemini.model'), (array) config('services.gemini.fallbacks'));
        });
    }

    public function boot(): void
    {
        //
    }
}
