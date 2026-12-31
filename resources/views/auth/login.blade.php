<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign in | Academic Services</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f4faff] font-sans text-slate-950">
    <main class="login-layout">
        <div aria-hidden="true" class="login-background">
            <span class="login-background__aurora"></span>
        </div>

        <section class="login-form-panel flex min-h-screen flex-col px-7 py-7 sm:px-12 lg:px-12 xl:px-20">
            <div class="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-12">
                <div class="login-card-reveal relative w-full rounded-3xl border border-[#d7e8f1] bg-white p-6 sm:p-8 lg:p-10">
                    <a href="{{ route('login') }}" class="mb-7 inline-flex w-fit items-center gap-3">
                        <img src="{{ asset('images/binus-logo.png') }}" alt="BINUS" class="size-12 rounded-xl object-contain">
                        <span>
                            <span class="block text-base font-semibold tracking-tight text-slate-900">Academic Services</span>
                            <span class="block text-xs leading-4 text-slate-500">Course Selection &amp; Credit Transfer</span>
                        </span>
                    </a>

                    <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">Welcome back</h1>
                    <p class="mt-2 text-sm text-slate-500">Masukkan detail akun untuk melanjutkan.</p>

                    @if ($errors->any())
                        <div role="alert" class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('login.submit') }}" class="mt-7 space-y-5">
                        @csrf
                        <div>
                            <label for="email" class="mb-2 block text-sm font-medium text-slate-900">Email address</label>
                            <div class="relative">
                                <svg aria-hidden="true" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                    <rect x="3.5" y="5.5" width="17" height="13" rx="2"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 7 7.5 5.5L19.5 7"/>
                                </svg>
                                <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                                    class="block w-full rounded-xl border border-slate-200 bg-[#f8fbfd] py-3 pl-11 pr-3 text-sm outline-none placeholder:text-slate-400 focus:border-[#0097da] focus:bg-white focus:ring-4 focus:ring-[#0097da]/10"
                                    placeholder="nama@email.com">
                            </div>
                        </div>
                        <div>
                            <label for="password" class="mb-2 block text-sm font-medium text-slate-900">Password</label>
                            <div class="relative">
                                <svg aria-hidden="true" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                    <rect x="4" y="10" width="16" height="10" rx="2"/>
                                    <path stroke-linecap="round" d="M8 10V7a4 4 0 0 1 8 0v3"/>
                                    <path stroke-linecap="round" d="M12 14v2"/>
                                </svg>
                                <input id="password" name="password" type="password" autocomplete="current-password" required
                                    class="block w-full rounded-xl border border-slate-200 bg-[#f8fbfd] py-3 pl-11 pr-3 text-sm outline-none placeholder:text-slate-400 focus:border-[#0097da] focus:bg-white focus:ring-4 focus:ring-[#0097da]/10"
                                    placeholder="Masukkan password">
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                <input type="checkbox" name="remember" value="1" class="size-4 rounded border-slate-300 text-[#0097da] focus:ring-[#0097da]">
                                Ingat saya
                            </label>
                            <span class="text-xs text-slate-500">Lupa password? Hubungi administrator.</span>
                        </div>
                        <button type="submit" class="group flex w-full items-center justify-center gap-2 rounded-xl bg-[#f18700] px-4 py-3 text-sm font-semibold text-white shadow-[0_10px_22px_-12px_rgba(241,135,0,0.65)] transition duration-200 hover:bg-[#c86f00] focus:outline-none focus:ring-4 focus:ring-[#f18700]/25">
                            Sign in
                            <svg aria-hidden="true" class="size-4 transition-transform duration-200 group-hover:translate-x-0.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/>
                            </svg>
                        </button>
                    </form>

                    <p class="mt-7 flex items-start gap-2.5 rounded-xl border border-sky-100 bg-[#f2f9fd] px-3.5 py-3 text-left text-xs leading-5 text-slate-600">
                        <svg aria-hidden="true" class="mt-0.5 size-4 shrink-0 text-[#0088c4]" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 19 6v5.2c0 4.2-2.8 7.5-7 9.3-4.2-1.8-7-5.1-7-9.3V6l7-2.5Z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/>
                        </svg>
                        Portal dan hak akses ditentukan otomatis berdasarkan role akun Anda.
                    </p>
                </div>
            </div>

            <footer class="text-xs text-slate-400">Course Selection and Credit Transfer System</footer>
        </section>

        <aside class="login-visual-panel">
            <div class="login-visual-grid" aria-hidden="true"></div>
            <div class="login-hero-reveal relative z-10 w-full max-w-4xl">
                <div class="login-hero-stage">
                    <span class="login-hero-halo" aria-hidden="true"></span>
                    <span class="login-hero-spotlight" aria-hidden="true"></span>
                    <span class="login-hero-orbit" aria-hidden="true"></span>
                    <img src="{{ asset('images/login-hero.png') }}" alt="Ilustrasi mahasiswa dan portal BINUS" class="login-hero-image relative z-10 mx-auto max-h-[min(72vh,46rem)] w-full object-contain">
                    <span class="login-hero-shadow" aria-hidden="true"></span>
                </div>
                <div class="mx-auto mt-6 max-w-2xl text-center text-[#064c70]">
                    <h2 class="login-copy__title text-2xl font-bold xl:text-3xl" data-typewriter-title aria-label="Your academic journey, in sync.">
                        <span class="login-copy__measure" aria-hidden="true">Your academic journey, in sync.</span>
                        <span class="login-copy__line" aria-hidden="true">
                            <span data-typewriter-text data-text="Your academic journey, in sync.">Your academic journey, in sync.</span><span class="login-copy__cursor"></span>
                        </span>
                    </h2>
                    <p class="login-copy__description mt-3 text-base leading-7 text-[#064c70]/75" data-typewriter-description>Kelola pilihan mata kuliah dan proses transfer kredit dalam satu portal.</p>
                </div>
            </div>
        </aside>
    </main>
</body>
</html>
