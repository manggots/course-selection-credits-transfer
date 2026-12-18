<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ParticipantStatusController extends Controller
{
    public function update(Request $request, Student $student): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:nominated,active,completed'],
        ]);

        $previousStatus = $student->status;

        if ($previousStatus === $validated['status']) {
            return back()->with('status', 'Status mahasiswa tidak berubah.');
        }

        $student->update(['status' => $validated['status']]);

        AuditLog::create([
            'actor_id' => $request->user()->id,
            'student_id' => $student->id,
            'action' => 'student.status_changed',
            'details' => [
                'from' => $previousStatus,
                'to' => $validated['status'],
            ],
        ]);

        return back()->with(
            'status',
            $validated['status'] === 'completed'
                ? "{$student->name} berhasil ditandai completed dan tersedia pada Mapping & Transfer."
                : "Status {$student->name} berhasil diubah menjadi {$validated['status']}."
        );
    }
}
