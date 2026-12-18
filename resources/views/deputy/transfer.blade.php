<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>Transfer Workflow | {{ $student->name }}</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900">
<script>
    document.addEventListener('click', function (event) {
        document.querySelectorAll('.mapping-picker').forEach(function (picker) {
            if (! picker.contains(event.target)) {
                picker.querySelector('.mapping-picker-menu')?.classList.add('hidden');
            }
        });

        const trigger = event.target.closest('.mapping-picker-trigger');
        if (trigger) {
            const picker = trigger.closest('.mapping-picker');
            picker.querySelector('.mapping-picker-menu')?.classList.toggle('hidden');
        }

        const option = event.target.closest('.mapping-option');
        if (option) {
            const picker = option.closest('.mapping-picker');
            picker.querySelector('input[name="binus_course_id"]').value = option.dataset.id;
            picker.querySelector('.mapping-picker-label').textContent = option.dataset.label;
            picker.querySelector('.mapping-picker-menu')?.classList.add('hidden');
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form[action*="mapping-add"]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                const selectedId = form.querySelector('input[name="binus_course_id"]')?.value;
                if (! selectedId) {
                    event.preventDefault();
                    form.querySelector('.mapping-picker-trigger')?.focus();
                }
            });
        });
    });
</script>
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-violet-700">Deputy Head</p>
                <h1 class="mt-1 text-xl font-extrabold">Transcript &amp; Transfer Workflow</h1>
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
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                {{ $errors->first() }}
            </div>
        @endif
        <section class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <a href="{{ route('deputy.transfers.index') }}" class="text-sm font-semibold text-violet-700">&larr; All participants</a>
                <h2 class="mt-2 text-2xl font-extrabold">{{ $student->name }}</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $student->nim }} · {{ $student->university->name }} · {{ $student->csa_period }}
                </p>
            </div>
            <a
                href="{{ route('staff.course-history', ['student_id' => $student->id]) }}"
                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold"
            >Full history</a>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h3 class="font-bold">1. Transcript review</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Upload CSV or XLSX with columns: Course Code, Course Name, Credits, Grade, Category.
                    </p>
                </div>
                <form
                    method="POST"
                    action="{{ route('deputy.transfers.transcript', $student) }}"
                    enctype="multipart/form-data"
                    class="flex flex-wrap items-end gap-2"
                >
                    @csrf
                    <label class="text-xs font-semibold">
                        Transcript file
                        <input required type="file" name="file" accept=".xlsx,.csv" class="mt-1 block max-w-xs text-xs">
                    </label>
                    <button class="rounded-lg bg-violet-700 px-3 py-2 text-xs font-semibold text-white">Upload transcript</button>
                </form>
            </div>
            @if ($transcript)
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs">
                        Uploaded {{ $transcript->uploaded_at?->format('d M Y H:i') ?? '—' }}
                    </span>
                    <span class="rounded-full px-3 py-1 text-xs {{ $transcript->confirmed_at ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                        {{ $transcript->confirmed_at ? 'Confirmed' : 'Awaiting confirmation' }}
                    </span>
                    @if (! $transcript->confirmed_at)
                        <form method="POST" action="{{ route('deputy.transfers.confirm-transcript', $student) }}">
                            @csrf
                            <button class="rounded-lg border border-emerald-300 px-3 py-1.5 text-xs font-semibold text-emerald-800">
                                Confirm transcript
                            </button>
                        </form>
                    @endif
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-3 py-2">Course</th>
                                <th class="px-3 py-2">Credits</th>
                                <th class="px-3 py-2">Grade / GTS</th>
                                <th class="px-3 py-2">Approval check</th>
                                <th class="px-3 py-2">Additional</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                    @foreach ($courses as $course)
                        @php
                            $converted = $readiness['grades']->get($course->original_grade);
                        @endphp
                        <tr>
                            <td class="px-3 py-3">
                                <span class="font-mono text-xs">{{ $course->course_code }}</span> · {{ $course->course_name }}
                                <span class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-[10px]">
                                    {{ $course->category === 'cs' ? 'CS' : 'Non-CS' }}
                                </span>
                            </td>
                            <td class="px-3 py-3">{{ $course->credits }}</td>
                            <td class="px-3 py-3">{{ $course->original_grade }} → {{ $converted ?? 'Not in GTS' }}</td>
                            <td class="px-3 py-3">
                                @if (! $course->requires_review)
                                    <span class="text-emerald-700">Pre-approved</span>
                                @elseif ($course->reviewed)
                                    <span class="text-emerald-700">Reviewed</span>
                                @else
                                    <form method="POST" action="{{ route('deputy.transfers.review-course', [$student, $course]) }}">@csrf<button class="rounded border border-amber-300 px-2 py-1 text-xs text-amber-800">Mark reviewed</button></form>
                                @endif
                            </td>
                            <td class="px-3 py-3">
                                <form method="POST" action="{{ route('deputy.transfers.additional', [$student, $course]) }}">
                                    @csrf
                                    <input type="hidden" name="is_additional" value="{{ $course->is_additional ? 0 : 1 }}">
                                    <button class="rounded border px-2 py-1 text-xs {{ $course->is_additional ? 'border-amber-300 text-amber-800' : 'border-slate-300 text-slate-600' }}">
                                        {{ $course->is_additional ? 'Additional · remove' : 'Mark additional' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    @if ($courses->isEmpty())
                        <tr><td colspan="5" class="px-3 py-8 text-center text-slate-400">No transcript course rows yet.</td></tr>
                    @endif
                </tbody></table></div>
            @endif
        </section>

        <section class="grid gap-5 lg:grid-cols-[1fr_21rem]">
            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="font-bold">2. Map source courses to BINUS electives</h3>
                <p class="mt-1 text-xs text-slate-500">After confirming the transcript, map each source course to one or more BINUS electives. One elective can only be used once.</p>
                @php
                    $mappedSks = (int) $mappings->sum(fn ($mapping) => $mapping->binusCourse->sks);
                    $uniqueMappedIds = $mappings->pluck('binus_course_id')->unique()->values();
                    $mappingLocked = $mappings->isNotEmpty() && $mappings->every(fn ($mapping) => $mapping->confirmed_at !== null);
                @endphp
                <div class="mt-4 rounded-xl bg-slate-50 p-4">
                    <p class="font-semibold">BINUS coverage <span class="font-mono">{{ $uniqueMappedIds->count() }}/9 electives · {{ $mappedSks }}/20 SKS</span></p>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                        @foreach ($binusCourses as $binusCourse)
                            @php
                                $mapping = $mappings->firstWhere('binus_course_id', $binusCourse->id);
                            @endphp
                            <div class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-xs {{ $mapping ? 'border-emerald-200 bg-emerald-50' : 'border-dashed border-slate-300' }}">
                                <span class="font-mono font-semibold">{{ $binusCourse->code }}</span>
                                <span class="truncate text-slate-600">{{ $binusCourse->name }}</span>
                                <span class="font-mono">{{ $binusCourse->sks }} SKS</span>
                                <span class="text-slate-500">{{ $mapping?->transcriptCourse?->course_code ?? 'Unmapped' }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
                @if ($transcript?->confirmed_at)
                    @php
                        $sourceCourses = $courses->where('is_additional', false)->values();
                        $reservedIds = $mappings->pluck('binus_course_id')->all();
                    @endphp
                    @if ($mappingLocked)
                        <form method="POST" action="{{ route('deputy.transfers.mapping-reset', $student) }}" class="mt-4 flex justify-end">
                            @csrf
                            <button type="submit" class="rounded-lg border border-amber-300 px-3 py-2 text-xs font-semibold text-amber-800">Reset mapping</button>
                        </form>
                    @endif
                    <div class="mt-4 space-y-3">
                        @foreach ($sourceCourses as $course)
                            @php
                                $currentMappings = $mappings->where('transcript_course_id', $course->id);
                            @endphp
                            <article class="rounded-xl border border-slate-200 p-4 text-sm">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p class="font-semibold">{{ $course->course_code }} · {{ $course->course_name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">
                                            {{ rtrim(rtrim(number_format((float) $course->credits, 2), '0'), '.') }} credits
                                            · {{ $course->category === 'cs' ? 'CS' : 'Non-CS' }}
                                            · {{ $course->original_grade }} → {{ $readiness['grades']->get($course->original_grade) ?? 'Not in GTS' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    @forelse ($currentMappings as $mapping)
                                        @if ($mappingLocked)
                                            <span class="inline-flex items-center gap-1 rounded-full border border-orange-200 bg-orange-50 px-2.5 py-1 text-xs font-semibold text-orange-800">
                                                {{ $mapping->binusCourse->code }} · {{ $mapping->binusCourse->name }} · {{ $mapping->binusCourse->sks }} SKS
                                            </span>
                                        @else
                                            <form
                                                method="POST"
                                                action="{{ route('deputy.transfers.mapping-remove', [$student, $course, $mapping->binusCourse]) }}"
                                                class="inline-flex items-center gap-1 rounded-full border border-orange-200 bg-orange-50 px-2.5 py-1 text-xs font-semibold text-orange-800"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <span>{{ $mapping->binusCourse->code }} · {{ $mapping->binusCourse->name }} · {{ $mapping->binusCourse->sks }} SKS</span>
                                                <button type="submit" class="ml-1 text-orange-500" aria-label="Remove {{ $mapping->binusCourse->code }}">×</button>
                                            </form>
                                        @endif
                                    @empty
                                        <span class="text-xs italic text-slate-400">Not mapped yet</span>
                                    @endforelse
                                </div>
                                @if (! $mappingLocked)
                                    <form method="POST" action="{{ route('deputy.transfers.mapping-add', [$student, $course]) }}" class="mt-3 flex flex-wrap items-end gap-2">
                                        @csrf
                                        <div class="mapping-picker relative min-w-72 flex-1">
                                            <input type="hidden" name="binus_course_id">
                                            <button type="button" class="mapping-picker-trigger flex w-full items-center justify-between gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-left text-xs hover:border-slate-400">
                                                <span class="mapping-picker-label">Select BINUS elective…</span>
                                                <span class="text-base leading-none text-slate-400" aria-hidden="true">⌄</span>
                                            </button>
                                            <div class="mapping-picker-menu absolute left-0 top-full z-30 mt-1 hidden w-full overflow-y-auto rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl" style="max-height: 18rem;">
                                                @foreach ($binusCourses as $binusCourse)
                                                    @php($isReserved = in_array($binusCourse->id, $reservedIds, true))
                                                    @if ($isReserved)
                                                        <div class="flex cursor-not-allowed items-center justify-between gap-3 rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-400" aria-disabled="true">
                                                            <span>{{ $binusCourse->code }} · {{ $binusCourse->name }} ({{ $binusCourse->sks }} SKS)</span>
                                                            <span class="rounded-full bg-slate-200 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide">Used</span>
                                                        </div>
                                                    @else
                                                        <button
                                                            type="button"
                                                            class="mapping-option flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-left text-xs text-slate-700 hover:bg-emerald-50 hover:text-emerald-800"
                                                            data-id="{{ $binusCourse->id }}"
                                                            data-label="{{ $binusCourse->code }} · {{ $binusCourse->name }} ({{ $binusCourse->sks }} SKS)"
                                                        >
                                                            <span>{{ $binusCourse->code }} · {{ $binusCourse->name }} ({{ $binusCourse->sks }} SKS)</span>
                                                            <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-emerald-700">Available</span>
                                                        </button>
                                                    @endif
                                                @endforeach
                                            </div>
                                        </div>
                                        <button type="submit" class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-semibold text-white">+ Map</button>
                                    </form>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @else
                    <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">
                        Upload and confirm the transcript to start mapping.
                    </p>
                @endif
            </article>
            <aside class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h3 class="font-bold">FTN readiness</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Counted {{ $readiness['countedCredits'] }} / min {{ $readiness['minimumCredits'] }} credits
                        · CS {{ $readiness['csPercentage'] }}%
                        · Additional {{ $readiness['additionalCredits'] }}
                    </p>
                    <ul class="mt-4 space-y-2">
                        @foreach ($readiness['checks'] as $check)
                            <li class="flex gap-2 text-xs {{ $check['ok'] ? 'text-emerald-700' : 'text-slate-500' }}">
                                <span>{{ $check['ok'] ? '✓' : '○' }}</span>
                                <span>{{ $check['label'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @if (collect($readiness['checks'])->take(7)->every(fn ($check) => $check['ok']))
                        <form method="POST" action="{{ route('deputy.transfers.confirm-mapping', $student) }}" class="mt-4">
                            @csrf
                            <button class="w-full rounded-lg bg-violet-700 px-3 py-2 text-sm font-semibold text-white">
                                Confirm mapping &amp; conversion
                            </button>
                        </form>
                    @endif
                    @if ($readiness['ready'])
                        <form method="POST" action="{{ route('deputy.transfers.generate-ftn', $student) }}" class="mt-2">
                            @csrf
                            <button class="w-full rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white">
                                Generate FTN
                            </button>
                        </form>
                    @endif
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h3 class="font-bold">FTN history</h3>
                    <ul class="mt-3 space-y-2 text-xs">
                        @forelse ($ftns as $ftn)
                            <li>
                                v{{ $ftn->version }} · {{ ucfirst($ftn->status) }}
                                @if ($ftn->status === 'generated')
                                    <a
                                        class="ml-2 font-semibold text-violet-700"
                                        href="{{ route('deputy.ftns.download', $ftn) }}"
                                    >Download (.docx)</a>
                                @else
                                    <span class="text-slate-500">· {{ $ftn->invalidation_reason }}</span>
                                @endif
                            </li>
                        @empty
                            <li class="text-slate-500">No FTN generated.</li>
                        @endforelse
                    </ul>
                </div>
            </aside>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-bold">Conversion preview</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Original grades are converted against the current GTS v{{ $readiness['rule']?->version ?? '—' }}.
                    </p>
                </div>
                <a
                    href="{{ route('staff.course-history', ['student_id' => $student->id]) }}"
                    class="text-xs font-semibold text-violet-700"
                >Full transcript history &rarr;</a>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="px-3 py-2">Source course</th>
                            <th class="px-3 py-2">Credits</th>
                            <th class="px-3 py-2">Original</th>
                            <th class="px-3 py-2">Converted</th>
                            <th class="px-3 py-2">Mapped BINUS electives</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                @forelse ($courses as $course)
                    @php($mapped = $mappings->where('transcript_course_id', $course->id))
                    <tr>
                        <td class="px-3 py-3">
                            {{ $course->course_code }} · {{ $course->course_name }}{{ $course->is_additional ? ' · Additional' : '' }}
                        </td>
                        <td class="px-3 py-3">{{ $course->credits }}</td>
                        <td class="px-3 py-3 font-mono">{{ $course->original_grade }}</td>
                        <td class="px-3 py-3 font-mono">
                            {{ $readiness['grades']->get($course->original_grade) ?? 'Not in GTS' }}
                        </td>
                        <td class="px-3 py-3">
                            @forelse ($mapped as $mapping)
                                <span class="mr-1 rounded-full bg-violet-50 px-2 py-1 text-xs">
                                    {{ $mapping->binusCourse->code }} · {{ $mapping->binusCourse->sks }} SKS
                                </span>
                            @empty
                                <span class="text-xs text-slate-400">Not mapped</span>
                            @endforelse
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-3 py-8 text-center text-slate-400">No transcript data.</td></tr>
                @endforelse
                    </tbody>
                </table>
            </div>
            @if ($courses->contains(fn ($course) => ! $readiness['grades']->has($course->original_grade)))
                <p class="mt-3 rounded-lg bg-rose-50 p-3 text-xs text-rose-800">
                    GTS coverage gap found. FTN generation is blocked until the university rule covers every transcript grade.
                </p>
            @endif
        </section>
    </main>
</body>
</html>
