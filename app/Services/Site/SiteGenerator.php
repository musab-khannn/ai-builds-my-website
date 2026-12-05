<?php

namespace App\Services\Site;

use App\Models\Business;
use App\Models\Fact;
use App\Models\SiteSection;
use App\Services\Ai\AiClient;
use Illuminate\Support\Collection;

/**
 * Step 4: write the website from CONFIRMED facts only.
 * - Copy sections (hero, about, services, pricing, faq) are written by the model, then fact-checked by FactGuard;
 *   if the check fails the model gets one retry with the problems listed.
 * - Contact, hours and gallery are built directly from facts/uploads with no model involved,
 *   so a phone number or address can never be "improved" by the AI.
 */
class SiteGenerator
{
    private const AI_SECTIONS = ['hero', 'about', 'services', 'pricing', 'faq'];

    private const ORDER = ['hero' => 1, 'about' => 2, 'services' => 3, 'pricing' => 4, 'gallery' => 5, 'hours' => 6, 'faq' => 7, 'contact' => 8];

    public function __construct(private AiClient $ai, private FactGuard $guard) {}

    public function generate(Business $business): void
    {
        set_time_limit(300);
        $facts = $business->confirmedFacts();

        $sections = collect($this->askModel($business, $facts, null, null, null))
            ->filter(fn ($s) => in_array($s['type'] ?? '', self::AI_SECTIONS, true))
            ->keyBy('type');

        $business->sections()->delete();
        foreach ($sections as $type => $s) {
            $this->store($business, $type, $this->clean($type, $s['content'] ?? []), $facts);
        }
        foreach (['gallery', 'hours', 'contact'] as $type) {
            if ($content = $this->buildDirect($business, $type, $facts)) {
                $this->store($business, $type, $content, $facts);
            }
        }
        $business->update(['status' => 'generated']);
    }

    public function regenerate(SiteSection $section, ?string $instruction): void
    {
        $business = $section->business;
        $facts = $business->confirmedFacts();

        if (! in_array($section->type, self::AI_SECTIONS, true)) {
            // Facts-only sections are rebuilt from the latest facts.
            $content = $this->buildDirect($business, $section->type, $facts) ?? $section->content;
            $section->update(['content' => $content, 'edited_by_user' => false, 'warnings' => []]);

            return;
        }

        $result = $this->askModel($business, $facts, $section->type, $section->content, $instruction);
        $content = $this->clean($section->type, $result[0]['content'] ?? $section->content);
        $section->update([
            'content' => $content,
            'edited_by_user' => false,
            'warnings' => $this->guard->check($content, $facts),
        ]);
    }

