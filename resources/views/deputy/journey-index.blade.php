@extends('layouts.deputy')

@section('title', 'Student Journey | Deputy Head')

@section('content')
<main class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
    @if (session('status'))
        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</div>
    @endif

    <section class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.14em] text-sky-700">Deputy Head of CS Program</p>
            <h1 class="mt-1 text-3xl font-extrabold tracking-tight">Student Journey</h1>
            <p class="mt-2 max-w-2xl text-sm text-slate-600">Pilih mahasiswa untuk melanjutkan tahapan review, transkrip, mapping, konversi, dan FTN.</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm shadow-sm">
            <span class="font-bold">{{ $students->total() }}</span>
            <span class="text-slate-500"> peserta sesuai filter</span>
        </div>
    </section>

    <form method="GET" action="{{ route('deputy.transfers.index') }}" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
        <label class="text-xs font-semibold text-slate-600">
            Nama atau NIM
            <input name="q" value="{{ $filters['q'] ?? '' }}" type="search" placeholder="Cari mahasiswa..." class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal">
        </label>
        <label class="text-xs font-semibold text-slate-600">
            Universitas
            <select name="university_id" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-normal">
                <option value="">Semua universitas</option>
                @foreach ($universities as $university)
                    <option value="{{ $university->id }}" @selected(($filters['university_id'] ?? '') == $university->id)>{{ $university->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs font-semibold text-slate-600">
            Periode CSA
            <select name="csa_period" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-normal">
                <option value="">Semua periode</option>
                @foreach ($periods as $period)
                    <option value="{{ $period }}" @selected(($filters['csa_period'] ?? '') === $period)>{{ $period }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs font-semibold text-slate-600">
            Status peserta
            <select name="status" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-normal">
                <option value="">Semua status</option>
                @foreach (['nominated' => 'Nominated', 'active' => 'Active', 'completed' => 'Completed'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs font-semibold text-slate-600">
            Progress
            <select name="progress" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-normal">
                <option value="">Semua progress</option>
                @foreach (['in_progress' => 'In Progress', 'needs_rework' => 'Needs Rework', 'locked' => 'Locked', 'completed' => 'Completed'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['progress'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs font-semibold text-slate-600">
            Tahap aktif
            <select name="stage" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-normal">
                <option value="">Semua tahap</option>
                @foreach ([
                    1 => 'Course Selection & Review',
                    2 => 'CSA Completion',
                    3 => 'Transcript Verification',
                    4 => 'Additional Course Review',
                    5 => 'Course Mapping',
                    6 => 'Grade Conversion',
                    7 => 'Final Review & FTN',
                    8 => 'FTN Download',
                ] as $number => $title)
                    <option value="{{ $number }}" @selected(($filters['stage'] ?? '') == $number)>Step {{ $number }} · {{ $title }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs font-semibold text-slate-600">
            Perlu tindakan
            <select name="attention" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-normal">
                <option value="">Semua mahasiswa</option>
                <option value="course_review" @selected(($filters['attention'] ?? '') === 'course_review')>Course review</option>
                <option value="transcript_review" @selected(($filters['attention'] ?? '') === 'transcript_review')>Transcript review</option>
                <option value="needs_action" @selected(($filters['attention'] ?? '') === 'needs_action')>Journey action</option>
            </select>
        </label>
        <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
            <button class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">Terapkan filter</button>
            <a href="{{ route('deputy.transfers.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
            <h2 class="font-bold">Peserta CSA</h2>
            <p class="mt-1 text-xs text-slate-500">Progress dihitung secara terpisah dari kondisi data setiap mahasiswa.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Mahasiswa</th>
                        <th class="px-4 py-3">Universitas</th>
                        <th class="px-4 py-3">Periode CSA</th>
                        <th class="px-4 py-3">Peserta</th>
                        <th class="px-4 py-3">Progress journey</th>
                        <th class="px-4 py-3">Tahap berikutnya</th>
                        <th class="px-4 py-3"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($students as $item)
                        @php
                            $student = $item['student'];
                            $journey = $item['journey'];
                            $current = $journey['steps'][$journey['current_step']];
                            $percent = (int) round($journey['progress'] / 8 * 100);
                            $progressStatus = $journey['complete'] ? 'completed' : $current['status'];
                        @endphp
                        <tr class="align-middle hover:bg-slate-50">
                            <td class="px-4 py-4">
                                <p class="font-semibold">{{ $student->name }}</p>
                                <p class="mt-1 tabular-nums text-xs text-slate-500">{{ $student->nim }}</p>
                            </td>
                            <td class="px-4 py-4">{{ $student->university->name }}</td>
                            <td class="px-4 py-4">{{ $student->csa_period }}</td>
                            <td class="px-4 py-4">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $student->status === 'completed' ? 'bg-emerald-50 text-emerald-700' : ($student->status === 'active' ? 'bg-sky-50 text-sky-700' : 'bg-slate-100 text-slate-600') }}">{{ ucfirst($student->status) }}</span>
                            </td>
                            <td class="px-4 py-4">
                                <div class="flex items-center gap-2">
                                    <div class="h-2 w-32 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full bg-emerald-500" style="width: {{ $percent }}%"></div>
                                    </div>
                                    <span class="text-xs text-slate-600">{{ $journey['progress'] }}/8</span>
                                </div>
                                <span class="mt-1 inline-block rounded-full px-2 py-0.5 text-[10px] font-bold {{ $progressStatus === 'completed' ? 'bg-emerald-50 text-emerald-700' : ($progressStatus === 'needs_rework' ? 'bg-rose-50 text-rose-700' : ($progressStatus === 'locked' ? 'bg-slate-100 text-slate-600' : 'bg-amber-50 text-amber-700')) }}">{{ str_replace('_', ' ', ucfirst($progressStatus)) }}</span>
                            </td>
                            <td class="px-4 py-4 text-xs text-slate-600">{{ $current['title'] }}</td>
                            <td class="px-4 py-4 text-right">
                                <a href="{{ route('deputy.transfers.show', $student) }}" class="inline-flex rounded-lg bg-brand-700 px-3 py-2 text-xs font-semibold text-white hover:bg-brand-800">
                                    {{ $journey['complete'] ? 'Lihat journey' : 'Lanjutkan' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">Tidak ada mahasiswa yang cocok dengan filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($students->hasPages())
            <div class="border-t border-slate-100 px-4 py-3">{{ $students->links() }}</div>
        @endif
    </section>
</main>
@endsection
