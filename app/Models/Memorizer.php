<?php

namespace App\Models;

use App\Enums\PaymentType;
use App\Enums\SchoolLevel;
use App\Enums\WhatsAppMessageStatus;
use App\Filament\Association\Pages\MonthlyPaymentsTracker;
use App\Services\AbsenceReportService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class Memorizer extends Model
{
    use HasFactory;

    public const DEFAULT_PAYMENT_REMINDER_TEMPLATE = <<<'MSG'
السلام عليكم ورحمة الله وبركاته 🌿

نرجو أن تكونوا بخير وعافية.
نذكّركم بلطف بأن الواجب الشهري لـ *{student_name}* عن {months} لم يُؤدَّ بعد.

إن كنتم قد أدّيتموه فجزاكم الله خيرًا، ونعتذر عن الإزعاج.
شكرًا لحرصكم على تحفيظ أبنائكم كتاب الله، وبارك الله فيكم 🤍

إدارة جمعية ابن أبي زيد القيرواني
MSG;

    protected $fillable = [
        'name',
        'phone',
        'address',
        'birth_date',
        'sex',
        'school_level',
        'memorized_hizbs',
        'attended_summer_session',
        'city',
        'photo',
        'exempt',
        'notes',
        'memo_group_id',
        'teacher_id',
        'guardian_id',
        'round_id',
    ];

    protected $casts = [
        'school_level' => SchoolLevel::class,
        'memorized_hizbs' => 'integer',
        'attended_summer_session' => 'boolean',
    ];

    protected $appends = [
        'number',
    ];

    public function number(): Attribute
    {
        return Attribute::make(
            get: function () {
                $date = $this->created_at ?? now();

                return sprintf(
                    '%s%s%s%02d',
                    $date->format('y'),
                    $date->format('m'),
                    $date->format('d'),
                    $this->id
                );
            },
        );
    }

    public function scopeNotExempt(Builder $query): Builder
    {
        return $query->where('exempt', false);
    }

    public function scopeWithPhone(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('phone', '!=', '')
            ->orWhereHas('guardian', fn (Builder $query) => $query->where('phone', '!=', '')));
    }

    public function scopeWithoutPhone(Builder $query): Builder
    {
        return $query
            ->where(fn (Builder $query) => $query->whereNull('phone')->orWhere('phone', ''))
            ->where(fn (Builder $query) => $query
                ->whereDoesntHave('guardian')
                ->orWhereHas('guardian', fn (Builder $query) => $query->whereNull('phone')->orWhere('phone', '')));
    }

    public function scopeOrderByPhone(Builder $query, string $direction = 'asc'): Builder
    {
        $phone = "COALESCE(NULLIF(memorizers.phone, ''), (SELECT NULLIF(guardians.phone, '') FROM guardians WHERE guardians.id = memorizers.guardian_id))";
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        return $query
            ->orderByRaw("{$phone} IS NULL ".($direction === 'asc' ? 'desc' : 'asc'))
            ->orderByRaw("{$phone} {$direction}");
    }

    public function scopeWithoutGroup(Builder $query): Builder
    {
        return $query->whereNull('memo_group_id');
    }

    public function scopeMatching(Builder $query, string $term): Builder
    {
        $term = static::normalizeSearchTerm($term);

        if ($term === '') {
            return $query;
        }

        if (preg_match('#^[\d\s+().\-/]+$#', $term)) {
            return static::matchingNumber($query, $term);
        }

        foreach (preg_split('/\s+/u', static::foldArabic($term)) as $word) {
            $pattern = '%'.addcslashes($word, '\\%_').'%';
            $searchableName = static::foldedArabicColumn('name');

            $query->where(fn (Builder $query) => $query
                ->whereRaw("{$searchableName} LIKE ?", [$pattern])
                ->orWhereHas('guardian', fn (Builder $query) => $query->whereRaw("{$searchableName} LIKE ?", [$pattern])));
        }

        return $query;
    }

    protected static function matchingNumber(Builder $query, string $term): Builder
    {
        $digits = preg_replace('/\D/', '', $term);

        if ($birthDate = static::parseBirthDate($term)) {
            return $query->whereDate('birth_date', $birthDate);
        }

        if (strlen($digits) < 2) {
            return $query;
        }

        $isBirthYear = preg_match('/^(19|20)\d{2}$/', $term) === 1;

        return $query->where(fn (Builder $query) => $query
            ->when($isBirthYear, fn (Builder $query) => $query->orWhereYear('birth_date', $term))
            ->orWhere(fn (Builder $query) => static::wherePhoneMatches($query, 'phone', $term))
            ->orWhereHas('guardian', fn (Builder $query) => static::wherePhoneMatches($query, 'phone', $term)));
    }

    protected static function wherePhoneMatches(Builder $query, string $column, string $term): Builder
    {
        $digits = preg_replace('/\D/', '', $term);
        $normalized = "REPLACE(REPLACE(REPLACE(REPLACE({$column}, ' ', ''), '-', ''), '+', ''), '(', '')";

        if (! preg_match('/^[\s(]*(\+|0)/', $term) && ! str_starts_with($digits, '212')) {
            return $query->whereRaw("{$normalized} LIKE ?", ["%{$digits}%"]);
        }

        $national = preg_replace('/^(00212|212|0)/', '', $digits);

        return $query->whereRaw("({$normalized} LIKE ? OR {$normalized} LIKE ?)", ["212{$national}%", "0{$national}%"]);
    }

    protected static function normalizeSearchTerm(string $term): string
    {
        $term = strtr($term, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[\p{Mn}ـ]/u', '', $term)));
    }

    protected static function foldArabic(string $text): string
    {
        return strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ئ' => 'ي', 'ة' => 'ه', 'ؤ' => 'و']);
    }

    protected static function foldedArabicColumn(string $column): string
    {
        return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE({$column}, 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ٱ', 'ا'), 'ى', 'ي'), 'ئ', 'ي'), 'ة', 'ه'), 'ؤ', 'و')";
    }

    protected static function parseBirthDate(string $term): ?string
    {
        if (! preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $term, $matches)) {
            return null;
        }

        [, $day, $month, $year] = array_map('intval', $matches);

        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    public function scopeOfSex(Builder $query, string $sex): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereRelation('teacher', 'sex', $sex)
            ->orWhere(fn (Builder $query) => $query
                ->whereDoesntHave('teacher', fn (Builder $query) => $query->whereNotNull('sex'))
                ->where(fn (Builder $query) => $query
                    ->where('memorizers.sex', $sex)
                    ->when($sex === 'male', fn (Builder $query) => $query->orWhereNull('memorizers.sex')))));
    }

    public function scopeAttendedSummerSession(Builder $query, bool $attended = true): Builder
    {
        return $query->where('attended_summer_session', $attended);
    }

    public function scopeAgeBetween(Builder $query, ?int $minAge, ?int $maxAge): Builder
    {
        return $query
            ->whereNotNull('birth_date')
            ->when($minAge !== null, fn (Builder $q) => $q->whereDate('birth_date', '<=', now()->subYears($minAge)->toDateString()))
            ->when($maxAge !== null, fn (Builder $q) => $q->whereDate('birth_date', '>', now()->subYears($maxAge + 1)->toDateString()));
    }

    public function age(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->birth_date ? \Carbon\Carbon::parse($this->birth_date)->age : null,
        );
    }

    public function scopeUnpaidForMonth(Builder $query, int $year, int $month): Builder
    {
        return $query->whereDoesntHave('payments', fn ($q) => $q
            ->monthly()
            ->whereYear('payment_date', $year)
            ->whereMonth('payment_date', $month));
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function reminderLogs(): HasMany
    {
        return $this->hasMany(ReminderLog::class);
    }

    public function hasPaymentThisMonth(): Attribute
    {
        return Attribute::make(
            get: fn () => cache()->remember(
                $this->getPaymentCacheKey(),
                now()->endOfMonth(),
                fn () => $this->payments()->monthly()->notDropout()->whereYear('payment_date', now()->year)
                    ->whereMonth('payment_date', now()->month)
                    ->exists() || $this->exempt
            ),
        );
    }

    public function hasDropoutThisMonth(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => Payment::statusOf($this->payments->filter(
                fn (Payment $payment): bool => $payment->type === PaymentType::MONTHLY && $payment->payment_date->isCurrentMonth()
            )) === 'dropout',
        );
    }

    public function hasReminderThisMonth(): Attribute
    {
        return Attribute::make(
            get: fn () => cache()->remember(
                $this->getReminderCacheKey(),
                now()->endOfMonth(),
                fn () => $this->reminderLogs()->whereYear('created_at', now()->year)
                    ->whereMonth('created_at', now()->month)
                    ->exists()
            ),
        );
    }

    public function hasSentReminderThisMonth(): Attribute
    {
        return Attribute::make(
            get: fn () => cache()->remember(
                "memorizer:{$this->id}:has_sent_reminder:".now()->format('Y-m'),
                now()->addMinutes(5),
                fn () => WhatsAppMessageHistory::where('status', WhatsAppMessageStatus::SENT)
                    ->whereJsonContains('metadata->memorizer_id', $this->id)
                    ->whereJsonContains('metadata->payment_reminder', true)
                    ->whereYear('created_at', now()->year)
                    ->whereMonth('created_at', now()->month)
                    ->exists()
            ),
        );
    }

    public function getPaymentCacheKey(): string
    {
        return "memorizer:{$this->id}:has_payment:".now()->format('Y-m');
    }

    public function getReminderCacheKey(): string
    {
        return "memorizer:{$this->id}:has_reminder:".now()->format('Y-m');
    }

    public function clearPaymentCache(): void
    {
        cache()->forget($this->getPaymentCacheKey());
    }

    public function clearReminderCache(): void
    {
        cache()->forget($this->getReminderCacheKey());
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(MemoGroup::class, 'memo_group_id');
    }

    public function getPhotoUrlAttribute(): string
    {
        return $this->photo ? asset($this->photo) : ($this->sex == 'male' ? asset('images/default-boy.png') : asset('images/default-girl.png'));
    }

    public function presentToday(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->attendances()->whereDate('date', now()->toDateString())->whereNotNull('check_in_time')->exists(),
        );
    }

    public function absentToday(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->attendances()->whereDate('date', now()->toDateString())->whereNull('check_in_time')->exists(),
        );
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function teacher(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, MemoGroup::class, 'id', 'id', 'memo_group_id', 'teacher_id');
    }

    public function sex(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $this->group?->teacher?->sex ?? $value ?? 'male',
        );
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public static function paymentReminderTemplate(): string
    {
        return Setting::get(Setting::PAYMENT_REMINDER_TEMPLATE) ?: self::DEFAULT_PAYMENT_REMINDER_TEMPLATE;
    }

    /** @return array<int, Carbon> */
    public function unpaidMonthsThisSchoolYear(): array
    {
        return once(function (): array {
            if ($this->exempt) {
                return [];
            }

            $schoolYearStart = Carbon::create(AbsenceReportService::currentSchoolYear(), 9, 1);
            $from = $this->created_at?->copy()->startOfMonth()->max($schoolYearStart) ?? $schoolYearStart;

            $paidMonths = $this->payments()
                ->monthly()
                ->where('payment_date', '>=', $from)
                ->pluck('payment_date')
                ->map(fn ($date): string => Carbon::parse($date)->format('Y-m'))
                ->all();

            return collect(CarbonPeriod::create($from, '1 month', now()->startOfMonth()))
                ->reject(fn (Carbon $month): bool => in_array($month->format('Y-m'), $paidMonths, true))
                ->values()
                ->all();
        });
    }

    public function unpaidMonthsLabel(): ?string
    {
        $months = collect($this->unpaidMonthsThisSchoolYear())
            ->map(fn (Carbon $month): string => MonthlyPaymentsTracker::ARABIC_MONTHS[$month->month]);

        return match ($months->count()) {
            0 => null,
            1 => "شهر {$months->first()}",
            default => 'أشهر '.$months->join('، ', ' و'),
        };
    }

    public function renderPaymentReminder(string $template, string $monthsLabel): string
    {
        return str_replace(
            ['{student_name}', '{months}', '{month}', '{group_name}'],
            [$this->name, $monthsLabel, $monthsLabel, $this->group?->name ?? ''],
            $template,
        );
    }

    public function paymentReminderMessage(): ?string
    {
        $monthsLabel = $this->unpaidMonthsLabel();

        return $monthsLabel ? $this->renderPaymentReminder(self::paymentReminderTemplate(), $monthsLabel) : null;
    }

    public function getMessageToSend(string $messageType): string
    {
        $studentPrefix = $this->sex === 'male' ? 'الطالب' : 'الطالبة';
        $arabicDate = now()->translatedFormat('l j F Y');

        return match ($messageType) {
            'absence' => "السلام عليكم ورحمه الله وبركاته،\n".
                "تخبركم إدارة جمعية بن ابي زيد القيرواني أن {$studentPrefix}: {$this->name} قد تغيب عن حصة اليوم.\n".
                "لذلك المرجو منكم تبرير هذا الغياب\n".
                "كما نخبركم أنه عملا بالقانون الداخلي للجمعية فإن أربعة غيابات بدون مبرر في الشهر تعرض ابنكم/ ابنتكم للفصل.\n\n".
                "اسم {$studentPrefix}: {$this->name}\n".
                "التاريخ: {$arabicDate}",

            'trouble' => "السلام عليكم ورحمه الله وبركاته،\n".
                "تخبركم إدارة جمعية بن ابي زيد القيرواني أن ابنكم قد سجلت عليه حاله شغب في الحلقة اليوم.\n".
                "وكما لا يخفى عليكم فان الشغب يؤثر سلبا على حلقة القرآن.\n".
                "لذلك و عملا بالقانون الداخلي للجمعية فإن كل طالب توصل بثلاثة إنذارات بالشغب يعرض نفسه للفصل من الجمعية في المرة الرابعة.\n\n".
                "اسم {$studentPrefix}: {$this->name}\n".
                "التاريخ: {$arabicDate}",

            'no_memorization' => "السلام عليكم ورحمه الله وبركاته،\n".
                "تخبركم إداره جمعيه بن ابي زيد القرواني أن ابنكم قد سجلت عليه تكرار عدم الحفظ\n".
                "وكما لا يخفى عليكم فإن تكرار عدم الحفظ يؤثر سلبا على مردودية الطالب في الحلقة.\n".
                "لذلك نهيب بكم مراقبة دفتر التواصل الخاص بابنكم و الحرص على برمجة أوقات للحفظ في البيت.\n".
                "لذلك و عملا بالقانون الداخلي للجمعية فإن تكرار عدم الحفظ يعرض الطالب للفصل من الجمعية.\n\n".
                "اسم {$studentPrefix}: {$this->name}\n".
                "التاريخ: {$arabicDate}",

            'late' => "السلام عليكم ورحمه الله وبركاته،\n".
                "تخبركم إدارة جمعية بن ابي زيد القيرواني أن {$studentPrefix}: {$this->name} قد تأخر عن حصة اليوم.\n".
                "نرجو منكم الحرص على الحضور في الوقت المحدد حيث أن التأخر المتكرر يؤثر سلبا على سير الحصة.\n".
                "كما نذكركم أن التأخر المتكرر قد يعرض {$studentPrefix} للإجراءات التأديبية وفقا للقانون الداخلي للجمعية.\n\n".
                "اسم {$studentPrefix}: {$this->name}\n".
                "التاريخ: {$arabicDate}",

            default => ''
        };
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    protected function displayPhone(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->phone ?: $this->guardian?->phone,
        );
    }

    public function todayScore(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->attendances()->whereDate('date', now()->toDateString())->first()?->score,
        );
    }

    public function todayAttendance(): HasOne
    {
        return $this->hasOne(Attendance::class)->whereDate('date', now()->toDateString());
    }

    public function attendancesWithTroubles(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->attendances()->where(function ($query) {
                $query->where('notes', '!=', null)
                    ->orWhere('notes', '!=', [])
                    ->orWhere('custom_note', '!=', null);
            })->get(),
        );
    }

    public function hasTroubles(): HasMany
    {
        return $this->hasMany(Attendance::class)->where(function ($query) {
            $query->where('notes', '!=', null)
                ->orWhere('notes', '!=', [])
                ->orWhere('custom_note', '!=', null);
        });
    }

    public function troubles(): Attribute
    {
        return Attribute::make(
            get: function () {
                $troubles = [];
                foreach ($this->attendances as $attendance) {
                    if ($attendance->notes) {
                        $troubles = array_merge($troubles, $attendance->notes);
                    }
                }

                return array_unique($troubles);
            }
        );
    }
}
