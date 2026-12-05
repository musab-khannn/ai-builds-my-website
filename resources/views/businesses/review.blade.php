@extends('layouts.app')

@section('content')
@php
    $kindBadge = [
        'identity' => ['Must answer', 'bg-red-100 text-red-800'],
        'conflict' => ['Must answer', 'bg-red-100 text-red-800'],
        'missing' => ['Optional', 'bg-amber-100 text-amber-800'],
        'blocked_source' => ['Optional', 'bg-amber-100 text-amber-800'],
    ];
    $statusStyle = [
        'confirmed' => 'bg-emerald-100 text-emerald-800',
        'pending' => 'bg-slate-100 text-slate-700',
        'conflict' => 'bg-red-100 text-red-800',
        'rejected' => 'bg-slate-100 text-slate-400 line-through',
    ];
    $pendingCount = $facts->flatten()->where('status', 'pending')->count();
@endphp

<div class="grid lg:grid-cols-5 gap-6">
    {{-- Questions --}}
    <section class="lg:col-span-2 space-y-4">
        <h2 class="font-semibold text-lg">Questions for you <span class="text-slate-400 font-normal">({{ $questions->count() }})</span></h2>
        <p class="text-sm text-slate-500 -mt-2">We never guess. When sources disagree or something is missing, we ask.</p>

        @forelse ($questions as $q)
            <form method="POST" action="{{ route('questions.answer', $q) }}" class="bg-white border rounded-xl p-4 space-y-3">
                @csrf
                <div class="flex items-start justify-between gap-2">
                    <p class="font-medium">{{ $q->question }}</p>
                    <span class="shrink-0 text-xs rounded-full px-2 py-0.5 {{ $kindBadge[$q->kind][1] }}">{{ $kindBadge[$q->kind][0] }}</span>
                </div>

                @if ($q->kind === 'identity')
                    @foreach ($q->options as $o)
                        <label class="flex gap-2 text-sm border rounded-lg p-2 hover:bg-slate-50">
                            <input type="radio" name="choice" value="{{ $o['value'] }}" required>
                            <span><span class="font-semibold">{{ $o['label'] }}</span><br><span class="text-slate-500">{{ $o['hint'] }}</span></span>
                        </label>
                    @endforeach
                @elseif ($q->kind === 'conflict')
                    @foreach ($q->options['choices'] as $o)
                        <label class="flex gap-2 text-sm border rounded-lg p-2 hover:bg-slate-50">
                            <input type="{{ $q->options['multi'] ? 'checkbox' : 'radio' }}" name="choice[]" value="{{ $o['value'] }}">
                            <span><span class="font-semibold">{{ $o['label'] }}</span><br><span class="text-slate-500">{{ $o['hint'] }}</span></span>
                        </label>
                    @endforeach
                    <input name="text" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="None of these? Type the correct value">
                @elseif ($q->kind === 'missing' && $q->fact_key === 'service')
                    <textarea name="text" rows="3" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="One per line"></textarea>
                @else
                    <textarea name="text" rows="{{ $q->kind === 'blocked_source' ? 4 : 2 }}" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea>
                @endif

                <div class="flex gap-2">
                    <button class="rounded-lg bg-cyan-700 text-white px-4 py-1.5 text-sm font-semibold" @if($q->kind === 'blocked_source') data-busy="Reading what you pasted…" @endif>Save</button>
                    @if (in_array($q->kind, ['missing', 'blocked_source', 'identity']))
                        <button name="skip" value="1" class="rounded-lg border px-4 py-1.5 text-sm" formnovalidate>{{ $q->kind === 'identity' ? 'None of them' : 'Skip' }}</button>
                    @endif
                </div>
            </form>
        @empty
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 text-emerald-800 text-sm">No open questions. 🎉</div>
        @endforelse

        <div class="bg-white border rounded-xl p-4">
            @if ($blocking > 0)
                <p class="text-sm text-red-700 mb-2">Answer the {{ $blocking }} "must answer" question(s) to continue.</p>
            @elseif ($pendingCount > 0)
                <p class="text-sm text-slate-600 mb-2">{{ $pendingCount }} fact(s) are still unconfirmed. <b>Only confirmed facts go on the website.</b></p>
            @endif
            <form method="POST" action="{{ route('editor.generate', $b) }}" data-busy="Writing your website from confirmed facts…">
                @csrf
                <button class="w-full rounded-lg px-4 py-2.5 font-semibold {{ $blocking ? 'bg-slate-200 text-slate-400 cursor-not-allowed' : 'bg-emerald-600 text-white hover:bg-emerald-700' }}" @disabled($blocking)>
                    {{ $b->sections()->exists() ? 'Re-generate website from facts' : 'Generate my website →' }}
                </button>
            </form>
            @if ($b->sections()->exists())
                <a href="{{ route('editor.show', $b) }}" class="block text-center text-sm text-cyan-800 underline mt-2">Back to the editor</a>
            @endif
        </div>
    </section>

    {{-- Facts --}}
    <section class="lg:col-span-3">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold text-lg">Facts we found</h2>
            @if ($pendingCount)
                <form method="POST" action="{{ route('facts.confirmAll', $b) }}">@csrf
                    <button class="text-sm rounded-lg border border-emerald-600 text-emerald-700 px-3 py-1">✓ Confirm all checked facts</button>
                </form>
            @endif
        </div>

        @forelse ($facts as $key => $group)
            <div class="bg-white border rounded-xl mb-3 overflow-hidden">
                <div class="px-4 py-2 bg-slate-50 border-b font-semibold text-sm">{{ $group->first()->label() }}</div>
                @foreach ($group as $f)
                    <div class="px-4 py-3 border-b last:border-0 text-sm">
                        <div class="flex items-start justify-between gap-3">
                            <form method="POST" action="{{ route('facts.update', $f) }}" class="flex-1 flex gap-2">@csrf
                                <input name="value" value="{{ $f->value }}" class="flex-1 border rounded px-2 py-1 {{ $f->status === 'rejected' ? 'text-slate-400 line-through' : '' }}">
                                <button class="text-xs text-cyan-800 underline">save</button>
                            </form>
                            <span class="text-xs rounded-full px-2 py-0.5 {{ $statusStyle[$f->status] ?? '' }}">{{ $f->status }}</span>
                        </div>
                        <div class="mt-1 text-xs text-slate-500">
                            Source: <span class="font-medium">{{ $f->source?->label ?? '-' }}</span>
                            @if ($f->evidence && $f->evidence !== $f->value)
                                · “{{ \Illuminate\Support\Str::limit($f->evidence, 140) }}”
                            @endif
                            @unless ($f->verified_quote)
                                <span class="ml-1 text-red-600 font-semibold">⚠ quote not found in source - check carefully</span>
                            @endunless
                        </div>
                        @if (in_array($f->status, ['pending', 'confirmed', 'rejected']))
                            <div class="mt-1 flex gap-3 text-xs">
                                @foreach (['confirmed' => '✓ correct', 'rejected' => '✗ wrong', 'pending' => 'undecided'] as $st => $lbl)
                                    @if ($f->status !== $st)
                                        <form method="POST" action="{{ route('facts.update', $f) }}">@csrf
                                            <input type="hidden" name="status" value="{{ $st }}">
                                            <button class="underline {{ $st === 'confirmed' ? 'text-emerald-700' : ($st === 'rejected' ? 'text-red-600' : 'text-slate-500') }}">{{ $lbl }}</button>
                                        </form>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @empty
            <p class="text-slate-500">No facts yet.</p>
        @endforelse

        <form method="POST" action="{{ route('facts.store', $b) }}" class="bg-white border rounded-xl p-4 flex flex-wrap gap-2 items-center text-sm">@csrf
            <span class="font-semibold">Add a fact:</span>
            <select name="key" class="border rounded px-2 py-1">
                @foreach (array_merge(\App\Services\Research\FactExtractor::KEYS, ['social_profile']) as $k)
                    <option value="{{ $k }}">{{ (new \App\Models\Fact(['key' => $k]))->label() }}</option>
                @endforeach
            </select>
            <input name="value" required class="flex-1 border rounded px-2 py-1 min-w-[12rem]">
            <button class="rounded bg-cyan-700 text-white px-3 py-1">Add</button>
        </form>

        <h2 class="font-semibold text-lg mt-8 mb-3">Sources we read</h2>
        <div class="bg-white border rounded-xl divide-y text-sm">
            @foreach ($sources as $s)
                @php $c = ['ok' => 'text-emerald-700', 'blocked' => 'text-amber-700', 'failed' => 'text-red-700', 'ignored' => 'text-slate-400', 'on_hold' => 'text-amber-700'][$s->status] ?? ''; @endphp
                <details class="px-4 py-2">
                    <summary class="cursor-pointer flex justify-between gap-2">
                        <span>{{ $s->label }} @if($s->url)<span class="text-slate-400 break-all">{{ \Illuminate\Support\Str::limit($s->url, 60) }}</span>@endif</span>
                        <span class="{{ $c }} shrink-0">{{ $s->status }}</span>
                    </summary>
                    @if ($s->status_reason)<p class="text-xs text-slate-500 mt-1">{{ $s->status_reason }}</p>@endif
                    <pre class="mt-2 text-xs whitespace-pre-wrap bg-slate-50 rounded p-2 max-h-60 overflow-auto">{{ \Illuminate\Support\Str::limit($s->content, 3000) ?: '(no text)' }}</pre>
                </details>
            @endforeach
        </div>
    </section>
</div>
@endsection
