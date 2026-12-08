<?php

namespace App\Filament\Association\Actions;

use App\Models\Memorizer;
use App\Models\WhatsAppSession;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;

class SendPaymentReminderAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'send_payment_reminder';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->tooltip('تذكير بالأداء عبر واتساب')
            ->iconButton()
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->color('success')
            ->hidden(fn (Memorizer $record): bool => ! ($record->phone || $record->guardian?->phone) || ! $record->unpaidMonthsLabel())
            ->modalHeading(fn (Memorizer $record): string => "تذكير {$record->name} بالأداء")
            ->modalDescription('ستُرسَل الرسالة عبر واتساب الجمعية، ويمكنك تعديلها قبل الإرسال.')
            ->modalSubmitActionLabel('إرسال')
            ->modalWidth('xl')
            ->fillForm(fn (Memorizer $record): array => ['message' => $record->paymentReminderMessage()])
            ->form([
                Textarea::make('message')
                    ->hiddenLabel()
                    ->rows(10)
                    ->required(),
            ])
            ->action(fn (Memorizer $record, array $data) => self::send($record, $data['message']));
    }

    protected static function send(Memorizer $record, string $message): void
    {
        $session = WhatsAppSession::getUserSession(auth()->id());

        if (! $session || ! $session->isConnected()) {
            Notification::make()
                ->title('جلسة واتساب غير متصلة')
                ->body('يرجى الاتصال بواتساب أولًا من صفحة إدارة الجلسة قبل إرسال التذكير.')
                ->danger()
                ->send();

            return;
        }

        $record->loadMissing(['group:id,name', 'guardian:id,phone']);

        [$queued] = SendPaymentRemindersAction::queueRemindersFor(
            collect([$record]),
            $session,
            $message,
            $record->unpaidMonthsLabel() ?? '',
            now()->year,
            now()->month,
        );

        if (! $queued) {
            Notification::make()->title('لا يوجد رقم هاتف لهذا الطالب')->warning()->send();

            return;
        }

        Notification::make()->title('تمت جدولة التذكير للإرسال عبر واتساب')->success()->send();
    }
}
