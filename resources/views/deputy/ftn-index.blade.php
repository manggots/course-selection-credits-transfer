@extends('layouts.deputy')

@section('title', 'FTN Generator | Deputy Head')

    @section('content')
    <main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        <x-page-heading
            title="FTN Records"
            description="Lihat versi, status, dan unduh dokumen FTN yang tersedia."
        />

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-bold">Signature setting</h2>
            <p class="mt-1 text-sm text-slate-500">
                Nama tersimpan sebagai data pengaturan. Kolom nama Head pada dokumen FTN tetap kosong agar dapat diisi manual.
            </p>
            <form method="POST" action="{{ route('deputy.ftns.signature-setting') }}" class="mt-4 flex flex-wrap items-end gap-3">
                @csrf
                <label class="min-w-64 flex-1 text-sm font-semibold" for="head_of_cs_program_name">
                    Nama Head of CS Program
                    <input
                        id="head_of_cs_program_name"
                        name="head_of_cs_program_name"
                        value="{{ old('head_of_cs_program_name', $headOfCsProgramName) }}"
                        required
                        maxlength="255"
                        class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-normal"
                    >
                </label>
                <button class="rounded-lg bg-brand-700 px-4 py-2 text-sm font-semibold text-white">Simpan nama</button>
            </form>
            @error('head_of_cs_program_name')
                <p class="mt-2 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </section>

        <section class="grid gap-4 lg:grid-cols-2">
            @forelse ($students as $item)
                @php($student = $item['student'])
                <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-bold">{{ $student->name }}</h3>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $student->nim }} · {{ $student->university->name }} · {{ $student->csa_period }}
                            </p>
                        </div>
                        <a
                            href="{{ route('deputy.transfers.show', $student) }}"
                            class="text-xs font-semibold text-brand-ink"
                        >Workflow &rarr;</a>
                    </div>

                    <ul class="mt-4 space-y-1">
                        @foreach ($item['readiness']['checks'] as $check)
                            <li class="text-xs {{ $check['ok'] ? 'text-emerald-700' : 'text-slate-500' }}">
                                {{ $check['ok'] ? '✓' : '○' }} {{ $check['label'] }}
                            </li>
                        @endforeach
                    </ul>

                    <div class="mt-4 border-t pt-3 text-xs">
                        @forelse ($item['ftns'] as $ftn)
                            <p class="py-1">
                                FTN v{{ $ftn->version }} ·
                                @if ($ftn->status === 'generated')
                                    {{ array_key_exists('journey_version', $ftn->snapshot) ? 'Valid for current Journey' : 'Legacy · retained' }}
                                @else
                                    {{ ucfirst($ftn->status) }}
                                @endif
                                @if ($ftn->status === 'generated')
                                    <a
                                        class="ml-2 font-semibold text-brand-ink"
                                        href="{{ route('deputy.ftns.download', $ftn) }}"
                                    >{{ array_key_exists('journey_version', $ftn->snapshot) ? 'Download (.docx)' : 'Download legacy FTN (.docx)' }}</a>
                                @else
                                    <span class="text-slate-500">· {{ $ftn->invalidation_reason }}</span>
                                @endif
                            </p>
                        @empty
                            <p class="text-slate-500">No FTN generated.</p>
                        @endforelse
                    </div>
                </article>
            @empty
                <p class="rounded-xl border border-slate-200 bg-white p-8 text-center text-slate-500">
                    Belum ada peserta completed.
                </p>
            @endforelse
        </section>
    </main>
@endsection
