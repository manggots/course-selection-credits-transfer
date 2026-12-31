@extends('layouts.portal')

@section('title', 'Student | Course Transfer')

@section('content')
    <main class="space-y-6">
        @if ($activePage === 'dashboard')
            <x-page-heading
                title="Student Dashboard"
                description="Ringkasan status CSA, rencana kredit, dan pengajuan mata kuliah Anda."
            />
        @elseif ($activePage === 'course-selection')
            <x-page-heading
                title="Course Selection & Submission"
                description="Ajukan mata kuliah dan pantau hasil review Deputy Head."
            />
        @else
            <x-page-heading
                title="Course History"
                description="Lihat riwayat mata kuliah dari transkrip terkonfirmasi sebagai referensi."
            />
        @endif
        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>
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

        @if ($activePage === 'dashboard')
        <section id="overview" class="scroll-mt-36 space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:flex lg:items-center lg:gap-8">
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-bold uppercase tracking-wider text-orange-700">Student dashboard</p>
                    <h2 class="mt-1 text-2xl font-extrabold">Halo, {{ $student->name }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $student->nim }} · {{ $student->university->name }} · {{ $student->csa_period }}</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ $student->university->country }}</span>
                        <span class="rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-800">{{ ucfirst($student->status) }}</span>
                        @if ($currentRule)
                            <span class="rounded-full bg-orange-50 px-3 py-1 text-xs font-semibold text-orange-800">GTS v{{ $currentRule->version }}</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5" aria-label="Ringkasan course selection">
                <article class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-2xl font-extrabold">{{ rtrim(rtrim(number_format($plannedCredits, 2), '0'), '.') }}{{ $minimumCredits > 0 ? ' / '.rtrim(rtrim(number_format($minimumCredits, 2), '0'), '.') : '' }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-600">Kredit rencana</p>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-orange-500" style="width: {{ $creditProgress }}%"></div>
                    </div>
                </article>
                <article class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-2xl font-extrabold">{{ $csPercentage }}%</p>
                    <p class="mt-1 text-sm font-semibold text-slate-600">Rasio kredit CS</p>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full {{ $csPercentage >= 50 ? 'bg-emerald-500' : 'bg-rose-500' }}" style="width: {{ min(100, $csPercentage) }}%"></div>
                    </div>
                </article>
                <article class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <p class="text-2xl font-extrabold">{{ $pendingCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Pending review</p>
                </article>
                <article class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                    <p class="text-2xl font-extrabold">{{ $approvedCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Approved aktif</p>
                </article>
                <article class="rounded-xl border border-rose-200 bg-rose-50 p-4">
                    <p class="text-2xl font-extrabold">{{ $rejectedCount }}</p>
                    <p class="mt-1 text-sm font-semibold text-slate-700">Rejected</p>
                </article>
            </div>

            <section class="space-y-3" aria-label="Informasi penting">
                @if ($rejectedActionableCount > 0)
                    <article class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-rose-200 bg-rose-50 p-4">
                        <div>
                            <h2 class="font-bold text-rose-900">Course Rejected</h2>
                            <p class="mt-1 text-sm text-rose-800">Ada {{ $rejectedActionableCount }} pengajuan yang ditolak. Periksa catatan review sebelum mengajukan kembali.</p>
                        </div>
                        <a href="{{ route('student.course-selection') }}" class="rounded-lg bg-orange-600 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-700">View Details</a>
                    </article>
                @elseif ($rejectedCount > 0)
                    <article class="rounded-xl border border-slate-200 bg-white p-4">
                        <h2 class="font-bold text-slate-900">Riwayat Course Rejected</h2>
                        <p class="mt-1 text-sm text-slate-600">Ada {{ $rejectedCount }} pengajuan yang ditolak dalam riwayat. Pengajuan baru ditutup karena CSA sudah selesai.</p>
                    </article>
                @endif
                @if ($pendingCount > 0)
                    <article class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-amber-200 bg-amber-50 p-4">
                        <div>
                            <h2 class="font-bold text-slate-900">Pending Review</h2>
                            <p class="mt-1 text-sm text-slate-700">Ada {{ $pendingCount }} course yang masih menunggu keputusan Deputy Head.</p>
                        </div>
                        <a href="{{ route('student.course-selection') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50">View Details</a>
                    </article>
                @endif
                @if (! $currentRule)
                    <article class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-amber-200 bg-amber-50 p-4">
                        <div>
                            <h2 class="font-bold text-slate-900">University Rules Unavailable</h2>
                            <p class="mt-1 text-sm text-slate-700">Aturan universitas untuk periode CSA ini belum tersedia.</p>
                        </div>
                        <a href="{{ route('universities.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50">View Rules</a>
                    </article>
                @endif
                @if ($rejectedCount === 0 && $pendingCount === 0 && $currentRule)
                    <div class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-600">
                        Tidak ada pengajuan yang membutuhkan tindakan saat ini.
                    </div>
                @endif
            </section>

            <section class="rounded-xl border border-slate-200 bg-white p-5">
                <h2 class="text-lg font-bold">{{ $student->university->name }}</h2>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-slate-500">Negara</dt><dd class="mt-1 font-semibold">{{ $student->university->country }}</dd></div>
                    <div><dt class="text-slate-500">Minimum kredit</dt><dd class="mt-1 font-semibold">{{ $currentRule ? $currentRule->minimum_credits.' '.$currentRule->credit_unit : 'Belum diatur' }}</dd></div>
                    @if ($currentRule)
                        <div><dt class="text-slate-500">Aturan berlaku sejak</dt><dd class="mt-1 font-semibold">{{ $currentRule->valid_from->format('d M Y') }}</dd></div>
                    @endif
                </dl>
                @if ($currentRule?->notes)
                    <p class="mt-4 border-t border-slate-100 pt-4 text-sm leading-6 text-slate-600">{{ $currentRule->notes }}</p>
                @endif
            </section>
        </section>
        @endif

        @if ($activePage === 'course-selection')
        <section id="course-plan" class="scroll-mt-36 space-y-5">
            <div class="grid gap-6 xl:grid-cols-3">
                <section class="rounded-2xl border border-slate-200 bg-white p-5">
                    @if ($student->status === 'active')
                        <h3 class="font-bold">Ajukan Mata Kuliah</h3>
                        <p class="mt-1 text-xs leading-5 text-slate-500">Pengajuan baru berstatus pending sampai ditinjau.</p>
                        <p class="mt-3 rounded-xl {{ $activeCourseCount >= 4 ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900' }} p-3 text-sm">
                            Rencana aktif: {{ $activeCourseCount }}/4 course sumber berbeda.
                            @if ($activeCourseCount < 4)
                                Kurang {{ $missingActiveCourseCount }} course sebelum CSA dapat ditandai completed.
                            @else
                                Syarat minimum course sumber terpenuhi.
                            @endif
                        </p>
                        <form method="POST" action="{{ route('student.courses.store') }}" data-course-submission-form class="mt-5 space-y-4">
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
                            <span class="mb-1 block text-xs font-semibold text-slate-600">Jadwal (opsional)</span>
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
                        <button type="submit" data-course-submit-trigger class="w-full rounded-lg bg-orange-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-orange-700 focus:outline-none focus:ring-4 focus:ring-orange-100">Kirim untuk Review</button>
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
                                @if ($student->status === 'active' && $submission->status === 'pending' && $submission->is_active)
                                    <form method="POST" action="{{ route('student.courses.withdraw', $submission) }}" class="mt-3">
                                        @csrf
                                        <button type="submit" class="text-xs font-semibold text-rose-700 hover:text-rose-800">Tarik pengajuan</button>
                                    </form>
                                @endif
                                @if ($student->status === 'active' && $submission->status === 'approved' && $submission->is_active)
                                    <form method="POST" action="{{ route('student.courses.drop', $submission) }}" class="mt-3">
                                        @csrf
                                        <button type="submit" class="text-xs font-semibold text-amber-700 hover:text-amber-800">Drop dari plan aktif</button>
                                    </form>
                                @elseif ($student->status === 'active' && $submission->status === 'approved' && ! $submission->is_active)
                                    <form method="POST" action="{{ route('student.courses.re-add', $submission) }}" class="mt-3">
                                        @csrf
                                        <button type="submit" class="text-xs font-semibold text-emerald-700 hover:text-emerald-800">Re-add ke plan aktif</button>
                                    </form>
                                @elseif ($student->status !== 'active' && in_array($submission->status, ['pending', 'approved'], true))
                                    <p class="mt-3 text-xs text-slate-500">Perubahan course ditutup. Koreksi dilakukan melalui proses Deputy Head.</p>
                                @endif
                            </article>
                        @empty
                            <p class="p-8 text-center text-sm text-slate-400">Belum ada pengajuan mata kuliah.</p>
                        @endforelse
                    </div>
                </section>
            </div>
        </section>
        @endif

        @if ($activePage === 'course-history')
        <section id="course-history" class="scroll-mt-36 space-y-5">
            <div class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm leading-6 text-sky-900">
                Demi privasi, mahasiswa hanya melihat mata kuliah, kredit, kategori, dan periode. Identitas peserta lain serta nilai tidak ditampilkan.
            </div>
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                            <tr><th class="px-4 py-3">Universitas</th><th class="px-4 py-3">Periode</th><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Mata Kuliah</th><th class="px-4 py-3 text-center">Kredit</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3">Additional</th><th class="px-4 py-3">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($history as $course)
                                <tr>
                                    <td class="px-4 py-3">{{ $student->university->name }}</td>
                                    <td class="px-4 py-3 text-slate-500">{{ $course->transcript->student->csa_period }}</td>
                                    <td class="px-4 py-3 tabular-nums text-xs text-slate-500">{{ $course->course_code }}</td>
                                    <td class="px-4 py-3 font-medium">{{ $course->course_name }}</td>
                                    <td class="px-4 py-3 text-center">{{ $course->credits }}</td>
                                    <td class="px-4 py-3">{{ $course->category === 'cs' ? 'CS' : 'Non-CS' }}</td>
                                    <td class="px-4 py-3">{{ $course->is_additional ? 'Additional Course' : '—' }}</td>
                                    <td class="px-4 py-3">
                                        @if ($student->status === 'active')
                                            <a href="{{ route('student.course-selection', ['prefill_code' => $course->course_code]) }}" class="font-semibold text-orange-700 hover:text-orange-800">Gunakan referensi</a>
                                        @else
                                            <span class="text-slate-400">Pengajuan ditutup</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-8 text-center text-sm text-slate-400">Belum ada riwayat transkrip untuk universitas ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="border-t border-slate-100 px-4 py-3 text-xs text-slate-500">{{ $history->count() }} record tersedia untuk {{ $student->university->name }}.</p>
            </div>
        </section>
        @endif

    </main>

    <div data-course-confirmation-modal hidden class="fixed inset-0 z-[60] flex items-center justify-center p-4">
        <div data-course-confirmation-backdrop class="absolute inset-0 bg-slate-900/60"></div>
        <section
            role="dialog"
            aria-modal="true"
            aria-labelledby="course-confirmation-title"
            aria-describedby="course-confirmation-description"
            class="relative max-h-[calc(100vh-2rem)] w-full max-w-[440px] overflow-y-auto rounded-2xl bg-[#fafafa] p-5 shadow-2xl sm:p-6"
        >
            <img
                src="{{ asset('images/pop-up-confirmation.png') }}"
                alt=""
                class="mx-auto h-auto w-[176px] max-w-full object-contain"
                onerror="this.hidden=true"
            >
            <h2 id="course-confirmation-title" class="mt-2 text-center text-xl font-bold text-[#333333]">Confirm Course Submission</h2>
            <p id="course-confirmation-description" class="mt-2 text-center text-sm leading-6 text-[#666666]">
                Apakah Anda yakin ingin mengajukan course ini?
            </p>
            <dl class="mt-4 space-y-2 rounded-xl border border-slate-200 bg-white p-4 text-sm">
                <div class="flex gap-3"><dt class="w-28 shrink-0 font-semibold text-slate-600">Course Code</dt><dd data-confirmation-code class="font-semibold text-[#333333]"></dd></div>
                <div class="flex gap-3"><dt class="w-28 shrink-0 font-semibold text-slate-600">Course Name</dt><dd data-confirmation-name class="font-semibold text-[#333333]"></dd></div>
                <div class="flex gap-3"><dt class="w-28 shrink-0 font-semibold text-slate-600">Credits</dt><dd data-confirmation-credits class="font-semibold text-[#333333]"></dd></div>
            </dl>
            <p class="mt-3 text-center text-sm leading-6 text-[#666666]">Pengajuan ini akan dikirim untuk ditinjau oleh Deputy Head.</p>
            <div class="mt-5 flex gap-3">
                <button type="button" data-course-confirmation-cancel class="flex-1 rounded-md border border-[#CCCCCC] bg-white px-4 py-2.5 text-sm font-semibold text-[#333333] hover:bg-slate-50">Cancel</button>
                <button type="button" data-course-confirmation-confirm class="flex-1 rounded-md bg-[#F18700] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#c86f00]">Confirm Submission</button>
            </div>
        </section>
    </div>
@endsection
