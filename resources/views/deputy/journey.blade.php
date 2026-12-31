@extends('layouts.deputy')

@section('title', 'Student Journey | '.$student->name)

@section('content')
@php
    $statusLabels = [
        'completed' => 'Completed',
        'in_progress' => 'In Progress',
        'locked' => 'Locked',
        'needs_rework' => 'Needs Rework',
    ];
    $statusClasses = [
        'completed' => 'bg-emerald-100 text-emerald-800',
        'in_progress' => 'bg-sky-100 text-sky-800',
        'locked' => 'bg-slate-100 text-slate-600',
        'needs_rework' => 'bg-rose-100 text-rose-800',
    ];
    $checkByKey = collect($readiness['checks'])->keyBy('key');
    $gtsCovered = $checkByKey->get('gts_coverage')['ok'] ?? false;
    $mappingChecks = $checkByKey->only([
        'transcript_confirmed',
        'unapproved_courses_reviewed',
        'duplicates_resolved',
        'additional_reviewed',
        'eligibility_reviewed',
        'eligible_courses_mapped',
        'mapping_complete',
    ]);
    $mappingReady = $mappingChecks->every(fn ($check) => $check['ok']);
    $activePlan = $submissions->filter(fn ($submission) => $submission->is_active && $submission->status !== 'rejected');
    $plannedCredits = (float) $activePlan->sum('credits');
    $plannedCsCredits = (float) $activePlan->where('category', 'cs')->sum('credits');
    $plannedCsPercentage = $plannedCredits > 0 ? round($plannedCsCredits / $plannedCredits * 100, 2) : 0;
    $currentRule = $student->universityRuleForCsaPeriod();
    $reservedBinusIds = $mappings->pluck('binus_course_id')->all();
    $editableSteps = [];
    foreach ($journey['steps'] as $stepNumber => $stepState) {
        $editableSteps[$stepNumber] = in_array($stepState['status'], ['in_progress', 'needs_rework'], true);
    }
@endphp

