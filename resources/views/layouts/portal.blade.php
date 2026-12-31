<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Academic Services')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="portal-theme min-h-screen bg-slate-100 font-sans text-slate-900">
    @php
        $portalRole = match (auth()->user()->role) {
            'student' => 'Student',
            'student_advisor' => 'Student Advisor',
            'deputy_head' => 'Deputy Head',
            default => 'Academic Services',
        };
        $dashboardRoute = match (auth()->user()->role) {
            'student' => route('dashboard.student'),
            'deputy_head' => route('dashboard.deputy-head'),
            default => route('dashboard.student-advisor'),
        };
    @endphp
    <header class="sticky top-0 z-40 flex h-14 items-center gap-3 border-b border-slate-200 bg-white px-3 shadow-sm sm:px-4">
        <button type="button" data-sidebar-toggle aria-controls="portal-sidebar" aria-expanded="false" aria-label="Buka navigasi" class="grid size-10 shrink-0 place-items-center rounded-lg text-slate-700 hover:bg-slate-100 lg:hidden">
            <svg aria-hidden="true" viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <a href="{{ $dashboardRoute }}" class="flex min-w-0 items-center gap-2 font-bold text-slate-800">
            <img src="{{ asset('images/binus-logo.png') }}" alt="BINUS" class="size-9 shrink-0 object-contain">
            <span class="truncate">Academic Services <span class="hidden font-normal text-slate-500 sm:inline">| Course Selection &amp; Credit Transfer</span></span>
        </a>
        <div class="ml-auto flex shrink-0 items-center gap-2 sm:gap-3">
            <span class="hidden max-w-40 truncate text-sm text-slate-600 sm:inline">{{ auth()->user()->name }}</span>
            @yield('header-action')
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-semibold hover:bg-slate-50">Keluar</button>
            </form>
        </div>
    </header>
    <div class="portal-shell lg:flex">
        <button type="button" data-sidebar-backdrop hidden aria-label="Tutup navigasi" class="fixed inset-x-0 bottom-0 top-14 z-40 bg-slate-900/40 lg:hidden"></button>
        <aside id="portal-sidebar" class="portal-sidebar fixed inset-y-14 left-0 z-50 w-64 -translate-x-full overflow-y-auto lg:sticky lg:top-14 lg:h-[calc(100vh-3.5rem)] lg:w-60 lg:shrink-0 lg:translate-x-0">
            <div class="portal-role-panel">
                <p class="portal-role-label">Role</p>
                <p class="mt-2 font-bold">{{ $portalRole }}</p>
                @if (auth()->user()->role === 'student')
                    <p class="portal-role-caption">Student Portal</p>
                @elseif (auth()->user()->role === 'student_advisor')
                    <p class="portal-role-caption">Academic Services</p>
                @endif
            </div>
            @include('components.portal-navigation')
        </aside>
        <div data-portal-workspace tabindex="-1" class="portal-workspace flex min-h-[calc(100vh-3.5rem)] flex-1 flex-col">
            @yield('content')
            <footer class="deputy-footer mt-auto">
                <span>BINUS University · Course Transfer</span>
                <span>{{ $portalRole }} Workspace</span>
            </footer>
        </div>
    </div>
</body>
</html>
