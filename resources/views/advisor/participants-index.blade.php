@extends('layouts.portal')

@section('title', 'Participants | Student Advisor')

@section('content')
    <main class="space-y-6">
        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>
        @endif

        <x-page-heading
            title="Participant Records"
            description="Daftar peserta CSA, universitas, periode, status, dan kredit rencana."
        />

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <div>
                    <h2 class="text-lg font-bold">CSA Participants</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $students->count() }} peserta</p>
                </div>
                <a href="{{ route('participants.import') }}" class="rounded-lg bg-orange-600 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-700">Import Participants</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-[900px] text-left">
                    <thead>
                        <tr>
                            <th>NIM</th>
                            <th>Nama</th>
                            <th>Universitas</th>
                            <th>CSA Period</th>
                            <th>Status</th>
                            <th class="text-center">Kredit terhitung</th>
                            <th>History</th>
                            <th>Ubah status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($students as $student)
                            <tr>
                                <td class="whitespace-nowrap tabular-nums">{{ $student->nim }}</td>
                                <td class="font-semibold">{{ $student->name }}</td>
                                <td>{{ $student->university->name }}</td>
                                <td class="whitespace-nowrap text-slate-600">{{ $student->csa_period }}</td>
                                <td>
                                    <span @class([
                                        'rounded-full px-2.5 py-1 text-xs font-semibold',
                                        'bg-sky-50 text-sky-800' => $student->status === 'active',
                                        'bg-emerald-50 text-emerald-800' => $student->status === 'completed',
                                        'bg-slate-100 text-slate-700' => $student->status === 'nominated',
                                    ])>{{ ucfirst($student->status) }}</span>
                                </td>
                                <td class="text-center font-semibold">{{ rtrim(rtrim(number_format($student->display_credits, 2), '0'), '.') }}</td>
                                <td><a href="{{ route('staff.course-history', ['student_id' => $student->id]) }}" class="font-semibold text-sky-800 hover:underline">View grades</a></td>
                                <td>
                                    @if ($student->status === 'completed')
                                        <span class="text-sm text-slate-500">Dikelola Deputy Head</span>
                                    @else
                                        <form method="POST" action="{{ route('staff.students.status', $student) }}" class="flex items-center gap-2">
                                            @csrf
                                            @method('PATCH')
                                            <label class="sr-only" for="participant-status-{{ $student->id }}">Status {{ $student->name }}</label>
                                            <select id="participant-status-{{ $student->id }}" name="status" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm">
                                                <option value="nominated" @selected($student->status === 'nominated')>Nominated</option>
                                                <option value="active" @selected($student->status === 'active')>Active</option>
                                            </select>
                                            <button type="submit" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-semibold hover:bg-slate-50">Update</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-10 text-center text-slate-500">Belum ada peserta CSA.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </main>
@endsection
