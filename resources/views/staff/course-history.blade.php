@extends($isDeputy ? 'layouts.deputy' : 'layouts.portal')

@section('title', 'Course History | '.$roleLabel)
@section('header-action')
    <a href="{{ route($backRoute) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-50">&larr; Dashboard</a>
@endsection

@section('content')
    <main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <x-page-heading
            title="Course History & Transcripts"
            :description="$isDeputy
                ? 'Tinjau riwayat mata kuliah dan konversi nilai dari transkrip terkonfirmasi.'
                : 'Lihat riwayat mata kuliah dan hasil konversi nilai dari transkrip terkonfirmasi.'"
        />
        <p class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm leading-6 text-sky-900">
            Staff view: participant identity, original grades, and conversions are visible for academic review.
        </p>

        <form method="GET" action="{{ route('staff.course-history') }}" class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label for="university_id" class="mb-1 block text-xs font-semibold text-slate-600">University</label>
                <select id="university_id" name="university_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option value="">All universities</option>
                    @foreach ($universities as $university)
                        <option value="{{ $university->id }}" @selected((string) ($filters['university_id'] ?? '') === (string) $university->id)>{{ $university->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="period" class="mb-1 block text-xs font-semibold text-slate-600">CSA Period</label>
                <select id="period" name="period" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option value="">All periods</option>
                    @foreach ($periods as $period)
                        <option value="{{ $period }}" @selected(($filters['period'] ?? '') === $period)>{{ $period }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="student_id" class="mb-1 block text-xs font-semibold text-slate-600">Student</label>
                <select id="student_id" name="student_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option value="">All students</option>
                    @foreach ($students as $student)
                        <option value="{{ $student->id }}" @selected((string) ($filters['student_id'] ?? '') === (string) $student->id)>{{ $student->name }} · {{ $student->nim }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="q" class="mb-1 block text-xs font-semibold text-slate-600">Search</label>
                <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Course, student, NIM">
            </div>
            <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                <button
                    type="submit"
                    @class([
                        'rounded-lg px-4 py-2 text-sm font-semibold text-white',
                        'bg-brand-700 hover:bg-brand-800' => $isDeputy,
                        'bg-sky-700 hover:bg-sky-800' => ! $isDeputy,
                    ])
                >Apply filters</button>
                <a href="{{ route('staff.course-history') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold hover:bg-slate-50">Clear</a>
            </div>
        </form>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Student</th>
                            <th class="px-4 py-3">University</th>
                            <th class="px-4 py-3">Period</th>
                            <th class="px-4 py-3">Code</th>
                            <th class="px-4 py-3">Course</th>
                            <th class="px-4 py-3 text-center">Credits</th>
                            <th class="px-4 py-3">Category</th>
                            <th class="px-4 py-3">Additional</th>
                            <th class="px-4 py-3 text-center">Original grade</th>
                            <th class="px-4 py-3 text-center">Converted (GTS)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($history as $course)
                            @php
                                $participant = $course->transcript->student;
                                $rule = $participant->universityRuleForCsaPeriod();
                                $convertedGrade = $rule?->gradeTransferRules
                                    ->firstWhere('source_grade', $course->original_grade)
                                    ?->binus_grade;
                            @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <p class="font-semibold">{{ $participant->name }}</p>
                                    <p class="tabular-nums text-[11px] text-slate-500">{{ $participant->nim }}</p>
                                </td>
                                <td class="px-4 py-3">{{ $participant->university->name }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $participant->csa_period }}</td>
                                <td class="px-4 py-3 tabular-nums text-xs">{{ $course->course_code }}</td>
                                <td class="px-4 py-3 font-medium">{{ $course->course_name }}</td>
                                <td class="px-4 py-3 text-center">{{ $course->credits }}</td>
                                <td class="px-4 py-3">{{ $course->category === 'cs' ? 'CS' : 'Non-CS' }}</td>
                                <td class="px-4 py-3">{{ $course->is_additional ? 'Additional Course' : '—' }}</td>
                                <td class="px-4 py-3 text-center"><span class="rounded-full bg-slate-100 px-2.5 py-1 tabular-nums text-xs font-semibold">{{ $course->original_grade }}</span></td>
                                <td class="px-4 py-3 text-center">
                                    @if ($convertedGrade)
                                        <span class="rounded-full bg-brand-50 px-2.5 py-1 tabular-nums text-xs font-semibold text-brand-ink">{{ $convertedGrade }}</span>
                                    @else
                                        <span class="rounded-full bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700">Not in GTS</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="px-4 py-10 text-center text-slate-400">No transcript records match the current filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="border-t border-slate-100 px-4 py-3 text-xs text-slate-500">{{ $history->count() }} transcript records</p>
        </section>
    </main>
@endsection
