<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\University;
use App\Models\User;
use App\Support\PresentationStudents;
use App\Services\SpreadsheetReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ParticipantImportController extends Controller
{
    public function index(Request $request): View
    {
        return view('participants.import', [
            'isDeputy' => $request->user()->role === 'deputy_head',
            'importPreview' => $request->session()->get('advisor_import_preview'),
        ]);
    }

    public function template(): Response
    {
        return response(
            "NIM,Student Name,CSA Period,Destination University,Country\r\n2502090123,Fajar Nugroho,Odd 2026/2027,Rangsit University,Thailand\r\n",
            200,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="csa_participants_template.csv"',
            ],
        );
    }

    public function preview(Request $request, SpreadsheetReader $reader): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'extensions:csv,xlsx'],
        ]);
        $rows = $reader->read($validated['file']);
        $rows = $this->normalizeRows($rows);
        $seen = [];

        foreach ($rows as &$row) {
            $key = strtolower($row['nim'].'|'.$row['csa_period']);

            if ($row['nim'] === '' || $row['name'] === '' || $row['csa_period'] === '' || $row['university'] === '') {
                $row['status'] = 'missing';
                $row['message'] = 'NIM, nama, periode, dan universitas wajib diisi.';
            } elseif (Student::csaPeriodStartDateFor($row['csa_period']) === null) {
                $row['status'] = 'invalid';
                $row['message'] = 'CSA Period harus berformat Odd YYYY/YYYY atau Even YYYY/YYYY.';
            } elseif (isset($seen[$key]) || Student::where('nim', $row['nim'])->where('csa_period', $row['csa_period'])->exists()) {
                $row['status'] = 'duplicate';
                $row['message'] = 'NIM dan periode sudah terdaftar; baris dilewati.';
            } else {
                $seen[$key] = true;
                $university = University::whereRaw('LOWER(name) = ?', [strtolower($row['university'])])->first();
                $row['status'] = $university ? 'valid' : 'new';
                $row['message'] = $university ? 'Universitas cocok dengan data yang ada.' : 'Universitas baru; Deputy Head perlu melengkapi aturan.';
            }
        }

        unset($row);

        $request->session()->put('advisor_import_preview', $rows);

        return redirect()->route('participants.import')
            ->with('status', 'Preview import berhasil dibuat. Periksa baris sebelum mengonfirmasi.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $rows = $request->session()->get('advisor_import_preview');

        if (! is_array($rows) || $rows === []) {
            throw ValidationException::withMessages(['file' => 'Preview import tidak ditemukan. Silakan unggah file lagi.']);
        }

        $created = DB::transaction(function () use ($rows, $request): int {
            $count = 0;

            foreach ($rows as $row) {
                if (! in_array($row['status'], ['valid', 'new'], true)) {
                    continue;
                }

                if (Student::where('nim', $row['nim'])->where('csa_period', $row['csa_period'])->exists()) {
                    continue;
                }

                $university = University::whereRaw('LOWER(name) = ?', [strtolower($row['university'])])->first();

                if (! $university) {
                    $university = University::create([
                        'code' => $this->uniqueUniversityCode($row['university']),
                        'name' => $row['university'],
                        'country' => $row['country'] ?: 'Belum ditentukan',
                    ]);
                }

                $presentationUserId = null;
                if (app()->environment('local', 'testing') && config('app.presentation_demo', false)) {
                    $record = PresentationStudents::forImportedNim($row['nim'], $row['csa_period'], $row['name'], $university->name);
                    if ($record) {
                        $demoUser = User::where('email', $record['email'])->where('role', 'student')->first();
                        if ($demoUser && ! Student::where('user_id', $demoUser->id)->exists()) {
                            $presentationUserId = $demoUser->id;
                        }
                    }
                }
                $student = Student::create([
                    'user_id' => $presentationUserId,
                    'university_id' => $university->id,
                    'nim' => $row['nim'],
                    'name' => $row['name'],
                    'csa_period' => $row['csa_period'],
                    'status' => 'active',
                ]);

                AuditLog::create([
                    'actor_id' => $request->user()->id,
                    'student_id' => $student->id,
                    'action' => 'student.imported',
                    'details' => ['university' => $university->name, 'csa_period' => $student->csa_period],
                ]);
                $count++;
            }

            return $count;
        });

        $request->session()->forget('advisor_import_preview');

        return redirect()->route('participants.import')
            ->with('status', "{$created} peserta berhasil diimport.");
    }

    private function normalizeRows(array $rows): array
    {
        $aliases = [
            'nim' => ['nim', 'student_id'],
            'name' => ['student_name', 'name', 'nama'],
            'csa_period' => ['csa_period', 'period', 'periode'],
            'university' => ['destination_university', 'university', 'university_name'],
            'country' => ['country', 'university_country', 'negara'],
        ];
        $first = $rows[0] ?? [];

        foreach (array_keys($aliases) as $required) {
            if ($required !== 'country' && ! $this->hasAlias($first, $aliases[$required])) {
                throw ValidationException::withMessages([
                    'file' => 'File harus memiliki kolom NIM, Student Name, CSA Period, dan Destination University.',
                ]);
            }
        }

        return array_map(function (array $row) use ($aliases): array {
            $normalized = [];

            foreach ($aliases as $key => $names) {
                $normalized[$key] = '';

                foreach ($names as $name) {
                    if (isset($row[$name])) {
                        $normalized[$key] = trim((string) $row[$name]);
                        break;
                    }
                }
            }

            return $normalized;
        }, $rows);
    }

    private function hasAlias(array $row, array $aliases): bool
    {
        return count(array_intersect($aliases, array_keys($row))) > 0;
    }

    private function uniqueUniversityCode(string $name): string
    {
        $base = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name) ?: 'UNI', 0, 12));
        $code = $base;
        $suffix = 1;

        while (University::where('code', $code)->exists()) {
            $code = substr($base, 0, 9).str_pad((string) $suffix++, 3, '0', STR_PAD_LEFT);
        }

        return $code;
    }
}
