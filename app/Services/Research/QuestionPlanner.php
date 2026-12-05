<?php

namespace App\Services\Research;

use App\Models\Business;
use App\Models\Fact;
use App\Models\Question;

/**
 * Golden rule: when unsure, ask. This turns the research results into questions:
 *  - conflict: two sources disagree (e.g. two phone numbers)
 *  - missing: something a website needs was not found anywhere
 *  - blocked_source: a link we could not read (Instagram login wall ...)
 */
class QuestionPlanner
{
    /** For these, several values can all be true (a shop can have two numbers), so the owner can tick more than one. */
    private const MULTI_OK = ['phone', 'whatsapp', 'email'];

    public function plan(Business $business): void
    {
        $this->conflicts($business);
        $this->blockedSources($business);
        $this->missing($business);
    }

    public function conflicts(Business $business): void
    {
        foreach (Fact::SINGLE_VALUED as $key) {
            $facts = $business->facts()->where('key', $key)->whereIn('status', ['pending', 'confirmed', 'conflict'])->with('source')->get();
            $groups = $facts->groupBy(fn (Fact $f) => FactExtractor::normalizeValue($key, $f->value));
            if ($groups->count() < 2) {
                continue;
            }
            // One source listing two numbers/emails is a shop with two numbers, not a disagreement.
            if (in_array($key, self::MULTI_OK, true) && $facts->pluck('source_id')->unique()->count() === 1) {
                continue;
            }
            // The owner already settled this key and nothing new has turned up since.
            $settled = $business->questions()->where('kind', 'conflict')->where('fact_key', $key)->where('status', 'answered')->exists();
            if ($settled && ! $facts->whereIn('status', ['pending', 'conflict'])->count()) {
                continue;
            }
            // Already asked about this key and still open? Just make sure new facts join the group.
            $existing = $business->questions()->where('kind', 'conflict')->where('fact_key', $key)->where('status', 'open')->first();

            $options = [];
            foreach ($groups as $group) {
                $first = $group->first();
                $from = $group->map(fn (Fact $f) => $f->source?->label ?? 'unknown source')->unique()->implode('; ');
                $options[] = ['value' => (string) $first->id, 'label' => $first->value, 'hint' => 'Found in: '.$from];
                foreach ($group as $f) {
                    $f->update(['status' => 'conflict', 'conflict_group' => $key]);
                }
            }

            $label = strtolower((new Fact(['key' => $key]))->label());
            $multi = in_array($key, self::MULTI_OK, true);
            $payload = [
                'business_id' => $business->id,
                'kind' => 'conflict',
                'fact_key' => $key,
                'conflict_group' => $key,
                'question' => "Your sources disagree about the {$label}. ".($multi ? 'Which ones should customers see? (tick all that are correct)' : 'Which one is correct?'),
                'options' => ['multi' => $multi, 'choices' => $options],
            ];
            $existing ? $existing->update($payload) : Question::create($payload);
        }
    }

    private function blockedSources(Business $business): void
    {
        foreach ($business->sources()->where('status', 'blocked')->get() as $s) {
            if ($s->type === 'google_business' && config('services.ai.web_search')) {
                continue; // covered by the web search step
            }
            if ($business->questions()->where('kind', 'blocked_source')->where('fact_key', 'source:'.$s->id)->exists()) {
                continue;
            }
            Question::create([
                'business_id' => $business->id,
                'kind' => 'blocked_source',
                'fact_key' => 'source:'.$s->id,
                'question' => "We couldn't read {$s->url} ({$s->status_reason}). If that page has useful details (bio, address, phone, menu, prices), paste them here - or skip.",
            ]);
        }
    }

    public function missing(Business $business): void
    {
        $have = fn (array $keys) => $business->facts()->whereIn('key', $keys)->whereIn('status', ['pending', 'confirmed', 'conflict'])->exists();

        $needs = [
            'contact' => [! $have(['phone', 'whatsapp', 'email']), 'We could not find any phone number, WhatsApp or email. How should customers contact you?'],
            'address' => [! $have(['address']), 'We could not find your address. Where are you located? (type "online only" if you have no shop)'],
            'service' => [! $have(['service', 'price']), 'We could not find what you sell or offer. List your main products or services, one per line.'],
            'description' => [! $have(['description']), 'In one or two sentences, what is your business about? (optional, but it makes the website much better)'],
        ];

        foreach ($needs as $key => [$isMissing, $text]) {
            $q = $business->questions()->where('kind', 'missing')->where('fact_key', $key)->first();
            if ($isMissing && ! $q) {
                Question::create(['business_id' => $business->id, 'kind' => 'missing', 'fact_key' => $key, 'question' => $text]);
            } elseif (! $isMissing && $q && $q->status === 'open') {
                $q->delete(); // found it after all (e.g. after an identity answer)
            }
        }
    }
}
