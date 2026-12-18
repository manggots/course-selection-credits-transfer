<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Portal {{ $roleInfo['title'] }} | Course Transfer Portal</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
            <a href="{{ route('login') }}" class="inline-flex items-center gap-3">
                <span class="flex size-10 items-center justify-center rounded-xl bg-violet-700 text-sm font-extrabold text-white">CT</span>
                <span>
                    <span class="block text-sm font-bold">Course Transfer Portal</span>
                    <span class="block text-xs text-slate-500">CS Global Class · BINUS</span>
                </span>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">Keluar</button>
            </form>
        </div>
    </header>

    <main class="mx-auto max-w-4xl px-6 py-12">
        <p class="text-sm font-semibold uppercase tracking-[0.16em] text-violet-700">Portal {{ $roleInfo['title'] }}</p>
        <h1 class="mt-3 text-3xl font-bold tracking-tight">Halo, {{ $user->name }}</h1>
        <p class="mt-3 max-w-2xl text-slate-600">Konten untuk role {{ $roleInfo['title'] }} sedang disiapkan.</p>

        <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold">Informasi akun</h2>
            <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Nama</dt>
                    <dd class="mt-1 text-sm text-slate-800">{{ $user->name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Email</dt>
                    <dd class="mt-1 text-sm text-slate-800">{{ $user->email }}</dd>
                </div>
            </dl>
        </section>
    </main>
</body>
</html>
