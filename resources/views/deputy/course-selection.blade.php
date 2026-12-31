@extends('layouts.deputy')

@section('title', 'Course Selection | Deputy Head')

@section('content')
    <main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>@endif
        <x-page-heading
            title="Course Selection"
            description="Lihat pengajuan mata kuliah mahasiswa dan status review."
        />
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
                    $activeCourseCount = $activePlan
                        ->pluck('course_code')
                        ->map(fn (string $courseCode): string => mb_strtoupper(trim($courseCode)))
                        ->filter()
                        ->unique()
                        ->count();
                @endphp
                <div class="mt-5 grid gap-3 sm:grid-cols-3">
                    <div class="rounded-xl bg-slate-50 p-4"><p class="text-2xl font-extrabold">{{ rtrim(rtrim(number_format($credits, 2), '0'), '.') }} / {{ $minimum ?: '—' }}</p><p class="text-xs text-slate-500">Planned / minimum credits</p></div>
                    <div class="rounded-xl bg-slate-50 p-4"><p class="text-2xl font-extrabold">{{ rtrim(rtrim(number_format($csCredits, 2), '0'), '.') }}</p><p class="text-xs text-slate-500">CS-related credits</p></div>
                    <div class="rounded-xl p-4 {{ $percentage >= 50 ? 'bg-emerald-50' : 'bg-rose-50' }}"><p class="text-2xl font-extrabold">{{ $percentage }}%</p><p class="text-xs text-slate-500">CS credit proportion (min 50%)</p></div>
                </div>
                <div class="mt-3 rounded-xl {{ $activeCourseCount >= 4 ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900' }} p-4 text-sm">
                    Rencana aktif memiliki {{ $activeCourseCount }}/4 course sumber berbeda.
                    @if ($activeCourseCount < 4)
                        Kurang {{ 4 - $activeCourseCount }} course sebelum CSA dapat ditandai completed.
                    @else
                        Syarat minimum course sumber terpenuhi.
                    @endif
                </div>
                <div class="mt-5 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Course</th><th class="px-3 py-2">Credits</th><th class="px-3 py-2">Type</th><th class="px-3 py-2">Schedule</th><th class="px-3 py-2">Status</th></tr></thead>
                        <tbody class="divide-y">
                            @forelse ($activePlan as $submission)
                                <tr><td class="px-3 py-3"><span class="tabular-nums text-xs">{{ $submission->course_code }}</span> · {{ $submission->course_name }}<p class="mt-1 text-xs text-slate-500">{{ $submission->description }}</p></td><td class="px-3 py-3">{{ $submission->credits }}</td><td class="px-3 py-3">{{ $submission->category === 'cs' ? 'CS' : 'Non-CS' }}</td><td class="px-3 py-3">{{ $submission->schedule ?: '—' }}</td><td class="px-3 py-3">{{ ucfirst($submission->status) }}</td></tr>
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

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="font-bold">Review status by student</h2>
                <p class="mt-1 text-sm text-slate-600">Keputusan approve/reject dilakukan di tahap Course Selection &amp; Review pada Student Journey.</p>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($pendingSubmissions as $submission)
                    <article class="flex flex-wrap items-center justify-between gap-4 px-5 py-4">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $submission->course_code }} · {{ $submission->course_name }}</p>
                            <p class="mt-1 text-sm text-slate-600">{{ $submission->student->name }} · {{ $submission->student->nim }} · {{ $submission->student->university->name }} · {{ $submission->student->csa_period }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $submission->credits }} credits · Submitted {{ $submission->submitted_at?->format('d M Y') ?? '—' }}</p>
                        </div>
                        <a href="{{ route('deputy.transfers.show', $submission->student) }}" class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">Open Student Journey</a>
                    </article>
                @empty
                    <p class="px-5 py-8 text-center text-sm text-slate-600">Tidak ada pengajuan yang menunggu review.</p>
                @endforelse
            </div>
        </section>
    </main>
@endsection
