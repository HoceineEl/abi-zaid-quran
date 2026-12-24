<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\Days;
use App\Filament\Association\Pages\MonthlyPaymentsTracker;
use App\Models\Attendance;
use App\Models\MemoGroup;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AbsenceReportService
{
    public const PERIODS = [
        'day' => 'يوم',
        'week' => 'أسبوع',
        'month' => 'شهر',
        'school_year' => 'سنة دراسية',
        'custom' => 'فترة مخصصة',
    ];

    /** Ranges up to this many days get a day-by-day grid; longer ones are grouped by month. */
    private const MAX_DAILY_COLUMNS_DAYS = 31;

    private const TOP_STUDENTS_LIMIT = 10;

    /**
     * @param  array{period?: string, date?: ?string, month?: ?string, school_year?: int|string|null, from?: ?string, to?: ?string}  $filters
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    public function resolvePeriod(array $filters): array
    {
        $date = Carbon::parse($filters['date'] ?? today())->startOfDay();

        switch ($filters['period'] ?? 'month') {
            case 'day':
                return [$date, $date->copy(), $this->formatDay($date)];

            case 'week':
                $from = $date->copy()->startOfWeek(Carbon::MONDAY);
                $to = $from->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay();

                return [$from, $to, 'أسبوع '.$this->formatRange($from, $to)];

            case 'school_year':
                $startYear = (int) ($filters['school_year'] ?? self::currentSchoolYear());
                $from = Carbon::create($startYear, 9, 1);
                $to = Carbon::create($startYear + 1, 8, 31);

                return [$from, $to, sprintf('السنة الدراسية %d–%d', $startYear, $startYear + 1)];

            case 'custom':
                $from = Carbon::parse($filters['from'] ?? $date)->startOfDay();
                $to = Carbon::parse($filters['to'] ?? $date)->startOfDay();
                if ($from->greaterThan($to)) {
                    [$from, $to] = [$to, $from];
                }

                return [$from, $to, $this->formatRange($from, $to)];

            default:
                $from = Carbon::parse(($filters['month'] ?? today()->format('Y-m')).'-01')->startOfMonth();

                return [$from, $from->copy()->endOfMonth()->startOfDay(), MonthlyPaymentsTracker::ARABIC_MONTHS[$from->month].' '.$from->year];
        }
    }

    public static function currentSchoolYear(): int
    {
        return self::schoolYearOf(now());
    }

    public static function schoolYearOf(Carbon $date): int
    {
        return $date->month >= 9 ? $date->year : $date->year - 1;
    }

    /**
     * Groups the viewer may report on: teachers only ever see their own circles.
     */
    public function groupsQuery(?User $viewer, ?int $teacherId = null): Builder
    {
        return MemoGroup::query()
            ->when($viewer?->isTeacher(), fn (Builder $query) => $query->ofTeacher($viewer->id))
            ->when($teacherId, fn (Builder $query) => $query->ofTeacher($teacherId))
            ->whereHas('memorizers')
            ->orderBy('name');
    }

    /**
     * @param  array{period?: string, date?: ?string, month?: ?string, school_year?: int|string|null, from?: ?string, to?: ?string, teacher_id?: int|string|null, group_id?: int|string|null, memorizer_id?: int|string|null}  $filters
     */
    public function build(array $filters, ?User $viewer): array
    {
        [$from, $to, $periodLabel] = $this->resolvePeriod($filters);
        $effectiveTo = $to->copy()->min(today());
        $isDaily = $from->diffInDays($to) < self::MAX_DAILY_COLUMNS_DAYS;

        $memorizerId = filled($filters['memorizer_id'] ?? null) ? (int) $filters['memorizer_id'] : null;

        $groups = $this->groupsQuery($viewer, filled($filters['teacher_id'] ?? null) ? (int) $filters['teacher_id'] : null)
            ->when(filled($filters['group_id'] ?? null), fn (Builder $query) => $query->whereKey($filters['group_id']))
            ->when($memorizerId, fn (Builder $query) => $query->whereRelation('memorizers', 'memorizers.id', $memorizerId))
            ->with([
                'teacher:id,name',
                'memorizers' => fn ($query) => $query
                    ->select('id', 'name', 'memo_group_id')
                    ->when($memorizerId, fn ($query) => $query->whereKey($memorizerId))
                    ->orderBy('name'),
            ])
            ->get();

        $buckets = $this->loadBuckets($groups->flatMap->memorizers->pluck('id'), $from, $effectiveTo, $isDaily);

        $calendar = $from->lessThanOrEqualTo($effectiveTo)
            ? collect(CarbonPeriod::create($from, $effectiveTo))->map(fn ($date) => Carbon::parse($date)->startOfDay())
            : collect();

        $groupReports = $groups
            ->map(fn (MemoGroup $group) => $this->buildGroup($group, $buckets, $calendar, $from, $to, $isDaily))
            ->values();

        $students = $groupReports->flatMap(fn (array $group) => collect($group['students'])->map(
            fn (array $student) => $student + ['group_name' => $group['name'], 'teacher_name' => $group['teacher_name']]
        ));

        return [
            'from' => $from,
            'to' => $to,
            'period_label' => $periodLabel,
            'scope_label' => $this->scopeLabel($groups, $filters),
            'is_daily' => $isDaily,
            'is_future' => $from->greaterThan(today()),
            'totals' => $this->sumGroupTotals($groupReports),
            'groups' => $groupReports->all(),
            'teachers' => $this->rankTeachers($groupReports),
            'top_students' => $students
                ->filter(fn (array $student) => $student['absent'] > 0)
                ->sortBy([['absent', 'desc'], ['unjustified', 'desc'], ['name', 'asc']])
                ->take(self::TOP_STUDENTS_LIMIT)
                ->values()
                ->all(),
        ];
    }

    private function scopeLabel(Collection $groups, array $filters): string
    {
        if (filled($filters['memorizer_id'] ?? null) && $groups->isNotEmpty()) {
            return 'الطالب: '.$groups->first()->memorizers->first()->name;
        }

        if (filled($filters['group_id'] ?? null) && $groups->isNotEmpty()) {
            return 'الحلقة: '.$groups->first()->name;
        }

        if (filled($filters['teacher_id'] ?? null)) {
            return 'حلقات الأستاذ: '.(User::find($filters['teacher_id'])?->name ?? '');
        }

        return 'جميع الحلقات';
    }

    /**
     * Attendance counts per memorizer per bucket (a day, or a month for long ranges).
     *
     * @return array<int, array<string, array{records: int, absent: int, justified: int}>>
     */
    private function loadBuckets(Collection $memorizerIds, Carbon $from, Carbon $to, bool $isDaily): array
    {
        if ($memorizerIds->isEmpty() || $from->greaterThan($to)) {
            return [];
        }

        $bucket = $isDaily ? 'DATE(date)' : $this->monthExpression();

        $rows = Attendance::query()
            ->toBase()
            ->selectRaw("memorizer_id, {$bucket} as bucket, COUNT(*) as records")
            ->selectRaw('SUM(CASE WHEN check_in_time IS NULL THEN 1 ELSE 0 END) as absent')
            ->selectRaw('SUM(CASE WHEN check_in_time IS NULL AND absence_justified = 1 THEN 1 ELSE 0 END) as justified')
            ->whereIn('memorizer_id', $memorizerIds)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('memorizer_id', DB::raw($bucket))
            ->get();

        $buckets = [];
        foreach ($rows as $row) {
            $buckets[$row->memorizer_id][(string) $row->bucket] = [
                'records' => (int) $row->records,
                'absent' => (int) $row->absent,
                'justified' => (int) $row->justified,
            ];
        }

        return $buckets;
    }

    private function monthExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', date)"
            : "DATE_FORMAT(date, '%Y-%m')";
    }

    private function buildGroup(MemoGroup $group, array $buckets, Collection $calendar, Carbon $from, Carbon $to, bool $isDaily): array
    {
        $memorizers = $group->memorizers;
        $groupBuckets = $memorizers->mapWithKeys(fn ($memorizer) => [$memorizer->id => $buckets[$memorizer->id] ?? []]);
        $recordedKeys = $groupBuckets->flatMap(fn (array $memorizerBuckets) => array_keys($memorizerBuckets))->unique();

        $columns = $isDaily
            ? $this->dailyColumns($group, $calendar, $recordedKeys)
            : $this->monthlyColumns($from, $to, $recordedKeys);

        $students = $memorizers->map(function ($memorizer) use ($groupBuckets, $columns, $isDaily) {
            $memorizerBuckets = $groupBuckets[$memorizer->id];
            $totals = $this->sumTotals(collect($memorizerBuckets));

            $cells = collect($columns)->mapWithKeys(function (array $column) use ($memorizerBuckets, $isDaily) {
                $bucket = $memorizerBuckets[$column['key']] ?? null;

                return [$column['key'] => $isDaily ? $this->dailyStatus($bucket) : $bucket];
            })->all();

            return ['id' => $memorizer->id, 'name' => $memorizer->name, 'cells' => $cells] + $totals;
        })->values()->all();

        $columns = collect($columns)->map(fn (array $column) => $column + [
            'absent' => collect($students)->sum(fn (array $student) => $isDaily
                ? (int) in_array($student['cells'][$column['key']], [AttendanceStatus::ABSENT_JUSTIFIED, AttendanceStatus::ABSENT_UNJUSTIFIED], true)
                : ($student['cells'][$column['key']]['absent'] ?? 0)),
        ])->all();

        return [
            'id' => $group->id,
            'name' => $group->name,
            'teacher_id' => $group->teacher_id,
            'teacher_name' => $group->teacher?->name ?? 'بدون أستاذ',
            'days_label' => $group->arabic_days,
            'columns' => $columns,
            'sessions' => $recordedKeys->count(),
            'students' => $students,
            'totals' => $this->sumTotals(collect($students), count($students)),
        ];
    }

    private function dailyColumns(MemoGroup $group, Collection $calendar, Collection $recordedKeys): array
    {
        $daysWithRecords = $calendar->filter(fn (Carbon $date) => $recordedKeys->contains($date->toDateString()));
        $dates = filled($group->days) ? $group->workingDatesIn($calendar)->merge($daysWithRecords) : $daysWithRecords;

        return $dates
            ->unique(fn (Carbon $date) => $date->toDateString())
            ->sortBy(fn (Carbon $date) => $date->timestamp)
            ->map(fn (Carbon $date) => [
                'key' => $date->toDateString(),
                'label' => $date->format('j'),
                'sub' => $this->weekdayLabel($date),
                'month' => MonthlyPaymentsTracker::ARABIC_MONTHS[$date->month],
                'has_session' => $recordedKeys->contains($date->toDateString()),
            ])
            ->values()
            ->all();
    }

    private function monthlyColumns(Carbon $from, Carbon $to, Collection $recordedKeys): array
    {
        return collect(CarbonPeriod::create($from->copy()->startOfMonth(), '1 month', $to->copy()->startOfMonth()))
            ->map(fn ($month) => [
                'key' => $month->format('Y-m'),
                'label' => MonthlyPaymentsTracker::ARABIC_MONTHS[$month->month],
                'sub' => $month->format('Y'),
                'month' => MonthlyPaymentsTracker::ARABIC_MONTHS[$month->month],
                'has_session' => $recordedKeys->contains($month->format('Y-m')),
            ])
            ->values()
            ->all();
    }

    private function dailyStatus(?array $bucket): AttendanceStatus
    {
        return match (true) {
            $bucket === null => AttendanceStatus::UNMARKED,
            $bucket['absent'] === 0 => AttendanceStatus::PRESENT,
            $bucket['justified'] > 0 => AttendanceStatus::ABSENT_JUSTIFIED,
            default => AttendanceStatus::ABSENT_UNJUSTIFIED,
        };
    }

    /**
     * @param  Collection<int, array{records: int, absent: int, justified: int}>  $rows
     * @return array{students: int, records: int, present: int, absent: int, justified: int, unjustified: int, rate: float}
     */
    private function sumTotals(Collection $rows, int $students = 0): array
    {
        $records = (int) $rows->sum('records');
        $absent = (int) $rows->sum('absent');
        $justified = (int) $rows->sum('justified');

        return [
            'students' => $students,
            'records' => $records,
            'present' => $records - $absent,
            'absent' => $absent,
            'justified' => $justified,
            'unjustified' => $absent - $justified,
            'rate' => $records > 0 ? round($absent / $records * 100, 1) : 0.0,
        ];
    }

    private function sumGroupTotals(Collection $groupReports): array
    {
        return $this->sumTotals(
            $groupReports->pluck('totals'),
            $groupReports->sum(fn (array $group) => count($group['students'])),
        );
    }

    private function rankTeachers(Collection $groupReports): array
    {
        return $groupReports
            ->groupBy('teacher_name')
            ->map(fn (Collection $groups, string $teacher) => [
                'name' => $teacher,
                'groups' => $groups->count(),
            ] + $this->sumGroupTotals($groups))
            ->filter(fn (array $teacher) => $teacher['records'] > 0)
            ->sortByDesc('rate')
            ->values()
            ->all();
    }

    public function weekdayLabel(Carbon $date): string
    {
        return Days::from(strtolower($date->englishDayOfWeek))->getLabel();
    }

    private function formatDay(Carbon $date): string
    {
        return sprintf('%s %d %s %d', $this->weekdayLabel($date), $date->day, MonthlyPaymentsTracker::ARABIC_MONTHS[$date->month], $date->year);
    }

    private function formatRange(Carbon $from, Carbon $to): string
    {
        $months = MonthlyPaymentsTracker::ARABIC_MONTHS;

        if ($from->isSameMonth($to)) {
            return sprintf('%d – %d %s %d', $from->day, $to->day, $months[$from->month], $from->year);
        }

        return sprintf('%d %s %d – %d %s %d', $from->day, $months[$from->month], $from->year, $to->day, $months[$to->month], $to->year);
    }
}
