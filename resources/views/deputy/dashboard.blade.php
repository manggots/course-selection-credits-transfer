@extends('layouts.deputy')

@section('title', 'Deputy Head Dashboard')

@section('content')
    <main class="space-y-6">
        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</div>
        @endif

        <section>
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-ink">Deputy Head of CS Program</p>
            <h1 class="mt-1 text-3xl font-extrabold tracking-tight">Dashboard</h1>
            <p class="mt-2 max-w-2xl text-sm text-slate-600">Ringkasan proses CSA, pekerjaan yang menunggu tindakan, dan alert konfigurasi penting.</p>
        </section>

        <section class="grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan Deputy Head">
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-bold">{{ $activeCount }}</p>
                <p class="mt-1 text-sm text-slate-600">Mahasiswa aktif</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-bold">{{ $pendingCourseReviewCount }}</p>
                <p class="mt-1 text-sm text-slate-600">Course menunggu review</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-bold">{{ $studentsNeedingActionCount }}</p>
                <p class="mt-1 text-sm text-slate-600">Mahasiswa perlu tindakan Deputy</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-3xl font-bold">{{ $generatedFtnCount }}</p>
                <p class="mt-1 text-sm text-slate-600">FTN tersedia</p>
            </article>
        </section>

        <section class="grid gap-4 xl:grid-cols-3" aria-label="Tindakan yang diperlukan">
            <article class="flex flex-col rounded-2xl border border-amber-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-bold">Pending Course Review</h2>
                    <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">{{ $pendingCourseReviewCount }}</span>
                </div>
                <p class="mt-2 flex-1 text-sm text-slate-600">
                    @if ($pendingCourseReviewCount > 0)
                        Ada {{ $pendingCourseReviewCount }} pengajuan course yang menunggu keputusan.
                    @else
                        Tidak ada pengajuan course yang menunggu keputusan.
                    @endif
                </p>
                <a href="{{ route('deputy.transfers.index', ['attention' => 'course_review']) }}" class="mt-4 inline-flex w-fit rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">View Details</a>
            </article>

            <article class="flex flex-col rounded-2xl border border-orange-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-bold">Transcript Needs Review</h2>
                    <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">{{ $transcriptReviewCount }}</span>
                </div>
                <p class="mt-2 flex-1 text-sm text-slate-600">
                    @if ($transcriptReviewCount > 0)
                        Ada {{ $transcriptReviewCount }} transkrip yang memerlukan review course atau penyelesaian duplikasi.
                    @else
                        Tidak ada transkrip yang menunggu review.
                    @endif
                </p>
                <a href="{{ route('deputy.transfers.index', ['attention' => 'transcript_review']) }}" class="mt-4 inline-flex w-fit rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">View Details</a>
            </article>

            <article class="flex flex-col rounded-2xl border border-sky-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="font-bold">Student Journey Actions</h2>
                    <span class="rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-800">{{ $studentsNeedingActionCount }}</span>
                </div>
                <p class="mt-2 flex-1 text-sm text-slate-600">
                    @if ($studentsNeedingActionCount > 0)
                        {{ $studentsNeedingActionCount }} mahasiswa memiliki tahap Journey yang perlu dilanjutkan atau dikoreksi.
                    @else
                        Tidak ada tahap Journey yang memerlukan tindakan saat ini.
                    @endif
                </p>
                <a href="{{ route('deputy.transfers.index', ['attention' => 'needs_action']) }}" class="mt-4 inline-flex w-fit rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-800">View Details</a>
            </article>
        </section>

        @if ($pendingCourseReviewCount === 0 && $transcriptReviewCount === 0 && $studentsNeedingActionCount === 0)
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-5 text-sm text-emerald-800">
                Semua proses berjalan baik. Tidak ada pekerjaan tertunda untuk Deputy Head.
            </div>
        @endif

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="font-bold">Configuration &amp; Process Alerts</h2>
                <p class="mt-1 text-sm text-slate-600">Periksa aturan universitas dan masalah proses yang dapat menahan FTN.</p>
            </div>
            <ul class="divide-y divide-slate-100">
                @foreach ($alerts as $alert)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                        <p @class([
                            'min-w-0 flex-1 text-sm',
                            'text-rose-700' => $alert['type'] === 'error',
                            'text-amber-800' => $alert['type'] === 'warning',
                            'text-emerald-800' => $alert['type'] === 'success',
                        ])>{{ $alert['message'] }}</p>
                        @if (! empty($alert['href']))
                            <a href="{{ $alert['href'] }}" class="text-sm font-semibold text-sky-800 hover:underline">View details</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    </main>
@endsection
