<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign in | Course Transfer Portal</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-slate-950">
    <main class="min-h-screen lg:grid lg:grid-cols-2">
        <section class="flex min-h-screen flex-col px-7 py-7 sm:px-12 lg:px-16 xl:px-24">
            <a href="{{ route('login') }}" class="inline-flex w-fit items-center gap-3">
                <span class="flex size-11 items-center justify-center rounded-xl bg-violet-700 text-sm font-extrabold text-white">CT</span>
                <span>
                    <span class="block text-base font-bold tracking-tight">Course Transfer</span>
                    <span class="block text-xs text-slate-500">CS Global Class · BINUS</span>
                </span>
            </a>

            <div class="mx-auto flex w-full max-w-sm flex-1 flex-col justify-center py-12">
                <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">Welcome back</h1>
                <p class="mt-2 text-sm text-slate-500">Masukkan detail akun untuk melanjutkan.</p>

                @if ($errors->any())
                    <div role="alert" class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login.submit') }}" class="mt-8 space-y-6">
                    @csrf
                    <div>
                        <label for="email" class="mb-2 block text-sm font-medium text-slate-900">Email address</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus
                            class="block w-full rounded-md border border-slate-300 bg-white px-3 py-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-violet-600 focus:ring-4 focus:ring-violet-100"
                            placeholder="nama@email.com">
                    </div>
                    <div>
                        <label for="password" class="mb-2 block text-sm font-medium text-slate-900">Password</label>
                        <input id="password" name="password" type="password" autocomplete="current-password" required
                            class="block w-full rounded-md border border-slate-300 bg-white px-3 py-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-violet-600 focus:ring-4 focus:ring-violet-100"
                            placeholder="Masukkan password">
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="remember" value="1" class="size-4 rounded border-slate-300 text-violet-700 focus:ring-violet-600">
                            Ingat saya
                        </label>
                        <span class="text-xs text-slate-500">Lupa password? Hubungi administrator.</span>
                    </div>
                    <button type="submit" class="w-full rounded-md bg-violet-800 px-4 py-3 text-sm font-semibold text-white transition hover:bg-violet-900 focus:outline-none focus:ring-4 focus:ring-violet-200">
                        Sign in
                    </button>
                </form>

                <p class="mt-7 text-center text-xs leading-5 text-slate-500">
                    Portal dan hak akses ditentukan otomatis berdasarkan role akun Anda.
                </p>
            </div>

            <footer class="text-xs text-slate-400">Course Selection and Credit Transfer System</footer>
        </section>

        <aside class="relative hidden min-h-screen items-center justify-center overflow-hidden bg-[#a98add] px-10 py-14 lg:flex">
            <div aria-hidden="true" class="absolute -right-32 -top-32 size-[32rem] rounded-full border border-white/20"></div>
            <div aria-hidden="true" class="absolute -bottom-48 -left-36 size-[32rem] rounded-full border border-white/20"></div>
            <div class="relative z-10 w-full max-w-xl">
                <svg viewBox="0 0 640 560" class="w-full" role="img" aria-labelledby="login-art-title">
                    <title id="login-art-title">Ilustrasi rencana studi dan transfer kredit</title>
                    <defs>
                        <linearGradient id="screen" x1="0" x2="1" y1="0" y2="1">
                            <stop offset="0" stop-color="#ffffff"/>
                            <stop offset="1" stop-color="#f3edff"/>
                        </linearGradient>
                        <filter id="shadow" x="-20%" y="-20%" width="140%" height="150%">
                            <feDropShadow dx="0" dy="18" stdDeviation="16" flood-color="#56378e" flood-opacity=".22"/>
                        </filter>
                    </defs>

                    <g fill="none" stroke="#7252a9" stroke-linecap="round" stroke-width="2" opacity=".55">
                        <circle cx="102" cy="111" r="31"/>
                        <path d="M71 111h62M102 80c-14 17-14 45 0 62M102 80c14 17 14 45 0 62"/>
                        <path d="M168 92h34m-18-17v34M502 108h28m-14-14v28M117 379h34m-17-17v34"/>
                        <circle cx="532" cy="204" r="20"/>
                        <circle cx="480" cy="82" r="5"/>
                        <circle cx="151" cy="246" r="5"/>
                        <path d="M467 296c17-17 34 17 51 0s34 17 51 0"/>
                        <path d="M81 306c14-14 28 14 42 0s28 14 42 0"/>
                    </g>

                    <g filter="url(#shadow)">
                        <rect x="113" y="126" width="414" height="292" rx="22" fill="#382463"/>
                        <rect x="128" y="141" width="384" height="262" rx="13" fill="url(#screen)"/>
                        <circle cx="320" cy="132" r="3" fill="#bba5e8"/>
                        <path d="M87 430h466l-33 29H120z" fill="#eee7ff"/>
                        <path d="M228 459h184l16 17H212z" fill="#d8c8fb"/>
                    </g>

                    <rect x="157" y="168" width="146" height="14" rx="7" fill="#4a3476"/>
                    <rect x="157" y="191" width="91" height="8" rx="4" fill="#c6b7e5"/>
                    <rect x="157" y="221" width="326" height="48" rx="10" fill="#ffffff"/>
                    <circle cx="181" cy="245" r="11" fill="#eee7ff"/>
                    <path d="m176 245 4 4 7-8" fill="none" stroke="#7554b2" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/>
                    <rect x="203" y="237" width="105" height="7" rx="3.5" fill="#76618f"/>
                    <rect x="203" y="250" width="65" height="5" rx="2.5" fill="#d8cfe6"/>
                    <rect x="415" y="237" width="47" height="18" rx="9" fill="#e8ddff"/>
                    <rect x="157" y="281" width="326" height="48" rx="10" fill="#ffffff"/>
                    <circle cx="181" cy="305" r="11" fill="#eee7ff"/>
                    <path d="m176 305 4 4 7-8" fill="none" stroke="#7554b2" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/>
                    <rect x="203" y="297" width="124" height="7" rx="3.5" fill="#76618f"/>
                    <rect x="203" y="310" width="82" height="5" rx="2.5" fill="#d8cfe6"/>
                    <rect x="415" y="297" width="47" height="18" rx="9" fill="#e8ddff"/>
                    <rect x="157" y="341" width="326" height="42" rx="10" fill="#ffffff"/>
                    <circle cx="181" cy="362" r="11" fill="#eee7ff"/>
                    <path d="m176 362 4 4 7-8" fill="none" stroke="#7554b2" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/>
                    <rect x="203" y="354" width="96" height="7" rx="3.5" fill="#76618f"/>
                    <rect x="203" y="367" width="71" height="5" rx="2.5" fill="#d8cfe6"/>
                    <rect x="415" y="354" width="47" height="18" rx="9" fill="#e8ddff"/>

                    <g filter="url(#shadow)">
                        <rect x="76" y="363" width="116" height="82" rx="16" fill="#ffffff"/>
                        <circle cx="111" cy="404" r="19" fill="#f1ebff"/>
                        <path d="m102 404 6 6 13-14" fill="none" stroke="#6b49a2" stroke-linecap="round" stroke-linejoin="round" stroke-width="3"/>
                        <rect x="140" y="395" width="36" height="6" rx="3" fill="#8064ae"/>
                        <rect x="140" y="408" width="27" height="5" rx="2.5" fill="#d0c3e6"/>
                    </g>

                    <g transform="translate(431 86)" filter="url(#shadow)">
                        <rect width="105" height="82" rx="18" fill="#fff"/>
                        <path d="m26 34 26-13 27 13-27 13z" fill="#8b67c5"/>
                        <path d="M38 40v13c8 7 24 7 32 0V40L52 47z" fill="#6a479f"/>
                        <path d="M79 35v19" stroke="#6a479f" stroke-linecap="round" stroke-width="3"/>
                        <circle cx="79" cy="58" r="4" fill="#6a479f"/>
                    </g>
                </svg>
                <div class="mx-auto mt-5 max-w-md text-center text-violet-950">
                    <h2 class="text-2xl font-bold">Your academic journey, in sync.</h2>
                    <p class="mt-2 text-sm leading-6 text-violet-950/75">Kelola pilihan mata kuliah dan proses transfer kredit dalam satu portal.</p>
                </div>
            </div>
        </aside>
    </main>
</body>
</html>
