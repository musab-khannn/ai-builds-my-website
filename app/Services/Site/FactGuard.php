<?php

namespace App\Services\Site;

use App\Services\Research\FactExtractor;
use Illuminate\Support\Collection;

/**
 * Checks AI-written copy against the confirmed facts. Catches the classic hallucinations:
 * numbers (prices, years, "500+ customers"), phone numbers, emails and puffery ("best in Mumbai", "award-winning")
 * that no fact supports.
 */
class FactGuard
{
    private const PUFFERY = ['best', 'no. 1', 'no.1', '#1', 'number one', 'award', 'leading', 'top-rated', 'top rated', 'guaranteed', 'certified', 'famous', 'renowned', 'trusted by', 'years of experience', 'happy customers', 'cheapest', 'lowest price'];

    /** @return string[] warnings */
    public function check(array $content, Collection $facts): array
    {
        $text = $this->flatten($content);
        if ($text === '') {
            return [];
        }
        $factText = mb_strtolower($facts->pluck('value')->implode(' | '));
        $factDigits = $facts->map(fn ($f) => preg_replace('/\D/', '', $f->value))->implode('|');
        $warnings = [];

        // Numbers: every number with 2+ digits must appear in some fact.
        preg_match_all('/\d[\d,.:]*\d|\d{2,}/', $text, $m);
        foreach (array_unique($m[0]) as $num) {
            $digits = preg_replace('/\D/', '', $num);
            if (strlen($digits) >= 2 && ! str_contains($factDigits, $digits) && ! str_contains($factText, mb_strtolower($num))) {
                $warnings[] = "The number \"{$num}\" is not in any confirmed fact.";
            }
        }

        preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text, $m);
        foreach (array_unique($m[0]) as $email) {
            if (! str_contains($factText, mb_strtolower($email))) {
                $warnings[] = "The email {$email} is not in any confirmed fact.";
            }
        }

        $lower = mb_strtolower($text);
        foreach (self::PUFFERY as $word) {
            if (preg_match('/\b'.preg_quote($word, '/').'\b/u', $lower) && ! str_contains($factText, $word)) {
                $warnings[] = "The claim \"{$word}\" is not backed by a confirmed fact.";
            }
        }

        return array_values(array_unique($warnings));
    }

    private function flatten(array $content): string
    {
        $out = [];
        array_walk_recursive($content, function ($v, $k) use (&$out) {
            // Image ids and link types are not copy.
            if (is_string($v) && ! in_array($k, ['cta_type', 'image', 'upload_id'], true)) {
                $out[] = $v;
            }
        });

        return trim(implode("\n", $out));
    }

    public static function sameNumber(string $a, string $b): bool
    {
        return FactExtractor::normalizeValue('phone', $a) === FactExtractor::normalizeValue('phone', $b);
    }
}
