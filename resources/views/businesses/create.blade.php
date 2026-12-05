@extends('layouts.app')

@section('content')
<h1 class="text-2xl font-bold mb-1">New website</h1>
<p class="text-slate-500 mb-6">Fill in whatever you have - any mix works. Only the name is required.</p>

<form method="POST" action="{{ route('businesses.store') }}" enctype="multipart/form-data" class="bg-white border rounded-xl p-6 space-y-5 max-w-3xl">
    @csrf
    <div class="grid sm:grid-cols-2 gap-4">
        <label class="block">
            <span class="font-semibold text-sm">Business name *</span>
            <input name="name" value="{{ old('name') }}" required class="mt-1 w-full border rounded-lg px-3 py-2" placeholder="e.g. Sharma Sweets">
        </label>
        <label class="block">
            <span class="font-semibold text-sm">City</span>
            <input name="city" value="{{ old('city') }}" class="mt-1 w-full border rounded-lg px-3 py-2" placeholder="e.g. Mumbai">
            <span class="text-xs text-slate-500">Helps tell apart businesses with the same name.</span>
        </label>
    </div>

    <label class="block">
        <span class="font-semibold text-sm">Social media links</span>
        <textarea name="social_links" rows="2" class="mt-1 w-full border rounded-lg px-3 py-2" placeholder="https://instagram.com/yourshop&#10;https://facebook.com/yourshop">{{ old('social_links') }}</textarea>
        <span class="text-xs text-slate-500">One per line. Instagram and Facebook often block automated reading - if so, we'll ask you to paste the details.</span>
    </label>

    <label class="block">
        <span class="font-semibold text-sm">Google Business listing</span>
        <input name="google_business_url" value="{{ old('google_business_url') }}" class="mt-1 w-full border rounded-lg px-3 py-2" placeholder="https://maps.app.goo.gl/...">
    </label>

    <label class="block">
        <span class="font-semibold text-sm">Other links (old website, Zomato, JustDial...)</span>
        <textarea name="other_links" rows="2" class="mt-1 w-full border rounded-lg px-3 py-2">{{ old('other_links') }}</textarea>
    </label>

    <label class="block">
        <span class="font-semibold text-sm">Files: PDF, price list, photos</span>
        <input type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv" class="mt-1 block w-full text-sm">
        <span class="text-xs text-slate-500">Up to 15 files, 10 MB each. Photos of printed price lists are fine - we read the text.</span>
    </label>

    <label class="block">
        <span class="font-semibold text-sm">Anything else you want to tell us</span>
        <textarea name="owner_notes" rows="3" class="mt-1 w-full border rounded-lg px-3 py-2" placeholder="Phone, timings, what makes you special...">{{ old('owner_notes') }}</textarea>
    </label>

    <button class="rounded-lg bg-cyan-700 text-white px-5 py-2.5 font-semibold hover:bg-cyan-800">Save and continue →</button>
</form>
@endsection
