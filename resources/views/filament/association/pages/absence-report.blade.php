@php
    use App\Enums\AttendanceStatus;

    $report = $this->report;
    $totals = $report['totals'];
    $group = $this->selectedGroup;
    $hasData = $totals['records'] > 0;
    $rateTone = fn (float $rate) => match (true) {
        $rate >= 30 => 'bg-danger-500',
        $rate >= 15 => 'bg-warning-500',
        default => 'bg-primary-500',
    };
    $markClasses = [
        AttendanceStatus::ABSENT_UNJUSTIFIED->value => 'bg-danger-100 text-danger-700 ring-1 ring-inset ring-danger-200 dark:bg-danger-500/20 dark:text-danger-300 dark:ring-danger-500/30',
        AttendanceStatus::ABSENT_JUSTIFIED->value => 'bg-warning-100 text-warning-700 ring-1 ring-inset ring-warning-200 dark:bg-warning-500/20 dark:text-warning-300 dark:ring-warning-500/30',
        AttendanceStatus::PRESENT->value => 'text-primary-600 dark:text-primary-400',
        AttendanceStatus::UNMARKED->value => 'text-gray-300 dark:text-gray-600',
    ];
@endphp

<x-filament-panels::page>
    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        {{ $this->form }}
    </div>

    <div wire:loading.class="opacity-60" class="space-y-6 transition-opacity">
        <div class="flex flex-wrap items-end justify-between gap-3 border-b border-gray-200 pb-4 dark:border-white/10">
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $report['scope_label'] }}</p>
                <h2 class="text-2xl font-extrabold text-gray-900 dark:text-white">{{ $report['period_label'] }}</h2>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs text-gray-600 dark:text-gray-300">
                <span class="inline-flex items-center gap-1.5"><span class="grid h-5 w-5 place-items-center rounded font-bold {{ $markClasses['absent_unjustified'] }}">غ</span> غائب بلا عذر</span>
                <span class="inline-flex items-center gap-1.5"><span class="grid h-5 w-5 place-items-center rounded font-bold {{ $markClasses['absent_justified'] }}">م</span> غائب بعذر</span>
                <span class="inline-flex items-center gap-1.5"><span class="grid h-5 w-5 place-items-center rounded font-bold {{ $markClasses['present'] }}">✓</span> حاضر</span>
                <span class="inline-flex items-center gap-1.5"><span class="grid h-5 w-5 place-items-center rounded {{ $markClasses['unmarked'] }}">·</span> لم يُسجَّل</span>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 sm:col-span-2 xl:col-span-1">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">نسبة الغياب</p>
                <p class="mt-1 text-4xl font-black tabular-nums text-gray-900 dark:text-white">{{ $totals['rate'] }}<span class="text-2xl text-gray-400">%</span></p>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                    <div class="h-full rounded-full {{ $rateTone($totals['rate']) }}" style="width: {{ min($totals['rate'], 100) }}%"></div>
                </div>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">من أصل {{ number_format($totals['records']) }} حصة مسجلة</p>
            </div>

            <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">مجموع الغياب</p>
                <p class="mt-1 text-3xl font-black tabular-nums text-danger-600 dark:text-danger-400">{{ number_format($totals['absent']) }}</p>
                <div class="mt-3 flex h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                    @if ($totals['absent'] > 0)
                        <div class="h-full bg-danger-500" style="width: {{ $totals['unjustified'] / $totals['absent'] * 100 }}%"></div>
                        <div class="h-full bg-warning-400" style="width: {{ $totals['justified'] / $totals['absent'] * 100 }}%"></div>
                    @endif
                </div>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                    <span class="font-semibold text-danger-600 dark:text-danger-400">{{ $totals['unjustified'] }}</span> بلا عذر،
                    <span class="font-semibold text-warning-600 dark:text-warning-400">{{ $totals['justified'] }}</span> بعذر
                </p>
            </div>

            <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">الحضور</p>
                <p class="mt-1 text-3xl font-black tabular-nums text-primary-600 dark:text-primary-400">{{ number_format($totals['present']) }}</p>
                <p class="mt-5 text-xs text-gray-500 dark:text-gray-400">حصة حضرها الطلاب في هذه الفترة</p>
            </div>

            <div class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">الطلاب والحلقات</p>
                <p class="mt-1 text-3xl font-black tabular-nums text-gray-900 dark:text-white">{{ number_format($totals['students']) }}</p>
                <p class="mt-5 text-xs text-gray-500 dark:text-gray-400">طالب في {{ count($report['groups']) }} حلقة</p>
            </div>
        </div>

        @if ($this->studentMonths)
            <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <h3 class="text-base font-bold text-gray-900 dark:text-white">غياب الطالب حسب الأشهر</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">اضغط على شهر لعرض أيام الغياب فيه.</p>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                    @foreach ($this->studentMonths as $month)
                        @php $isSelected = $this->filters['period'] === 'month' && $this->filters['month'] === $month['key']; @endphp
                        <button
                            type="button"
                            wire:key="student-month-{{ $month['key'] }}"
                            wire:click="showMonth(@js($month['key']))"
                            @class([
                                'rounded-lg p-3 text-start ring-1 transition-colors hover:bg-gray-50 dark:hover:bg-white/5',
                                'ring-2 ring-primary-600' => $isSelected,
                                'ring-gray-200 dark:ring-white/10' => ! $isSelected,
                            ])
                        >
                            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $month['label'] }}</span>
                            @if ($month['records'] > 0)
                                <span class="block text-2xl font-black tabular-nums {{ $month['absent'] > 0 ? 'text-danger-600 dark:text-danger-400' : 'text-primary-600 dark:text-primary-400' }}">{{ $month['absent'] }}</span>
                                <span class="block text-[11px] text-gray-500 dark:text-gray-400">غياب من {{ $month['records'] }} حصة</span>
                            @else
                                <span class="block text-2xl font-black text-gray-300 dark:text-gray-600">—</span>
                                <span class="block text-[11px] text-gray-400">لا تسجيل</span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($report['is_future'])
            <div class="rounded-xl border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500 dark:border-white/15 dark:text-gray-400">
                هذه الفترة لم تبدأ بعد. اختر فترة سابقة لعرض الغياب.
            </div>
        @elseif (! $hasData)
            <div class="rounded-xl border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500 dark:border-white/15 dark:text-gray-400">
                لا يوجد حضور أو غياب مسجّل في هذه الفترة. جرّب شهراً آخر أو وسّع الفترة.
            </div>
        @endif

        @if ($group)
            <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-4 dark:border-white/5">
                    <div>
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">سجل الغياب: {{ $group['name'] }}</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            الأستاذ: {{ $group['teacher_name'] }}
                            @if ($group['days_label'])
                                <span class="mx-1 text-gray-300">|</span> أيام الحلقة: {{ $group['days_label'] }}
                            @endif
                        </p>
                    </div>
                    @if (count($report['groups']) === 1 && filled($this->filters['group_id'] ?? null))
                        <x-filament::link tag="button" wire:click="$set('filters.group_id', null)" icon="heroicon-m-arrow-uturn-right" size="sm" color="gray">
                            كل الحلقات
                        </x-filament::link>
                    @endif
                </header>

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-sm">
                        <thead>
                            <tr class="bg-gray-50 text-xs text-gray-600 dark:bg-white/5 dark:text-gray-300">
                                <th class="sticky right-0 z-10 min-w-[12rem] bg-gray-50 px-3 py-2 text-start font-semibold dark:bg-gray-800">الطالب</th>
                                @foreach ($group['columns'] as $column)
                                    <th @class(['px-1 py-2 text-center font-medium', 'opacity-40' => ! $column['has_session']]) title="{{ $column['has_session'] ? '' : 'لا تسجيل في هذا اليوم' }}">
                                        <span class="block text-[10px] leading-tight">{{ $column['sub'] }}</span>
                                        <span class="block text-sm font-bold text-gray-900 dark:text-white">{{ $column['label'] }}</span>
                                    </th>
                                @endforeach
                                <th class="border-s border-gray-200 px-2 py-2 text-center font-semibold text-danger-700 dark:border-white/10 dark:text-danger-400">الغياب</th>
                                <th class="px-2 py-2 text-center font-semibold">بعذر</th>
                                <th class="px-2 py-2 text-center font-semibold">النسبة</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($group['students'] as $student)
                                <tr class="hover:bg-gray-50/70 dark:hover:bg-white/5">
                                    <td class="sticky right-0 z-10 bg-white px-3 py-1.5 font-medium text-gray-900 dark:bg-gray-900 dark:text-white">
                                        <span class="me-1 text-xs tabular-nums text-gray-400">{{ $loop->iteration }}</span>
                                        {{ $student['name'] }}
                                    </td>
                                    @foreach ($group['columns'] as $column)
                                        @php($cell = $student['cells'][$column['key']])
                                        <td class="px-0.5 py-1 text-center">
                                            @if ($report['is_daily'])
                                                <span class="mx-auto grid h-6 w-6 place-items-center rounded text-xs font-bold {{ $markClasses[$cell->value] }}">{{ $cell->getMarkSymbol() ?: '·' }}</span>
                                            @elseif (($cell['absent'] ?? 0) > 0)
                                                <span class="mx-auto grid h-6 min-w-[1.5rem] place-items-center rounded px-1 text-xs font-bold tabular-nums {{ $markClasses['absent_unjustified'] }}">{{ $cell['absent'] }}</span>
                                            @else
                                                <span class="text-xs {{ $cell ? 'text-primary-600 dark:text-primary-400' : 'text-gray-300 dark:text-gray-600' }}">{{ $cell ? '0' : '·' }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="border-s border-gray-200 px-2 text-center text-base font-black tabular-nums dark:border-white/10 {{ $student['absent'] > 0 ? 'text-danger-600 dark:text-danger-400' : 'text-gray-300 dark:text-gray-600' }}">{{ $student['absent'] }}</td>
                                    <td class="px-2 text-center tabular-nums text-warning-600 dark:text-warning-400">{{ $student['justified'] ?: '' }}</td>
                                    <td class="px-2 text-center text-xs tabular-nums text-gray-600 dark:text-gray-300">{{ $student['records'] ? $student['rate'].'%' : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t-2 border-primary-600 bg-primary-50 font-bold text-primary-800 dark:bg-primary-500/10 dark:text-primary-300">
                                <td class="sticky right-0 z-10 bg-primary-50 px-3 py-2 dark:bg-gray-800">المجموع</td>
                                @foreach ($group['columns'] as $column)
                                    <td class="px-0.5 py-2 text-center text-xs tabular-nums">{{ $column['absent'] ?: '' }}</td>
                                @endforeach
                                <td class="border-s border-gray-200 px-2 text-center text-base tabular-nums text-danger-700 dark:border-white/10 dark:text-danger-400">{{ $group['totals']['absent'] }}</td>
                                <td class="px-2 text-center tabular-nums">{{ $group['totals']['justified'] }}</td>
                                <td class="px-2 text-center text-xs tabular-nums">{{ $group['totals']['rate'] }}%</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
        @elseif ($hasData)
            <div class="grid gap-6 xl:grid-cols-3">
                <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 xl:col-span-2">
                    <header class="border-b border-gray-100 px-5 py-4 dark:border-white/5">
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">الحلقات مرتبة حسب نسبة الغياب</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400">اضغط على حلقة لعرض سجلها يوماً بيوم.</p>
                    </header>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 text-xs text-gray-600 dark:bg-white/5 dark:text-gray-300">
                                <tr>
                                    <th class="px-4 py-2 text-start font-semibold">الحلقة</th>
                                    <th class="px-2 py-2 text-center font-semibold">الطلاب</th>
                                    <th class="px-2 py-2 text-center font-semibold">الغياب</th>
                                    <th class="px-2 py-2 text-center font-semibold">بعذر</th>
                                    <th class="w-40 px-4 py-2 text-start font-semibold">النسبة</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                @foreach (collect($report['groups'])->sortByDesc(fn ($row) => [$row['totals']['records'] > 0, $row['totals']['rate']]) as $row)
                                    <tr wire:click="showGroup({{ $row['id'] }})" class="cursor-pointer hover:bg-gray-50 dark:hover:bg-white/5">
                                        <td class="px-4 py-2">
                                            <p class="font-semibold text-gray-900 dark:text-white">{{ $row['name'] }}</p>
                                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $row['teacher_name'] }}</p>
                                        </td>
                                        <td class="px-2 text-center tabular-nums text-gray-600 dark:text-gray-300">{{ count($row['students']) }}</td>
                                        <td class="px-2 text-center font-bold tabular-nums text-danger-600 dark:text-danger-400">{{ $row['totals']['absent'] }}</td>
                                        <td class="px-2 text-center tabular-nums text-warning-600 dark:text-warning-400">{{ $row['totals']['justified'] }}</td>
                                        <td class="px-4">
                                            @if ($row['totals']['records'] > 0)
                                                <div class="flex items-center gap-2">
                                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                                        <div class="h-full rounded-full {{ $rateTone($row['totals']['rate']) }}" style="width: {{ min($row['totals']['rate'], 100) }}%"></div>
                                                    </div>
                                                    <span class="w-12 text-end text-xs font-semibold tabular-nums text-gray-700 dark:text-gray-200">{{ $row['totals']['rate'] }}%</span>
                                                </div>
                                            @else
                                                <span class="text-xs text-gray-400">لا تسجيل</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <header class="border-b border-gray-100 px-5 py-4 dark:border-white/5">
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">الغياب في حلقات كل أستاذ</h3>
                    </header>
                    <ul class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($report['teachers'] as $teacher)
                            <li class="px-5 py-3">
                                <div class="flex items-baseline justify-between gap-2">
                                    <p class="font-semibold text-gray-900 dark:text-white">{{ $teacher['name'] }}</p>
                                    <p class="text-sm font-bold tabular-nums text-gray-700 dark:text-gray-200">{{ $teacher['rate'] }}%</p>
                                </div>
                                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                    <div class="h-full rounded-full {{ $rateTone($teacher['rate']) }}" style="width: {{ min($teacher['rate'], 100) }}%"></div>
                                </div>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $teacher['absent'] }} غياب في {{ $teacher['groups'] }} حلقة، {{ $teacher['students'] }} طالب</p>
                            </li>
                        @endforeach
                    </ul>
                </section>
            </div>
        @endif

        @if (! $group && count($report['top_students']) > 0)
            <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <header class="border-b border-gray-100 px-5 py-4 dark:border-white/5">
                    <h3 class="text-base font-bold text-gray-900 dark:text-white">الطلاب الأكثر غياباً</h3>
                </header>
                <ol class="grid divide-y divide-gray-100 dark:divide-white/5 md:grid-cols-2 md:divide-y-0">
                    @foreach ($report['top_students'] as $student)
                        <li class="flex items-center gap-3 px-5 py-3 md:border-b md:border-gray-100 md:dark:border-white/5">
                            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-gray-100 text-xs font-bold tabular-nums text-gray-600 dark:bg-white/10 dark:text-gray-300">{{ $loop->iteration }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold text-gray-900 dark:text-white">{{ $student['name'] }}</p>
                                <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $student['group_name'] }}</p>
                            </div>
                            <div class="text-end">
                                <p class="text-lg font-black tabular-nums text-danger-600 dark:text-danger-400">{{ $student['absent'] }}</p>
                                <p class="text-[11px] text-gray-500 dark:text-gray-400">من {{ $student['records'] }} حصة</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </div>
</x-filament-panels::page>
