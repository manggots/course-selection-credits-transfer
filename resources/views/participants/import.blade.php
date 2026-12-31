@extends($isDeputy ? 'layouts.deputy' : 'layouts.portal')

@section('title', 'Import Participants | Course Transfer')
@section('content')
    <main class="space-y-6">
        @php
            $importDescription = $isDeputy
                ? 'Unggah data peserta CSA dan periksa hasil validasi sebelum mengonfirmasi import.'
                : 'Unggah file CSV atau Excel untuk menambahkan peserta CSA, lalu periksa hasil validasi sebelum mengonfirmasi import.';
        @endphp
        <x-page-heading title="Import Participants" :description="$importDescription" />
        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</div>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="max-w-2xl">
                    <h2 class="font-bold">Upload file peserta</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        Unggah CSV atau Excel. Kolom wajib: NIM, Student Name, CSA Period, dan Destination University.
                        Kolom Country bersifat opsional.
                    </p>
                    <a href="{{ route('student-advisor.import-template') }}" class="mt-3 inline-flex text-sm font-semibold text-sky-700 hover:text-sky-800">
                        Download template CSV
                    </a>
                </div>
                <form method="POST" action="{{ route('student-advisor.import.preview') }}" enctype="multipart/form-data" class="flex w-full flex-col gap-3 sm:max-w-xl sm:flex-row sm:items-end">
                    @csrf
                    <div class="min-w-0 flex-1">
                        <label for="participant-file" class="mb-1 block text-sm font-semibold text-slate-700">File CSV atau XLSX</label>
                        <input id="participant-file" required type="file" name="file" accept=".csv,.xlsx" class="block w-full text-sm">
                        @error('file')
                            <p class="mt-1 text-sm text-rose-700">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" @class([
                        'shrink-0 rounded-lg px-4 py-2.5 text-sm font-semibold text-white',
                        'bg-brand-700 hover:bg-brand-800' => $isDeputy,
                        'bg-sky-700 hover:bg-sky-800' => ! $isDeputy,
                    ])>
                        Preview import
                    </button>
                </form>
            </div>
        </section>

        @if ($importPreview)
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <div>
                        <h2 class="font-bold">Validasi baris import</h2>
                        <p class="mt-1 text-sm text-slate-600">Periksa hasil validasi sebelum menyimpan data peserta.</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-700">{{ count($importPreview) }} baris</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-[760px] text-left">
                        <thead>
                            <tr>
                                <th>NIM</th>
                                <th>Nama</th>
                                <th>Periode CSA</th>
                                <th>Universitas</th>
                                <th>Hasil validasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($importPreview as $row)
                                <tr>
                                    <td class="tabular-nums">{{ $row['nim'] ?: '—' }}</td>
                                    <td>{{ $row['name'] ?: '—' }}</td>
                                    <td>{{ $row['csa_period'] ?: '—' }}</td>
                                    <td>{{ $row['university'] ?: '—' }}</td>
                                    <td>
                                        <span @class([
                                            'rounded-full px-2.5 py-1 text-xs font-semibold',
                                            'bg-emerald-50 text-emerald-700' => in_array($row['status'], ['valid', 'new'], true),
                                            'bg-rose-50 text-rose-700' => ! in_array($row['status'], ['valid', 'new'], true),
                                        ])>{{ ucfirst($row['status']) }}</span>
                                        <p class="mt-1 text-sm text-slate-600">{{ $row['message'] }}</p>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-5 py-4">
                    <p class="max-w-2xl text-sm text-slate-600">Baris tidak valid atau duplikat akan dilewati. Universitas baru dapat dilengkapi aturan GTS oleh Deputy Head.</p>
                    <form method="POST" action="{{ route('student-advisor.import.confirm') }}">
                        @csrf
                        <button type="submit" @class([
                            'rounded-lg px-4 py-2.5 text-sm font-semibold text-white',
                            'bg-brand-700 hover:bg-brand-800' => $isDeputy,
                            'bg-sky-700 hover:bg-sky-800' => ! $isDeputy,
                        ])>Konfirmasi baris valid</button>
                    </form>
                </div>
            </section>
        @else
            <div class="rounded-xl border border-slate-200 bg-slate-100 p-5 text-sm text-slate-600">
                Belum ada preview. Setelah file diunggah, hasil validasi akan tampil di halaman ini sebelum data disimpan.
            </div>
        @endif
    </main>
@endsection
