<?php

namespace App\Services\Research;

use App\Models\Business;
use App\Models\Question;
use App\Models\Source;
use App\Services\Ai\AiClient;

/**
 * Searches the web for the business and handles "several businesses share this name".
 * Each candidate becomes its own source. If we can't tell which one is the owner's,
 * the candidates stay on hold and the owner is asked to pick.
 */
class IdentityResolver
{
    public function __construct(private AiClient $ai, private WebSearch $web) {}

    public function resolve(Business $business): void
    {
        $hints = array_filter([
            $business->google_business_url ? 'Google listing link: '.$business->google_business_url : null,
            $business->social_links ? 'Social profiles: '.implode(', ', $business->social_links) : null,
            $business->other_links ? 'Other links: '.implode(', ', $business->other_links) : null,
            $business->owner_notes ? 'Owner notes: '.mb_substr($business->owner_notes, 0, 500) : null,
        ]);
        $hintText = $hints ? implode("\n", $hints) : 'none';
        $where = $business->city ? " in or near {$business->city}" : '';

        $search = $this->web->find($business->name, $business->city, $hintText);

        if (trim($search['text']) === '') {
            // Search engines rate-limit or challenge automated clients. Say so instead of failing silently.
            Source::create(['business_id' => $business->id, 'type' => 'web_search', 'label' => 'Web search ('.$search['engine'].')',
                'status' => 'failed', 'status_reason' => 'No results (search engines may be rate-limiting automated searches - try "Re-run research" in a few minutes)']);

            return;
        }

        $sourcesList = collect($search['sources'])->take(8)->map(fn ($s) => "- {$s['title']}: {$s['url']}")->implode("\n");

        $out = $this->ai->json('identify_candidates',
            'You split web search notes into distinct businesses. Never add information that is not in the notes.',
            <<<TXT
            The owner says their business is "{$business->name}"{$where}.
            Owner-provided hints:
            {$hintText}

            Web search notes:
            {$search['text']}

            Split the notes into the distinct businesses they describe. For each candidate return:
            Notes may come from map listings and web search snippets. Branches of one chain at different addresses are different candidates.
            Ignore results that are clearly not this business (directories listing many shops, news, unrelated companies). At most 6 candidates.
            - "label": short name + area + what it does, e.g. "Sharma Sweets - Andheri West (sweet shop)"
            - "details": every detail the notes give about THIS business only, copied as written (address, phones, hours, services, rating...)
            - "matches_owner_hints": true only if a hint (same phone, same Google link/place, same social handle, same street) clearly points to this candidate
            Return JSON: {"candidates": [{"label": "...", "details": "...", "matches_owner_hints": false}]}
            TXT,
            ['search' => $search]
        );

        $candidates = array_values(array_filter($out['candidates'] ?? [], fn ($c) => trim($c['details'] ?? '') !== ''));
        if (! $candidates) {
            // Keep the raw notes visible to the owner even if nothing matched.
            Source::create(['business_id' => $business->id, 'type' => 'web_search', 'label' => 'Web search ('.$search['engine'].')',
                'status' => 'ignored', 'status_reason' => 'No result clearly about this business', 'content' => $search['text']]);

            return;
        }

        $matching = array_keys(array_filter($candidates, fn ($c) => ! empty($c['matches_owner_hints'])));
        $clear = count($candidates) === 1 || count($matching) === 1;

        $sourceIds = [];
        foreach ($candidates as $i => $c) {
            $isChosen = count($candidates) === 1 || (count($matching) === 1 && $matching[0] === $i);
            $src = Source::create([
                'business_id' => $business->id,
                'type' => 'web_search',
                'label' => 'Web search: '.mb_substr($c['label'] ?? 'Candidate '.($i + 1), 0, 200),
                'status' => $clear ? ($isChosen ? 'ok' : 'ignored') : 'on_hold',
                'status_reason' => $clear
                    ? ($isChosen ? (count($candidates) === 1 ? null : 'Matched the owner\'s hints') : 'A different business with the same name')
                    : 'Several businesses share this name - waiting for the owner to pick',
                'content' => trim($c['details'])."\n\nSearch engine: {$search['engine']}\nSearch result links:\n".$sourcesList,
            ]);
            $sourceIds[] = ['id' => $src->id, 'label' => $c['label'] ?? 'Candidate '.($i + 1), 'details' => mb_substr($c['details'], 0, 400)];
        }

        if (! $clear) {
            Question::create([
                'business_id' => $business->id,
                'kind' => 'identity',
                'question' => 'We found '.count($candidates)." businesses called \"{$business->name}\". Which one is yours?",
                'options' => array_merge(
                    array_map(fn ($s) => ['value' => (string) $s['id'], 'label' => $s['label'], 'hint' => $s['details']], $sourceIds),
                    [['value' => 'none', 'label' => 'None of these', 'hint' => 'Don\'t use anything from web search']]
                ),
            ]);
        }
    }
}
