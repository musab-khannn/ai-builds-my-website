<?php

namespace App\Services\Ai;

/**
 * Offline stand-in for the model (AI_DRIVER=fake). It never invents anything:
 * it only pulls phones, emails, hours and prices out of the source text with regexes
 * and builds plain sections from confirmed facts. Used by the test suite and when no key is set.
 */
class FakeAiClient implements AiClient
{
    public function name(): string
    {
        return 'Offline rule-based extractor (AI_DRIVER=fake)';
    }

    public function search(string $query): array
    {
        return ['text' => '', 'sources' => []];
    }

    public function json(string $task, string $system, string $prompt, array $context = [], array $images = []): array
    {
        return match ($task) {
            'extract_facts' => $this->extractFacts($context['sources'] ?? []),
            'identify_candidates' => ['candidates' => []],
            'transcribe_file' => ['visible_text' => '', 'description' => 'Uploaded photo', 'good_for_gallery' => true],
            'generate_site' => ['sections' => $this->sections($context['facts'] ?? [], $context['only'] ?? null)],
            'regenerate_section' => ['section' => $this->sections($context['facts'] ?? [], $context['only'] ?? null)[0] ?? null],
            default => [],
        };
    }

    private function extractFacts(array $sources): array
    {
        $facts = [];
        foreach ($sources as $id => $text) {
            if (preg_match_all('/(?:\+?91[\s-]?)?[6-9]\d{4}[\s-]?\d{5}\b/', $text, $m)) {
                foreach (array_unique($m[0]) as $phone) {
                    $facts[] = ['key' => 'phone', 'value' => trim($phone), 'source_id' => $id, 'evidence' => trim($phone)];
                }
            }
            if (preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text, $m)) {
                foreach (array_unique($m[0]) as $email) {
                    $facts[] = ['key' => 'email', 'value' => $email, 'source_id' => $id, 'evidence' => $email];
                }
            }
            if (preg_match('/(?:open|timings?|hours)[^\n]{0,80}\d{1,2}\s*(?:am|pm)[^\n]{0,40}/i', $text, $m)) {
                $facts[] = ['key' => 'opening_hours', 'value' => trim($m[0]), 'source_id' => $id, 'evidence' => trim($m[0])];
            }
            if (preg_match_all('/^\s*([A-Za-z][A-Za-z \/&()-]{2,40}?)\s*[-:–.]+\s*(?:Rs\.?|₹|INR)\s?(\d[\d,]*)/miu', $text, $m, PREG_SET_ORDER)) {
                foreach ($m as $row) {
                    $facts[] = ['key' => 'price', 'value' => trim($row[1]).': ₹'.$row[2], 'source_id' => $id, 'evidence' => trim($row[0])];
                }
            }
            if (preg_match('/^Address:\s*(.+)$/mi', $text, $m)) {
                $facts[] = ['key' => 'address', 'value' => trim($m[1]), 'source_id' => $id, 'evidence' => trim($m[0])];
            }
        }

        return ['facts' => $facts];
    }

    private function sections(array $facts, ?string $only): array
    {
        $by = [];
        foreach ($facts as $f) {
            $by[$f['key']][] = $f;
        }
        $name = $by['business_name'][0]['value'] ?? 'Our business';
        $out = [];
        $out[] = ['type' => 'hero', 'content' => [
            'headline' => $name,
            'subheadline' => $by['tagline'][0]['value'] ?? ($by['category'][0]['value'] ?? ''),
            'cta_label' => 'Contact us',
        ], 'used_fact_ids' => []];
        if (! empty($by['description'])) {
            $out[] = ['type' => 'about', 'content' => ['title' => 'About us', 'body' => $by['description'][0]['value']], 'used_fact_ids' => [$by['description'][0]['id'] ?? null]];
        }
        if (! empty($by['service'])) {
            $out[] = ['type' => 'services', 'content' => ['title' => 'What we offer', 'items' => array_map(fn ($f) => ['name' => $f['value'], 'description' => ''], $by['service'])], 'used_fact_ids' => []];
        }
        if (! empty($by['price'])) {
            $out[] = ['type' => 'pricing', 'content' => ['title' => 'Prices', 'items' => array_map(function ($f) {
                [$n, $p] = array_pad(explode(':', $f['value'], 2), 2, '');

                return ['name' => trim($n), 'price' => trim($p), 'note' => ''];
            }, $by['price'])], 'used_fact_ids' => []];
        }

        return $only ? array_values(array_filter($out, fn ($s) => $s['type'] === $only)) : $out;
    }
}
