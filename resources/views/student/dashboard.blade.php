<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Student Portal | Course Transfer</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900">
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="flex h-16 items-center gap-3">
                <a href="{{ route('dashboard.student') }}" class="flex size-10 items-center justify-center rounded-xl bg-orange-600 text-lg text-white">✦</a>
                <div class="min-w-0">
                    <p class="truncate font-extrabold">CS Global Class</p>
                    <p class="truncate text-[11px] text-slate-500">Course Selection &amp; Credit Transfer System</p>
                </div>
                <div class="ml-auto flex items-center gap-3">
                    <div class="hidden text-right sm:block">
                        <p class="text-sm font-semibold">{{ $student->name }}</p>
                        <p class="text-xs text-slate-500">Mahasiswa · {{ $student->nim }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Keluar</button>
                    </form>
                </div>
            </div>
            <nav aria-label="Navigasi mahasiswa" class="-mb-px flex gap-1 overflow-x-auto">
                <a href="#overview" class="whitespace-nowrap border-b-2 border-orange-600 px-3 py-3 text-sm font-semibold text-orange-700">Dashboard</a>
                <a href="#course-plan" class="whitespace-nowrap border-b-2 border-transparent px-3 py-3 text-sm font-semibold text-slate-500 hover:border-slate-300 hover:text-slate-800">Course Selection</a>
                <a href="#university-rules" class="whitespace-nowrap border-b-2 border-transparent px-3 py-3 text-sm font-semibold text-slate-500 hover:border-slate-300 hover:text-slate-800">Universities &amp; Rules</a>
                <a href="#course-history" class="whitespace-nowrap border-b-2 border-transparent px-3 py-3 text-sm font-semibold text-slate-500 hover:border-slate-300 hover:text-slate-800">Course History</a>
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif
        @unless ($csaPeriodValid)
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                Format CSA Period tidak dikenali. Hubungi Student Advisor agar aturan universitas yang sesuai dapat ditentukan.
            </div>
        @endunless

        @php
            $currentRule = $student->university->currentRule;
            $creditProgress = $minimumCredits > 0 ? min(100, (int) round($plannedCredits / $minimumCredits * 100)) : 0;
        @endphp

        <section id="overview" class="scroll-mt-36 space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:flex lg:items-center lg:gap-8">
                <div class="min-w-0 flex-1">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-orange-700">Mahasiswa · CSA Participant</p>
                    <h1 class="mt-1 text-2xl font-extrabold">Welcome back, {{ $student->name }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ $student->nim }} · {{ $student->university->name }} · {{ $student->csa_period }}</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ $student->university->country }}</span>
                        @if ($currentRule)
                            <span class="rounded-full bg-orange-50 px-3 py-1 text-xs font-semibold text-orange-800">Rules v{{ $currentRule->version }}</span>
                        @endif
                        @if ($pendingCount)
                            <span class="rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-800">{{ $pendingCount }} pengajuan menunggu review</span>
                        @endif
                    </div>
                </div>
                <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:mt-0 lg:w-[28rem]">
                    <div class="rounded-xl border p-4 {{ $minimumCredits > 0 && $plannedCredits >= $minimumCredits ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' }}">
                        <p class="text-2xl font-extrabold">{{ rtrim(rtrim(number_format($plannedCredits, 2), '0'), '.') }}{{ $minimumCredits > 0 ? ' / '.rtrim(rtrim(number_format($minimumCredits, 2), '0'), '.') : '' }}</p>
                        <p class="mt-1 text-xs font-semibold text-slate-600">Kredit rencana · minimum universitas</p>
                        <div class="mt-3 h-2 overflow-hidden rounded-full bg-white/80">
                            <div class="h-full rounded-full bg-orange-500" style="width: {{ $creditProgress }}%"></div>
                        </div>
                    </div>
                    <div class="rounded-xl border p-4 {{ $csPercentage >= 50 ? 'border-emerald-200 bg-emerald-50' : 'border-rose-200 bg-rose-50' }}">
                        <p class="text-2xl font-extrabold">{{ $csPercentage }}%</p>
                        <p class="mt-1 text-xs font-semibold text-slate-600">Kredit terkait CS · minimum 50%</p>
                        <div class="mt-3 h-2 overflow-hidden rounded-full bg-white/80">
                            <div class="h-full rounded-full {{ $csPercentage >= 50 ? 'bg-emerald-500' : 'bg-rose-500' }}" style="width: {{ min(100, $csPercentage) }}%"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid gap-6 xl:grid-cols-3">
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white xl:col-span-2">
                    <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                        <div>
                            <h2 class="font-bold">Rencana Mata Kuliah Aktif</h2>
                            <p class="mt-1 text-xs text-slate-500">Pengajuan menunggu review tetap dihitung dalam rencana kredit.</p>
                        </div>
                        <a href="#course-plan" class="text-sm font-semibold text-orange-700 hover:text-orange-800">Lihat detail</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                                <tr><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Mata Kuliah</th><th class="px-4 py-3 text-center">Kredit</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3">Status</th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($submissions->where('is_active', true)->where('status', '!=', 'rejected') as $submission)
                                    <tr>
                                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-slate-500">{{ $submission->course_code }}</td>
                                        <td class="px-4 py-3 font-medium">{{ $submission->course_name }}</td>
                                        <td class="px-4 py-3 text-center">{{ rtrim(rtrim(number_format((float) $submission->credits, 2), '0'), '.') }}</td>
                                        <td class="px-4 py-3">{{ $submission->category === 'cs' ? 'CS' : 'Non-CS' }}</td>
                                        <td class="px-4 py-3">
                                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $submission->status === 'approved' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                                {{ ucfirst($submission->status) }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-4 py-8 text-center text-sm text-slate-400">Belum ada mata kuliah dalam rencana aktif.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 class="font-bold">{{ $student->university->name }}</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Negara</dt><dd class="text-right font-semibold">{{ $student->university->country }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Minimum kredit</dt><dd class="text-right font-semibold">{{ $currentRule ? $currentRule->minimum_credits.' '.$currentRule->credit_unit : 'Belum diatur' }}</dd></div>
                        @if ($currentRule)
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">Berlaku sejak</dt><dd class="text-right font-semibold">{{ $currentRule->valid_from->format('d M Y') }}</dd></div>
                        @endif
                    </dl>
                    @if ($currentRule?->notes)
                        <p class="mt-4 border-t border-slate-100 pt-4 text-xs leading-5 text-slate-500">{{ $currentRule->notes }}</p>
                    @endif
                </section>
            </div>
        </section>

        <section id="course-plan" class="scroll-mt-36 space-y-5">
            <div>
                <h2 class="text-2xl font-extrabold">Course Selection &amp; Submission</h2>
                <p class="mt-1 text-sm text-slate-500">Ajukan mata kuliah untuk ditinjau Deputy Head dan pantau catatan review.</p>
            </div>

            <div class="grid gap-6 xl:grid-cols-3">
                <section class="rounded-2xl border border-slate-200 bg-white p-5">
                    @if ($student->status === 'active')
                        <h3 class="font-bold">Ajukan Mata Kuliah</h3>
                        <p class="mt-1 text-xs leading-5 text-slate-500">Pengajuan baru berstatus pending sampai ditinjau.</p>
                        <form method="POST" action="{{ route('student.courses.store') }}" class="mt-5 space-y-4">
                        @csrf
                        <div>
                            <label for="course_code" class="mb-1 block text-xs font-semibold text-slate-600">Kode mata kuliah</label>
                            <input id="course_code" name="course_code" value="{{ old('course_code', $prefill['course_code'] ?? '') }}" required maxlength="50" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-100" placeholder="Contoh: CS 341">
                            @error('course_code')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="course_name" class="mb-1 block text-xs font-semibold text-slate-600">Nama mata kuliah</label>
                            <input id="course_name" name="course_name" value="{{ old('course_name', $prefill['course_name'] ?? '') }}" required maxlength="255" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-100" placeholder="Nama mata kuliah">
                            @error('course_name')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="credits" class="mb-1 block text-xs font-semibold text-slate-600">Kredit</label>
                                <input id="credits" name="credits" type="number" min="0.5" max="30" step="0.5" value="{{ old('credits', $prefill['credits'] ?? 3) }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-100">
                                @error('credits')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="category" class="mb-1 block text-xs font-semibold text-slate-600">Kategori</label>
                                <select id="category" name="category" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-100">
                                    <option value="cs" @selected(old('category', $prefill['category'] ?? 'cs') === 'cs')>CS-related</option>
                                    <option value="non_cs" @selected(old('category', $prefill['category'] ?? 'cs') === 'non_cs')>Non-CS</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label for="schedule" class="mb-1 block text-xs font-semibold text-slate-600">Jadwal (opsional)</label>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                <div>
                                    <label for="schedule_day" class="mb-1 block text-[11px] text-slate-500">Hari</label>
                                    <select id="schedule_day" name="schedule_day" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-100">
                                        <option value="">Pilih hari</option>
                                        @foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $day)
                                            <option value="{{ $day }}" @selected(old('schedule_day') === $day)>{{ $day }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="schedule_start" class="mb-1 block text-[11px] text-slate-500">Jam mulai</label>
                                    <select id="schedule_start" name="schedule_start" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-100">
                                        <option value="">Pilih jam</option>
                                        @for ($minutes = 7 * 60; $minutes <= 21 * 60; $minutes += 30)
                                            @php
                                                $time = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
                                            @endphp
                                            <option value="{{ $time }}" @selected(old('schedule_start') === $time)>{{ $time }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <div>
                                    <label for="schedule_end" class="mb-1 block text-[11px] text-slate-500">Jam selesai</label>
                                    <select id="schedule_end" name="schedule_end" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-100">
                                        <option value="">Pilih jam</option>
                                        @for ($minutes = 7 * 60 + 30; $minutes <= 21 * 60 + 30; $minutes += 30)
                                            @php
                                                $time = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
                                            @endphp
                                            <option value="{{ $time }}" @selected(old('schedule_end') === $time)>{{ $time }}</option>
                                        @endfor
                                    </select>
                                </div>
                            </div>
                            @error('schedule_day')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                            @error('schedule_end')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="description" class="mb-1 block text-xs font-semibold text-slate-600">Deskripsi / silabus (opsional)</label>
                            <textarea id="description" name="description" rows="3" maxlength="2000" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-orange-500 focus:outline-none focus:ring-2 focus:ring-orange-100">{{ old('description') }}</textarea>
                            @error('description')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="w-full rounded-lg bg-orange-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-orange-700 focus:outline-none focus:ring-4 focus:ring-orange-100">Kirim untuk Review</button>
                    </form>
                    @else
                        <h3 class="font-bold">Pengajuan Mata Kuliah Ditutup</h3>
                        <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-800">
                            Course submission tidak tersedia untuk mahasiswa dengan status <strong>{{ ucfirst($student->status) }}</strong>. Riwayat pengajuan tetap dapat dilihat di sebelah kanan.
                        </p>
                    @endif
                </section>

                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white xl:col-span-2">
                    <div class="border-b border-slate-100 px-5 py-4">
                        <h3 class="font-bold">Pengajuan &amp; Riwayat Perubahan</h3>
                        <p class="mt-1 text-xs text-slate-500">Catatan review dan status pengajuan Anda.</p>
                    </div>
                    <div class="divide-y divide-slate-100">
                        @forelse ($submissions as $submission)
                            @php
                                $statusLabel = !$submission->is_active
                                    ? ($submission->status === 'approved' ? 'Dropped' : 'Withdrawn')
                                    : ucfirst($submission->status);
                                $statusClass = $submission->status === 'approved' && $submission->is_active
                                    ? 'bg-emerald-50 text-emerald-700'
                                    : ($submission->status === 'rejected' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700');
                            @endphp
                            <article class="p-5">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p class="font-semibold">{{ $submission->course_name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ $submission->course_code }} · {{ rtrim(rtrim(number_format((float) $submission->credits, 2), '0'), '.') }} credits · {{ $submission->category === 'cs' ? 'CS-related' : 'Non-CS' }}</p>
                                    </div>
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                                </div>
                                <p class="mt-2 text-xs text-slate-400">Diajukan {{ $submission->submitted_at?->format('d M Y') ?? $submission->created_at->format('d M Y') }}</p>
                                @if ($submission->review_note)
                                    <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600"><span class="font-semibold">Catatan:</span> {{ $submission->review_note }}</p>
                                @endif
                                @if ($submission->status === 'pending' && $submission->is_active)
                                    <form method="POST" action="{{ route('student.courses.withdraw', $submission) }}" class="mt-3">
                                        @csrf
                                        <button type="submit" class="text-xs font-semibold text-rose-700 hover:text-rose-800">Tarik pengajuan</button>
                                    </form>
                                @endif
                                @if ($submission->status === 'approved' && $submission->is_active)
                                    <form method="POST" action="{{ route('student.courses.drop', $submission) }}" class="mt-3">
                                        @csrf
                                        <button type="submit" class="text-xs font-semibold text-amber-700 hover:text-amber-800">Drop dari plan aktif</button>
                                    </form>
                                @elseif ($submission->status === 'approved' && ! $submission->is_active)
                                    <form method="POST" action="{{ route('student.courses.re-add', $submission) }}" class="mt-3">
                                        @csrf
                                        <button type="submit" class="text-xs font-semibold text-emerald-700 hover:text-emerald-800">Re-add ke plan aktif</button>
                                    </form>
                                @endif
                            </article>
                        @empty
                            <p class="p-8 text-center text-sm text-slate-400">Belum ada pengajuan mata kuliah.</p>
                        @endforelse
                    </div>
                </section>
            </div>
        </section>

        <section id="university-rules" class="scroll-mt-36 space-y-5">
            <div>
                <h2 class="text-2xl font-extrabold">Destination Universities &amp; Rules</h2>
                <p class="mt-1 text-sm text-slate-500">Aturan minimum kredit dan Grade Transfer Standard yang berlaku pada periode CSA Anda.</p>
            </div>
            <div class="grid gap-5 lg:grid-cols-2">
                @forelse ($universities as $university)
                    @php($rule = $university->currentRule)
                    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="font-bold">{{ $university->name }}</h3>
                                <p class="mt-1 text-sm text-slate-500">{{ $university->country }}</p>
                            </div>
                            <span class="rounded-full bg-slate-900 px-3 py-1 font-mono text-xs font-bold text-white">{{ $university->code }}</span>
                        </div>
                        @if ($rule)
                            <div class="mt-5 grid grid-cols-3 gap-3 text-center">
                                <div class="rounded-lg bg-slate-50 p-3"><p class="text-lg font-extrabold">{{ $rule->minimum_credits }}</p><p class="text-[10px] font-semibold uppercase text-slate-500">Min credits</p></div>
                                <div class="rounded-lg bg-slate-50 p-3"><p class="text-lg font-extrabold">{{ $rule->gradeTransferRules->count() }}</p><p class="text-[10px] font-semibold uppercase text-slate-500">GTS rules</p></div>
                                <div class="rounded-lg bg-slate-50 p-3"><p class="text-lg font-extrabold">v{{ $rule->version }}</p><p class="text-[10px] font-semibold uppercase text-slate-500">Version</p></div>
                            </div>
                            <p class="mt-4 text-xs font-semibold text-slate-500">{{ $rule->credit_unit }} · Berlaku sejak {{ $rule->valid_from->format('d M Y') }}</p>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                @forelse ($rule->gradeTransferRules as $gradeRule)
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 font-mono text-xs text-slate-700">{{ $gradeRule->source_grade }} → {{ $gradeRule->binus_grade }}</span>
                                @empty
                                    <span class="text-xs text-slate-400">GTS belum dikonfigurasi.</span>
                                @endforelse
                            </div>
                            @if ($rule->notes)
                                <p class="mt-3 text-xs leading-5 text-slate-500">{{ $rule->notes }}</p>
                            @endif
                        @else
                            <p class="mt-5 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">Aturan universitas belum dikonfigurasi.</p>
                        @endif
                        @if ($university->id === $student->university_id)
                            <p class="mt-4 border-t border-slate-100 pt-3 text-xs font-semibold text-orange-700">Universitas tujuan Anda</p>
                        @endif
                    </article>
                @empty
                    <p class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-500">Belum ada universitas tujuan yang tersedia.</p>
                @endforelse
            </div>
        </section>

        <section id="course-history" class="scroll-mt-36 space-y-5">
            <div>
                <h2 class="text-2xl font-extrabold">Course History &amp; Transcripts</h2>
                <p class="mt-1 text-sm text-slate-500">Riwayat mata kuliah dari peserta di universitas tujuan Anda sebagai referensi.</p>
            </div>
            <div class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm leading-6 text-sky-900">
                Demi privasi, mahasiswa hanya melihat mata kuliah, kredit, kategori, dan periode. Identitas peserta lain serta nilai tidak ditampilkan.
            </div>
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                            <tr><th class="px-4 py-3">Universitas</th><th class="px-4 py-3">Periode</th><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Mata Kuliah</th><th class="px-4 py-3 text-center">Kredit</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($history as $course)
                                <tr>
                                    <td class="px-4 py-3">{{ $student->university->name }}</td>
                                    <td class="px-4 py-3 text-slate-500">{{ $course->transcript->student->csa_period }}</td>
                                    <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ $course->course_code }}</td>
                                    <td class="px-4 py-3 font-medium">{{ $course->course_name }}</td>
                                    <td class="px-4 py-3">{{ $course->category === 'cs' ? 'CS' : 'Non-CS' }}</td>
                                    <td class="px-4 py-3">
                                        <a href="{{ route('dashboard.student', ['prefill_code' => $course->course_code]) }}" class="font-semibold text-orange-700 hover:text-orange-800">Gunakan referensi</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-8 text-center text-sm text-slate-400">Belum ada riwayat transkrip untuk universitas ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="border-t border-slate-100 px-4 py-3 text-xs text-slate-500">{{ $history->count() }} record tersedia untuk {{ $student->university->name }}.</p>
            </div>
        </section>

        <footer class="border-t border-slate-200 py-5 text-center text-xs text-slate-400">
            Course Selection &amp; Credit Transfer System · BINUS University
        </footer>
    </main>
</body>
</html>
