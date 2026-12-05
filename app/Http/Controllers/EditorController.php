<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Publication;
use App\Models\SiteSection;
use App\Services\Site\FactGuard;
use App\Services\Site\SiteGenerator;
use Illuminate\Http\Request;
use Throwable;

/** Steps 4 and 5: generate, edit, regenerate a section, publish. */
class EditorController extends Controller
{
    public const THEMES = [
        'ocean' => ['primary' => '#0e7490', 'accent' => '#f59e0b', 'bg' => '#f8fafc'],
        'forest' => ['primary' => '#166534', 'accent' => '#ca8a04', 'bg' => '#f7fdf9'],
        'berry' => ['primary' => '#9d174d', 'accent' => '#0ea5e9', 'bg' => '#fff7fb'],
        'charcoal' => ['primary' => '#1f2937', 'accent' => '#ef4444', 'bg' => '#fafafa'],
    ];

    public function generate(Business $business, SiteGenerator $generator)
    {
        if (ReviewController::blocking($business) > 0) {
            return back()->with('error', 'Answer the questions marked "must answer" first - we never guess.');
        }
        try {
            $generator->generate($business);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Generation failed: '.$e->getMessage());
        }

        return redirect()->route('editor.show', $business)->with('ok', 'Website generated from '.$business->confirmedFacts()->count().' confirmed facts.');
    }

    public function show(Business $business)
    {
        return view('businesses.editor', ['b' => $business, 'sections' => $business->sections()->get(), 'themes' => self::THEMES]);
    }

    public function preview(Business $business)
    {
        return view('site.page', [
            'b' => $business,
            'sections' => $business->sections()->where('visible', true)->get()->map(fn ($s) => ['type' => $s->type, 'content' => $s->content])->all(),
            'theme' => self::THEMES[$business->theme] ?? self::THEMES['ocean'],
            'preview' => true,
        ]);
    }

    public function update(Request $request, SiteSection $section, FactGuard $guard)
    {
        $content = $request->input('content', []);
        // Repeated rows (services, prices, faq) come in as arrays; drop empty rows.
        if (isset($content['items']) && is_array($content['items'])) {
            $content['items'] = array_values(array_filter($content['items'], fn ($row) => is_array($row) && array_filter($row, fn ($v) => trim((string) $v) !== '')));
        }
        foreach (['lines', 'phones', 'emails', 'whatsapp', 'socials'] as $listKey) {
            if (isset($content[$listKey]) && is_string($content[$listKey])) {
                $content[$listKey] = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $content[$listKey]))));
            }
        }
        if ($section->type === 'gallery') {
            $content['images'] = array_map('intval', (array) $request->input('content.images', []));
        }
        $section->update([
            'content' => array_merge($section->content, $content),
            'edited_by_user' => true,
            // The owner may write anything about their own business; we still show what isn't in the facts.
            'warnings' => $guard->check($content, $section->business->confirmedFacts()),
        ]);

        return back()->with('ok', ucfirst($section->type).' saved.');
    }

    public function regenerate(Request $request, SiteSection $section, SiteGenerator $generator)
    {
        try {
            $generator->regenerate($section, $request->input('instruction'));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Regeneration failed: '.$e->getMessage());
        }

        return back()->with('ok', ucfirst($section->type).' regenerated.');
    }

    public function toggle(SiteSection $section)
    {
        $section->update(['visible' => ! $section->visible]);

        return back();
    }

    public function move(Request $request, SiteSection $section)
    {
        $siblings = $section->business->sections()->get()->values();
        $i = $siblings->search(fn ($s) => $s->id === $section->id);
        $j = $request->input('dir') === 'up' ? $i - 1 : $i + 1;
        if ($j >= 0 && $j < $siblings->count()) {
            $other = $siblings[$j];
            [$a, $b] = [$section->position, $other->position];
            if ($a === $b) {
                $b = $a + ($j > $i ? 1 : -1);
            }
            $section->update(['position' => $b]);
            $other->update(['position' => $a]);
        }

        return back();
    }

    public function theme(Request $request, Business $business)
    {
        $request->validate(['theme' => 'required|in:'.implode(',', array_keys(self::THEMES))]);
        $business->update(['theme' => $request->input('theme')]);

        return back();
    }

    public function publish(Business $business)
    {
        $sections = $business->sections()->where('visible', true)->get();
        if ($sections->isEmpty()) {
            return back()->with('error', 'Nothing to publish yet.');
        }
        $business->ensureSlug();
        Publication::create([
            'business_id' => $business->id,
            'snapshot' => [
                'name' => $business->name,
                'theme' => $business->theme,
                'sections' => $sections->map(fn ($s) => ['type' => $s->type, 'content' => $s->content])->all(),
            ],
        ]);
        $business->update(['status' => 'published', 'published_at' => now()]);

        return back()->with('ok', 'Published! Live at '.$business->publicUrl());
    }

    public function unpublish(Business $business)
    {
        $business->update(['published_at' => null, 'status' => 'generated']);

        return back()->with('ok', 'Taken offline.');
    }
}
