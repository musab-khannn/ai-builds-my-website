@extends('layouts.app')

@section('content')
<div class="grid lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 bg-white border rounded-xl p-6">
        <h2 class="font-semibold text-lg mb-3">What you gave us</h2>
        <dl class="text-sm space-y-2">
            <div><dt class="font-semibold inline">City:</dt> <dd class="inline">{{ $b->city ?: '-' }}</dd></div>
            <div><dt class="font-semibold">Social links:</dt>
                <dd>@forelse ($b->social_links ?? [] as $l) <div class="break-all">{{ $l }}</div> @empty - @endforelse</dd></div>
            <div><dt class="font-semibold inline">Google listing:</dt> <dd class="inline break-all">{{ $b->google_business_url ?: '-' }}</dd></div>
            <div><dt class="font-semibold">Other links:</dt>
                <dd>@forelse ($b->other_links ?? [] as $l) <div class="break-all">{{ $l }}</div> @empty - @endforelse</dd></div>
            <div><dt class="font-semibold">Files:</dt>
                <dd>@forelse ($b->uploads as $u) <div>📎 {{ $u->original_name }} <span class="text-slate-400">({{ $u->kind }})</span></div> @empty - @endforelse</dd></div>
            <div><dt class="font-semibold">Notes:</dt> <dd class="whitespace-pre-line">{{ $b->owner_notes ?: '-' }}</dd></div>
        </dl>
    </div>

    <div class="bg-white border rounded-xl p-6">
        <h2 class="font-semibold text-lg mb-2">Next step</h2>
        @if ($b->status === 'draft')
            <p class="text-sm text-slate-600 mb-4">We'll read your files and links, search the web for your business, and list every fact we find with its source.</p>
        @else
            <p class="text-sm text-slate-600 mb-4">Research already done. Running it again starts the facts and questions from scratch.</p>
            <a href="{{ route('review.show', $b) }}" class="block text-center rounded-lg bg-cyan-700 text-white px-4 py-2 font-semibold mb-3">Go to review →</a>
        @endif
        <form method="POST" action="{{ route('businesses.research', $b) }}" data-busy="Reading your files and links, searching the web…">
            @csrf
            <button class="w-full rounded-lg {{ $b->status === 'draft' ? 'bg-cyan-700 text-white' : 'border border-cyan-700 text-cyan-800' }} px-4 py-2 font-semibold">
                {{ $b->status === 'draft' ? 'Research my business →' : 'Re-run research' }}
            </button>
        </form>
        <p class="text-xs text-slate-400 mt-3">AI: {{ config('services.ai.driver') === 'fake' ? 'offline rule-based extractor' : 'Gemini ('.config('services.gemini.model').')' }}
            @if (config('services.ai.driver') !== 'fake' && ! config('services.gemini.key'))
                <span class="block text-red-600">GEMINI_API_KEY is not set in .env</span>
            @endif
        </p>
        <form method="POST" action="{{ route('businesses.destroy', $b) }}" onsubmit="return confirm('Delete this business and its website?')" class="mt-6">
            @csrf @method('DELETE')
            <button class="text-xs text-red-600 underline">Delete</button>
        </form>
    </div>
</div>
@endsection
