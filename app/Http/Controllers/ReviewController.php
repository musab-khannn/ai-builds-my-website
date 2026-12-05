<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Fact;
use App\Models\Question;
use App\Models\Source;
use App\Services\Research\AnswerHandler;
use App\Services\Research\FactExtractor;
use Illuminate\Http\Request;
use Throwable;

/** Step 3: the owner checks every fact and answers our questions before anything is written. */
class ReviewController extends Controller
{
    public function show(Business $business)
    {
        return view('businesses.review', [
            'b' => $business,
            'questions' => $business->questions()->where('status', 'open')->get()
                ->sortBy(fn ($q) => array_search($q->kind, ['identity', 'conflict', 'missing', 'blocked_source']))->values(),
            'facts' => $business->facts()->with('source')->orderBy('key')->get()->groupBy('key'),
            'sources' => $business->sources()->get(),
            'blocking' => $this->blocking($business),
        ]);
    }

    public function answer(Request $request, Question $question, AnswerHandler $handler)
    {
        try {
            $request->has('skip') ? $handler->skip($question) : $handler->answer($question, $request->only('choice', 'text'));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Could not save the answer: '.$e->getMessage());
        }

        return back()->with('ok', 'Saved.');
    }

    public function updateFact(Request $request, Fact $fact)
    {
        $data = $request->validate(['status' => 'nullable|in:confirmed,rejected,pending', 'value' => 'nullable|string|max:2000']);
        if (isset($data['value']) && trim($data['value']) !== $fact->value) {
            // An edited value is the owner's word now.
            $fact->value = trim($data['value']);
            $fact->status = 'confirmed';
        }
        if (isset($data['status'])) {
            $fact->status = $data['status'];
        }
        $fact->save();

        return back();
    }

    public function addFact(Request $request, Business $business)
    {
        $data = $request->validate(['key' => 'required|in:'.implode(',', array_merge(FactExtractor::KEYS, ['social_profile'])), 'value' => 'required|string|max:2000']);
        $src = Source::create(['business_id' => $business->id, 'type' => 'owner_answer', 'label' => 'Added by the owner', 'content' => $data['value']]);
        Fact::create(['business_id' => $business->id, 'key' => $data['key'], 'value' => trim($data['value']), 'evidence' => trim($data['value']),
            'source_id' => $src->id, 'status' => 'confirmed', 'verified_quote' => true]);

        return back()->with('ok', 'Fact added.');
    }

    public function confirmAll(Business $business)
    {
        // Only facts whose quote was found in the source; conflicts still need an explicit answer.
        $n = $business->facts()->where('status', 'pending')->where('verified_quote', true)->update(['status' => 'confirmed']);

        return back()->with('ok', "{$n} facts confirmed.");
    }

    /** Questions that must be answered before generating: who the business is, and contradictions. */
    public static function blocking(Business $business): int
    {
        return $business->questions()->where('status', 'open')->whereIn('kind', ['identity', 'conflict'])->count();
    }
}
