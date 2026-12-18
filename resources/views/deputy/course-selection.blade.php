<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Course Selection | Deputy Head</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <div><p class="text-xs font-bold uppercase tracking-wider text-violet-700">Deputy Head</p><h1 class="mt-1 text-xl font-extrabold">Course Selection &amp; Review</h1></div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Keluar</button></form>
        </div>
        @include('components.portal-navigation')
    </header>
    <main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>@endif
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div><h2 class="font-bold">Student active plan and submission history</h2><p class="mt-1 text-xs text-slate-500">Pending courses count toward the planned credit totals.</p></div>
                <form method="GET" class="flex items-end gap-2">
                    <label class="text-xs font-semibold">Student
                        <select name="student_id" class="mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm" onchange="this.form.submit()">
                            @foreach ($students as $student)<option value="{{ $student->id }}" @selected($selectedStudent?->id === $student->id)>{{ $student->name }} · {{ $student->university->code }}</option>@endforeach
                        </select>
                    </label>
                </form>
            </div>
            @if ($selectedStudent)
                @php
                    $credits = (float) $activePlan->sum('credits');
                    $csCredits = (float) $activePlan->where('category', 'cs')->sum('credits');
                    $percentage = $credits > 0 ? (int) round($csCredits / $credits * 100) : 0;
                    $minimum = (float) ($selectedStudent->universityRuleForCsaPeriod()?->minimum_credits ?? 0);
                @endphp
                <div class="mt-5 grid gap-3 sm:grid-cols-3">
                    <div class="rounded-xl bg-slate-50 p-4"><p class="text-2xl font-extrabold">{{ rtrim(rtrim(number_format($credits, 2), '0'), '.') }} / {{ $minimum ?: '—' }}</p><p class="text-xs text-slate-500">Planned / minimum credits</p></div>
                    <div class="rounded-xl bg-slate-50 p-4"><p class="text-2xl font-extrabold">{{ rtrim(rtrim(number_format($csCredits, 2), '0'), '.') }}</p><p class="text-xs text-slate-500">CS-related credits</p></div>
                    <div class="rounded-xl p-4 {{ $percentage >= 50 ? 'bg-emerald-50' : 'bg-rose-50' }}"><p class="text-2xl font-extrabold">{{ $percentage }}%</p><p class="text-xs text-slate-500">CS credit proportion (min 50%)</p></div>
                </div>
                <div class="mt-5 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Course</th><th class="px-3 py-2">Credits</th><th class="px-3 py-2">Type</th><th class="px-3 py-2">Schedule</th><th class="px-3 py-2">Status</th></tr></thead>
                        <tbody class="divide-y">
                            @forelse ($activePlan as $submission)
                                <tr><td class="px-3 py-3"><span class="font-mono text-xs">{{ $submission->course_code }}</span> · {{ $submission->course_name }}<p class="mt-1 text-xs text-slate-500">{{ $submission->description }}</p></td><td class="px-3 py-3">{{ $submission->credits }}</td><td class="px-3 py-3">{{ $submission->category === 'cs' ? 'CS' : 'Non-CS' }}</td><td class="px-3 py-3">{{ $submission->schedule ?: '—' }}</td><td class="px-3 py-3">{{ ucfirst($submission->status) }}</td></tr>
                            @empty<tr><td colspan="5" class="px-3 py-8 text-center text-slate-400">No active plan courses.</td></tr>@endforelse
                        </tbody>
                    </table>
                </div>
                <h3 class="mt-6 font-bold">Approval &amp; Change History</h3>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Course</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Submitted</th><th class="px-3 py-2">Decided</th><th class="px-3 py-2">Decision note</th></tr></thead>
                        <tbody class="divide-y">@forelse ($submissionHistory as $submission)<tr><td class="px-3 py-3">{{ $submission->course_code }} · {{ $submission->course_name }}</td><td class="px-3 py-3">{{ ucfirst($submission->status) }}{{ $submission->is_active ? '' : ' · inactive' }}</td><td class="px-3 py-3">{{ $submission->submitted_at?->format('d M Y') ?? '—' }}</td><td class="px-3 py-3">{{ $submission->decided_at?->format('d M Y') ?? '—' }}</td><td class="px-3 py-3">{{ $submission->review_note ?: '—' }}</td></tr>@empty<tr><td colspan="5" class="px-3 py-8 text-center text-slate-400">No submissions.</td></tr>@endforelse</tbody>
                    </table>
                </div>
            @else
                <p class="mt-5 text-sm text-slate-500">Belum ada mahasiswa dengan pengajuan mata kuliah.</p>
            @endif
        </section>

        <section class="rounded-2xl border border-amber-200 bg-white p-5 shadow-sm">
            <h2 class="font-bold">Pending Review Queue (all students)</h2>
            <div class="mt-4 divide-y">
                @forelse ($pendingSubmissions as $submission)
                    <article class="grid gap-4 py-4 lg:grid-cols-3">
                        <div class="lg:col-span-2"><p class="font-semibold">{{ $submission->course_code }} · {{ $submission->course_name }} <span class="text-xs font-normal text-slate-500">({{ $submission->credits }} credits)</span></p><p class="mt-1 text-xs text-slate-500">{{ $submission->student->name }} · {{ $submission->student->university->name }} · {{ $submission->student->csa_period }}</p>@if ($submission->description)<p class="mt-2 text-sm text-slate-600">{{ $submission->description }}</p>@endif</div>
                        <div class="flex flex-col gap-2 sm:flex-row lg:flex-col">
                            <form method="POST" action="{{ route('deputy.submissions.approve', $submission) }}" class="flex-1">@csrf<textarea name="review_note" maxlength="2000" rows="2" class="w-full rounded-lg border px-3 py-2 text-xs" placeholder="Consultation note"></textarea><button class="mt-2 w-full rounded-lg bg-violet-700 px-3 py-2 text-xs font-semibold text-white">Approve</button></form>
                            <form method="POST" action="{{ route('deputy.submissions.reject', $submission) }}" class="flex-1">@csrf<textarea required name="review_note" maxlength="2000" rows="2" class="w-full rounded-lg border px-3 py-2 text-xs" placeholder="Required rejection reason"></textarea><button class="mt-2 w-full rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700">Reject</button></form>
                        </div>
                    </article>
                @empty<p class="py-6 text-sm text-slate-500">Tidak ada pengajuan yang menunggu review.</p>@endforelse
            </div>
        </section>
    </main>
</body>
</html>
