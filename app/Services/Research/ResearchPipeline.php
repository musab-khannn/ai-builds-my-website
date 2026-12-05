<?php

namespace App\Services\Research;

use App\Models\Business;
use App\Models\Fact;
use App\Models\Source;
use Illuminate\Support\Facades\DB;

/**
 * Step 2 of the flow: read everything the owner gave us + the web, and turn it into facts and questions.
 */
class ResearchPipeline
{
    public function __construct(
        private LinkFetcher $fetcher,
        private FileReader $files,
        private IdentityResolver $identity,
        private FactExtractor $extractor,
        private QuestionPlanner $planner,
    ) {}

    public function run(Business $business): array
    {
        set_time_limit(300);
        $log = [];

        // Start clean on a re-run (the owner's typed answers are rebuilt from the new questions).
        DB::transaction(function () use ($business) {
            $business->facts()->delete();
            $business->questions()->delete();
            $business->sources()->delete();
        });

        // 1. What the owner typed is a source too.
        Source::create([
            'business_id' => $business->id,
            'type' => 'owner_input',
            'label' => 'What the owner typed',
            'content' => trim("Business name: {$business->name}\nCity: {$business->city}\n{$business->owner_notes}"),
        ]);
        Fact::create(['business_id' => $business->id, 'key' => 'business_name', 'value' => $business->name, 'status' => 'confirmed',
            'evidence' => $business->name, 'verified_quote' => true, 'source_id' => $business->sources()->first()->id]);

        // 2. Files.
        foreach ($business->uploads as $upload) {
            $text = $this->files->read($upload);
            $upload->update(['extracted_text' => $text]);
            Source::create([
                'business_id' => $business->id, 'type' => 'file', 'label' => 'File: '.$upload->original_name,
                'upload_id' => $upload->id, 'content' => $text,
                'status' => trim($text) === '' ? 'failed' : 'ok',
                'status_reason' => trim($text) === '' ? 'No readable text in this file' : null,
            ]);
        }
        $log[] = $business->uploads->count().' file(s) read';

        // 3. Links.
        $links = [];
        foreach ($business->social_links ?? [] as $u) { $links[] = ['social', $u]; }
        if ($business->google_business_url) { $links[] = ['google_business', $business->google_business_url]; }
        foreach ($business->other_links ?? [] as $u) { $links[] = ['website', $u]; }

        foreach ($links as [$type, $url]) {
            $r = $this->fetcher->fetch($url);
            Source::create([
                'business_id' => $business->id, 'type' => $type, 'label' => $this->labelFor($type, $url), 'url' => $url,
                'status' => $r['status'], 'status_reason' => $r['reason'], 'content' => $r['text'],
            ]);
            // The owner gave us these links, so they are confirmed facts in their own right.
            if ($type !== 'google_business') {
                Fact::create(['business_id' => $business->id, 'key' => $type === 'social' ? 'social_profile' : 'website',
                    'value' => $url, 'status' => 'confirmed', 'evidence' => $url, 'verified_quote' => true,
                    'source_id' => $business->sources()->where('type', 'owner_input')->first()->id]);
            }
        }
        $log[] = count($links).' link(s) checked';

        // 4. Web search (handles same-name businesses).
        if (config('services.ai.web_search')) {
            $this->identity->resolve($business);
            $log[] = 'web search done';
        }

        // 5. Facts from every readable source.
        $n = $this->extractor->extract($business, $business->sources()->get());
        $log[] = "{$n} facts extracted";

        // 6. Questions for the owner.
        $this->planner->plan($business);

        $business->update(['status' => 'researched']);

        return $log;
    }

    private function labelFor(string $type, string $url): string
    {
        $host = preg_replace('/^www\./', '', (string) parse_url(preg_match('#^https?://#', $url) ? $url : 'https://'.$url, PHP_URL_HOST));

        return match ($type) {
            'google_business' => 'Google Business listing',
            'social' => 'Social: '.$host,
            default => 'Website: '.$host,
        };
    }
}
