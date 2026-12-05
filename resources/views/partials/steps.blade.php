@php
    $order = ['draft' => 1, 'researched' => 2, 'generated' => 3, 'published' => 4];
    $at = $order[$b->status] ?? 1;
    $steps = [
        [1, 'Inputs', route('businesses.show', $b)],
        [2, 'Review facts', route('review.show', $b)],
        [3, 'Edit website', route('editor.show', $b)],
        [4, 'Published', $b->publicUrl()],
    ];
@endphp
<div class="mb-6">
    <div class="flex items-center justify-between flex-wrap gap-2">
        <h1 class="text-2xl font-bold">{{ $b->name }} <span class="text-slate-400 font-normal text-lg">{{ $b->city }}</span></h1>
        @if ($b->publicUrl())
            <a href="{{ $b->publicUrl() }}" target="_blank" class="text-sm font-semibold text-emerald-700 underline">🌐 {{ $b->publicUrl() }}</a>
        @endif
    </div>
    <ol class="mt-3 flex flex-wrap gap-2 text-sm">
        @foreach ($steps as [$n, $label, $url])
            <li>
                @if ($n <= $at && $url)
                    <a href="{{ $url }}" class="rounded-full px-3 py-1 {{ $n === $at ? 'bg-cyan-700 text-white' : 'bg-cyan-100 text-cyan-900' }}">{{ $n }}. {{ $label }}</a>
                @else
                    <span class="rounded-full px-3 py-1 bg-slate-200 text-slate-500">{{ $n }}. {{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</div>
