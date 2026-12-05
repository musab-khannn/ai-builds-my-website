<?php

namespace App\Http\Controllers;

use App\Models\Business;

/** The public URL: serves the last published snapshot, so editing never changes the live site until "Publish". */
class PublicSiteController extends Controller
{
    public function show(string $slug)
    {
        $business = Business::where('slug', $slug)->whereNotNull('published_at')->firstOrFail();
        $snap = $business->publications()->first()?->snapshot;
        abort_unless($snap, 404);

        return view('site.page', [
            'b' => $business,
            'sections' => $snap['sections'],
            'theme' => EditorController::THEMES[$snap['theme']] ?? EditorController::THEMES['ocean'],
            'preview' => false,
        ]);
    }
}
