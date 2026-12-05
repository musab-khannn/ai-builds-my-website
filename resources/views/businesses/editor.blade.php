@extends('layouts.app')

@section('content')
<div class="grid lg:grid-cols-2 gap-6">
    <section>
        <div class="bg-white border rounded-xl p-4 mb-4 flex flex-wrap items-center gap-3">
            <form method="POST" action="{{ route('editor.theme', $b) }}" class="flex items-center gap-2 text-sm">@csrf
                <span class="font-semibold">Theme</span>
                @foreach ($themes as $name => $t)
                    <button name="theme" value="{{ $name }}" title="{{ $name }}"
                        class="w-7 h-7 rounded-full border-2 {{ $b->theme === $name ? 'border-slate-900' : 'border-transparent' }}"
                        style="background: linear-gradient(135deg, {{ $t['primary'] }} 60%, {{ $t['accent'] }} 60%)"></button>
                @endforeach
            </form>
            <div class="ml-auto flex gap-2">
                <a href="{{ route('review.show', $b) }}" class="rounded-lg border px-3 py-2 text-sm">← Facts</a>
                @if ($b->published_at)
                    <form method="POST" action="{{ route('editor.unpublish', $b) }}">@csrf<button class="rounded-lg border px-3 py-2 text-sm">Unpublish</button></form>
                @endif
                <form method="POST" action="{{ route('editor.publish', $b) }}">@csrf
                    <button class="rounded-lg bg-emerald-600 text-white px-4 py-2 text-sm font-semibold">{{ $b->published_at ? 'Publish changes' : 'Publish 🚀' }}</button>
                </form>
            </div>
        </div>

        @foreach ($sections as $s)
            @php $c = $s->content; @endphp
            <div class="bg-white border rounded-xl mb-4 {{ $s->visible ? '' : 'opacity-60' }}">
                <div class="flex items-center justify-between px-4 py-2 border-b bg-slate-50 rounded-t-xl">
                    <span class="font-semibold capitalize">{{ $s->type }} @if($s->edited_by_user)<span class="text-xs text-slate-400 font-normal">(edited by you)</span>@endif</span>
                    <div class="flex gap-1 text-sm">
                        <form method="POST" action="{{ route('sections.move', $s) }}">@csrf<button name="dir" value="up" class="px-2" title="Move up">↑</button></form>
                        <form method="POST" action="{{ route('sections.move', $s) }}">@csrf<button name="dir" value="down" class="px-2" title="Move down">↓</button></form>
                        <form method="POST" action="{{ route('sections.toggle', $s) }}">@csrf<button class="px-2 underline">{{ $s->visible ? 'hide' : 'show' }}</button></form>
                    </div>
                </div>

                @if ($s->warnings)
                    <div class="mx-4 mt-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-xs p-2">
                        <b>Fact check:</b> @foreach ($s->warnings as $w) <div>• {{ $w }}</div> @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('sections.update', $s) }}" class="p-4 space-y-2 text-sm">@csrf
                    @switch($s->type)
                        @case('hero')
                            <input name="content[headline]" value="{{ $c['headline'] ?? '' }}" class="w-full border rounded px-2 py-1 font-semibold" placeholder="Headline">
                            <textarea name="content[subheadline]" rows="2" class="w-full border rounded px-2 py-1" placeholder="Sub-headline">{{ $c['subheadline'] ?? '' }}</textarea>
                            <input name="content[cta_label]" value="{{ $c['cta_label'] ?? '' }}" class="w-full border rounded px-2 py-1" placeholder="Button text">
                            @break
                        @case('about')
                            <input name="content[title]" value="{{ $c['title'] ?? '' }}" class="w-full border rounded px-2 py-1 font-semibold">
                            <textarea name="content[body]" rows="4" class="w-full border rounded px-2 py-1">{{ $c['body'] ?? '' }}</textarea>
                            @break
                        @case('services')
                        @case('pricing')
                        @case('faq')
                            @php
                                $cols = ['services' => ['name' => 'Name', 'description' => 'Description'], 'pricing' => ['name' => 'Item', 'price' => 'Price', 'note' => 'Note'], 'faq' => ['q' => 'Question', 'a' => 'Answer']][$s->type];
                                $items = array_merge($c['items'] ?? [], [array_fill_keys(array_keys($cols), '')]);
                            @endphp
                            <input name="content[title]" value="{{ $c['title'] ?? '' }}" class="w-full border rounded px-2 py-1 font-semibold">
                            @foreach ($items as $i => $item)
                                <div class="flex gap-2">
                                    @foreach ($cols as $k => $ph)
                                        <input name="content[items][{{ $i }}][{{ $k }}]" value="{{ $item[$k] ?? '' }}" placeholder="{{ $ph }}" class="border rounded px-2 py-1 {{ $k === 'description' || $k === 'a' ? 'flex-[2]' : 'flex-1' }}">
                                    @endforeach
                                </div>
                            @endforeach
                            <p class="text-xs text-slate-400">Clear a row to remove it. The last empty row adds a new one.</p>
                            @break
                        @case('hours')
                            <input name="content[title]" value="{{ $c['title'] ?? '' }}" class="w-full border rounded px-2 py-1 font-semibold">
                            <textarea name="content[lines]" rows="3" class="w-full border rounded px-2 py-1">{{ implode("\n", $c['lines'] ?? []) }}</textarea>
                            @break
                        @case('contact')
                            <input name="content[title]" value="{{ $c['title'] ?? '' }}" class="w-full border rounded px-2 py-1 font-semibold">
                            <label class="block">Phones (one per line)<textarea name="content[phones]" rows="2" class="w-full border rounded px-2 py-1">{{ implode("\n", $c['phones'] ?? []) }}</textarea></label>
                            <label class="block">WhatsApp<textarea name="content[whatsapp]" rows="1" class="w-full border rounded px-2 py-1">{{ implode("\n", $c['whatsapp'] ?? []) }}</textarea></label>
                            <label class="block">Emails<textarea name="content[emails]" rows="1" class="w-full border rounded px-2 py-1">{{ implode("\n", $c['emails'] ?? []) }}</textarea></label>
                            <label class="block">Address<textarea name="content[address]" rows="2" class="w-full border rounded px-2 py-1">{{ $c['address'] ?? '' }}</textarea></label>
                            <label class="block">Social links<textarea name="content[socials]" rows="2" class="w-full border rounded px-2 py-1">{{ implode("\n", $c['socials'] ?? []) }}</textarea></label>
                            @break
                        @case('gallery')
                            <input name="content[title]" value="{{ $c['title'] ?? '' }}" class="w-full border rounded px-2 py-1 font-semibold">
                            <div class="grid grid-cols-4 gap-2">
                                @foreach ($b->uploads()->where('kind', 'image')->get() as $img)
                                    <label class="relative">
                                        <img src="{{ route('uploads.show', $img) }}" class="rounded aspect-square object-cover">
                                        <input type="checkbox" name="content[images][]" value="{{ $img->id }}" class="absolute top-1 left-1" @checked(in_array($img->id, $c['images'] ?? []))>
                                    </label>
                                @endforeach
                            </div>
                            @break
                    @endswitch
                    <button class="rounded bg-cyan-700 text-white px-3 py-1">Save</button>
                </form>

                <form method="POST" action="{{ route('sections.regenerate', $s) }}" class="px-4 pb-4 flex gap-2 text-sm" data-busy="Rewriting the {{ $s->type }} section…">@csrf
                    @if (in_array($s->type, ['gallery', 'hours', 'contact']))
                        <button class="rounded border px-3 py-1">↻ Rebuild from facts</button>
                        <span class="text-xs text-slate-400 self-center">Built straight from your confirmed facts - no AI writing.</span>
                    @else
                        <input name="instruction" class="flex-1 border rounded px-2 py-1" placeholder="Optional: “shorter”, “more friendly”, “mention delivery”…">
                        <button class="rounded border border-cyan-700 text-cyan-800 px-3 py-1">↻ Regenerate</button>
                    @endif
                </form>
            </div>
        @endforeach
    </section>

    <section class="lg:sticky lg:top-4 self-start">
        <div class="flex items-center justify-between mb-2">
            <h2 class="font-semibold">Live preview</h2>
            <a href="{{ route('editor.preview', $b) }}" target="_blank" class="text-sm underline text-cyan-800">open in new tab</a>
        </div>
        <iframe src="{{ route('editor.preview', $b) }}" class="w-full h-[80vh] bg-white border rounded-xl"></iframe>
    </section>
</div>
@endsection
