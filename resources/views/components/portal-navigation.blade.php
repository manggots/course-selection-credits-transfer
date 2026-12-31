@php
    $role = auth()->user()->role;
    $items = match ($role) {
        'student_advisor' => [
            ['Dashboard', route('dashboard.student-advisor'), request()->routeIs('dashboard.student-advisor'), 'dashboard'],
            ['Participants', route('student-advisor.participants.index'), request()->routeIs('student-advisor.participants.*'), 'participants'],
            ['Import Participants', route('participants.import'), request()->routeIs('participants.import'), 'import'],
            ['Universities & Rules', route('universities.index'), request()->routeIs('universities.*'), 'university'],
            ['Course History', route('staff.course-history'), request()->routeIs('staff.course-history'), 'history'],
        ],
        'deputy_head' => [
            ['Dashboard', route('dashboard.deputy-head'), request()->routeIs('dashboard.deputy-head'), 'dashboard'],
            ['Student Journey', route('deputy.transfers.index'), request()->routeIs('deputy.transfers.*'), 'journey'],
            ['Course Selection', route('deputy.course-selection'), request()->routeIs('deputy.course-selection'), 'course'],
            ['Import Participants', route('participants.import'), request()->routeIs('participants.import'), 'import'],
            ['Universities & GTS', route('universities.index'), request()->routeIs('universities.*'), 'university'],
            ['Course History', route('staff.course-history'), request()->routeIs('staff.course-history'), 'history'],
            ['FTN Records', route('deputy.ftns.index'), request()->routeIs('deputy.ftns.*'), 'document'],
        ],
        default => [
            ['Dashboard', route('dashboard.student'), request()->routeIs('dashboard.student'), 'dashboard'],
            ['Course Selection', route('student.course-selection'), request()->routeIs('student.course-selection'), 'course'],
            ['Universities & Rules', route('universities.index'), request()->routeIs('universities.*'), 'university'],
            ['Course History', route('student.course-history'), request()->routeIs('student.course-history'), 'history'],
        ],
    };
@endphp

@php($deputyShell = $deputyShell ?? false)

<nav aria-label="Navigasi {{ $role === 'student' ? 'mahasiswa' : ($role === 'deputy_head' ? 'Deputy Head' : 'Student Advisor') }}" class="flex flex-col gap-1 p-2">
    @foreach ($items as [$label, $href, $active, $icon])
        <a href="{{ $href }}"
            @if ($deputyShell) data-deputy-nav @else data-portal-nav @endif
            @class([$deputyShell ? 'deputy-nav-link' : 'portal-nav-link', 'is-current' => $active])
            @if ($active) aria-current="page" @endif>
            <x-portal-icon :name="$icon" />
            <span>{{ $label }}</span>
        </a>
    @endforeach
</nav>
