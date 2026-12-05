<?php

namespace App\Services\Research;

use App\Models\Business;
use App\Models\Fact;
use App\Models\Question;
use App\Models\Source;

/** Applies the owner's answer to a question. Owner answers are always trusted. */
class AnswerHandler
{
    public function __construct(private FactExtractor $extractor, private QuestionPlanner $planner) {}

    public function answer(Question $q, array $input): void
    {
        $business = $q->business;
        $text = trim((string) ($input['text'] ?? ''));
        $chosen = array_map('strval', (array) ($input['choice'] ?? []));

        match ($q->kind) {
            'identity' => $this->identity($business, $chosen[0] ?? 'none'),
            'conflict' => $this->conflict($business, $q, $chosen, $text),
            'missing' => $this->missing($business, $q, $text),
            'blocked_source' => $this->pasted($business, $q, $text),
            default => null,
        };

        $q->update(['status' => 'answered', 'answer' => $text !== '' ? $text : implode(', ', $chosen)]);
        $this->planner->conflicts($business);
        $this->planner->missing($business);
    }

    public function skip(Question $q): void
    {
        $q->update(['status' => 'skipped']);
        if ($q->kind === 'identity') {
            $this->identity($q->business, 'none');
        }
    }

    private function identity(Business $business, string $chosen): void
    {
        $candidates = $business->sources()->where('type', 'web_search')->get();
        foreach ($candidates as $s) {
            $mine = (string) $s->id === $chosen;
            $s->update(['status' => $mine ? 'ok' : 'ignored', 'status_reason' => $mine ? 'Picked by the owner' : 'Not the owner\'s business']);
        }
        if ($chosen !== 'none') {
            $this->extractor->extract($business, $business->sources()->whereKey($chosen)->get());
        }
    }

    private function conflict(Business $business, Question $q, array $chosen, string $text): void
    {
        $facts = $business->facts()->where('conflict_group', $q->conflict_group)->get();
        $keepNorms = $facts->whereIn('id', array_map('intval', $chosen))
            ->map(fn (Fact $f) => FactExtractor::normalizeValue($f->key, $f->value))->all();

        foreach ($facts as $f) {
            $keep = in_array(FactExtractor::normalizeValue($f->key, $f->value), $keepNorms, true);
            $f->update(['status' => $keep ? 'confirmed' : 'rejected', 'conflict_group' => null]);
        }
        if ($text !== '') {
            $this->ownerFact($business, $q->fact_key, $text);
        }
    }

    private function missing(Business $business, Question $q, string $text): void
    {
        if ($text === '') {
            return;
        }
        $key = match ($q->fact_key) {
            'contact' => filter_var($text, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone',
            'service' => 'service',
            default => $q->fact_key,
        };
        $values = $key === 'service' ? array_filter(array_map('trim', preg_split('/\r?\n|,/', $text))) : [$text];
        foreach ($values as $v) {
            $this->ownerFact($business, $key, $v);
        }
    }

    private function pasted(Business $business, Question $q, string $text): void
    {
        if ($text === '') {
            return;
        }
        $original = $business->sources()->find((int) str_replace('source:', '', (string) $q->fact_key));
        $src = Source::create([
            'business_id' => $business->id, 'type' => 'owner_answer',
            'label' => 'Owner pasted from '.($original?->label ?? 'a blocked page'), 'url' => $original?->url,
            'content' => $text, 'status' => 'ok',
        ]);
        $this->extractor->extract($business, collect([$src]));
    }

    private function ownerFact(Business $business, string $key, string $value): void
    {
        $src = Source::create(['business_id' => $business->id, 'type' => 'owner_answer', 'label' => 'Owner answer', 'content' => $value, 'status' => 'ok']);
        Fact::create(['business_id' => $business->id, 'key' => $key, 'value' => $value, 'evidence' => $value,
            'source_id' => $src->id, 'status' => 'confirmed', 'verified_quote' => true]);
    }
}
