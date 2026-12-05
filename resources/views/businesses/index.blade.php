@extends('layouts.app')

@section('content')
<div class="rounded-2xl bg-gradient-to-r from-cyan-700 to-cyan-900 text-white p-8 mb-8">
    <h1 class="text-3xl font-bold">Turn what you already have into a website.</h1>
    <p class="mt-2 text-cyan-100 max-w-2xl">Give us your business name, social links, Google listing and any files (menu, price list, photos).
        We read them, search the web, show you every fact we found with its source, ask when something is unclear - and only then write your site.</p>
    <a href="{{ route('businesses.create') }}" class="inline-block mt-5 rounded-lg bg-white text-cyan-900 px-5 py-2.5 font-semibold">Start a new website →</a>
</div>

<h2 class="font-semibold text-lg mb-3">Your websites</h2>
@forelse ($businesses as $biz)
    <a href="{{ route('businesses.show', $biz) }}" class="flex items-center justify-between bg-white border rounded-xl px-4 py-3 mb-2 hover:border-cyan-600">
        <span><span class="font-semibold">{{ $biz->name }}</span> <span class="text-slate-500">{{ $biz->city }}</span></span>
        <span class="text-xs rounded-full px-2 py-1 {{ $biz->status === 'published' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $biz->status }}</span>
    </a>
@empty
    <p class="text-slate-500">No websites yet.</p>
@endforelse
@endsection
