<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'AI Builds My Website')</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen">
<header class="bg-white border-b">
    <div class="max-w-6xl mx-auto px-4 py-3 flex items-center justify-between">
        <a href="{{ route('businesses.index') }}" class="font-bold text-lg text-cyan-800">⚡ AI Builds My Website</a>
        <a href="{{ route('businesses.create') }}" class="rounded-lg bg-cyan-700 text-white px-4 py-2 text-sm font-semibold hover:bg-cyan-800">+ New website</a>
    </div>
</header>

<main class="max-w-6xl mx-auto px-4 py-6">
    @if (session('ok'))
        <div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3">{{ session('ok') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-800 px-4 py-3">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-800 px-4 py-3">
            @foreach ($errors->all() as $e) <div>{{ $e }}</div> @endforeach
        </div>
    @endif

    @isset($b)
        @include('partials.steps', ['b' => $b])
    @endisset

    @yield('content')
</main>

{{-- Long AI calls: show a busy overlay so the owner doesn't click twice. --}}
<div id="busy" class="hidden fixed inset-0 bg-slate-900/60 z-50 flex items-center justify-center">
    <div class="bg-white rounded-xl px-8 py-6 text-center shadow-xl">
        <div class="animate-spin h-8 w-8 border-4 border-cyan-600 border-t-transparent rounded-full mx-auto mb-3"></div>
        <div id="busy-text" class="font-semibold">Working…</div>
        <div class="text-sm text-slate-500 mt-1">This can take up to a minute.</div>
    </div>
</div>
<script>
    document.querySelectorAll('form[data-busy]').forEach(f => f.addEventListener('submit', () => {
        document.getElementById('busy-text').textContent = f.dataset.busy;
        document.getElementById('busy').classList.remove('hidden');
    }));
</script>
</body>
</html>
