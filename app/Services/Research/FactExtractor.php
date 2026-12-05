<?php

namespace App\Services\Research;

use App\Models\Business;
use App\Models\Fact;
use App\Models\Source;
use App\Services\Ai\AiClient;
use Illuminate\Support\Collection;

/**
 * Asks the model for atomic facts, each tied to a source and a verbatim quote,
 * then checks the quote really is in that source. A fact whose quote can't be found
 * is kept but flagged and never auto-confirmed: the model may have made it up.
 */
class FactExtractor
{
    public const KEYS = ['category', 'tagline', 'description', 'phone', 'whatsapp', 'email', 'address', 'opening_hours',
        'service', 'price', 'website', 'founded_year', 'highlight', 'review'];

    private const MAX_CHARS_PER_SOURCE = 12000;

    public function __construct(private AiClient $ai) {}

    /** @param Collection<int, Source> $sources */
    public function extract(Business $business, Collection $sources): int
    {
        $sources = $sources->filter(fn (Source $s) => $s->status === 'ok' && trim((string) $s->content) !== '');
        if ($sources->isEmpty()) {
            return 0;
        }

        $blocks = [];
        $context = [];
        foreach ($sources as $s) {
            $text = mb_substr((string) $s->content, 0, self::MAX_CHARS_PER_SOURCE);
            $context[$s->id] = $text;
            $blocks[] = "=== SOURCE {$s->id} | type: {$s->type} | {$s->label}".($s->url ? " | {$s->url}" : '')." ===\n{$text}";
        }

        $keys = implode(', ', self::KEYS);
        $system = <<<TXT
        You extract facts about ONE small business for its website. Golden rule: never invent facts.
        - Only output a fact if it is written in a source. Copy the exact supporting text into "evidence" (max 200 characters, verbatim, same spelling and digits).
        - Use only these keys: {$keys}.
        - One fact per item: each service, product, price or opening-hours line is its own fact.
        - "price" values look like "Item name: ₹amount" exactly as written (keep the unit, e.g. per kg).
        - "description" = what the business is/does in the source's own words (one or two sentences). "highlight" = a concrete differentiator stated in a source (e.g. "home delivery", "since 1998"). "review" = a short customer quote with the reviewer's first name if shown.
        - If a source clearly talks about a DIFFERENT business (other city, other name), ignore it.
        - "address" must be a street-level address (shop/building, road or area). A city name on its own is NOT an address. The "City:" line typed by the owner is not an address.
        - Do not output the business name. Do not guess missing values, area codes, hours or prices. Do not merge two different phone numbers.
        - Text starting with "Photo:" describes an image; do not turn it into facts.
        Return JSON: {"facts": [{"key": "...", "value": "...", "source_id": 0, "evidence": "..."}]}
        TXT;

        $prompt = "Business: {$business->name}".($business->city ? " ({$business->city})" : '')."\n\n".implode("\n\n", $blocks);

        $out = $this->ai->json('extract_facts', $system, $prompt, ['sources' => $context]);

        $count = 0;
        foreach ($out['facts'] ?? [] as $f) {
            $key = (string) ($f['key'] ?? '');
            $value = trim((string) ($f['value'] ?? ''));
            $sourceId = (int) ($f['source_id'] ?? 0);
            $evidence = trim((string) ($f['evidence'] ?? ''));
            if (! in_array($key, self::KEYS, true) || $value === '' || ! isset($context[$sourceId])) {
                continue;
            }
            if ($this->isDuplicate($business, $key, $value)) {
                continue;
            }

            $source = $sources->firstWhere('id', $sourceId);
            $verified = $evidence !== '' && self::quoteIsIn($evidence, $context[$sourceId]);
            $trusted = in_array($source->type, ['owner_input', 'owner_answer', 'file'], true);

            Fact::create([
                'business_id' => $business->id,
                'key' => $key,
                'value' => mb_substr($value, 0, 2000),
                'evidence' => mb_substr($evidence, 0, 500),
                'source_id' => $sourceId,
                'verified_quote' => $verified,
                // The owner's own words and files are trusted once the quote checks out; web facts need a click.
                'status' => ($verified && $trusted) ? 'confirmed' : 'pending',
            ]);
            $count++;
        }

        return $count;
    }

    public static function normalize(string $s): string
    {
        $s = mb_strtolower($s);
        $s = str_replace(['₹', 'rs.', 'rs '], ['', '', ''], $s);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', $s);
    }

    public static function quoteIsIn(string $quote, string $source): bool
    {
        $q = self::normalize($quote);
        if ($q === '') {
            return false;
        }
        $src = self::normalize($source);
        if (str_contains($src, $q)) {
            return true;
        }
        // Allow the model to have trimmed an ellipsis in the middle: every long chunk must still be present.
        $chunks = array_filter(preg_split('/\.\.\.|…/u', $quote), fn ($c) => mb_strlen(self::normalize($c)) >= 8);

        return count($chunks) > 1 && collect($chunks)->every(fn ($c) => str_contains($src, self::normalize($c)));
    }

    private function isDuplicate(Business $business, string $key, string $value): bool
    {
        $norm = self::normalizeValue($key, $value);

        return $business->facts()->where('key', $key)->get()
            ->contains(fn (Fact $f) => self::normalizeValue($key, $f->value) === $norm);
    }

    /** How two values are compared when looking for duplicates and conflicts. */
    public static function normalizeValue(string $key, string $value): string
    {
        if (in_array($key, ['phone', 'whatsapp'], true)) {
            $digits = preg_replace('/\D/', '', $value);

            return substr($digits, -10);           // +91 98200 12345 == 09820012345 == 9820012345
        }
        if ($key === 'email' || $key === 'website') {
            return rtrim(preg_replace('#^https?://(www\.)?#', '', mb_strtolower(trim($value))), '/');
        }

        return self::normalize($value);
    }
}
