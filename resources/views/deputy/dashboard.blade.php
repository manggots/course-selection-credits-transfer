<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Deputy Head | Course Transfer</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900">
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-7xl items-center gap-3 px-4 sm:px-6 lg:px-8">
            <span class="flex size-10 items-center justify-center rounded-xl bg-violet-800 text-sm font-extrabold text-white">DH</span>
            <div>
                <p class="font-extrabold">CS Global Class</p>
                <p class="text-[11px] text-slate-500">Deputy Head Portal</p>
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
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-violet-700">Deputy Head of CS Program</p>
            <div class="mt-2 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-3xl font-extrabold tracking-tight">Workflow Control Center</h1>
                    <p class="mt-2 text-sm text-slate-600">Review pengajuan mahasiswa dan pantau data program CSA.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('universities.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold hover:bg-slate-50">Manage Universities</a>
                    <a href="#participant-import" class="rounded-lg bg-violet-700 px-4 py-2.5 text-sm font-semibold text-white">Import (Excel)</a>
                </div>
            </div>
        </section>

        <section id="participant-import" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div><h2 class="font-bold">Import CSA participants (Excel)</h2><p class="mt-1 text-xs text-slate-500">Kolom wajib: NIM, Student Name, CSA Period, Destination University.</p><a href="{{ route('student-advisor.import-template') }}" class="mt-2 inline-flex text-xs font-semibold text-violet-700">Download template CSV</a></div>
                <form method="POST" action="{{ route('student-advisor.import.preview') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">@csrf<label class="text-xs font-semibold">File Excel/CSV<input required type="file" name="file" accept=".xlsx,.csv" class="mt-1 block max-w-xs text-xs"></label><button class="rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white">Preview import</button></form>
            </div>
            @if ($importPreview)
                <div class="mt-4 overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">NIM</th><th class="px-3 py-2">Name</th><th class="px-3 py-2">CSA Period</th><th class="px-3 py-2">University</th><th class="px-3 py-2">Validation</th></tr></thead><tbody class="divide-y">@foreach ($importPreview as $row)<tr><td class="px-3 py-2">{{ $row['nim'] ?: '—' }}</td><td class="px-3 py-2">{{ $row['name'] ?: '—' }}</td><td class="px-3 py-2">{{ $row['csa_period'] ?: '—' }}</td><td class="px-3 py-2">{{ $row['university'] ?: '—' }}</td><td class="px-3 py-2">{{ ucfirst($row['status']) }} · {{ $row['message'] }}</td></tr>@endforeach</tbody></table></div>
                <form method="POST" action="{{ route('student-advisor.import.confirm') }}" class="mt-4 flex justify-end">@csrf<button class="rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white">Confirm valid rows</button></form>
            @endif
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold">Status CSA Participants</h2>
                <p class="mt-1 text-xs text-slate-500">Ubah mahasiswa menjadi Completed agar muncul pada Mapping &amp; Transfer.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
                        <tr><th class="px-4 py-3">NIM</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Universitas</th><th class="px-4 py-3">Status saat ini</th><th class="px-4 py-3">Ubah status</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($students as $student)
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">{{ $student->nim }}</td>
                                <td class="px-4 py-3 font-semibold">{{ $student->name }}</td>
                                <td class="px-4 py-3">{{ $student->university->name }}</td>
                                <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $student->status === 'completed' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-700' }}">{{ ucfirst($student->status) }}</span></td>
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('staff.students.status', $student) }}" class="flex items-center gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <select name="status" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs">
                                            <option value="nominated" @selected($student->status === 'nominated')>Nominated</option>
                                            <option value="active" @selected($student->status === 'active')>Active</option>
                                            <option value="completed" @selected($student->status === 'completed')>Completed</option>
                                        </select>
                                        <button type="submit" class="rounded-lg bg-violet-700 px-2.5 py-1.5 text-xs font-semibold text-white">Update</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Belum ada peserta CSA.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="grid grid-cols-2 gap-4 lg:grid-cols-4" aria-label="Ringkasan workflow">
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-extrabold">{{ $universityCount }}</p>
                <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-500">Universities &amp; GTS</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-extrabold">{{ $activeCount }}</p>
                <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-500">Active CSA students</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-extrabold {{ $pendingSubmissions->isNotEmpty() ? 'text-amber-600' : '' }}">{{ $pendingSubmissions->count() }}</p>
                <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-500">Pending reviews</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-extrabold">{{ $generatedFtnCount }}</p>
                <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-slate-500">FTN generated</p>
            </article>
        </section>

        <section id="reviews" class="scroll-mt-24 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center gap-2 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 class="font-bold">Pending Course Reviews</h2>
                    <p class="mt-1 text-xs text-slate-500">Keputusan akan langsung terlihat di portal mahasiswa dan tercatat pada audit log.</p>
                </div>
                <span class="ml-auto rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">{{ $pendingSubmissions->count() }} menunggu keputusan</span>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($pendingSubmissions as $submission)
                    @php
                        $studentPlan = $submission->student->courseSubmissions->filter(
                            fn ($item) => $item->is_active && in_array($item->status, ['pending', 'approved'], true),
                        );
                        $planCredits = (float) $studentPlan->sum('credits');
                        $csCredits = (float) $studentPlan->where('category', 'cs')->sum('credits');
                        $csPercentage = $planCredits > 0 ? (int) round($csCredits / $planCredits * 100) : 0;
                        $minimumCredits = (float) ($submission->student->universityRuleForCsaPeriod()?->minimum_credits ?? 0);
                    @endphp
                    <article class="grid gap-5 p-5 lg:grid-cols-3">
                        <div class="min-w-0 lg:col-span-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold text-slate-500">{{ $submission->course_code }}</span>
                                <h3 class="font-bold">{{ $submission->course_name }}</h3>
                                <span class="rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700">{{ $submission->category === 'cs' ? 'CS-related' : 'Non-CS' }}</span>
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{{ rtrim(rtrim(number_format((float) $submission->credits, 2), '0'), '.') }} credits</span>
                            </div>
                            <p class="mt-2 text-sm text-slate-600">{{ $submission->student->name }} · {{ $submission->student->nim }} · {{ $submission->student->university->name }} · {{ $submission->student->csa_period }}</p>
                            <p class="mt-1 text-xs text-slate-500">Diajukan {{ $submission->submitted_at?->format('d M Y H:i') ?? '—' }}{{ $submission->schedule ? ' · Jadwal: '.$submission->schedule : '' }}</p>
                            @if ($submission->description)
                                <p class="mt-3 rounded-lg bg-slate-50 p-3 text-sm leading-5 text-slate-600">{{ $submission->description }}</p>
                            @endif
                            <div class="mt-3 flex flex-wrap gap-2 text-xs">
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-700">Rencana: {{ rtrim(rtrim(number_format($planCredits, 2), '0'), '.') }}{{ $minimumCredits > 0 ? ' / '.rtrim(rtrim(number_format($minimumCredits, 2), '0'), '.') : '' }} credits</span>
                                <span class="rounded-full px-2.5 py-1 {{ $csPercentage >= 50 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">CS proportion: {{ $csPercentage }}%</span>
                            </div>
                        </div>

                        <div class="space-y-3">
                            <form method="POST" action="{{ route('deputy.submissions.approve', $submission) }}" class="space-y-2">
                                @csrf
                                <label for="approve-note-{{ $submission->id }}" class="block text-xs font-semibold text-slate-600">Catatan keputusan (opsional)</label>
                                <textarea id="approve-note-{{ $submission->id }}" name="review_note" rows="2" maxlength="2000" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-violet-500 focus:outline-none focus:ring-2 focus:ring-violet-100" placeholder="Catatan untuk mahasiswa"></textarea>
                                <button type="submit" class="w-full rounded-lg bg-violet-700 px-3 py-2 text-sm font-semibold text-white hover:bg-violet-800">Approve</button>
                            </form>
                            <form method="POST" action="{{ route('deputy.submissions.reject', $submission) }}" class="space-y-2">
                                @csrf
                                <label for="reject-note-{{ $submission->id }}" class="block text-xs font-semibold text-slate-600">Alasan penolakan (wajib)</label>
                                <textarea id="reject-note-{{ $submission->id }}" name="review_note" rows="2" required maxlength="2000" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-rose-500 focus:outline-none focus:ring-2 focus:ring-rose-100" placeholder="Jelaskan alasan penolakan"></textarea>
                                <button type="submit" class="w-full rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Reject</button>
                            </form>
                        </div>
                    </article>
                @empty
                    <p class="p-8 text-center text-sm text-slate-500">Tidak ada pengajuan yang menunggu review.</p>
                @endforelse
            </div>
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="font-bold">Universities &amp; Current Rules</h2>
                <div class="mt-4 divide-y divide-slate-100">
                    @forelse ($universities as $university)
                        <div class="flex items-start justify-between gap-4 py-3 first:pt-0 last:pb-0">
                            <div>
                                <p class="font-semibold">{{ $university->name }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $university->country }} · {{ $university->code }}</p>
                            </div>
                            @if ($university->currentRule)
                                <span class="whitespace-nowrap rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">Min {{ $university->currentRule->minimum_credits }} · GTS v{{ $university->currentRule->version }}</span>
                            @else
                                <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">Rule missing</span>
                            @endif
                        </div>
                    @empty
                        <p class="py-3 text-sm text-slate-500">Belum ada universitas.</p>
                    @endforelse
                </div>
            </article>

            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="font-bold">Configuration Alerts</h2>
                <ul class="mt-3 space-y-2">
                    @foreach ($alerts as $alert)
                        <li class="rounded-lg border px-3 py-2 text-xs leading-relaxed {{ $alert['type'] === 'error' ? 'border-rose-200 bg-rose-50 text-rose-800' : ($alert['type'] === 'warning' ? 'border-amber-200 bg-amber-50 text-amber-800' : ($alert['type'] === 'success' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-sky-200 bg-sky-50 text-sky-800')) }}">{{ $alert['message'] }}</li>
                    @endforeach
                </ul>
            </article>
            <article class="rounded-2xl border border-violet-200 bg-violet-50 p-5">
                <h2 class="font-bold">Quick Links</h2>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <a href="{{ route('universities.index') }}" class="rounded-lg border border-violet-200 bg-white px-3 py-2 text-sm font-semibold">Universities, minimum credits &amp; GTS</a>
                    <a href="{{ route('deputy.course-selection') }}" class="rounded-lg border border-violet-200 bg-white px-3 py-2 text-sm font-semibold">Course plans &amp; approval history</a>
                    <a href="{{ route('deputy.transfers.index') }}" class="rounded-lg border border-violet-200 bg-white px-3 py-2 text-sm font-semibold">Transcript &amp; mapping</a>
                    <a href="{{ route('deputy.ftns.index') }}" class="rounded-lg border border-violet-200 bg-white px-3 py-2 text-sm font-semibold">FTN Generator</a>
                    <a href="{{ route('staff.course-history') }}" class="rounded-lg border border-violet-200 bg-white px-3 py-2 text-sm font-semibold sm:col-span-2">Full course history (with grades)</a>
                </div>
            </article>
        </section>
    </main>
</body>
</html>
