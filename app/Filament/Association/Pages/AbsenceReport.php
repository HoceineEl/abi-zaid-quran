<?php

namespace App\Filament\Association\Pages;

use App\Models\Attendance;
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
                        ->afterStateUpdated(fn (Set $set) => $set('group_id', null))
                        ->live(),
                    Select::make('group_id')
                        ->label('الحلقة')
                        ->placeholder('جميع الحلقات')
                        ->options(fn (Get $get) => app(AbsenceReportService::class)
                            ->groupsQuery(auth()->user(), filled($get('teacher_id')) ? (int) $get('teacher_id') : null)
                            ->pluck('name', 'id'))
                        ->searchable()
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