<main class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
    @if (session('status'))
        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</div>
    @endif

    <x-page-heading
        title="Student Journey"
        description="Tinjau tahapan mahasiswa dan lanjutkan proses review, transkrip, mapping, konversi, dan FTN."
    />
    <div>
        <a href="{{ route('deputy.transfers.index') }}" class="text-sm font-semibold text-sky-700">&larr; Daftar mahasiswa</a>
        <section class="journey-identity mt-3 overflow-hidden rounded-xl p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-5">
                <div>
                    <h2 class="text-2xl font-extrabold sm:text-3xl">{{ $student->name }}</h2>
                    <p class="mt-2 text-sm text-slate-600">{{ $student->nim }} <span class="px-1">·</span> {{ $student->university->name }} <span class="px-1">·</span> {{ $student->csa_period }}</p>
                </div>
                <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-slate-800">
                    <p class="text-[11px] text-slate-500">Participant status</p>
                    <p class="mt-1 font-bold">{{ ucfirst($student->status) }}</p>
                    <p class="mt-2 text-[11px] text-slate-500">Tahap aktif</p>
                    <p class="font-semibold">{{ $journey['steps'][$journey['current_step']]['title'] }}</p>
                </div>
            </div>
            <div class="mt-6">
                <div class="flex items-center justify-between text-xs text-slate-600">
                    <span>Progress journey</span>
                    <span>{{ $journey['progress'] }}/8 tahap</span>
                </div>
                <div class="journey-progress-track mt-2 h-2 overflow-hidden rounded-full">
                    <div class="journey-progress-fill h-full rounded-full" style="width: {{ (int) round($journey['progress'] / 8 * 100) }}%"></div>
                </div>
                <ol class="mt-4 grid grid-cols-4 gap-2 text-center sm:grid-cols-8">
                    @foreach ($journey['steps'] as $stepNumber => $stepState)
                        <li class="min-w-0">
                            <span class="journey-step-number mx-auto grid size-7 place-items-center rounded-full text-xs font-bold {{ $stepState['status'] === 'completed' ? 'is-completed' : ($stepState['status'] === 'needs_rework' ? 'is-rework' : ($stepState['active'] ? 'is-current' : '')) }}">
                                {{ $stepState['status'] === 'completed' ? '✓' : $stepNumber }}
                            </span>
                            <span class="mt-1 block truncate text-xs text-slate-600" title="{{ $stepState['title'] }}">{{ $stepState['title'] }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>
    </div>

    @if ($journey['correction'])
        <section class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900">
            <p class="font-bold">Koreksi sedang berlangsung dari Step {{ $journey['correction']->step }}</p>
            <p class="mt-1">{{ $journey['correction']->reason }}</p>
            <p class="mt-2 text-xs text-rose-800">Tahap lanjutan yang terdampak akan dibuka kembali setelah prasyarat sebelumnya selesai. Riwayat FTN lama tetap tersimpan tetapi tidak berlaku.</p>
        </section>
    @endif

    @if ($journey['legacy_ftns']->isNotEmpty())
        <section class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950">
            <h2 class="font-bold">FTN lama tetap tersimpan</h2>
            <p class="mt-1">Dokumen yang dibuat sebelum aturan konfirmasi Journey baru tetap dapat diunduh dan tidak otomatis diinvalidasi. Dokumen tersebut tidak menandai Journey baru sebagai selesai; selesaikan tahap baru dan buat FTN baru untuk menyelesaikannya.</p>
            <ul class="mt-3 space-y-2">
                @foreach ($journey['legacy_ftns'] as $legacyFtn)
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white/80 px-3 py-2">
                        <span>FTN lama v{{ $legacyFtn->version }} · {{ $legacyFtn->generated_at?->format('d M Y H:i') }}</span>
                        <a href="{{ route('deputy.ftns.download', $legacyFtn) }}" class="font-semibold text-sky-800">Unduh dokumen lama</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section aria-label="Modul student journey" class="space-y-3">
        @foreach ($journey['steps'] as $number => $step)
            @php
                $editable = $editableSteps[$number];
                $canReopenCorrection = $step['status'] === 'completed'
                    && ($journey['correction'] === null || $number < $journey['correction']->step);
            @endphp
            @if ($step['can_open'])
                <details class="group overflow-hidden rounded-2xl border {{ $step['active'] ? 'border-sky-300 shadow-md deputy-step-active' : 'border-slate-200 shadow-sm' }} bg-white" @if ($step['active']) open @endif>
                    <summary class="flex cursor-pointer list-none flex-wrap items-center gap-3 px-4 py-4 sm:px-5 [&::-webkit-details-marker]:hidden">
                        <span class="grid size-9 shrink-0 place-items-center rounded-full {{ $step['status'] === 'completed' ? 'bg-emerald-100 text-emerald-800' : ($step['status'] === 'needs_rework' ? 'bg-rose-100 text-rose-800' : 'bg-sky-100 text-sky-800') }} font-bold">
                            {{ $step['status'] === 'completed' ? '✓' : $number }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold">{{ $step['title'] }}</span>
                            @if ($step['reason'] && $step['status'] !== 'completed')
                                <span class="mt-1 block text-xs text-slate-500">{{ $step['reason'] }}</span>
                            @endif
                        </span>
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $statusClasses[$step['status']] }}">{{ $statusLabels[$step['status']] }}</span>
                        <span aria-hidden="true" class="ml-1 text-slate-400 transition group-open:rotate-180">⌄</span>
                    </summary>
                    <div class="border-t border-slate-100 p-4 sm:p-5">
                        @switch($number)
                            @case(1)
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div class="rounded-xl bg-slate-50 p-4"><p class="text-2xl font-extrabold">{{ number_format($plannedCredits, 1) }}</p><p class="text-xs text-slate-500">Kredit rencana aktif</p></div>
                                    <div class="rounded-xl bg-slate-50 p-4"><p class="text-2xl font-extrabold">{{ number_format($plannedCsCredits, 1) }}</p><p class="text-xs text-slate-500">Kredit CS</p></div>
                                    <div class="rounded-xl p-4 {{ $plannedCsPercentage >= 50 ? 'bg-emerald-50' : 'bg-amber-50' }}"><p class="text-2xl font-extrabold">{{ number_format($plannedCsPercentage, 1) }}%</p><p class="text-xs text-slate-500">Rasio CS (minimum 50%)</p></div>
                                </div>
                                <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm text-slate-600">CSA tetap berjalan selama peserta berstatus active. Deputy dapat terus meninjau pengajuan dan melihat seluruh riwayat keputusan.</p>
                                    <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">{{ $journey['pending_count'] }} pengajuan pending</span>
                                </div>
                                <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200">
                                    <table class="w-full min-w-[720px] text-left text-sm">
                                        <thead class="bg-slate-50 text-[11px] uppercase text-slate-500"><tr><th class="px-3 py-2">Course</th><th class="px-3 py-2">Credits</th><th class="px-3 py-2">Kategori</th><th class="px-3 py-2">Jadwal</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Keputusan</th></tr></thead>
                                        <tbody class="divide-y divide-slate-100">
                                            @forelse ($submissions as $submission)
                                                <tr>
                                                    <td class="px-3 py-3"><span class="tabular-nums text-xs">{{ $submission->course_code }}</span> · {{ $submission->course_name }}@if ($submission->description)<p class="mt-1 text-xs text-slate-500">{{ $submission->description }}</p>@endif</td>
                                                    <td class="px-3 py-3">{{ $submission->credits }}</td>
                                                    <td class="px-3 py-3">{{ $submission->category === 'cs' ? 'CS' : 'Non-CS' }}</td>
                                                    <td class="px-3 py-3">{{ $submission->schedule ?: '—' }}</td>
                                                    <td class="px-3 py-3"><span class="rounded-full px-2 py-1 text-xs {{ $submission->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : ($submission->status === 'rejected' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700') }}">{{ ucfirst($submission->status) }}{{ $submission->is_active ? '' : ' · inactive' }}</span></td>
                                                    <td class="px-3 py-3">
                                                        @if ($submission->status === 'pending' && $submission->is_active && $student->status === 'active')
                                                            <div class="flex min-w-52 flex-col gap-2">
                                                                <form method="POST" action="{{ route('deputy.submissions.approve', $submission) }}" class="flex gap-1">@csrf<input type="hidden" name="return_to" value="journey"><input name="review_note" maxlength="2000" class="min-w-0 flex-1 rounded border border-slate-300 px-2 py-1 text-xs" placeholder="Catatan (opsional)"><button class="rounded bg-emerald-700 px-2 py-1 text-xs font-bold text-white">Approve</button></form>
                                                                <form method="POST" action="{{ route('deputy.submissions.reject', $submission) }}" class="flex gap-1">@csrf<input type="hidden" name="return_to" value="journey"><input required name="review_note" maxlength="2000" class="min-w-0 flex-1 rounded border border-slate-300 px-2 py-1 text-xs" placeholder="Alasan wajib"><button class="rounded border border-rose-300 px-2 py-1 text-xs font-bold text-rose-700">Reject</button></form>
                                                            </div>
                                                        @else
                                                            <span class="text-xs text-slate-500">{{ $submission->review_note ?: '—' }}</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="6" class="px-3 py-8 text-center text-sm text-slate-500">Belum ada pengajuan course.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                                @if ($canReopenCorrection)
                                    <details class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3">
                                        <summary class="cursor-pointer text-sm font-semibold text-amber-900">Reopen for Correction</summary>
                                        <form method="POST" action="{{ route('deputy.journey.reopen-correction', $student) }}" class="mt-3 space-y-2">@csrf<input type="hidden" name="step" value="1"><p class="text-xs text-amber-900">Peserta kembali ke active; transkrip, mapping, konversi, dan FTN terdampak akan diminta untuk diperiksa ulang.</p><textarea required minlength="5" maxlength="2000" name="reason" rows="2" class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm" placeholder="Alasan koreksi"></textarea><button class="rounded-lg border border-amber-300 px-3 py-2 text-sm font-semibold text-amber-900">Buka Step 1 untuk koreksi</button></form>
                                    </details>
                                @endif
                                @break
                            @case(2)
                                <div class="max-w-3xl rounded-xl {{ $journey['pending_count'] > 0 ? 'bg-amber-50 text-amber-900' : 'bg-sky-50 text-sky-900' }} p-4">
                                    <p class="font-semibold">{{ $journey['pending_count'] > 0 || $journey['active_course_count'] < 4 ? 'CSA belum dapat diselesaikan.' : 'Tidak ada pengajuan pending.' }}</p>
                                    <p class="mt-1 text-sm">
                                        @if ($journey['pending_count'] > 0)
                                            Selesaikan seluruh review atau pastikan pengajuan pending ditarik sebelum menetapkan completed.
                                        @elseif ($journey['active_course_count'] < 4)
                                            Rencana aktif saat ini memiliki {{ $journey['active_course_count'] }}/4 course sumber berbeda; kurang {{ $journey['missing_active_course_count'] }} course.
                                        @else
                                            Step 2 dapat dilakukan terpisah dari review plan. Setelah completed, tahap transkrip akan terbuka.
                                        @endif
                                    </p>
                                    @if ($student->status === 'active' && $journey['pending_count'] === 0 && $journey['active_course_count'] >= 4)
                                        <form method="POST" action="{{ route('staff.students.status', $student) }}" class="mt-4">@csrf @method('PATCH')<input type="hidden" name="status" value="completed"><button class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white">Tandai CSA completed</button></form>
                                    @elseif ($student->status === 'completed')
                                        <p class="mt-3 text-xs font-semibold">CSA ditandai completed. Transkrip dapat diproses di Step 3.</p>
                                    @endif
                                </div>
                                @if ($canReopenCorrection)
                                    <details class="mt-4 max-w-3xl rounded-xl border border-amber-200 bg-amber-50 p-3">
                                        <summary class="cursor-pointer text-sm font-semibold text-amber-900">Reopen for Correction</summary>
                                        <form method="POST" action="{{ route('deputy.journey.reopen-correction', $student) }}" class="mt-3 space-y-2">@csrf<input type="hidden" name="step" value="2"><p class="text-xs text-amber-900">Status peserta kembali active dan semua tahap transfer terdampak harus dikonfirmasi ulang.</p><textarea required minlength="5" maxlength="2000" name="reason" rows="2" class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm" placeholder="Alasan koreksi"></textarea><button class="rounded-lg border border-amber-300 px-3 py-2 text-sm font-semibold text-amber-900">Buka Step 2 untuk koreksi</button></form>
                                    </details>
                                @endif
                                @break
                            @case(3)
                                <div class="flex flex-wrap items-end justify-between gap-4">
                                    <div><h3 class="font-bold">Upload dan verifikasi transkrip</h3><p class="mt-1 text-xs text-slate-500">CSV/XLSX: Course Code, Course Name, Credits, Grade, Category. Identitas diperiksa manual oleh Deputy.</p></div>
                                    @if ($editable)
                                        <form method="POST" action="{{ route('deputy.transfers.transcript', $student) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">@csrf<label class="text-xs font-semibold">File transkrip<input required type="file" name="file" accept=".csv,.xlsx" class="mt-1 block max-w-xs text-xs"></label><button class="rounded-lg bg-brand-700 px-3 py-2 text-xs font-semibold text-white">Upload</button></form>
                                    @endif
                                </div>
                                @if ($transcript)
                                    <div class="mt-4 flex flex-wrap gap-2 text-xs">
                                        <span class="rounded-full bg-slate-100 px-3 py-1">Versi {{ $transcript->version }}</span>
                                        <span class="rounded-full bg-slate-100 px-3 py-1">Upload {{ $transcript->uploaded_at?->format('d M Y H:i') ?? '—' }}</span>
                                        <span class="rounded-full px-3 py-1 {{ $transcript->confirmed_at ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $transcript->confirmed_at ? 'Confirmed' : 'Awaiting confirmation' }}</span>
                                    </div>
                                    @if ($editable && ! $transcript->confirmed_at)
                                        <form method="POST" action="{{ route('deputy.transfers.confirm-transcript', $student) }}" class="mt-4 rounded-xl border border-slate-200 p-4">@csrf<label class="flex items-start gap-2 text-sm"><input required type="checkbox" name="identity_confirmed" value="1" class="mt-1 rounded border-slate-300"><span>Saya telah memeriksa secara manual bahwa transkrip ini milik {{ $student->name }} ({{ $student->nim }}).</span></label><button class="mt-3 rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white">Konfirmasi transkrip</button></form>
                                    @endif
                                    <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200">
                                        <table class="w-full min-w-[950px] text-left text-sm">
                                            <thead class="bg-slate-50 text-[11px] uppercase text-slate-500"><tr><th class="px-3 py-2">Course</th><th class="px-3 py-2">Credits</th><th class="px-3 py-2">Nilai / GTS</th><th class="px-3 py-2">Requires Review</th><th class="px-3 py-2">Duplikasi</th></tr></thead>
                                            <tbody class="divide-y divide-slate-100">
                                                @forelse ($courses as $course)
                                                    @php
                                                        $normalizedCode = mb_strtoupper(preg_replace('/\s+/', ' ', trim($course->course_code)));
                                                        $duplicateGroup = $courses->filter(fn ($item) => mb_strtoupper(preg_replace('/\s+/', ' ', trim($item->course_code))) === $normalizedCode);
                                                    @endphp
                                                    <tr>
                                                        <td class="px-3 py-3"><span class="tabular-nums text-xs">{{ $course->course_code }}</span> · {{ $course->course_name }}<p class="mt-1 text-xs text-slate-500">{{ $course->category === 'cs' ? 'CS' : 'Non-CS' }}</p></td>
                                                        <td class="px-3 py-3">{{ $course->credits }}</td>
                                                        <td class="px-3 py-3">{{ $course->original_grade }} → {{ $readiness['grades']->get($course->original_grade) ?? 'Tidak tercakup GTS' }}</td>
                                                        <td class="px-3 py-3">
                                                            @if (! $course->requires_review)
                                                                <span class="text-emerald-700">Approved course</span>
                                                            @elseif ($course->reviewed && $course->review_decision !== null && trim((string) $course->review_note) !== '')
                                                                <span class="font-semibold {{ $course->review_decision === 'discrepancy' ? 'text-amber-700' : 'text-emerald-700' }}">{{ $course->review_decision === 'discrepancy' ? 'Discrepancy noted' : 'Verified' }}</span>
                                                                <p class="mt-1 max-w-xs text-xs text-slate-500">{{ $course->review_note }}</p>
                                                            @elseif ($editable)
                                                                <form method="POST" action="{{ route('deputy.transfers.review-course', [$student, $course]) }}" class="min-w-56 space-y-1">@csrf<label class="sr-only" for="review-{{ $course->id }}">Keputusan review</label><select id="review-{{ $course->id }}" name="review_decision" required class="w-full rounded border border-amber-300 px-2 py-1 text-xs"><option value="">Pilih keputusan review</option><option value="verified">Verified</option><option value="discrepancy">Discrepancy noted</option></select><textarea required minlength="3" name="review_note" maxlength="2000" rows="2" class="w-full rounded border border-amber-300 px-2 py-1 text-xs" placeholder="Catatan Deputy"></textarea><button class="rounded border border-amber-300 px-2 py-1 text-xs font-semibold text-amber-900">Simpan review</button></form>
                                                            @else
                                                                <span class="rounded-full bg-amber-50 px-2 py-1 text-xs font-semibold text-amber-800">Requires Review</span>
                                                            @endif
                                                        </td>
                                                        <td class="px-3 py-3">
                                                            @if ($course->duplicate_status === 'pending' && $editable)
                                                                <form method="POST" action="{{ route('deputy.transfers.resolve-duplicate', [$student, $course]) }}" class="min-w-56 space-y-1">@csrf<label class="text-[10px] text-amber-800">Pilih satu baris yang dihitung</label><select required name="counted_course_id" class="w-full rounded border border-amber-300 px-2 py-1 text-xs">@foreach ($duplicateGroup as $duplicateCourse)<option value="{{ $duplicateCourse->id }}">{{ $duplicateCourse->course_code }} · {{ $duplicateCourse->credits }} · {{ $duplicateCourse->original_grade }}</option>@endforeach</select><input required name="resolution_note" maxlength="2000" class="w-full rounded border border-amber-300 px-2 py-1 text-xs" placeholder="Alasan resolusi"><button class="rounded border border-amber-300 px-2 py-1 text-xs font-semibold text-amber-900">Selesaikan duplikasi</button></form>
                                                            @elseif ($course->duplicate_status === 'counted')
                                                                <span class="text-emerald-700">Counted once</span><p class="mt-1 text-xs text-slate-500">{{ $course->duplicate_resolution_note }}</p>
                                                            @elseif ($course->duplicate_status === 'excluded')
                                                                <span class="text-slate-500">Excluded</span>
                                                            @elseif ($course->duplicate_status === 'pending')
                                                                <span class="text-amber-700">Pending review</span>
                                                            @else
                                                                <span class="text-slate-400">—</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @empty
                                                    <tr><td colspan="5" class="px-3 py-8 text-center text-sm text-slate-500">Belum ada course dari transkrip.</td></tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                    @if ($transcriptRevisions->isNotEmpty())
                                        <details class="mt-4 rounded-xl border border-slate-200 p-3"><summary class="cursor-pointer text-sm font-semibold">Riwayat transkrip versi sebelumnya</summary><ul class="mt-3 space-y-2 text-xs text-slate-600">@foreach ($transcriptRevisions as $revision)<li class="rounded-lg bg-slate-50 p-3">Versi {{ $revision->version }} · {{ $revision->uploaded_at?->format('d M Y H:i') ?? '—' }} · {{ count($revision->courses) }} course · {{ $revision->confirmed_at ? 'pernah dikonfirmasi' : 'belum dikonfirmasi' }}</li>@endforeach</ul></details>
                                    @endif
                                @else
                                    <p class="mt-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-900">Belum ada transkrip. Upload transkrip untuk memulai verifikasi.</p>
                                @endif
                                @if ($canReopenCorrection)
                                    <details class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3"><summary class="cursor-pointer text-sm font-semibold text-amber-900">Reopen for Correction</summary><form method="POST" action="{{ route('deputy.journey.reopen-correction', $student) }}" class="mt-3 space-y-2">@csrf<input type="hidden" name="step" value="3"><p class="text-xs text-amber-900">Konfirmasi transkrip dan seluruh langkah lanjutan yang terdampak akan diminta ulang. Data versi lama tetap disimpan.</p><textarea required minlength="5" maxlength="2000" name="reason" rows="2" class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm" placeholder="Alasan koreksi"></textarea><button class="rounded-lg border border-amber-300 px-3 py-2 text-sm font-semibold text-amber-900">Buka Step 3 untuk koreksi</button></form></details>
                                @endif
                                @break
                            @case(4)
                                <div class="grid gap-3 sm:grid-cols-4">
                                    <div class="rounded-xl bg-slate-50 p-3"><p class="text-lg font-extrabold">{{ number_format($readiness['totalCredits'], 1) }}</p><p class="text-xs text-slate-500">Total transkrip</p></div>
                                    <div class="rounded-xl bg-amber-50 p-3"><p class="text-lg font-extrabold">{{ number_format($readiness['additionalCredits'], 1) }}</p><p class="text-xs text-slate-500">Additional</p></div>
                                    <div class="rounded-xl bg-slate-50 p-3"><p class="text-lg font-extrabold">{{ number_format($readiness['countedCredits'], 1) }}</p><p class="text-xs text-slate-500">Kredit terhitung</p></div>
                                    <div class="rounded-xl bg-slate-50 p-3"><p class="text-lg font-extrabold">{{ number_format($readiness['minimumCredits'], 1) }}</p><p class="text-xs text-slate-500">Minimum universitas</p></div>
                                </div>
                                <p class="mt-3 text-xs text-slate-600">Rasio CS {{ number_format($readiness['csPercentage'], 2) }}% dihitung dari seluruh kredit transkrip; additional tidak mengubah rasio dan tidak masuk mapping.</p>
                                <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200">
                                    <table class="w-full min-w-[720px] text-left text-sm"><thead class="bg-slate-50 text-[11px] uppercase text-slate-500"><tr><th class="px-3 py-2">Course</th><th class="px-3 py-2">Credit</th><th class="px-3 py-2">Duplicate status</th><th class="px-3 py-2">Additional</th></tr></thead><tbody class="divide-y divide-slate-100">
                                        @forelse ($courses as $course)
                                            <tr><td class="px-3 py-3">{{ $course->course_code }} · {{ $course->course_name }}</td><td class="px-3 py-3">{{ $course->credits }}</td><td class="px-3 py-3">{{ ucfirst($course->duplicate_status) }}</td><td class="px-3 py-3">@if (in_array($course->duplicate_status, ['pending', 'excluded'], true))<span class="text-slate-400">Tidak dapat ditetapkan</span>@elseif ($editable)<form method="POST" action="{{ route('deputy.transfers.additional', [$student, $course]) }}">@csrf<input type="hidden" name="is_additional" value="{{ $course->is_additional ? 0 : 1 }}"><button class="rounded-lg border px-3 py-1.5 text-xs font-semibold {{ $course->is_additional ? 'border-amber-300 text-amber-900' : 'border-slate-300 text-slate-700' }}">{{ $course->is_additional ? 'Additional · hapus' : 'Tandai additional' }}</button></form>@else<span>{{ $course->is_additional ? 'Additional Course' : 'No' }}</span>@endif</td></tr>
                                        @empty
                                            <tr><td colspan="4" class="px-3 py-8 text-center text-sm text-slate-500">Transkrip belum tersedia.</td></tr>
                                        @endforelse
                                    </tbody></table>
                                </div>
                                @if ($transcript && $editable)
                                    <form method="POST" action="{{ route('deputy.transfers.confirm-additional-review', $student) }}" class="mt-4 rounded-xl border border-slate-200 p-4">@csrf<label class="flex items-start gap-2 text-sm"><input required type="checkbox" name="review_confirmed" value="1" class="mt-1 rounded border-slate-300"><span>Saya sudah memeriksa additional course. Jika tidak ada, saya mengonfirmasi <strong>No Additional Course</strong>.</span></label><label class="mt-3 block text-xs font-semibold text-slate-600">Catatan (opsional)<textarea name="additional_review_note" maxlength="2000" rows="2" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal"></textarea></label><button class="mt-3 rounded-lg bg-brand-700 px-3 py-2 text-sm font-semibold text-white">Konfirmasi review additional</button></form>
                                @elseif ($transcript?->additional_reviewed_at)
                                    <p class="mt-4 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">Review dikonfirmasi {{ $transcript->additional_reviewed_at->format('d M Y H:i') }}. {{ $transcript->additional_review_note ?: 'No additional note.' }}</p>
                                @endif
                                @if ($canReopenCorrection)
                                    <details class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3"><summary class="cursor-pointer text-sm font-semibold text-amber-900">Reopen for Correction</summary><form method="POST" action="{{ route('deputy.journey.reopen-correction', $student) }}" class="mt-3 space-y-2">@csrf<input type="hidden" name="step" value="4"><p class="text-xs text-amber-900">Review additional dibuka ulang; keputusan eligibility, mapping, konversi, dan FTN terkait akan perlu dikonfirmasi kembali.</p><textarea required minlength="5" maxlength="2000" name="reason" rows="2" class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm" placeholder="Alasan koreksi"></textarea><button class="rounded-lg border border-amber-300 px-3 py-2 text-sm font-semibold text-amber-900">Buka Step 4 untuk koreksi</button></form></details>
                                @endif
                                @break
                            @case(5)
                                <p class="text-sm text-slate-600">Deputy menetapkan kelayakan transfer secara manual. Review approval sebelumnya tidak menentukan kelayakan. Course yang tidak eligible tetap tersimpan dan tetap dihitung dalam kredit/rasi transkrip, tetapi tidak dimapping.</p>
                                <p class="mt-2 text-sm text-slate-600">Mapping membutuhkan minimal 4 course sumber yang eligible. Setiap course sumber dapat memiliki total elective hingga 6 SKS.</p>
                                <div class="mt-4 space-y-3">
                                    @forelse ($readiness['countedCourses'] as $course)
                                        <article class="rounded-xl border border-slate-200 p-4">
                                            <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="font-semibold">{{ $course->course_code }} · {{ $course->course_name }}</p><p class="mt-1 text-xs text-slate-500">{{ $course->credits }} credits · {{ $course->original_grade }} · {{ $course->category === 'cs' ? 'CS' : 'Non-CS' }}</p></div><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $course->transfer_eligible === true ? 'bg-emerald-50 text-emerald-700' : ($course->transfer_eligible === false ? 'bg-slate-100 text-slate-700' : 'bg-amber-50 text-amber-800') }}">{{ $course->transfer_eligible === true ? 'Eligible' : ($course->transfer_eligible === false ? 'Not eligible' : 'Belum dinilai') }}</span></div>
                                            @if ($editable)
                                                <form method="POST" action="{{ route('deputy.transfers.eligibility', [$student, $course]) }}" class="mt-3 grid gap-2 sm:grid-cols-[13rem_1fr_auto]">@csrf<label class="text-xs font-semibold text-slate-600">Kelayakan<select name="transfer_eligible" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"><option value="">Pilih</option><option value="1" @selected($course->transfer_eligible === true)>Eligible</option><option value="0" @selected($course->transfer_eligible === false)>Not eligible</option></select></label><label class="text-xs font-semibold text-slate-600">Alasan jika Not eligible<input name="transfer_eligibility_note" value="{{ $course->transfer_eligibility_note }}" maxlength="2000" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal"></label><button class="self-end rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold">Simpan keputusan</button></form>
                                            @elseif ($course->transfer_eligibility_note)
                                                <p class="mt-2 text-xs text-slate-500">{{ $course->transfer_eligibility_note }}</p>
                                            @endif
                                            @if ($course->transfer_eligible === true)
                                                @php
                                                    $currentMappings = $mappings->where('transcript_course_id', $course->id);
                                                    $currentMappingSks = (int) $currentMappings->sum(fn ($mapping) => $mapping->binusCourse->sks);
                                                @endphp
                                                <div class="mt-3 flex flex-wrap gap-2">@forelse ($currentMappings as $mapping)<span class="rounded-full bg-sky-50 px-2.5 py-1 text-xs text-sky-800">{{ $mapping->binusCourse->code }} · {{ $mapping->binusCourse->sks }} SKS @if ($editable)<form method="POST" action="{{ route('deputy.transfers.mapping-remove', [$student, $course, $mapping->binusCourse]) }}" class="inline">@csrf @method('DELETE')<button aria-label="Hapus {{ $mapping->binusCourse->code }}" class="ml-1 font-bold">×</button></form>@endif</span>@empty<span class="text-xs italic text-slate-400">Belum dipetakan</span>@endforelse</div>
                                                <p class="mt-2 text-xs text-slate-500">{{ $currentMappingSks }}/6 SKS elective untuk course sumber ini.</p>
                                                @if ($editable)
                                                    @php
                                                        $availableBinus = $binusCourses->reject(
                                                            fn ($binus) => in_array($binus->id, $reservedBinusIds, true)
                                                                || $currentMappingSks + (int) $binus->sks > 6
                                                        );
                                                    @endphp
                                                    @if ($availableBinus->isNotEmpty())<form method="POST" action="{{ route('deputy.transfers.mapping-add', [$student, $course]) }}" class="mt-3 flex flex-wrap items-end gap-2">@csrf<label class="min-w-64 flex-1 text-xs font-semibold text-slate-600">Elective BINUS<select name="binus_course_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">@foreach ($availableBinus as $binus)<option value="{{ $binus->id }}">{{ $binus->code }} · {{ $binus->name }} · {{ $binus->sks }} SKS</option>@endforeach</select></label><button class="rounded-lg bg-slate-800 px-3 py-2 text-xs font-semibold text-white">Tambah mapping</button></form>@else<p class="mt-3 text-xs italic text-slate-500">Tidak ada elective yang dapat ditambahkan karena batas 6 SKS untuk course sumber ini sudah tercapai atau tidak ada elective yang tersisa.</p>@endif
                                                @endif
                                            @endif
                                        </article>
                                    @empty
                                        <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-500">Tidak ada course eligible untuk dipetakan. Periksa transcript dan additional review.</p>
                                    @endforelse
                                </div>
                                <div class="mt-4 rounded-xl bg-slate-50 p-4">
                                    @php
                                        $mappedSks = (int) $mappings->sum(fn ($mapping) => $mapping->binusCourse->sks);
                                    @endphp
                                    <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-bold">Cakupan BINUS</p><p class="tabular-nums text-sm font-bold">{{ $mappings->pluck('binus_course_id')->unique()->count() }}/9 elective · {{ $mappedSks }}/20 SKS</p></div>
                                    <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">@foreach ($binusCourses as $binus)<div class="flex items-center justify-between gap-2 rounded-lg border bg-white px-3 py-2 text-xs"><span class="tabular-nums font-semibold">{{ $binus->code }}</span><span class="min-w-0 flex-1 truncate px-1">{{ $binus->name }}</span><span>{{ $binus->sks }} SKS</span><span class="{{ in_array($binus->id, $reservedBinusIds, true) ? 'text-emerald-700' : 'text-slate-400' }}">{{ in_array($binus->id, $reservedBinusIds, true) ? 'Used' : 'Open' }}</span></div>@endforeach</div>
                                </div>
                                @if ($editable && $mappingReady)
                                    @if (! $journey['readiness']['mappingConfirmed'])
                                        <form method="POST" action="{{ route('deputy.transfers.confirm-mapping', $student) }}" class="mt-4">@csrf<button class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white">Konfirmasi mapping</button></form>
                                    @endif
                                @endif
                                @if ($canReopenCorrection)
                                    <details class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3"><summary class="cursor-pointer text-sm font-semibold text-amber-900">Reopen for Correction</summary><form method="POST" action="{{ route('deputy.journey.reopen-correction', $student) }}" class="mt-3 space-y-2">@csrf<input type="hidden" name="step" value="5"><p class="text-xs text-amber-900">Keputusan eligibility dan mapping dibuka untuk diperbaiki. Konversi dan FTN terdampak akan dikonfirmasi ulang.</p><textarea required minlength="5" maxlength="2000" name="reason" rows="2" class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm" placeholder="Alasan koreksi"></textarea><button class="rounded-lg border border-amber-300 px-3 py-2 text-sm font-semibold text-amber-900">Buka Step 5 untuk koreksi</button></form></details>
                                @endif
                                @break
                            @case(6)
                                <div class="rounded-xl {{ $gtsCovered ? 'bg-emerald-50' : 'bg-amber-50' }} p-4 text-sm">
                                    <p class="font-semibold">GTS versi {{ $readiness['rule']?->version ?? '—' }} berlaku pada awal periode CSA {{ $student->csa_period }}.</p>
                                    <p class="mt-1 text-xs">Nilai hasil konversi dihitung otomatis. Periksa hasil di bawah sebelum konfirmasi.</p>
                                    @if (! $readiness['rule'])
                                        <a href="{{ route('universities.index') }}" class="mt-2 inline-block text-xs font-semibold text-sky-800">Kelola University &amp; GTS &rarr;</a>
                                    @endif
                                </div>
                                <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200"><table class="w-full min-w-[720px] text-left text-sm"><thead class="bg-slate-50 text-[11px] uppercase text-slate-500"><tr><th class="px-3 py-2">Source course</th><th class="px-3 py-2">Credits</th><th class="px-3 py-2">Original grade</th><th class="px-3 py-2">BINUS grade</th><th class="px-3 py-2">Mapped elective</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse ($readiness['creditCourses'] as $course)<tr><td class="px-3 py-3">{{ $course->course_code }} · {{ $course->course_name }}{{ $course->is_additional ? ' · Additional Course' : '' }}{{ $course->duplicate_status === 'counted' ? ' · Counted duplicate' : '' }}</td><td class="px-3 py-3">{{ $course->credits }}</td><td class="px-3 py-3 tabular-nums">{{ $course->original_grade }}</td><td class="px-3 py-3 tabular-nums">{{ $readiness['grades']->get($course->original_grade) ?? 'Tidak tercakup GTS' }}</td><td class="px-3 py-3">@forelse ($mappings->where('transcript_course_id', $course->id) as $mapping)<span class="mr-1 rounded-full bg-sky-50 px-2 py-1 text-xs">{{ $mapping->binusCourse->code }}</span>@empty<span class="text-xs text-slate-400">—</span>@endforelse</td></tr>@empty<tr><td colspan="5" class="px-3 py-8 text-center text-sm text-slate-500">Belum ada transkrip.</td></tr>@endforelse</tbody></table></div>
                                @if ($editable && $journey['readiness']['mappingConfirmed'] && $gtsCovered && ! $journey['readiness']['conversionConfirmed'])
                                    <form method="POST" action="{{ route('deputy.transfers.confirm-conversion', $student) }}" class="mt-4 rounded-xl border border-slate-200 p-4">@csrf<label class="flex items-start gap-2 text-sm"><input required type="checkbox" name="conversion_confirmed" value="1" class="mt-1 rounded border-slate-300"><span>Saya sudah memeriksa nilai asli, hasil GTS, dan mapping elective pada periode CSA ini.</span></label><button class="mt-3 rounded-lg bg-brand-700 px-3 py-2 text-sm font-semibold text-white">Konfirmasi konversi</button></form>
                                @elseif ($transcript?->conversion_confirmed_at)
                                    <p class="mt-4 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">Konversi dikonfirmasi dengan GTS rule ID {{ $transcript->conversion_university_rule_id }} pada {{ $transcript->conversion_confirmed_at->format('d M Y H:i') }}.</p>
                                @endif
                                @if ($canReopenCorrection)
                                    <details class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3"><summary class="cursor-pointer text-sm font-semibold text-amber-900">Reopen for Correction</summary><form method="POST" action="{{ route('deputy.journey.reopen-correction', $student) }}" class="mt-3 space-y-2">@csrf<input type="hidden" name="step" value="6"><p class="text-xs text-amber-900">Konfirmasi konversi akan dibuka ulang. Mapping tetap dipertahankan jika tidak terdampak.</p><textarea required minlength="5" maxlength="2000" name="reason" rows="2" class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm" placeholder="Alasan koreksi"></textarea><button class="rounded-lg border border-amber-300 px-3 py-2 text-sm font-semibold text-amber-900">Buka Step 6 untuk koreksi</button></form></details>
                                @endif
                                @break
                            @case(7)
                                <div class="grid gap-5 lg:grid-cols-[1fr_20rem]">
                                    <div class="rounded-xl border border-slate-200 p-4">
                                        <h3 class="font-bold">Final readiness checklist</h3>
                                        <ul class="mt-3 space-y-2">@foreach ($readiness['checks'] as $check)<li class="flex gap-2 text-xs {{ $check['ok'] ? 'text-emerald-700' : 'text-amber-800' }}"><span>{{ $check['ok'] ? '✓' : '○' }}</span><span>{{ $check['label'] }}@if (! $check['ok'])<span class="block text-slate-500">{{ $check['reason'] }}</span>@endif</span></li>@endforeach</ul>
                                    </div>
                                    <aside class="rounded-xl bg-slate-50 p-4">
                                        <h3 class="font-bold">FTN preview summary</h3>
                                        <dl class="mt-3 space-y-2 text-xs"><div class="flex justify-between gap-2"><dt class="text-slate-500">Counted credits</dt><dd class="font-semibold">{{ number_format($readiness['countedCredits'], 1) }}</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-500">Additional</dt><dd class="font-semibold">{{ number_format($readiness['additionalCredits'], 1) }}</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-500">CS ratio</dt><dd class="font-semibold">{{ number_format($readiness['csPercentage'], 2) }}%</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-500">BINUS mapping</dt><dd class="font-semibold">{{ $mappings->pluck('binus_course_id')->unique()->count() }}/9 · {{ (int) $mappings->sum(fn ($mapping) => $mapping->binusCourse->sks) }}/20 SKS</dd></div><div class="flex justify-between gap-2"><dt class="text-slate-500">GTS version</dt><dd class="font-semibold">{{ $readiness['rule']?->version ?? '—' }}</dd></div></dl>
                                        @if ($readiness['ready'] && ! $journey['valid_ftn'])
                                            <form method="POST" action="{{ route('deputy.transfers.generate-ftn', $student) }}" class="mt-4">@csrf<button class="w-full rounded-lg bg-brand-700 px-3 py-2.5 text-sm font-semibold text-white">Generate FTN</button></form>
                                        @elseif ($journey['valid_ftn'])
                                            <p class="mt-4 rounded-lg bg-emerald-50 p-3 text-xs font-semibold text-emerald-800">FTN valid versi {{ $journey['valid_ftn']->version }} tersedia.</p>
                                        @else
                                            <p class="mt-4 rounded-lg bg-amber-50 p-3 text-xs text-amber-900">FTN tertahan. Selesaikan checklist yang belum terpenuhi.</p>
                                        @endif
                                    </aside>
                                </div>
                                @if ($canReopenCorrection)
                                    <details class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3"><summary class="cursor-pointer text-sm font-semibold text-amber-900">Reopen for Correction</summary><form method="POST" action="{{ route('deputy.journey.reopen-correction', $student) }}" class="mt-3 space-y-2">@csrf<input type="hidden" name="step" value="7"><p class="text-xs text-amber-900">FTN valid saat ini akan diinvalidasi. Data lama tetap tersimpan dalam riwayat.</p><textarea required minlength="5" maxlength="2000" name="reason" rows="2" class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm" placeholder="Alasan koreksi"></textarea><button class="rounded-lg border border-amber-300 px-3 py-2 text-sm font-semibold text-amber-900">Buka Step 7 untuk koreksi</button></form></details>
                                @endif
                                @break
                            @case(8)
                                <p class="text-sm text-slate-600">Journey dianggap selesai ketika FTN berstatus valid berhasil dibuat. File dapat diunduh kembali kapan pun; unduhan bukan syarat tambahan.</p>
                                <div class="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-200">
                                    @forelse ($ftns as $ftn)
                                        <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                                            <div><p class="font-semibold">FTN versi {{ $ftn->version }} <span class="ml-1 rounded-full px-2 py-0.5 text-[10px] font-bold {{ $ftn->status === 'generated' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ $ftn->status === 'generated' ? (array_key_exists('journey_version', $ftn->snapshot) ? 'VALID' : 'LEGACY · TETAP TERSIMPAN') : 'INVALIDATED' }}</span></p><p class="mt-1 text-xs text-slate-500">Dibuat {{ $ftn->generated_at->format('d M Y H:i') }}{{ $ftn->invalidation_reason ? ' · '.$ftn->invalidation_reason : '' }}</p></div>
                                            @if ($ftn->status === 'generated')
                                                <a href="{{ route('deputy.ftns.download', $ftn) }}" class="rounded-lg bg-brand-700 px-3 py-2 text-xs font-semibold text-white">{{ array_key_exists('journey_version', $ftn->snapshot) ? 'Download FTN (.docx)' : 'Download FTN lama (.docx)' }}</a>
                                            @else
                                                <span class="text-xs text-slate-500">Tidak dapat diunduh sebagai FTN berlaku</span>
                                            @endif
                                        </div>
                                    @empty
                                        <p class="p-5 text-sm text-slate-500">FTN belum dibuat.</p>
                                    @endforelse
                                </div>
                                @break
                        @endswitch
                    </div>
                </details>
            @else
                <section class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-4 opacity-90">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-200 text-sm font-bold text-slate-500">{{ $number }}</span>
                        <div class="min-w-0 flex-1"><h2 class="font-bold text-slate-600">{{ $step['title'] }}</h2><p class="mt-1 text-xs text-slate-500">{{ $step['reason'] }}</p></div>
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $statusClasses[$step['status']] }}">{{ $statusLabels[$step['status']] }}</span>
                    </div>
                </section>
            @endif
        @endforeach
    </section>

    @if ($corrections->isNotEmpty())
        <details class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <summary class="cursor-pointer text-sm font-bold">Riwayat koreksi ({{ $corrections->count() }})</summary>
            <ul class="mt-3 divide-y divide-slate-100">
                @foreach ($corrections as $correction)
                    <li class="py-3 text-sm"><p class="font-semibold">Step {{ $correction->step }} · {{ $correction->source === 'system' ? 'System correction' : 'Manual correction' }}</p><p class="mt-1 text-slate-600">{{ $correction->reason }}</p><p class="mt-1 text-xs text-slate-500">{{ $correction->opened_at->format('d M Y H:i') }} · {{ $correction->resolved_at ? 'Resolved '.$correction->resolved_at->format('d M Y H:i') : 'Open' }}@if (isset($correction->context['superseded_by_step'])) · Superseded by Step {{ $correction->context['superseded_by_step'] }}@endif</p></li>
                @endforeach
            </ul>
        </details>
    @endif
</main>
@endsection
