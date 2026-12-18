<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>Mapping &amp; Transfer | Deputy Head</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900">
    <header class="border-b border-slate-200 bg-white"><div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8"><div><p class="text-xs font-bold uppercase tracking-wider text-violet-700">Deputy Head</p><h1 class="mt-1 text-xl font-extrabold">Mapping &amp; Credit Transfer</h1></div><form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Keluar</button></form></div>@include('components.portal-navigation')</header>
    <main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>@endif
        <section><h2 class="text-2xl font-extrabold">Completed CSA participants</h2><p class="mt-1 text-sm text-slate-500">Pilih peserta untuk memeriksa transkrip, additional courses, mapping, dan konversi GTS.</p></section>
        <section class="grid gap-4 lg:grid-cols-2">
            @forelse ($students as $item)
                @php($student = $item['student'])
                @php($readiness = $item['readiness'])
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3"><div><h3 class="font-bold">{{ $student->name }}</h3><p class="mt-1 text-xs text-slate-500">{{ $student->nim }} · {{ $student->university->name }} · {{ $student->csa_period }}</p></div><a href="{{ route('deputy.transfers.show', $student) }}" class="rounded-lg bg-violet-700 px-3 py-2 text-xs font-semibold text-white">Open workflow</a></div>
                    <div class="mt-4 flex flex-wrap gap-2"><span class="rounded-full bg-slate-100 px-3 py-1 text-xs">Transcript {{ $student->transcript?->confirmed_at ? 'confirmed' : 'not confirmed' }}</span><span class="rounded-full px-3 py-1 text-xs {{ $readiness['ready'] ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ collect($readiness['checks'])->filter(fn ($check) => $check['ok'])->count() }}/{{ count($readiness['checks']) }} ready checks</span></div>
                </article>
            @empty<p class="rounded-xl border border-slate-200 bg-white p-8 text-center text-slate-500">Belum ada peserta dengan status completed.</p>@endforelse
        </section>
    </main>
</body>
</html>
