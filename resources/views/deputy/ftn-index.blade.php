<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>FTN Generator | Deputy Head</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-violet-700">Deputy Head</p>
                <h1 class="mt-1 text-xl font-extrabold">Form Transfer Nilai Generator</h1>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Keluar</button>
            </form>
        </div>
        @include('components.portal-navigation')
    </header>

    <main class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        <section>
            <h2 class="text-2xl font-extrabold">FTN readiness and history</h2>
            <p class="mt-1 text-sm text-slate-500">
                Open a completed student's transfer workflow to resolve checklist items and generate the FTN.
            </p>
        </section>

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
                <button class="rounded-lg bg-violet-700 px-4 py-2 text-sm font-semibold text-white">Simpan nama</button>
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
                            class="text-xs font-semibold text-violet-700"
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
                                FTN v{{ $ftn->version }} · {{ ucfirst($ftn->status) }}
                                @if ($ftn->status === 'generated')
                                    <a
                                        class="ml-2 font-semibold text-violet-700"
                                        href="{{ route('deputy.ftns.download', $ftn) }}"
                                    >Download (.docx)</a>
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
</body>
</html>
