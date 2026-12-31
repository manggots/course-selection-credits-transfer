<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\GradeTransferRule;
use App\Models\Student;
use App\Models\University;
use App\Models\UniversityRule;
use App\Services\WorkflowCorrectionManager;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UniversityRulesController extends Controller
{
    public function index(): View
    {
        $universities = University::query()
            ->with(['rules.gradeTransferRules', 'currentRule.gradeTransferRules'])
            ->orderBy('name')
            ->get();

        foreach ($universities as $university) {
            $latestRule = $university->rules->sortByDesc('version')->first();
            $nextValidFrom = now()->startOfDay();

            if ($latestRule && $latestRule->valid_from->greaterThanOrEqualTo($nextValidFrom)) {
                $nextValidFrom = $latestRule->valid_from->copy()->addDay()->startOfDay();
            }

            $university->setAttribute('next_valid_from', $nextValidFrom->toDateString());
        }

        return view('universities.index', [
            'universities' => $universities,
            'isDeputy' => auth()->user()->role === 'deputy_head',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatedRule($request, true);
        $grades = $this->parseGradeRules($validated['grade_rules']);

        DB::transaction(function () use ($validated, $grades, $request): void {
            $university = University::create([
                'code' => strtoupper($validated['code']),
                'name' => $validated['name'],
                'country' => $validated['country'],
            ]);
            $rule = $university->rules()->create([
                'version' => 1,
                'minimum_credits' => $validated['minimum_credits'],
                'credit_unit' => $validated['credit_unit'],
                'valid_from' => $validated['valid_from'],
                'notes' => $validated['notes'] ?? null,
                'is_current' => Carbon::parse($validated['valid_from'])->startOfDay()->lessThanOrEqualTo(today()),
            ]);

            $this->replaceGrades($rule, $grades);
            $this->logChange($request, $university, 'university_rule.created', ['version' => 1]);
        });

        return redirect()->route('universities.index')->with('status', 'Universitas dan GTS berhasil ditambahkan.');
    }

    public function update(Request $request, University $university): RedirectResponse
    {
        $validated = $this->validatedRule($request, false);
        $grades = $this->parseGradeRules($validated['grade_rules']);

        DB::transaction(function () use ($validated, $grades, $request, $university): void {
            $university->update([
                'name' => $validated['name'],
                'country' => $validated['country'],
            ]);

            $previous = $university->rules()
                ->with('gradeTransferRules')
                ->lockForUpdate()
                ->orderByDesc('version')
                ->first();
            $effectiveFrom = Carbon::parse($validated['valid_from'])->startOfDay();

            if ($previous && $effectiveFrom->lessThanOrEqualTo($previous->valid_from)) {
                throw ValidationException::withMessages([
                    'valid_from' => 'Tanggal berlaku harus setelah tanggal versi aturan terakhir.',
                ]);
            }

            $effectiveTodayRuleId = $university->rules()
                ->whereDate('valid_from', '<=', today()->toDateString())
                ->where(function ($query): void {
                    $query->whereNull('valid_until')
                        ->orWhereDate('valid_until', '>=', today()->toDateString());
                })
                ->orderByDesc('valid_from')
                ->value('id');
            $previousGrades = $previous?->gradeTransferRules
                ->pluck('binus_grade', 'source_grade')
                ->all() ?? [];
            $newGrades = $grades;
            ksort($previousGrades);
            ksort($newGrades);
            $gradeRulesChanged = $previous === null || $previousGrades !== $newGrades;
            $version = ($previous?->version ?? 0) + 1;
            $affectedStudentIds = $university->students()
                ->get()
                ->filter(function (Student $student) use ($effectiveFrom): bool {
                    $periodStart = $student->csaPeriodStartDate();

                    return $periodStart !== null && $periodStart->greaterThanOrEqualTo($effectiveFrom);
                })
                ->pluck('id')
                ->all();
            $conversionConfirmedStudentIds = DB::table('transcripts')
                ->whereIn('student_id', $affectedStudentIds)
                ->whereNotNull('conversion_confirmed_at')
                ->pluck('student_id')
                ->all();
            $generatedFtnStudentIds = DB::table('ftns')
                ->whereIn('student_id', $affectedStudentIds)
                ->where('status', 'generated')
                ->pluck('student_id')
                ->all();
            $university->rules()->where('is_current', true)->update(['is_current' => false]);
            $previous?->update([
                'valid_until' => $effectiveFrom->copy()->subDay()->toDateString(),
            ]);

            $rule = $university->rules()->create([
                'version' => $version,
                'minimum_credits' => $validated['minimum_credits'],
                'credit_unit' => $validated['credit_unit'],
                'valid_from' => $validated['valid_from'],
                'notes' => $validated['notes'] ?? null,
                'is_current' => $effectiveFrom->lessThanOrEqualTo(today()),
            ]);

            if ($effectiveFrom->greaterThan(today()) && $effectiveTodayRuleId !== null) {
                $university->rules()
                    ->whereKey($effectiveTodayRuleId)
                    ->update(['is_current' => true]);
            }

            $this->replaceGrades($rule, $grades);
            if ($gradeRulesChanged && $affectedStudentIds !== []) {
                DB::table('transcripts')
                    ->whereIn('student_id', $affectedStudentIds)
                    ->update([
                        'conversion_confirmed_by' => null,
                        'conversion_confirmed_at' => null,
                        'conversion_university_rule_id' => null,
                        'updated_at' => now(),
                    ]);
            }
            $this->invalidateFtns($affectedStudentIds, 'Aturan universitas diperbarui.');

            if ($gradeRulesChanged) {
                $correctionStudentIds = array_values(array_unique(array_merge(
                    $conversionConfirmedStudentIds,
                    $generatedFtnStudentIds,
                )));
                $corrections = app(WorkflowCorrectionManager::class);
                $university->students()
                    ->whereIn('id', $correctionStudentIds)
                    ->with('transcript')
                    ->get()->each(function (Student $student) use ($corrections, $request, $rule): void {
                        $corrections->openSystem(
                            $student,
                            6,
                            'GTS versi yang berlaku untuk periode CSA berubah; konversi perlu ditinjau ulang.',
                            (int) $request->user()->id,
                            ['university_rule_id' => $rule->id],
                        );
                    });
            }

            $this->logChange($request, $university, 'university_rule.updated', [
                'version' => $version,
                'valid_from' => $effectiveFrom->toDateString(),
                'grade_rules_changed' => $gradeRulesChanged,
                'affected_students' => count($affectedStudentIds),
            ]);
        });

        return redirect()->route('universities.index')->with('status', 'Aturan universitas tersimpan sebagai versi baru.');
    }

    private function validatedRule(Request $request, bool $creating): array
    {
        return $request->validate([
            'code' => [$creating ? 'required' : 'prohibited', 'string', 'max:20', 'alpha_dash', 'unique:universities,code'],
            'name' => ['required', 'string', 'max:255'],
            'country' => ['required', 'string', 'max:100'],
            'minimum_credits' => ['required', 'numeric', 'min:1', 'max:9999'],
            'credit_unit' => ['required', 'string', 'max:50'],
            'valid_from' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'grade_rules' => ['required', 'string', 'max:5000'],
        ]);
    }

    private function parseGradeRules(string $input): array
    {
        $grades = [];

        foreach (preg_split('/\R/', $input) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (! preg_match('/^([A-Za-z0-9+.-]{1,10})\s*=\s*(A|AB|B|BC|C|D|E|F)$/i', $line, $matches)) {
                throw ValidationException::withMessages([
                    'grade_rules' => 'Setiap baris GTS harus berformat nilai_asal=nilai_BINUS, contohnya B+=AB.',
                ]);
            }

            $source = strtoupper($matches[1]);

            if (isset($grades[$source])) {
                throw ValidationException::withMessages(['grade_rules' => "Nilai {$source} tidak boleh duplikat."]);
            }

            $grades[$source] = strtoupper($matches[2]);
        }

        if ($grades === []) {
            throw ValidationException::withMessages(['grade_rules' => 'Masukkan minimal satu aturan GTS.']);
        }

        return $grades;
    }

    private function replaceGrades(UniversityRule $rule, array $grades): void
    {
        foreach ($grades as $source => $binus) {
            GradeTransferRule::create([
                'university_rule_id' => $rule->id,
                'source_grade' => $source,
                'binus_grade' => $binus,
            ]);
        }
    }

    private function invalidateFtns(array $studentIds, string $reason): void
    {
        if ($studentIds === []) {
            return;
        }

        DB::table('ftns')
            ->whereIn('student_id', $studentIds)
            ->where('status', 'generated')
            ->update([
                'status' => 'invalidated',
                'invalidated_at' => now(),
                'invalidation_reason' => $reason,
                'updated_at' => now(),
            ]);
    }

    private function logChange(Request $request, University $university, string $action, array $details): void
    {
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'action' => $action,
            'details' => ['university_id' => $university->id] + $details,
        ]);
    }
}
