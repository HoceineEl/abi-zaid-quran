<?php

namespace App\Filament\Association\Pages;

use App\Models\Memorizer;
use App\Models\Setting;
use Filament\Actions\Action;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class Settings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string $view = 'filament.association.pages.settings';

    protected static ?int $navigationSort = 100;

    protected static ?string $slug = 'settings';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function getNavigationLabel(): string
    {
        return 'الإعدادات';
    }

    public function getTitle(): string
    {
        return 'الإعدادات';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAssociationAccess() ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'payment_reminder_template' => Memorizer::paymentReminderTemplate(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('رسالة التذكير بالأداء عبر واتساب')
                    ->description('تُستعمل هذه الرسالة في تذكيرات الأداء المرسلة عبر واتساب الجمعية، لطالب واحد أو لعدة طلاب، ويمكنك تعديلها قبل كل إرسال.')
                    ->schema([
                        Textarea::make('payment_reminder_template')
                            ->hiddenLabel()
                            ->rows(12)
                            ->required()
                            ->helperText('يمكنك استعمال: {student_name} لاسم الطالب، و{months} للأشهر غير المؤدّاة، و{group_name} لاسم المجموعة.')
                            ->hintAction(
                                FormAction::make('restore_default')
                                    ->label('استرجاع الرسالة الافتراضية')
                                    ->icon('heroicon-o-arrow-path')
                                    ->action(fn (Set $set) => $set('payment_reminder_template', Memorizer::DEFAULT_PAYMENT_REMINDER_TEMPLATE)),
                            ),
                    ]),
            ]);
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('حفظ')
                ->submit('save'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        Setting::set(Setting::PAYMENT_REMINDER_TEMPLATE, $data['payment_reminder_template']);

        Notification::make()
            ->title('تم حفظ الإعدادات')
            ->success()
            ->send();
    }
}
