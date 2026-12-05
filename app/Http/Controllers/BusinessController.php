<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Upload;
use App\Services\Research\ResearchPipeline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BusinessController extends Controller
{
    public function index()
    {
        return view('businesses.index', ['businesses' => Business::latest()->get()]);
    }

    public function create()
    {
        return view('businesses.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:200',
            'city' => 'nullable|string|max:120',
            'social_links' => 'nullable|string|max:3000',
            'google_business_url' => 'nullable|string|max:1000',
            'other_links' => 'nullable|string|max:3000',
            'owner_notes' => 'nullable|string|max:5000',
            'files' => 'nullable|array|max:15',
            'files.*' => 'file|max:10240|mimes:pdf,jpg,jpeg,png,webp,txt,csv',
        ]);

        $business = Business::create([
            'name' => $data['name'],
            'city' => $data['city'] ?? null,
            'social_links' => $this->lines($data['social_links'] ?? ''),
            'google_business_url' => trim($data['google_business_url'] ?? '') ?: null,
            'other_links' => $this->lines($data['other_links'] ?? ''),
            'owner_notes' => $data['owner_notes'] ?? null,
        ]);

        foreach ($request->file('files', []) as $file) {
            $mime = $file->getMimeType();
            $kind = str_starts_with((string) $mime, 'image/') ? 'image' : ($mime === 'application/pdf' ? 'pdf' : 'text');
            Upload::create([
                'business_id' => $business->id,
                'original_name' => $file->getClientOriginalName(),
                'path' => $file->store('uploads/'.$business->id, 'local'),
                'mime' => $mime,
                'kind' => $kind,
                'use_in_gallery' => $kind === 'image',
            ]);
        }

        return redirect()->route('businesses.show', $business);
    }

    public function show(Business $business)
    {
        $business->load(['uploads', 'sources', 'sections']);

        return view('businesses.show', ['b' => $business]);
    }

    public function research(Business $business, ResearchPipeline $pipeline)
    {
        try {
            $log = $pipeline->run($business);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Research failed: '.$e->getMessage());
        }

        return redirect()->route('review.show', $business)->with('ok', 'Research finished: '.implode(', ', $log).'.');
    }

    public function destroy(Business $business)
    {
        Storage::disk('local')->deleteDirectory('uploads/'.$business->id);
        $business->delete();

        return redirect()->route('businesses.index')->with('ok', 'Deleted.');
    }

    public function media(Upload $upload)
    {
        // Only images that are part of a site are served publicly.
        abort_unless($upload->kind === 'image', 404);

        return response()->file(Storage::disk('local')->path($upload->path), ['Cache-Control' => 'public, max-age=86400']);
    }

    private function lines(string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $text)))));
    }
}
