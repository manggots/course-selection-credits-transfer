<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Universities &amp; Rules | Course Transfer</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-violet-700">Course Transfer</p>
                <h1 class="mt-1 text-xl font-extrabold">Universities &amp; Academic Rules</h1>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Keluar</button></form>
        </div>
        @include('components.portal-navigation')
    </header>

    <main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</div>@endif

        @if ($isDeputy)
            <details class="rounded-2xl border border-violet-200 bg-white p-5 shadow-sm" @if ($errors->any()) open @endif>
                <summary class="cursor-pointer font-bold">Add University &amp; Rules</summary>
                <form method="POST" action="{{ route('universities.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <label class="text-xs font-semibold">University name<input required name="name" value="{{ old('name') }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                    <label class="text-xs font-semibold">Code<input required name="code" value="{{ old('code') }}" maxlength="20" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                    <label class="text-xs font-semibold">Country<input required name="country" value="{{ old('country') }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                    <label class="text-xs font-semibold">Minimum credits<input required type="number" min="1" step="0.01" name="minimum_credits" value="{{ old('minimum_credits') }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                    <label class="text-xs font-semibold">Credit unit<input required name="credit_unit" value="{{ old('credit_unit') }}" placeholder="e.g. RSU credits" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                    <label class="text-xs font-semibold">Effective from<input required type="date" name="valid_from" value="{{ old('valid_from', now()->toDateString()) }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                    <label class="text-xs font-semibold sm:col-span-2">GTS rules (one source=BINUS grade per line)<textarea required name="grade_rules" rows="5" placeholder="A=A&#10;B+=AB&#10;B=B" class="mt-1 w-full rounded-lg border px-3 py-2 font-mono text-sm">{{ old('grade_rules') }}</textarea></label>
                    <label class="text-xs font-semibold sm:col-span-2">Notes<textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm">{{ old('notes') }}</textarea></label>
                    <button class="w-fit rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white">Save University &amp; GTS</button>
                </form>
            </details>
        @endif

        <section class="grid gap-5 lg:grid-cols-2">
            @forelse ($universities as $university)
                @php
                    $currentRule = $university->currentRule;
                    $latestRule = $university->rules->sortByDesc('version')->first();
                @endphp
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between gap-4">
                        <div><h2 class="font-bold">{{ $university->name }}</h2><p class="mt-1 text-xs text-slate-500">{{ $university->country }} · {{ $university->code }}</p></div>
                        @if ($currentRule)
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold">Min {{ $currentRule->minimum_credits }} · GTS v{{ $currentRule->version }}</span>
                        @elseif ($latestRule && $latestRule->valid_from->isFuture())
                            <span class="rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700">Next rules from {{ $latestRule->valid_from->format('d M Y') }}</span>
                        @else
                            <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">Rules missing</span>
                        @endif
                    </div>
                    @if ($currentRule)
                        <div class="mt-4 flex flex-wrap gap-2">
                            @foreach ($currentRule->gradeTransferRules as $grade)
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 font-mono text-xs">{{ $grade->source_grade }} → {{ $grade->binus_grade }}</span>
                            @endforeach
                        </div>
                        <p class="mt-3 text-xs text-slate-500">{{ $currentRule->credit_unit }} · effective {{ $currentRule->valid_from->format('d M Y') }}</p>
                        @if ($currentRule->notes)<p class="mt-1 text-xs text-slate-500">{{ $currentRule->notes }}</p>@endif
                    @endif
                    <details class="mt-4 border-t pt-3">
                        <summary class="cursor-pointer text-xs font-semibold text-slate-600">Rule version history ({{ $university->rules->count() }})</summary>
                        <ol class="mt-2 space-y-3 text-xs text-slate-500">
                            @foreach ($university->rules->sortByDesc('version') as $rule)
                                @php
                                    $ruleStatus = $currentRule?->id === $rule->id
                                        ? 'effective now'
                                        : ($rule->valid_from->isFuture() ? 'scheduled' : 'archived');
                                @endphp
                                <li>
                                    <p>
                                        v{{ $rule->version }} · {{ $rule->valid_from->format('d M Y') }}
                                        @if ($rule->valid_until) – {{ $rule->valid_until->format('d M Y') }} @endif
                                        · {{ $ruleStatus }} · Minimum {{ $rule->minimum_credits }} {{ $rule->credit_unit }}
                                    </p>
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @foreach ($rule->gradeTransferRules as $grade)
                                            <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono">{{ $grade->source_grade }} → {{ $grade->binus_grade }}</span>
                                        @endforeach
                                    </div>
                                    @if ($rule->notes)<p class="mt-1">{{ $rule->notes }}</p>@endif
                                </li>
                            @endforeach
                        </ol>
                    </details>
                    @if ($isDeputy)
                        <details class="mt-4 border-t pt-3">
                            <summary class="cursor-pointer text-xs font-semibold text-violet-700">Edit rules (creates a new version)</summary>
                            <form method="POST" action="{{ route('universities.update', $university) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                                @csrf @method('PUT')
                                <label class="text-xs font-semibold">Name<input required name="name" value="{{ $university->name }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                                <label class="text-xs font-semibold">Country<input required name="country" value="{{ $university->country }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                                <label class="text-xs font-semibold">Minimum credits<input required type="number" min="1" step="0.01" name="minimum_credits" value="{{ $latestRule?->minimum_credits }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                                <label class="text-xs font-semibold">Credit unit<input required name="credit_unit" value="{{ $latestRule?->credit_unit }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                                <label class="text-xs font-semibold">Effective from<input required type="date" name="valid_from" value="{{ old('valid_from', $university->next_valid_from) }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
                                <label class="text-xs font-semibold sm:col-span-2">GTS rules<textarea required name="grade_rules" rows="5" class="mt-1 w-full rounded-lg border px-3 py-2 font-mono text-sm">@foreach ($latestRule?->gradeTransferRules ?? [] as $grade){{ $grade->source_grade }}={{ $grade->binus_grade }}{{ "\n" }}@endforeach</textarea></label>
                                <label class="text-xs font-semibold sm:col-span-2">Notes<textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm">{{ $latestRule?->notes }}</textarea></label>
                                <button class="w-fit rounded-lg border border-violet-300 px-4 py-2 text-sm font-semibold text-violet-800">Save new version</button>
                            </form>
                        </details>
                    @endif
                </article>
            @empty
                <p class="rounded-xl border border-slate-200 bg-white p-8 text-center text-slate-500">Belum ada universitas.</p>
            @endforelse
        </section>
    </main>
</body>
</html>
