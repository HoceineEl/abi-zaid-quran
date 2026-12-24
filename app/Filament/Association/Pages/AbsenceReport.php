<?php

namespace App\Filament\Association\Pages;

use App\Models\Attendance;
use App\Models\Memorizer;
use App\Models\User;
use App\Services\AbsenceReportService;
use App\Services\AttendanceExcelExportService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;

class AbsenceReport extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static string $view = 'filament.association.pages.absence-report';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'absence-report';

    /** @var array<string, mixed> */
    public array $filters = [];

    private const AVAILABLE_FROM = '2026-11-24 13:00';

    public static function getNavigationLabel(): string
    {
        return 'تقارير الغياب';
    }

    public function getTitle(): string
    {
        return 'تقارير الغياب';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return now()->greaterThanOrEqualTo(self::AVAILABLE_FROM)
            && ($user?->hasAssociationAccess() || $user?->isTeacher());
    }

    public function mount(): void
    {
        $this->form->fill([
            'period' => 'month',
            'date' => today()->toDateString(),
            'month' => today()->format('Y-m'),
            'school_year' => AbsenceReportService::currentSchoolYear(),
            'from' => today()->startOfMonth()->toDateString(),
            'to' => today()->toDateString(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('filters')
            ->schema([
                ToggleButtons::make('period')
                    ->label('الفترة')
                    ->options(AbsenceReportService::PERIODS)
                    ->inline()
                    ->live(),
                Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                    DatePicker::make('date')
                        ->label(fn (Get $get) => $get('period') === 'week' ? 'يوم من الأسبوع' : 'اليوم')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->closeOnDateSelection()
                        ->visible(fn (Get $get) => in_array($get('period'), ['day', 'week'], true))
                        ->live(),
                    Select::make('month')
                        ->label('الشهر')
                        ->options(fn () => $this->monthOptions())
                        ->selectablePlaceholder(false)
                        ->visible(fn (Get $get) => $get('period') === 'month')
                        ->live(),
                    Select::make('school_year')
                        ->label('السنة الدراسية')
                        ->options(fn () => $this->schoolYearOptions())
                        ->selectablePlaceholder(false)
                        ->visible(fn (Get $get) => $get('period') === 'school_year')
                        ->live(),
                    DatePicker::make('from')
                        ->label('من')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->closeOnDateSelection()
                        ->visible(fn (Get $get) => $get('period') === 'custom')
                        ->live(),
                    DatePicker::make('to')
                        ->label('إلى')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->closeOnDateSelection()
                        ->visible(fn (Get $get) => $get('period') === 'custom')
                        ->live(),
                    Select::make('teacher_id')
                        ->label('الأستاذ')
                        ->placeholder('جميع الأساتذة')
                        ->options(fn () => User::whereHas('memoGroups')->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->hidden(fn () => auth()->user()->isTeacher())
                        ->afterStateUpdated(function (Set $set): void {
                            $set('group_id', null);
                            $set('memorizer_id', null);
                        })
                        ->live(),
                    Select::make('group_id')
                        ->label('الحلقة')
                        ->placeholder('جميع الحلقات')
                        ->options(fn (Get $get) => app(AbsenceReportService::class)
                            ->groupsQuery(auth()->user(), filled($get('teacher_id')) ? (int) $get('teacher_id') : null)
                            ->pluck('name', 'id'))
                        ->searchable()
                        ->afterStateUpdated(fn (Set $set) => $set('memorizer_id', null))
                        ->live(),
                    Select::make('memorizer_id')
                        ->label('الطالب')
                        ->placeholder('ابحث باسم الطالب')
                        ->searchPrompt('اكتب اسم الطالب أو رقم هاتفه')
                        ->noSearchResultsMessage('لا يوجد طالب بهذا الاسم في هذه الحلقات')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search, Get $get): array => $this->memorizersQuery($get('teacher_id'), $get('group_id'))
                            ->matching($search)
                            ->orderBy('name')
                            ->limit(30)
                            ->get()
                            ->mapWithKeys(fn (Memorizer $memorizer) => [$memorizer->id => $this->memorizerLabel($memorizer)])
                            ->all())
                        ->getOptionLabelUsing(fn ($value): ?string => ($memorizer = $this->memorizersQuery()->find($value))
                            ? $this->memorizerLabel($memorizer)
                            : null)
                        ->live(),
                ]),
            ]);
    }

    #[Computed]
    public function report(): array
    {
        return app(AbsenceReportService::class)->build($this->filters, auth()->user());
    }

    #[Computed]
    public function selectedGroup(): ?array
    {
        $groups = $this->report['groups'];

        return count($groups) === 1 ? $groups[0] : null;
    }

    /** @return array<int, array{key: string, label: string, records: int, absent: int, justified: int}> */
    #[Computed]
    public function studentMonths(): array
    {
        if (blank($this->filters['memorizer_id'] ?? null)) {
            return [];
        }

        $group = app(AbsenceReportService::class)->build([
            'period' => 'school_year',
            'school_year' => AbsenceReportService::schoolYearOf($this->report['from']),
            'memorizer_id' => $this->filters['memorizer_id'],
        ], auth()->user())['groups'][0] ?? null;

        return collect($group['columns'] ?? [])
            ->filter(fn (array $month) => $month['key'] <= today()->format('Y-m'))
            ->map(fn (array $month) => [
                'key' => $month['key'],
                'label' => $month['label'].' '.$month['sub'],
            ] + ($group['students'][0]['cells'][$month['key']] ?? ['records' => 0, 'absent' => 0, 'justified' => 0]))
            ->values()
            ->all();
    }

    public function showMonth(string $month): void
    {
        $this->filters['period'] = 'month';
        $this->filters['month'] = $month;
        unset($this->report, $this->selectedGroup, $this->studentMonths);
    }

    public function showGroup(int $groupId): void
    {
        $this->filters['group_id'] = $groupId;
        unset($this->report, $this->selectedGroup);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('نسخة للطباعة')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn () => route('reports.absences.print', array_filter($this->filters, 'filled')))
                ->openUrlInNewTab(),
            Action::make('excel')
                ->label('تنزيل ملف Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(function () {
                    if ($this->report['groups'] === []) {
                        Notification::make()->title('لا توجد حلقات فيها طلاب ضمن هذا الاختيار.')->warning()->send();

                        return null;
                    }

                    return app(AttendanceExcelExportService::class)->downloadAbsenceReport($this->report);
                }),
        ];
    }

    private function memorizersQuery(int|string|null $teacherId = null, int|string|null $groupId = null): Builder
    {
        return Memorizer::query()
            ->with('group:id,name')
            ->whereIn('memo_group_id', app(AbsenceReportService::class)
                ->groupsQuery(auth()->user(), filled($teacherId) ? (int) $teacherId : null)
                ->when(filled($groupId), fn (Builder $query) => $query->whereKey($groupId))
                ->select('id'));
    }

    private function memorizerLabel(Memorizer $memorizer): string
    {
        return $memorizer->name.' — '.$memorizer->group->name;
    }

    /** @return array<string, string> */
    private function monthOptions(): array
    {
        $first = Carbon::parse(Attendance::min('date') ?? today())->startOfMonth();

        return collect(CarbonPeriod::create($first, '1 month', today()->startOfMonth()))
            ->reverse()
            ->mapWithKeys(fn (Carbon $month) => [
                $month->format('Y-m') => MonthlyPaymentsTracker::ARABIC_MONTHS[$month->month].' '.$month->year,
            ])
            ->all();
    }

    /** @return array<int, string> */
    private function schoolYearOptions(): array
    {
        $firstYear = AbsenceReportService::schoolYearOf(Carbon::parse(Attendance::min('date') ?? today()));

        return collect(range(AbsenceReportService::currentSchoolYear(), $firstYear))
            ->mapWithKeys(fn (int $year) => [$year => $year.' – '.($year + 1)])
            ->all();
    }
}
