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
use App\Services\SpreadsheetReader;
use App\Services\TransferWorkflow;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    public function index(TransferWorkflow $workflow): View
    {
        /** @var EloquentCollection<int, Student> $completedStudents */
        $completedStudents = Student::query()
            ->where('status', 'completed')
            ->with(['university.rules.gradeTransferRules', 'transcript'])
            ->orderBy('name')
            ->get();
        $students = $completedStudents->map(function (Student $student) use ($workflow): array {
            return ['student' => $student, 'readiness' => $workflow->readiness($student)];
        });

        return view('deputy.transfer-index', compact('students'));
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

    public function show(Student $student, TransferWorkflow $workflow): View
    {
        abort_unless($student->status === 'completed', 404);
        $readiness = $workflow->readiness($student);

        return view('deputy.transfer', [
            'student' => $student->load(['university.rules.gradeTransferRules', 'transcript']),
            'readiness' => $readiness,
            'transcript' => $student->transcript,
            'courses' => $readiness['courses'],
            'mappings' => $readiness['mappings'],
            'binusCourses' => $readiness['binusCourses'],
            'ftns' => Ftn::where('student_id', $student->id)->orderByDesc('version')->get(),
        ]);
    }

    public function uploadTranscript(
        Request $request,
        Student $student,
        SpreadsheetReader $reader,
    ): RedirectResponse {
        abort_unless($student->status === 'completed', 404);
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'extensions:csv,xlsx'],
        ]);
        $rows = $this->normalizeTranscriptRows($reader->read($validated['file']));
        $path = $validated['file']->store('transcripts', 'local');

        if (! is_string($path)) {
            throw ValidationException::withMessages(['file' => 'File transkrip gagal disimpan.']);
        }

        DB::transaction(function () use ($request, $student, $rows, $path): void {
            $transcript = Transcript::firstOrCreate(['student_id' => $student->id]);
            $transcript->update([
                'uploaded_by' => $request->user()->id,
                'file_path' => $path,
                'uploaded_at' => now(),
                'confirmed_at' => null,
            ]);
            CourseMapping::where('student_id', $student->id)->delete();
            $transcript->courses()->delete();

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
                ]);
            }

            $this->resetConversion($student);
            $this->invalidateFtns($student, 'Transkrip diperbarui.');
            AuditLog::create([
                'actor_id' => $request->user()->id,
                'student_id' => $student->id,
                'action' => 'transcript.uploaded',
                'details' => ['course_count' => count($rows)],
            ]);
        });

        return redirect()->route('deputy.transfers.show', $student)
            ->with('status', count($rows).' mata kuliah transkrip berhasil dimuat. Tinjau record yang belum memiliki persetujuan.');
    }

    public function reviewCourse(Request $request, Student $student, TranscriptCourse $course): RedirectResponse
    {
        abort_unless($course->transcript?->student_id === $student->id && $course->requires_review, 404);
        $course->update(['reviewed' => true]);
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'transcript_course.reviewed',
            'details' => ['transcript_course_id' => $course->id, 'course_code' => $course->course_code],
        ]);

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Mata kuliah ditandai sudah ditinjau.');
    }

    public function confirmTranscript(Request $request, Student $student, TransferWorkflow $workflow): RedirectResponse
    {
        $data = $workflow->readiness($student);

        if (! $student->transcript?->file_path || $data['courses']->isEmpty()) {
            throw ValidationException::withMessages([
                'transcript' => 'Unggah transkrip yang berisi minimal satu mata kuliah sebelum mengonfirmasi.',
            ]);
        }

        if (! $data['checks'][1]['ok']) {
            throw ValidationException::withMessages(['transcript' => 'Tinjau semua mata kuliah yang belum memiliki persetujuan terlebih dahulu.']);
        }

        $student->transcript()->update(['confirmed_at' => now()]);
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'transcript.confirmed',
        ]);

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Data transkrip dikonfirmasi.');
    }

    public function toggleAdditional(
        Request $request,
        Student $student,
        TranscriptCourse $course,
        TransferWorkflow $workflow,
    ): RedirectResponse {
        abort_unless($course->transcript?->student_id === $student->id, 404);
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

    public function saveMappings(Request $request, Student $student, TransferWorkflow $workflow): RedirectResponse
    {
        $data = $workflow->readiness($student);

        if (! $student->transcript?->confirmed_at) {
            throw ValidationException::withMessages(['mappings' => 'Konfirmasi transkrip sebelum menyimpan mapping.']);
        }

        $validated = $request->validate([
            'mappings' => ['nullable', 'array'],
            'mappings.*' => ['array'],
            'mappings.*.*' => ['integer', 'exists:binus_courses,id'],
        ]);
        $mappingData = $validated['mappings'] ?? [];
        $availableCourseIds = $data['courses']->where('is_additional', false)->pluck('id')->all();
        $binusIds = [];

        foreach ($mappingData as $courseId => $ids) {
            if (! in_array((int) $courseId, $availableCourseIds, true)) {
                throw ValidationException::withMessages(['mappings' => 'Mapping hanya boleh dibuat untuk mata kuliah transfer yang valid.']);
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
        abort_unless($course->transcript?->student_id === $student->id, 404);
        abort_unless(! $course->is_additional, 409, 'Mata kuliah additional tidak dapat dipetakan.');

        $validated = $request->validate([
            'binus_course_ids' => ['required', 'array', 'min:1'],
            'binus_course_ids.*' => ['integer', 'exists:binus_courses,id'],
        ]);

        $data = $workflow->readiness($student);

        if (! $student->transcript?->confirmed_at) {
            throw ValidationException::withMessages(['mapping' => 'Konfirmasi transkrip sebelum mengonfirmasi mapping.']);
        }

        $sourceCourses = $data['courses']
            ->where('is_additional', false)
            ->values();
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
        abort_unless($course->transcript?->student_id === $student->id, 404);
        abort_unless(! $course->is_additional, 409);

        $validated = $request->validate([
            'binus_course_id' => ['required', 'integer', 'exists:binus_courses,id'],
        ]);

        $selected = BinusCourse::findOrFail($validated['binus_course_id']);
        $data = $workflow->readiness($student);

        if (! $student->transcript?->confirmed_at) {
            throw ValidationException::withMessages(['mapping' => 'Konfirmasi transkrip sebelum menambah mapping.']);
        }

        if ($data['mappings']->contains(fn (CourseMapping $mapping): bool => $mapping->confirmed_at !== null)) {
            throw ValidationException::withMessages(['mapping' => 'Mapping sudah dikonfirmasi. Gunakan Reset mapping untuk mengedit.']);
        }

        $conflict = CourseMapping::query()
            ->where('student_id', $student->id)
            ->where('binus_course_id', $selected->id)
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages(['mapping' => 'Elective course tersebut sudah dipetakan.']);
        }

        CourseMapping::create([
            'student_id' => $student->id,
            'transcript_course_id' => $course->id,
            'binus_course_id' => $selected->id,
        ]);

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
        abort_unless($course->transcript?->student_id === $student->id, 404);

        if ($workflow->readiness($student)['mappings']->contains(
            fn (CourseMapping $mapping): bool => $mapping->confirmed_at !== null,
        )) {
            throw ValidationException::withMessages(['mapping' => 'Mapping sudah dikonfirmasi. Gunakan Reset mapping untuk mengedit.']);
        }

        CourseMapping::where('student_id', $student->id)
            ->where('transcript_course_id', $course->id)
            ->where('binus_course_id', $binusCourse->id)
            ->delete();

        return redirect()->route('deputy.transfers.show', $student)
            ->with('status', "{$binusCourse->code} dilepas dari {$course->course_code}.");
    }

    public function resetMapping(Request $request, Student $student): RedirectResponse
    {
        CourseMapping::where('student_id', $student->id)->update([
            'confirmed_by' => null,
            'confirmed_at' => null,
        ]);
        $this->invalidateFtns($student, 'Mapping dibuka kembali untuk diedit.');

        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'course_mapping.reset',
        ]);

        return redirect()->route('deputy.transfers.show', $student)
            ->with('status', 'Mapping dibuka kembali untuk diedit.');
    }

    public function confirmMapping(Request $request, Student $student, TransferWorkflow $workflow): RedirectResponse
    {
        $data = $workflow->readiness($student);

        if (! collect($data['checks'])->take(7)->every(fn (array $check): bool => $check['ok'])) {
            throw ValidationException::withMessages(['mapping' => 'Selesaikan semua pemeriksaan transkrip, kredit, GTS, dan 9 mapping sebelum konfirmasi.']);
        }

        CourseMapping::where('student_id', $student->id)->update([
            'confirmed_by' => $request->user()->id,
            'confirmed_at' => now(),
        ]);
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'course_mapping.confirmed',
            'details' => ['university_rule_id' => $data['rule']->id],
        ]);

        return redirect()->route('deputy.transfers.show', $student)->with('status', 'Mapping dan konversi nilai dikonfirmasi.');
    }

    public function generateFtn(Request $request, Student $student, TransferWorkflow $workflow): RedirectResponse
    {
        $data = $workflow->readiness($student);

        if (! $data['ready'] || ! $data['rule']) {
            throw ValidationException::withMessages(['ftn' => 'FTN belum dapat dibuat. Selesaikan seluruh checklist kesiapan terlebih dahulu.']);
        }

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

        return redirect()->route('deputy.ftns.index')->with('status', "FTN versi {$ftn->version} berhasil dibuat.");
    }

    public function downloadFtn(Ftn $ftn): BinaryFileResponse
    {
        abort_unless($ftn->status === 'generated', 404);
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
        foreach (['Code', 'Course', 'Credits', 'Original', 'Converted', 'Additional'] as $heading) {
            $sourceTable->addCell(1700)->addText($heading, ['bold' => true]);
        }
        foreach ($snapshot['courses'] as $course) {
            $sourceTable->addRow();
            $sourceTable->addCell(1700)->addText($course['code']);
            $sourceTable->addCell(3200)->addText($course['name']);
            $sourceTable->addCell(1200)->addText((string) $course['credits']);
            $sourceTable->addCell(1200)->addText((string) $course['original_grade']);
            $sourceTable->addCell(1200)->addText((string) $course['converted_grade']);
            $sourceTable->addCell(1800)->addText($course['is_additional'] ? 'Yes' : 'No');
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

        IOFactory::createWriter($phpWord, 'Word2007')->save($docxPath);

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

    private function resetConversion(Student $student): void
    {
        CourseMapping::where('student_id', $student->id)->update([
            'confirmed_by' => null,
            'confirmed_at' => null,
        ]);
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
                'binus_courses' => $mapped->map(fn (CourseMapping $mapping): array => [
                    'code' => $mapping->binusCourse->code,
                    'name' => $mapping->binusCourse->name,
                    'sks' => (int) $mapping->binusCourse->sks,
                ])->values()->all(),
            ];
        })->values()->all();

        return [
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