    private function askModel(Business $business, Collection $facts, ?string $only, ?array $current, ?string $instruction): array
    {
        $factList = $facts->map(fn (Fact $f) => ['id' => $f->id, 'key' => $f->key, 'value' => $f->value])->values()->all();
        $factJson = json_encode($factList, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $system = <<<'TXT'
        You write the copy for a small business website. GOLDEN RULE: never invent facts.
        - Use ONLY the facts provided. You may rephrase and organise them, and write in a warm, simple, professional tone.
        - Do NOT add numbers, prices, years, ratings, customer counts, awards, certifications, locations, services or claims ("best", "leading", "trusted by") that are not in the facts.
        - If there are not enough facts for a section, leave it out (or return it with empty fields when asked for one specific section).
        - Keep it short: headlines under 10 words, paragraphs under 70 words.
        TXT;

        $shapes = <<<'TXT'
        Section shapes:
        - hero: {"headline": "...", "subheadline": "...", "cta_label": "Call us" | "WhatsApp us" | "Email us" | "Visit us"}
        - about: {"title": "...", "body": "..."}
        - services: {"title": "...", "items": [{"name": "...", "description": "..."}]}   (descriptions only from facts, else "")
        - pricing: {"title": "...", "items": [{"name": "...", "price": "...", "note": ""}]}   (prices copied exactly from price facts)
        - faq: {"title": "...", "items": [{"q": "...", "a": "..."}]}   (only questions whose answers are in the facts, e.g. timings, delivery, location; max 4)
        TXT;

        if ($only) {
            $task = 'regenerate_section';
            $currentJson = json_encode($current, JSON_UNESCAPED_UNICODE);
            $prompt = "Business: {$business->name}\nFacts:\n{$factJson}\n\n{$shapes}\n\nRewrite ONLY the \"{$only}\" section. Current version: {$currentJson}\n"
                .($instruction ? "Owner's request: {$instruction}\n" : "Write a fresh alternative version.\n")
                .'Return JSON: {"section": {"type": "'.$only.'", "content": {...}, "used_fact_ids": [..]}}';
        } else {
            $task = 'generate_site';
            $prompt = "Business: {$business->name}\nFacts:\n{$factJson}\n\n{$shapes}\n\n"
                .'Write the sections hero, about, services, pricing, faq (skip any without supporting facts). '
                .'Return JSON: {"sections": [{"type": "hero", "content": {...}, "used_fact_ids": [..]}]}';
        }

        $context = ['facts' => $factList, 'only' => $only];
        $out = $this->ai->json($task, $system, $prompt, $context);
        $sections = $only ? array_filter([$out['section'] ?? null]) : ($out['sections'] ?? []);

        // Fact-check; one retry with the problems spelled out.
        $problems = [];
        foreach ($sections as $s) {
            foreach ($this->guard->check($s['content'] ?? [], $facts) as $w) {
                $problems[] = ($s['type'] ?? '?').': '.$w;
            }
        }
        if ($problems) {
            $out = $this->ai->json($task, $system, $prompt."\n\nYour previous answer broke the golden rule:\n- ".implode("\n- ", $problems)
                ."\nRemove those unsupported details and answer again.", $context);
            $retry = $only ? array_filter([$out['section'] ?? null]) : ($out['sections'] ?? []);
            // Replace only the sections the retry returned; a short retry must not drop the others.
            // Anything still unsupported stays visible as a warning in the editor.
            $byType = collect($sections)->keyBy(fn ($s) => $s['type'] ?? '?');
            foreach ($retry as $s) {
                $byType[$s['type'] ?? '?'] = $s;
            }
            $sections = $byType->values()->all();
        }

        return array_values($sections);
    }

    /** Sections with no creative writing: built straight from facts so nothing can be invented. */
    private function buildDirect(Business $business, string $type, Collection $facts): ?array
    {
        $get = fn (string $k) => $facts->where('key', $k)->pluck('value')->values()->all();

        if ($type === 'contact') {
            $c = ['title' => 'Get in touch', 'phones' => $get('phone'), 'whatsapp' => $get('whatsapp'), 'emails' => $get('email'),
                'address' => $get('address')[0] ?? '', 'socials' => $get('social_profile'), 'website' => $get('website')[0] ?? ''];

            return ($c['phones'] || $c['whatsapp'] || $c['emails'] || $c['address'] || $c['socials']) ? $c : null;
        }
        if ($type === 'hours') {
            $lines = $get('opening_hours');

            return $lines ? ['title' => 'Opening hours', 'lines' => $lines] : null;
        }
        if ($type === 'gallery') {
            $ids = $business->uploads()->where('kind', 'image')->where('use_in_gallery', true)->pluck('id')->all();

            return $ids ? ['title' => 'Gallery', 'images' => $ids] : null;
        }

        return null;
    }

    private function clean(string $type, array $content): array
    {
        array_walk_recursive($content, function (&$v) {
            if (is_string($v)) {
                $v = trim(strip_tags($v));
            }
        });
        if (in_array($type, ['services', 'pricing', 'faq'], true)) {
            $content['items'] = array_values(array_filter($content['items'] ?? [], fn ($i) => is_array($i) && array_filter($i)));
        }

        return $content;
    }

    private function store(Business $business, string $type, array $content, Collection $facts): void
    {
        $empty = in_array($type, ['services', 'pricing', 'faq'], true) ? empty($content['items']) : ! array_filter($content);
        if ($empty) {
            return;
        }
        SiteSection::create([
            'business_id' => $business->id,
            'type' => $type,
            'position' => self::ORDER[$type] ?? 99,
            'content' => $content,
            'warnings' => in_array($type, self::AI_SECTIONS, true) ? $this->guard->check($content, $facts) : [],
        ]);
    }
}
