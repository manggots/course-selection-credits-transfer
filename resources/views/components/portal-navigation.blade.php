@php
    $role = auth()->user()->role;
    $items = match ($role) {
        'student_advisor' => [
            ['Dashboard', route('dashboard.student-advisor'), request()->routeIs('dashboard.student-advisor')],
            ['Universities & Rules', route('universities.index'), request()->routeIs('universities.*')],
            ['History & Transcripts', route('staff.course-history'), request()->routeIs('staff.course-history')],
        ],
        'deputy_head' => [
            ['Dashboard', route('dashboard.deputy-head'), request()->routeIs('dashboard.deputy-head')],
            ['Universities & Rules', route('universities.index'), request()->routeIs('universities.*')],
            ['Course Selection', route('deputy.course-selection'), request()->routeIs('deputy.course-selection')],
            ['History & Transcripts', route('staff.course-history'), request()->routeIs('staff.course-history')],
            ['Mapping & Transfer', route('deputy.transfers.index'), request()->routeIs('deputy.transfers.*')],
            ['FTN Generator', route('deputy.ftns.index'), request()->routeIs('deputy.ftns.*')],
        ],
        default => [
            ['Dashboard', route('dashboard.student').'#overview', request()->routeIs('dashboard.student')],
            ['Course Selection', route('dashboard.student').'#course-plan', false],
            ['Universities & Rules', route('universities.index'), request()->routeIs('universities.*')],
            ['Course History', route('dashboard.student').'#course-history', false],
        ],
    };
@endphp

<nav aria-label="Navigasi portal" class="border-b border-slate-200 bg-white">
    <div class="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-4 sm:px-6 lg:px-8">
        @foreach ($items as [$label, $href, $active])
            <a href="{{ $href }}" @class([
                'whitespace-nowrap border-b-2 px-3 py-3 text-sm font-semibold',
                'border-orange-600 text-orange-700' => $active,
                'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800' => ! $active,
            ])>{{ $label }}</a>
        @endforeach
    </div>
</nav>
