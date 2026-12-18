<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Student Advisor | Course Transfer</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900">
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-7xl items-center gap-3 px-4 sm:px-6 lg:px-8">
            <span class="flex size-10 items-center justify-center rounded-xl bg-sky-700 text-sm font-extrabold text-white">SA</span>
            <div>
                <p class="font-extrabold">CS Global Class</p>
                <p class="text-[11px] text-slate-500">Student Advisor Portal</p>
            </div>
            <div class="ml-auto flex items-center gap-3">
                <span class="hidden text-sm font-semibold text-slate-700 sm:inline">{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-50">Keluar</button>
                </form>
            </div>
        </div>
        @include('components.portal-navigation')
    </header>

    <main class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>
        @endif
        <section>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-sky-700">Student Advisor</p>
            <div class="mt-2 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-3xl font-extrabold tracking-tight">CSA Cohort Overview</h1>
                    <p class="mt-2 text-sm text-slate-600">Pantau peserta CSA dan akses riwayat transkrip lengkap untuk dukungan konsultasi.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('staff.course-history') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-50">Lihat riwayat &amp; nilai</a>
                    <a href="{{ route('universities.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-50">Universities &amp; Rules</a>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="font-bold">Import CSA Participants (Excel)</h2>
                    <p class="mt-1 text-xs text-slate-500">Unggah .xlsx atau .csv. Kolom wajib: NIM, Student Name, CSA Period, Destination University; Country opsional.</p>
                    <a href="{{ route('student-advisor.import-template') }}" class="mt-2 inline-flex text-xs font-semibold text-sky-700">Download template CSV</a>
                </div>
                <form method="POST" action="{{ route('student-advisor.import.preview') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="text-xs font-semibold">File Excel/CSV<input required type="file" name="file" accept=".xlsx,.csv" class="mt-1 block max-w-xs text-xs"></label>
                    <button class="rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white">Preview import</button>
                </form>
            </div>
            @if ($importPreview)
                <div class="mt-5 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">NIM</th><th class="px-3 py-2">Name</th><th class="px-3 py-2">CSA Period</th><th class="px-3 py-2">University</th><th class="px-3 py-2">Validation</th></tr></thead>
                        <tbody class="divide-y">
                            @foreach ($importPreview as $row)
                                <tr><td class="px-3 py-2 font-mono text-xs">{{ $row['nim'] ?: '—' }}</td><td class="px-3 py-2">{{ $row['name'] ?: '—' }}</td><td class="px-3 py-2">{{ $row['csa_period'] ?: '—' }}</td><td class="px-3 py-2">{{ $row['university'] ?: '—' }}</td><td class="px-3 py-2"><span class="rounded-full px-2 py-1 text-xs {{ in_array($row['status'], ['valid', 'new'], true) ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ ucfirst($row['status']) }}</span><p class="mt-1 text-xs text-slate-500">{{ $row['message'] }}</p></td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <form method="POST" action="{{ route('student-advisor.import.confirm') }}" class="mt-4 flex justify-end">@csrf<button class="rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white">Confirm valid rows</button></form>
            @endif
        </section>

        <section class="grid grid-cols-2 gap-4 lg:grid-cols-4" aria-label="Ringkasan peserta">
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-extrabold">{{ $students->count() }}</p>
                <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-500">CSA participants</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-extrabold">{{ $activeCount }}</p>
                <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-500">Currently abroad</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-extrabold">{{ $completedCount }}</p>
                <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-500">Completed</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-extrabold">{{ $universityCount }}</p>
                <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-500">Destination universities</p>
            </article>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 class="font-bold">Participants &amp; Nominated Universities</h2>
                    <p class="mt-1 text-xs text-slate-500">Data peserta dan kredit hanya tersedia untuk staff akademik.</p>
                </div>
                <a href="{{ route('staff.course-history') }}" class="text-sm font-semibold text-sky-700 hover:text-sky-800">Course history dengan nilai &rarr;</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">NIM</th>
                            <th class="px-4 py-3">Nama</th>
                            <th class="px-4 py-3">Universitas</th>
                            <th class="px-4 py-3">CSA Period</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-center">Kredit</th>
                            <th class="px-4 py-3">History</th>
                            <th class="px-4 py-3">Ubah status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($students as $student)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">{{ $student->nim }}</td>
                                <td class="px-4 py-3 font-semibold">{{ $student->name }}</td>
                                <td class="px-4 py-3">{{ $student->university->name }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $student->csa_period }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $student->status === 'active' ? 'bg-sky-50 text-sky-700' : ($student->status === 'completed' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600') }}">
                                        {{ ucfirst($student->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-center font-semibold">{{ rtrim(rtrim(number_format($student->display_credits, 2), '0'), '.') }}</td>
                                <td class="px-4 py-3"><a href="{{ route('staff.course-history', ['student_id' => $student->id]) }}" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-semibold">View grades</a></td>
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('staff.students.status', $student) }}" class="flex items-center gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <select name="status" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs">
                                            <option value="nominated" @selected($student->status === 'nominated')>Nominated</option>
                                            <option value="active" @selected($student->status === 'active')>Active</option>
                                            <option value="completed" @selected($student->status === 'completed')>Completed</option>
                                        </select>
                                        <button type="submit" class="rounded-lg bg-sky-700 px-2.5 py-1.5 text-xs font-semibold text-white">Update</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-10 text-center text-slate-400">Belum ada peserta CSA.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-2xl border border-sky-200 bg-sky-50 p-5">
            <h2 class="font-bold text-slate-900">Akses Student Advisor</h2>
            <ul class="mt-3 list-disc space-y-1.5 pl-5 text-sm leading-6 text-slate-700">
                <li>Melihat data peserta, universitas tujuan, periode CSA, dan status.</li>
                <li>Mengakses riwayat transkrip lengkap termasuk nilai asli dan konversi GTS.</li>
                <li>Keputusan persetujuan atau penolakan pengajuan mata kuliah tetap dilakukan Deputy Head.</li>
                <li>Data import tervalidasi sebelum disimpan; universitas baru perlu dilengkapi aturan oleh Deputy Head.</li>
            </ul>
        </section>
    </main>
</body>
</html>
