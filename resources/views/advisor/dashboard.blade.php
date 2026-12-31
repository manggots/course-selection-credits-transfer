@extends('layouts.portal')

@section('title', 'Student Advisor | Course Transfer')

@section('content')
    <main class="space-y-6">
        <x-page-heading
            title="CSA Cohort Overview"
            description="Ringkasan peserta dan pekerjaan yang membutuhkan perhatian Student Advisor."
        />

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5" aria-label="Ringkasan peserta">
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-2xl font-extrabold">{{ $participantCount }}</p>
                <p class="mt-1 text-sm font-semibold text-slate-600">CSA participants</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-2xl font-extrabold">{{ $nominatedCount }}</p>
                <p class="mt-1 text-sm font-semibold text-slate-600">Nominated</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-2xl font-extrabold">{{ $activeCount }}</p>
                <p class="mt-1 text-sm font-semibold text-slate-600">Active</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-2xl font-extrabold">{{ $completedCount }}</p>
                <p class="mt-1 text-sm font-semibold text-slate-600">Completed</p>
            </article>
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-2xl font-extrabold">{{ $universityCount }}</p>
                <p class="mt-1 text-sm font-semibold text-slate-600">Universities</p>
            </article>
        </section>

        @if ($importablePreviewRows > 0 || $duplicatePreviewRows > 0 || $invalidPreviewRows > 0)
            <section role="status" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-amber-200 bg-amber-50 p-5">
                <div>
                    <h2 class="text-lg font-bold">Import Preview Ready</h2>
                    <p class="mt-1 text-sm text-slate-700">
                        {{ $importablePreviewRows }} dapat diimport · {{ $duplicatePreviewRows }} duplikat · {{ $invalidPreviewRows }} tidak valid.
                    </p>
                </div>
                <a href="{{ route('participants.import') }}" class="rounded-lg bg-orange-600 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-700">View Details</a>
            </section>
        @endif

        @if ($participantCount === 0)
            <section role="status" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
                <div>
                    <h2 class="text-lg font-bold">Belum ada peserta CSA</h2>
                    <p class="mt-1 text-sm text-slate-600">Import daftar peserta untuk mulai mengelola cohort.</p>
                </div>
                <a href="{{ route('participants.import') }}" class="rounded-lg bg-orange-600 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-700">Import Participants</a>
            </section>
        @endif

        @if ($nominatedCount > 0)
            <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-sky-200 bg-sky-50 p-5">
                <div>
                    <h2 class="text-lg font-bold">Nominated Participants</h2>
                    <p class="mt-1 text-sm text-slate-700">{{ $nominatedCount }} peserta berstatus nominated.</p>
                </div>
                <a href="{{ route('student-advisor.participants.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50">View Details</a>
            </section>
        @endif

        @if ($importablePreviewRows === 0 && $duplicatePreviewRows === 0 && $invalidPreviewRows === 0 && $participantCount > 0 && $nominatedCount === 0)
            <section role="status" class="rounded-xl border border-slate-200 bg-white p-5 text-sm text-slate-600">
                Tidak ada alert atau pekerjaan tertunda saat ini.
            </section>
        @endif

    </main>
@endsection
