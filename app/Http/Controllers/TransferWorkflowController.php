<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BinusCourse;
use App\Models\CourseMapping;
use App\Models\CourseSubmission;
use App\Models\Ftn;
use App\Models\FtnSignatureSetting;
use App\Models\Student;
use App\Models\Transcript;
use App\Models\TranscriptCourse;
use App\Models\TranscriptRevision;
use App\Models\University;
use App\Models\WorkflowCorrection;
use App\Services\DeputyJourney;
use App\Services\SpreadsheetReader;
use App\Services\TransferWorkflow;
use App\Services\WorkflowCorrectionManager;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpWord\Element\Footer;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Language;
use PhpOffice\PhpWord\Style\Tab;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TransferWorkflowController extends Controller
{
    public function index(Request $request, DeputyJourney $journey, TransferWorkflow $workflow): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'university_id' => ['nullable', 'integer', 'exists:universities,id'],
            'csa_period' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:nominated,active,completed'],
            'progress' => ['nullable', 'in:locked,in_progress,needs_rework,completed'],
            'stage' => ['nullable', 'integer', 'between:1,8'],
            'attention' => ['nullable', 'in:course_review,transcript_review,needs_action'],
        ]);
        $query = Student::query()->with(['university', 'transcript.courses']);

        if (! empty($filters['q'])) {
            $query->where(function ($studentQuery) use ($filters): void {
                $studentQuery->where('name', 'like', '%'.$filters['q'].'%')
                    ->orWhere('nim', 'like', '%'.$filters['q'].'%');
            });
        }

        if (! empty($filters['university_id'])) {
            $query->where('university_id', $filters['university_id']);
        }

        if (! empty($filters['csa_period'])) {
            $query->where('csa_period', $filters['csa_period']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $items = $query->orderBy('name')->get()
            ->map(function (Student $student) use ($journey, $workflow): array {
                return ['student' => $student, 'journey' => $journey->forStudent($student, $workflow)];
            });

        if (! empty($filters['progress']) || ! empty($filters['stage']) || ! empty($filters['attention'])) {
            $items = $items->filter(function (array $item) use ($filters): bool {
                $state = $item['journey'];
                $currentStatus = $state['steps'][$state['current_step']]['status'];
                $status = $state['complete'] ? 'completed' : $currentStatus;

                if (! empty($filters['progress']) && $status !== $filters['progress']) {
                    return false;
                }

                if (! empty($filters['stage']) && $state['current_step'] !== (int) $filters['stage']) {
                    return false;
                }

                return match ($filters['attention'] ?? null) {
                    'course_review' => $state['pending_count'] > 0,
                    'transcript_review' => $state['transcript_review_required'],
                    'needs_action' => in_array($currentStatus, ['in_progress', 'needs_rework'], true),
                    default => true,
                };
            })->values();
        }

        $perPage = 20;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $students = new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => $request->query()],
        );

        return view('deputy.journey-index', [
            'students' => $students,
            'filters' => $filters,
            'universities' => University::orderBy('name')->get(),
            'periods' => Student::query()->distinct()->orderBy('csa_period')->pluck('csa_period'),
        ]);
    }

    public function ftnIndex(TransferWorkflow $workflow): View
    {
        /** @var EloquentCollection<int, Student> $completedStudents */
        $completedStudents = Student::query()
            ->where('status', 'completed')
            ->with(['university.rules.gradeTransferRules', 'transcript'])
            ->orderBy('name')
            ->get();
        $students = $completedStudents->map(function (Student $student) use ($workflow): array {
            return [
                'student' => $student,
                'readiness' => $workflow->readiness($student),
                'ftns' => Ftn::where('student_id', $student->id)->orderByDesc('version')->get(),
            ];
        });

        $headOfCsProgramName = FtnSignatureSetting::query()->value('head_of_cs_program_name') ?? '';

        return view('deputy.ftn-index', compact('students', 'headOfCsProgramName'));
    }

    public function updateFtnSignatureSetting(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'head_of_cs_program_name' => ['required', 'string', 'max:255'],
        ]);

        FtnSignatureSetting::query()->updateOrCreate(['id' => 1], $validated);

        return redirect()->route('deputy.ftns.index')->with('status', 'Nama Head of CS Program berhasil disimpan.');
    }

    public function show(Student $student, TransferWorkflow $workflow, DeputyJourney $journey): View
    {
        $student->load([
            'university',
            'transcript.courses.reviewer',
            'transcript.courses.mappings.binusCourse',
            'transcript.revisions',
        ]);
        $readiness = $workflow->readiness($student);

        return view('deputy.journey', [
            'student' => $student,
            'journey' => $journey->forStudent($student, $workflow),
            'submissions' => $student->courseSubmissions()->with('reviewer')->latest('submitted_at')->get(),
            'readiness' => $readiness,
            'transcript' => $student->transcript,
            'courses' => $readiness['courses'],
            'mappings' => $readiness['mappings'],
            'binusCourses' => $readiness['binusCourses'],
            'ftns' => Ftn::where('student_id', $student->id)->orderByDesc('version')->get(),
            'corrections' => WorkflowCorrection::where('student_id', $student->id)->latest('opened_at')->get(),
            'transcriptRevisions' => $student->transcript?->revisions ?? collect(),
        ]);
    }

    public function reopenCorrection(
        Request $request,
        Student $student,
        WorkflowCorrectionManager $corrections,
    ): RedirectResponse {
        $validated = $request->validate([
            'step' => ['required', 'integer', 'between:1,7'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $corrections->openManual(
            $student,
            (int) $validated['step'],
            $validated['reason'],
            (int) $request->user()->id,
        );

        return redirect()->route('deputy.transfers.show', $student)
            ->with('status', 'Tahap dibuka kembali untuk koreksi. Tahap lanjutan yang terdampak harus dikonfirmasi ulang.');
    }

    public function uploadTranscript(
        Request $request,
        Student $student,
        SpreadsheetReader $reader,
    ): RedirectResponse {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 3);
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'extensions:csv,xlsx'],
        ]);
        $rows = $this->normalizeTranscriptRows($reader->read($validated['file']));
        $duplicateCodes = array_keys(array_filter(
            array_count_values(array_map(
                fn (array $row): string => $this->normalizedCourseCode($row['course_code']),
                $rows,
            )),
            fn (int $count): bool => $count > 1,
        ));
        $path = $validated['file']->store('transcripts', 'local');

        if (! is_string($path)) {
            throw ValidationException::withMessages(['file' => 'File transkrip gagal disimpan.']);
        }

        DB::transaction(function () use ($request, $student, $rows, $path, $duplicateCodes): void {
            $transcript = Transcript::firstOrCreate(['student_id' => $student->id]);
            $previousCourses = $transcript->courses()->get();
            $hasPreviousRevision = $transcript->file_path !== null || $previousCourses->isNotEmpty();

            if ($hasPreviousRevision) {
                TranscriptRevision::create([
                    'transcript_id' => $transcript->id,
                    'version' => $transcript->version,
                    'uploaded_by' => $transcript->uploaded_by,
                    'file_path' => $transcript->file_path,
                    'uploaded_at' => $transcript->uploaded_at,
                    'confirmed_at' => $transcript->confirmed_at,
                    'courses' => $previousCourses->map(fn (TranscriptCourse $course): array => [
                        'course_code' => $course->course_code,
                        'course_name' => $course->course_name,
                        'credits' => (float) $course->credits,
                        'original_grade' => $course->original_grade,
                        'category' => $course->category,
                        'requires_review' => $course->requires_review,
                        'reviewed' => $course->reviewed,
                        'review_decision' => $course->review_decision,
                        'review_note' => $course->review_note,
                        'duplicate_status' => $course->duplicate_status,
                        'is_additional' => $course->is_additional,
                        'transfer_eligible' => $course->transfer_eligible,
                        'transfer_eligibility_note' => $course->transfer_eligibility_note,
                    ])->values()->all(),
                ]);
                $transcript->courses()->update(['is_current' => false]);
            }

            $transcript->update([
                'uploaded_by' => $request->user()->id,
                'file_path' => $path,
                'uploaded_at' => now(),
                'confirmed_at' => null,
                'version' => $transcript->version + ($hasPreviousRevision ? 1 : 0),
                'additional_reviewed_by' => null,
                'additional_reviewed_at' => null,
                'additional_review_note' => null,
                'conversion_confirmed_by' => null,
                'conversion_confirmed_at' => null,
                'conversion_university_rule_id' => null,
            ]);
            CourseMapping::where('student_id', $student->id)->delete();

            foreach ($rows as $row) {
                $approvedSubmission = CourseSubmission::query()
                    ->where('student_id', $student->id)
                    ->whereRaw('LOWER(course_code) = ?', [strtolower($row['course_code'])])
                    ->where('status', 'approved')
                    ->where('is_active', true)
                    ->first();

                $transcript->courses()->create([
                    'course_submission_id' => $approvedSubmission?->id,
                    'course_code' => $row['course_code'],
                    'course_name' => $row['course_name'],
                    'credits' => $row['credits'],
                    'original_grade' => $row['original_grade'],
                    'category' => $row['category'],
                    'requires_review' => $approvedSubmission === null,
                    'reviewed' => false,
                    'is_current' => true,
                    'duplicate_status' => in_array($this->normalizedCourseCode($row['course_code']), $duplicateCodes, true)
                        ? 'pending'
                        : 'none',
                ]);
            }

            $this->resetConversion($student);
            $this->invalidateFtns($student, 'Transkrip diperbarui.');
            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $student->id,
                'action' => 'transcript.uploaded',
                'details' => ['course_count' => count($rows), 'version' => $transcript->version],
            ]);
        });

        return redirect()->route('deputy.transfers.show', $student)
            ->with('status', count($rows).' mata kuliah transkrip berhasil dimuat. Tinjau record tanpa persetujuan dan selesaikan kode course duplikat.');
    }

    public function reviewCourse(Request $request, Student $student, TranscriptCourse $course): RedirectResponse
    {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 3);
        abort_unless($course->transcript?->student_id === $student->id && $course->is_current && $course->requires_review, 404);
        $validated = $request->validate([
            'review_decision' => ['required', 'in:verified,discrepancy'],
            'review_note' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $course->update([
            'reviewed' => true,
            'review_decision' => $validated['review_decision'],
            'review_note' => trim($validated['review_note']),
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'transcript_course.review_decided',
            'details' => [
                'transcript_course_id' => $course->id,
                'course_code' => $course->course_code,
                'decision' => $validated['review_decision'],
                'note' => trim($validated['review_note']),
            ],
        ]);

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Mata kuliah ditandai sudah ditinjau.');
    }

    public function resolveDuplicate(
        Request $request,
        Student $student,
        TranscriptCourse $course,
    ): RedirectResponse {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 3);
        abort_unless($course->transcript?->student_id === $student->id && $course->is_current && $course->duplicate_status === 'pending', 404);

        $validated = $request->validate([
            'counted_course_id' => ['required', 'integer', 'exists:transcript_courses,id'],
            'resolution_note' => ['required', 'string', 'max:2000'],
        ]);
        $transcriptCourses = $student->transcript?->courses ?? collect();
        $code = $this->normalizedCourseCode($course->course_code);
        $duplicateCourses = $transcriptCourses->filter(
            fn (TranscriptCourse $item): bool => $this->normalizedCourseCode($item->course_code) === $code,
        );
        $countedCourseId = (int) $validated['counted_course_id'];

        abort_unless(
            $duplicateCourses->count() > 1
                && $duplicateCourses->every(fn (TranscriptCourse $item): bool => $item->duplicate_status === 'pending')
                && $duplicateCourses->contains('id', $countedCourseId),
            422,
            'The selected rows are not an unresolved duplicate group.',
        );

        DB::transaction(function () use ($request, $student, $duplicateCourses, $countedCourseId, $validated): void {
            foreach ($duplicateCourses as $duplicateCourse) {
                $duplicateCourse->update([
                    'duplicate_status' => $duplicateCourse->id === $countedCourseId ? 'counted' : 'excluded',
                    'duplicate_resolution_note' => trim($validated['resolution_note']),
                    'duplicate_resolved_by' => $request->user()->id,
                    'duplicate_resolved_at' => now(),
                ]);
            }

            CourseMapping::where('student_id', $student->id)
                ->whereIn('transcript_course_id', $duplicateCourses
                    ->where('id', '!=', $countedCourseId)
                    ->pluck('id'))
                ->delete();
            $this->resetConversion($student);
            $this->invalidateFtns($student, 'Resolusi duplikasi course diperbarui.');
            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $student->id,
                'action' => 'transcript_course.duplicates_resolved',
                'details' => [
                    'course_code' => $duplicateCourses->first()->course_code,
                    'counted_course_id' => $countedCourseId,
                    'excluded_course_ids' => $duplicateCourses->where('id', '!=', $countedCourseId)->pluck('id')->values(),
                    'resolution_note' => trim($validated['resolution_note']),
                ],
            ]);
        });

        return redirect()->route('deputy.transfers.show', $student)
            ->with('status', 'Duplikasi diselesaikan. Hanya baris yang dipilih yang akan dihitung dan dimapping.');
    }

    public function confirmTranscript(Request $request, Student $student, TransferWorkflow $workflow): RedirectResponse
    {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 3);
        $request->validate([
            'identity_confirmed' => ['required', 'accepted'],
        ]);

        $this->revalidateTranscriptCourseApprovals($student);
        $data = $workflow->readiness($student);

        if (! $student->transcript?->file_path || $data['courses']->isEmpty()) {
            throw ValidationException::withMessages([
                'transcript' => 'Unggah transkrip yang berisi minimal satu mata kuliah sebelum mengonfirmasi.',
            ]);
        }

        if (! $this->check($data, 'unapproved_courses_reviewed')) {
            throw ValidationException::withMessages(['transcript' => 'Catat keputusan dan alasan review untuk seluruh course Requires Review terlebih dahulu.']);
        }

        if (! $this->check($data, 'duplicates_resolved')) {
            throw ValidationException::withMessages(['transcript' => 'Selesaikan seluruh kelompok kode course duplikat terlebih dahulu.']);
        }

        $student->transcript()->update(['confirmed_at' => now()]);
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'transcript.confirmed',
            'details' => ['identity_checked_manually' => true],
        ]);

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Data transkrip dikonfirmasi.');
    }

    public function toggleAdditional(
        Request $request,
        Student $student,
        TranscriptCourse $course,
        TransferWorkflow $workflow,
    ): RedirectResponse {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 4);
        abort_unless($course->transcript?->student_id === $student->id && $course->is_current, 404);
        abort_unless($student->transcript?->confirmed_at !== null, 409, 'Konfirmasi transkrip sebelum meninjau additional course.');
        abort_unless(! in_array($course->duplicate_status, ['pending', 'excluded'], true), 409);
        $validated = $request->validate(['is_additional' => ['required', 'boolean']]);
        $makeAdditional = (bool) $validated['is_additional'];

        if ($makeAdditional && ! $course->is_additional) {
            $data = $workflow->readiness($student);
            $remaining = $data['countedCredits'] - (float) $course->credits;

            if ($remaining < $data['minimumCredits']) {
                throw ValidationException::withMessages([
                    'is_additional' => "Perubahan diblokir: kredit terhitung akan menjadi {$remaining}, di bawah minimum {$data['minimumCredits']}.",
                ]);
            }
        }

        DB::transaction(function () use ($request, $student, $course, $makeAdditional): void {
            $course->update(['is_additional' => $makeAdditional]);

            if ($makeAdditional) {
                $course->mappings()->delete();
            }

            $student->transcript?->courses()->where('is_additional', false)->update([
                'transfer_eligible' => null,
                'transfer_eligibility_note' => null,
            ]);
            $student->transcript?->update([
                'additional_reviewed_by' => null,
                'additional_reviewed_at' => null,
                'additional_review_note' => null,
            ]);
            $this->resetConversion($student);
            $this->invalidateFtns($student, 'Klasifikasi mata kuliah tambahan berubah.');
            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $student->id,
                'action' => 'transcript_course.additional_changed',
                'details' => ['transcript_course_id' => $course->id, 'is_additional' => $makeAdditional],
            ]);
        });

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Klasifikasi mata kuliah diperbarui.');
    }

    public function confirmAdditionalReview(Request $request, Student $student, TransferWorkflow $workflow): RedirectResponse
    {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 4);
        $validated = $request->validate([
            'review_confirmed' => ['required', 'accepted'],
            'additional_review_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $data = $workflow->readiness($student);

        if (! $student->transcript?->confirmed_at) {
            throw ValidationException::withMessages(['additional' => 'Konfirmasi transkrip sebelum menutup pemeriksaan additional course.']);
        }

        $student->transcript()->update([
            'additional_reviewed_by' => $request->user()->id,
            'additional_reviewed_at' => now(),
            'additional_review_note' => trim((string) ($validated['additional_review_note'] ?? '')),
        ]);
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'transcript.additional_review_confirmed',
            'details' => [
                'additional_course_ids' => $data['courses']->where('is_additional', true)->pluck('id')->values(),
                'note' => trim((string) ($validated['additional_review_note'] ?? '')),
            ],
        ]);

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Pemeriksaan additional course dikonfirmasi.');
    }

    public function setTransferEligibility(
        Request $request,
        Student $student,
        TranscriptCourse $course,
        TransferWorkflow $workflow,
    ): RedirectResponse {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 5);
        abort_unless($course->transcript?->student_id === $student->id && $course->is_current, 404);
        abort_unless($student->transcript?->additional_reviewed_at !== null, 409);
        abort_unless(! $course->is_additional && ! in_array($course->duplicate_status, ['pending', 'excluded'], true), 409);

        $validated = $request->validate([
            'transfer_eligible' => ['required', 'in:0,1'],
            'transfer_eligibility_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $isEligible = (int) $validated['transfer_eligible'] === 1;

        if (! $isEligible && trim((string) ($validated['transfer_eligibility_note'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'transfer_eligibility_note' => 'Catatan alasan wajib diisi untuk course yang dinyatakan tidak eligible.',
            ]);
        }

        $previousMappings = $course->mappings()->with('binusCourse')->get()
            ->map(fn (CourseMapping $mapping): array => [
                'binus_course_code' => $mapping->binusCourse->code,
                'sks' => (int) $mapping->binusCourse->sks,
            ])->all();

        DB::transaction(function () use ($request, $student, $course, $validated, $isEligible, $previousMappings): void {
            $course->update([
                'transfer_eligible' => $isEligible,
                'transfer_eligibility_note' => trim((string) ($validated['transfer_eligibility_note'] ?? '')),
            ]);

            if (! $isEligible) {
                $course->mappings()->delete();
            }

            $this->resetConversion($student);
            $this->invalidateFtns($student, 'Kelayakan course transfer diperbarui.');
            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $student->id,
                'action' => 'transcript_course.transfer_eligibility_changed',
                'details' => [
                    'transcript_course_id' => $course->id,
                    'eligible' => $isEligible,
                    'note' => trim((string) ($validated['transfer_eligibility_note'] ?? '')),
                    'removed_mappings' => $isEligible ? [] : $previousMappings,
                ],
            ]);
        });

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Kelayakan transfer course diperbarui.');
    }

    public function saveMappings(Request $request, Student $student, TransferWorkflow $workflow): RedirectResponse
    {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 5);
        $data = $workflow->readiness($student);

        if (! $student->transcript?->confirmed_at) {
            throw ValidationException::withMessages(['mappings' => 'Konfirmasi transkrip sebelum menyimpan mapping.']);
        }
        if (! $student->transcript?->additional_reviewed_at || ! $data['eligibilityReviewed']) {
            throw ValidationException::withMessages(['mappings' => 'Konfirmasi additional course dan tetapkan kelayakan setiap course sebelum mapping.']);
        }

        $validated = $request->validate([
            'mappings' => ['nullable', 'array'],
            'mappings.*' => ['array'],
            'mappings.*.*' => ['integer', 'exists:binus_courses,id'],
        ]);
        $mappingData = $validated['mappings'] ?? [];
        $availableCourseIds = $data['sourceCourses']->pluck('id')->all();
        $binusIds = [];

        foreach ($mappingData as $courseId => $ids) {
            if (! in_array((int) $courseId, $availableCourseIds, true)) {
                throw ValidationException::withMessages(['mappings' => 'Mapping hanya boleh dibuat untuk mata kuliah transfer yang valid.']);
            }

            $courseMappingSks = (int) BinusCourse::whereKey($ids)->sum('sks');

            if ($courseMappingSks > 6) {
                throw ValidationException::withMessages([
                    'mappings' => 'Total elective untuk satu course sumber tidak boleh lebih dari 6 SKS.',
                ]);
            }

            foreach ($ids as $binusId) {
                if (in_array((int) $binusId, $binusIds, true)) {
                    throw ValidationException::withMessages(['mappings' => 'Setiap mata kuliah BINUS hanya boleh dipetakan satu kali.']);
                }

                $binusIds[] = (int) $binusId;
            }
        }

        DB::transaction(function () use ($request, $student, $mappingData, $binusIds): void {
            CourseMapping::where('student_id', $student->id)->delete();

            foreach ($mappingData as $courseId => $ids) {
                foreach ($ids as $binusId) {
                    CourseMapping::create([
                        'student_id' => $student->id,
                        'transcript_course_id' => $courseId,
                        'binus_course_id' => $binusId,
                    ]);
                }
            }

            $student->transcript?->update([
                'conversion_confirmed_by' => null,
                'conversion_confirmed_at' => null,
                'conversion_university_rule_id' => null,
            ]);
            $this->invalidateFtns($student, 'Mapping transkrip diperbarui.');
            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $student->id,
                'action' => 'course_mapping.updated',
                'details' => ['mapped_electives' => count($binusIds)],
            ]);
        });

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Mapping tersimpan. Periksa checklist sebelum mengonfirmasi konversi.');
    }

    public function confirmMappingStep(
        Request $request,
        Student $student,
        TranscriptCourse $course,
        TransferWorkflow $workflow,
    ): RedirectResponse {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 5);
        abort_unless($course->transcript?->student_id === $student->id && $course->is_current, 404);
        abort_unless(! $course->is_additional, 409, 'Mata kuliah additional tidak dapat dipetakan.');

        $validated = $request->validate([
            'binus_course_ids' => ['required', 'array', 'min:1'],
            'binus_course_ids.*' => ['integer', 'exists:binus_courses,id'],
        ]);

        $data = $workflow->readiness($student);

        if (! $student->transcript?->confirmed_at) {
            throw ValidationException::withMessages(['mapping' => 'Konfirmasi transkrip sebelum mengonfirmasi mapping.']);
        }
        if (! $student->transcript?->additional_reviewed_at || $course->transfer_eligible !== true) {
            throw ValidationException::withMessages(['mapping' => 'Konfirmasi additional course dan tetapkan course eligible sebelum mapping.']);
        }

        $sourceCourses = $data['sourceCourses']->values();
        $courseIndex = $sourceCourses->search(fn (TranscriptCourse $item): bool => $item->id === $course->id);

        if ($courseIndex === false) {
            abort(404);
        }

        foreach ($sourceCourses->take($courseIndex) as $previousCourse) {
            if (! CourseMapping::where('student_id', $student->id)
                ->where('transcript_course_id', $previousCourse->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'mapping' => 'Konfirmasi dropdown sebelumnya terlebih dahulu.',
                ]);
            }
        }

        $selectedIds = array_values(array_unique(array_map('intval', $validated['binus_course_ids'])));

        if (count($selectedIds) !== count($validated['binus_course_ids'])) {
            throw ValidationException::withMessages([
                'mapping' => 'Elective course tidak boleh dipilih dua kali dalam satu source course.',
            ]);
        }

        $selectedSks = (int) BinusCourse::whereKey($selectedIds)->sum('sks');

        if ($selectedSks > 6) {
            throw ValidationException::withMessages([
                'mapping' => 'Total elective untuk satu course sumber tidak boleh lebih dari 6 SKS.',
            ]);
        }

        $conflict = CourseMapping::query()
            ->where('student_id', $student->id)
            ->where('transcript_course_id', '!=', $course->id)
            ->whereIn('binus_course_id', $selectedIds)
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages([
                'mapping' => 'Satu atau lebih elective course sudah dikonfirmasi pada source course lain.',
            ]);
        }

        DB::transaction(function () use ($request, $student, $course, $selectedIds): void {
            CourseMapping::where('student_id', $student->id)
                ->where('transcript_course_id', $course->id)
                ->delete();

            foreach ($selectedIds as $binusCourseId) {
                CourseMapping::create([
                    'student_id' => $student->id,
                    'transcript_course_id' => $course->id,
                    'binus_course_id' => $binusCourseId,
                    'confirmed_by' => null,
                    'confirmed_at' => null,
                ]);
            }

            $student->transcript?->update([
                'conversion_confirmed_by' => null,
                'conversion_confirmed_at' => null,
                'conversion_university_rule_id' => null,
            ]);
            $this->invalidateFtns($student, 'Mapping bertahap diperbarui.');
            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $student->id,
                'action' => 'course_mapping.step_confirmed',
                'details' => [
                    'transcript_course_id' => $course->id,
                    'binus_course_ids' => $selectedIds,
                ],
            ]);
        });

        return redirect()
            ->route('deputy.transfers.show', $student)
            ->with('status', "{$course->course_code} dikonfirmasi. Dropdown berikutnya kini dapat dipilih.");
    }

    public function addMapping(
        Request $request,
        Student $student,
        TranscriptCourse $course,
        TransferWorkflow $workflow,
    ): RedirectResponse {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 5);
        abort_unless($course->transcript?->student_id === $student->id, 404);
        abort_unless(! $course->is_additional, 409);

        $validated = $request->validate([
            'binus_course_id' => ['required', 'integer', 'exists:binus_courses,id'],
        ]);

        $selected = BinusCourse::findOrFail($validated['binus_course_id']);
        $data = $workflow->readiness($student);
        abort_unless($course->is_current && $data['sourceCourses']->contains('id', $course->id), 404);
        abort_unless($student->transcript?->additional_reviewed_at !== null, 409);

        if (! $student->transcript?->confirmed_at) {
            throw ValidationException::withMessages(['mapping' => 'Konfirmasi transkrip sebelum menambah mapping.']);
        }

        if ($data['mappings']->contains(fn (CourseMapping $mapping): bool => $mapping->confirmed_at !== null)) {
            throw ValidationException::withMessages(['mapping' => 'Mapping sudah dikonfirmasi. Gunakan Reopen for Correction untuk mengedit.']);
        }

        $conflict = CourseMapping::query()
            ->where('student_id', $student->id)
            ->where('binus_course_id', $selected->id)
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages(['mapping' => 'Elective course tersebut sudah dipetakan.']);
        }

        $existingSks = (int) CourseMapping::query()
            ->where('student_id', $student->id)
            ->where('transcript_course_id', $course->id)
            ->with('binusCourse')
            ->get()
            ->sum(fn (CourseMapping $mapping): int => (int) $mapping->binusCourse->sks);

        if ($existingSks + (int) $selected->sks > 6) {
            throw ValidationException::withMessages([
                'mapping' => 'Total elective untuk course sumber ini tidak boleh lebih dari 6 SKS.',
            ]);
        }

        CourseMapping::create([
            'student_id' => $student->id,
            'transcript_course_id' => $course->id,
            'binus_course_id' => $selected->id,
        ]);
        $student->transcript?->update([
            'conversion_confirmed_by' => null,
            'conversion_confirmed_at' => null,
            'conversion_university_rule_id' => null,
        ]);
        $this->invalidateFtns($student, 'Mapping transkrip diperbarui.');

        return redirect()->route('deputy.transfers.show', $student)
            ->with('status', "{$selected->code} dipetakan ke {$course->course_code}.");
    }

    public function removeMapping(
        Request $request,
        Student $student,
        TranscriptCourse $course,
        BinusCourse $binusCourse,
        TransferWorkflow $workflow,
    ): RedirectResponse {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 5);
        abort_unless($course->transcript?->student_id === $student->id, 404);
        abort_unless($course->is_current, 404);
        abort_unless($workflow->readiness($student)['sourceCourses']->contains('id', $course->id), 404);

        if ($workflow->readiness($student)['mappings']->contains(
            fn (CourseMapping $mapping): bool => $mapping->confirmed_at !== null,
        )) {
            throw ValidationException::withMessages(['mapping' => 'Mapping sudah dikonfirmasi. Gunakan Reopen for Correction untuk mengedit.']);
        }

        CourseMapping::where('student_id', $student->id)
            ->where('transcript_course_id', $course->id)
            ->where('binus_course_id', $binusCourse->id)
            ->delete();
        $student->transcript?->update([
            'conversion_confirmed_by' => null,
            'conversion_confirmed_at' => null,
            'conversion_university_rule_id' => null,
        ]);
        $this->invalidateFtns($student, 'Mapping transkrip diperbarui.');

        return redirect()->route('deputy.transfers.show', $student)
            ->with('status', "{$binusCourse->code} dilepas dari {$course->course_code}.");
    }

    public function confirmMapping(Request $request, Student $student, TransferWorkflow $workflow): RedirectResponse
    {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 5);
        $data = $workflow->readiness($student);
        $mappingChecks = collect($data['checks'])->whereIn('key', [
            'transcript_confirmed',
            'unapproved_courses_reviewed',
            'duplicates_resolved',
            'additional_reviewed',
            'eligibility_reviewed',
            'eligible_courses_mapped',
            'mapping_complete',
        ]);

        if (! $mappingChecks->every(fn (array $check): bool => $check['ok'])) {
            $failed = $mappingChecks->first(fn (array $check): bool => ! $check['ok']);
            throw ValidationException::withMessages(['mapping' => $failed['reason'] ?? 'Selesaikan pemeriksaan mapping terlebih dahulu.']);
        }

        CourseMapping::where('student_id', $student->id)->update([
            'confirmed_by' => $request->user()->id,
            'confirmed_at' => now(),
        ]);
        $student->transcript?->update([
            'conversion_confirmed_by' => null,
            'conversion_confirmed_at' => null,
            'conversion_university_rule_id' => null,
        ]);
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'course_mapping.confirmed',
            'details' => ['university_rule_id' => $data['rule']?->id],
        ]);

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Mapping dikonfirmasi. Periksa konversi nilai pada tahap berikutnya.');
    }

    public function confirmConversion(Request $request, Student $student, TransferWorkflow $workflow): RedirectResponse
    {
        $this->ensureCompleted($student);
        $this->assertStageWritable($student, 6);
        $request->validate(['conversion_confirmed' => ['required', 'accepted']]);
        $data = $workflow->readiness($student);

        if (! $data['mappingConfirmed']) {
            throw ValidationException::withMessages(['conversion' => 'Konfirmasi mapping sebelum memeriksa hasil konversi.']);
        }

        if (! $this->check($data, 'gts_coverage') || $data['rule'] === null) {
            throw ValidationException::withMessages(['conversion' => $this->checkReason($data, 'gts_coverage')]);
        }

        $student->transcript?->update([
            'conversion_confirmed_by' => $request->user()->id,
            'conversion_confirmed_at' => now(),
            'conversion_university_rule_id' => $data['rule']->id,
        ]);
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'grade_conversion.confirmed',
            'details' => [
                'university_rule_id' => $data['rule']->id,
                'transcript_version' => $student->transcript?->version,
            ],
        ]);

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Hasil konversi GTS dikonfirmasi.');
    }

    public function generateFtn(Request $request, Student $student, TransferWorkflow $workflow): RedirectResponse
    {
        $this->ensureCompleted($student);
        $data = $workflow->readiness($student);

        if (! $data['ready'] || ! $data['rule']) {
            $failed = collect($data['checks'])->first(fn (array $check): bool => ! $check['ok']);
            throw ValidationException::withMessages(['ftn' => $failed['reason'] ?? 'FTN belum dapat dibuat.']);
        }
        $this->assertStageWritable($student, 7);

        $snapshot = $this->snapshot($student, $data);
        $ftn = DB::transaction(function () use ($request, $student, $data, $snapshot): Ftn {
            $version = ((int) Ftn::where('student_id', $student->id)->lockForUpdate()->max('version')) + 1;

            return Ftn::create([
                'student_id' => $student->id,
                'university_rule_id' => $data['rule']->id,
                'generated_by' => $request->user()->id,
                'version' => $version,
                'status' => 'generated',
                'snapshot' => $snapshot,
                'generated_at' => now(),
            ]);
        });
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'ftn.generated',
            'details' => ['ftn_id' => $ftn->id, 'version' => $ftn->version],
        ]);
        app(WorkflowCorrectionManager::class)->resolve($student, (int) $request->user()->id);

        return redirect()->route('deputy.transfers.show', $student)->with('status', "FTN versi {$ftn->version} berhasil dibuat.");
    }

    public function downloadFtn(Ftn $ftn): BinaryFileResponse
    {
        abort_unless($ftn->status === 'generated' && $ftn->student?->status === 'completed', 404);
        $snapshot = $ftn->snapshot;
        $filename = 'FTN_'.$snapshot['student']['nim'].'_v'.$ftn->version.'.docx';
        $path = tempnam(sys_get_temp_dir(), 'ftn_');
        $docxPath = $path.'.docx';
        rename($path, $docxPath);

        Settings::setOutputEscapingEnabled(true);
        $phpWord = new PhpWord;
        $phpWord->getSettings()->setThemeFontLang(new Language('en-US'));
        $section = $phpWord->addSection();

        $section->addText('BINUS UNIVERSITY', ['bold' => true, 'size' => 16]);
        $section->addText('Computer Science Program - Global Class');
        $section->addText('Compulsory Study Abroad (CSA)');
        $section->addTextBreak();
        $section->addText('FORM TRANSFER NILAI', ['bold' => true, 'size' => 16], ['alignment' => Jc::CENTER]);
        $section->addText('Course and grade transfer from Compulsory Study Abroad', [], ['alignment' => Jc::CENTER]);
        $section->addText(
            'Generated on: '.Carbon::parse($snapshot['generated_at'])->format('d F Y'),
            [],
            ['alignment' => Jc::RIGHT],
        );
        $section->addTextBreak();

        $meta = $section->addTable(['borderSize' => 0]);
        $meta->addRow();
        $meta->addCell(2200)->addText('NIM');
        $meta->addCell(3500)->addText($snapshot['student']['nim'], ['bold' => true]);
        $meta->addCell(2200)->addText('CSA Period');
        $meta->addCell(3500)->addText($snapshot['student']['period'], ['bold' => true]);
        $meta->addRow();
        $meta->addCell(2200)->addText('Name');
        $meta->addCell(3500)->addText($snapshot['student']['name'], ['bold' => true]);
        $meta->addCell(2200)->addText('University');
        $meta->addCell(3500)->addText($snapshot['university']['name'], ['bold' => true]);

        $section->addTextBreak();
        $section->addText('A. Source courses', ['bold' => true, 'size' => 13]);
        $sourceTable = $section->addTable(['borderSize' => 6, 'borderColor' => '444444']);
        $sourceTable->addRow();
        foreach (['Code', 'Course', 'Credits', 'Original', 'Converted', 'Disposition'] as $heading) {
            $sourceTable->addCell(1700)->addText($heading, ['bold' => true]);
        }
        foreach ($snapshot['courses'] as $course) {
            $sourceTable->addRow();
            $sourceTable->addCell(1700)->addText($course['code']);
            $sourceTable->addCell(3200)->addText($course['name']);
            $sourceTable->addCell(1200)->addText((string) $course['credits']);
            $sourceTable->addCell(1200)->addText((string) $course['original_grade']);
            $sourceTable->addCell(1200)->addText((string) $course['converted_grade']);
            $sourceTable->addCell(1800)->addText(
                $course['is_additional']
                    ? 'Additional Course'
                    : (($course['duplicate_status'] ?? 'none') === 'excluded'
                        ? 'Duplicate excluded'
                        : (array_key_exists('transfer_eligible', $course) && $course['transfer_eligible'] === false
                            ? 'Not eligible for transfer'
                            : 'No')),
            );
        }

        $section->addTextBreak();
        $section->addText('B. BINUS course equivalence (9 courses - 20 SKS)', ['bold' => true, 'size' => 13]);
        $mappingTable = $section->addTable(['borderSize' => 6, 'borderColor' => '444444']);
        $mappingTable->addRow();
        foreach (['BINUS code', 'Course', 'SKS', 'Source course', 'Converted grade'] as $heading) {
            $mappingTable->addCell(1800)->addText($heading, ['bold' => true]);
        }
        foreach ($snapshot['courses'] as $course) {
            foreach ($course['binus_courses'] as $binusCourse) {
                $mappingTable->addRow();
                $mappingTable->addCell(1800)->addText($binusCourse['code']);
                $mappingTable->addCell(3000)->addText($binusCourse['name']);
                $mappingTable->addCell(900)->addText((string) $binusCourse['sks']);
                $mappingTable->addCell(2800)->addText($course['code'].' - '.$course['name']);
                $mappingTable->addCell(1400)->addText((string) $course['converted_grade']);
            }
        }

        $section->addTextBreak();
        $section->addText('C. Credit summary', ['bold' => true, 'size' => 13]);
        $section->addText('Total credits taken: '.$snapshot['totals']['taken']);
        $section->addText(
            'Additional course credits: '.$snapshot['totals']['additional'].' (not included in counted credits).',
        );
        $section->addText('Counted credits: '.$snapshot['totals']['counted']);
        $section->addText(
            'CS-related credits: '.$snapshot['totals']['cs_credits']
                .' ('.$snapshot['totals']['cs_percentage'].'%; minimum 50%).',
        );
        $section->addText(
            'University minimum: '.$snapshot['rule']['minimum_credits'].' '.$snapshot['rule']['credit_unit'],
        );
        $section->addText(
            'Applied GTS: version '.$snapshot['rule']['version'].'; effective from '.$snapshot['rule']['valid_from'].'.',
        );
        if ($snapshot['rule']['notes']) {
            $section->addText('Rule notes: '.$snapshot['rule']['notes']);
        }
        $section->addText('This document is ready for signature; signing is performed outside the system.');

        $deputyName = $ftn->generator?->name ?? 'Deputy Head';
        $section->addHeader(Footer::FIRST);
        $footer = $section->addFooter();
        $signatureParagraphStyle = [
            'tabs' => [
                new Tab(Tab::TAB_STOP_CENTER, 1560),
                new Tab(Tab::TAB_STOP_CENTER, 4680),
                new Tab(Tab::TAB_STOP_CENTER, 7800),
            ],
            'spaceAfter' => 0,
        ];
        $signatureFontStyle = ['color' => '000000'];
        $footer->addText("\tPrepared by,\tApproved by,\tAcknowledged by,", $signatureFontStyle, $signatureParagraphStyle);
        $footer->addTextBreak(5);
        $footer->addText(
            "\tNama: {$deputyName}\tNama: ________________\tNama: ________________",
            $signatureFontStyle,
            $signatureParagraphStyle,
        );
        $footer->addText(
            "\tDeputy Head of CS Program\tHead of CS Program\tGlobal Class Manager",
            $signatureFontStyle,
            $signatureParagraphStyle,
        );

        try {
            IOFactory::createWriter($phpWord, 'Word2007')->save($docxPath);
        } catch (\Throwable $exception) {
            @unlink($docxPath);

            throw $exception;
        }

        return response()->download(
            $docxPath,
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        )->deleteFileAfterSend(true);
    }

    private function normalizeTranscriptRows(array $rows): array
    {
        $aliases = [
            'course_code' => ['course_code', 'code'],
            'course_name' => ['course_name', 'name'],
            'credits' => ['credits', 'credit'],
            'original_grade' => ['original_grade', 'grade'],
            'category' => ['category', 'type'],
        ];
        $headers = $rows[0] ?? [];

        foreach ($aliases as $key => $names) {
            if (! count(array_intersect($names, array_keys($headers)))) {
                throw ValidationException::withMessages(['file' => 'Kolom transkrip harus mencakup Course Code, Course Name, Credits, Grade, dan Category.']);
            }
        }

        $normalized = [];

        foreach ($rows as $index => $row) {
            $item = [];

            foreach ($aliases as $key => $names) {
                $item[$key] = '';

                foreach ($names as $name) {
                    if (isset($row[$name])) {
                        $item[$key] = trim((string) $row[$name]);
                        break;
                    }
                }
            }

            $item['category'] = match (strtolower(str_replace(['-', '_', ' '], '', $item['category']))) {
                'cs', 'csrelated' => 'cs',
                'noncs' => 'non_cs',
                default => $item['category'],
            };
            $validator = Validator::make($item, [
                'course_code' => ['required', 'string', 'max:50'],
                'course_name' => ['required', 'string', 'max:255'],
                'credits' => ['required', 'numeric', 'min:0.01', 'max:9999'],
                'original_grade' => ['required', 'string', 'max:10'],
                'category' => ['required', 'in:cs,non_cs'],
            ]);

            if ($validator->fails()) {
                throw ValidationException::withMessages([
                    'file' => 'Baris transkrip '.($index + 2).' tidak valid: '.$validator->errors()->first(),
                ]);
            }

            $normalized[] = $item;
        }

        if ($normalized === []) {
            throw ValidationException::withMessages(['file' => 'File tidak memiliki baris mata kuliah.']);
        }

        return $normalized;
    }

    private function ensureCompleted(Student $student): void
    {
        abort_unless($student->status === 'completed', 404);
    }

    private function revalidateTranscriptCourseApprovals(Student $student): void
    {
        $transcript = $student->transcript;

        if ($transcript === null) {
            return;
        }

        $activeApprovedSubmissions = CourseSubmission::query()
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->where('status', 'approved')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get()
            ->reduce(function (array $approvedByCode, CourseSubmission $submission): array {
                $approvedByCode[$this->normalizedCourseCode($submission->course_code)] ??= $submission;

                return $approvedByCode;
            }, []);

        foreach ($transcript->courses()->get() as $course) {
            $activeApproval = $activeApprovedSubmissions[$this->normalizedCourseCode($course->course_code)] ?? null;

            if ($activeApproval !== null) {
                $course->update([
                    'course_submission_id' => $activeApproval->id,
                    'requires_review' => false,
                ]);

                continue;
            }

            $hadPriorApproval = $course->course_submission_id !== null || ! $course->requires_review;
            $course->update([
                'course_submission_id' => null,
                'requires_review' => true,
                'reviewed' => $hadPriorApproval ? false : $course->reviewed,
                'review_decision' => $hadPriorApproval ? null : $course->review_decision,
                'review_note' => $hadPriorApproval ? null : $course->review_note,
                'reviewed_by' => $hadPriorApproval ? null : $course->reviewed_by,
                'reviewed_at' => $hadPriorApproval ? null : $course->reviewed_at,
            ]);
        }
    }

    private function normalizedCourseCode(string $courseCode): string
    {
        return mb_strtoupper(preg_replace('/\s+/', ' ', trim($courseCode)) ?? trim($courseCode));
    }

    private function resetConversion(Student $student): void
    {
        CourseMapping::where('student_id', $student->id)->update([
            'confirmed_by' => null,
            'confirmed_at' => null,
        ]);
        $student->transcript?->update([
            'conversion_confirmed_by' => null,
            'conversion_confirmed_at' => null,
            'conversion_university_rule_id' => null,
        ]);
    }

    private function assertStageWritable(Student $student, int $step): void
    {
        $journey = app(DeputyJourney::class)->forStudent($student, app(TransferWorkflow::class));
        $stage = $journey['steps'][$step];

        abort_unless(
            in_array($stage['status'], ['in_progress', 'needs_rework'], true),
            409,
            $stage['reason'] ?? 'Tahap ini belum tersedia atau sudah selesai. Gunakan Reopen for Correction jika perlu mengubah hasil yang sudah dikonfirmasi.',
        );
    }

    private function check(array $data, string $key): bool
    {
        $check = collect($data['checks'])->firstWhere('key', $key);

        return ($check['ok'] ?? false) === true;
    }

    private function checkReason(array $data, string $key): string
    {
        $check = collect($data['checks'])->firstWhere('key', $key);

        return $check['reason'] ?? 'Selesaikan pemeriksaan yang tertunda terlebih dahulu.';
    }

    private function invalidateFtns(Student $student, string $reason): void
    {
        Ftn::where('student_id', $student->id)
            ->where('status', 'generated')
            ->update([
                'status' => 'invalidated',
                'invalidated_at' => now(),
                'invalidation_reason' => $reason,
            ]);
    }

    private function snapshot(Student $student, array $data): array
    {
        $student->load(['university', 'transcript']);
        $courses = $data['courses']->map(function (TranscriptCourse $course) use ($data): array {
            $mapped = $data['mappings']->where('transcript_course_id', $course->id);

            return [
                'code' => $course->course_code,
                'name' => $course->course_name,
                'credits' => (float) $course->credits,
                'original_grade' => $course->original_grade,
                'converted_grade' => $data['grades']->get($course->original_grade),
                'category' => $course->category,
                'is_additional' => $course->is_additional,
                'duplicate_status' => $course->duplicate_status,
                'binus_courses' => $mapped->map(fn (CourseMapping $mapping): array => [
                    'code' => $mapping->binusCourse->code,
                    'name' => $mapping->binusCourse->name,
                    'sks' => (int) $mapping->binusCourse->sks,
                ])->values()->all(),
                'transfer_eligible' => $course->transfer_eligible,
            ];
        })->values()->all();

        return [
            'journey_version' => 1,
            'student' => ['name' => $student->name, 'nim' => $student->nim, 'period' => $student->csa_period],
            'university' => ['name' => $student->university->name, 'country' => $student->university->country],
            'rule' => [
                'version' => $data['rule']->version,
                'minimum_credits' => (float) $data['rule']->minimum_credits,
                'credit_unit' => $data['rule']->credit_unit,
                'valid_from' => $data['rule']->valid_from->toDateString(),
                'notes' => $data['rule']->notes,
            ],
            'courses' => $courses,
            'totals' => [
                'taken' => $data['totalCredits'],
                'additional' => $data['additionalCredits'],
                'counted' => $data['countedCredits'],
                'cs_credits' => $data['csCredits'],
                'cs_percentage' => $data['csPercentage'],
                'binus_sks' => 20,
            ],
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
