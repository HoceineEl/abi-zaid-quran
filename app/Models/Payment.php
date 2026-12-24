<?php

namespace App\Models;

use App\Enums\PaymentType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class Payment extends Model
{
    use HasFactory;

    protected $casts = [
        'payment_date' => 'date',
        'is_exempt' => 'boolean',
        'is_dropout' => 'boolean',
        'type' => PaymentType::class,
    ];

    protected $attributes = [
        'type' => PaymentType::MONTHLY->value,
    ];

    protected static function booted(): void
    {
        static::saving(function (Payment $payment): void {
            if ((float) $payment->amount > 0) {
                $payment->is_exempt = false;
                $payment->is_dropout = false;
            }
        });
        static::created(fn (Payment $payment) => $payment->memorizer?->clearPaymentCache());
        static::deleted(fn (Payment $payment) => $payment->memorizer?->clearPaymentCache());
    }

    public function scopeOfType(Builder $query, PaymentType $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeMonthly(Builder $query): Builder
    {
        return $query->ofType(PaymentType::MONTHLY);
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('is_exempt', false)->where('is_dropout', false);
    }

    public function scopeNotDropout(Builder $query): Builder
    {
        return $query->where('is_dropout', false);
    }

    /** @param  Collection<int, Payment>  $payments */
    public static function statusOf(Collection $payments): string
    {
        return match (true) {
            $payments->isEmpty() => 'unpaid',
            $payments->every->is_dropout => 'dropout',
            $payments->every(fn (Payment $payment): bool => $payment->is_exempt || $payment->is_dropout) => 'exempt',
            default => 'paid',
        };
    }

    public function amountLabel(): string
    {
        return match (static::statusOf(collect([$this]))) {
            'exempt' => 'معفى',
            'dropout' => 'انقطاع',
            default => rtrim(rtrim(number_format((float) $this->amount, 2), '0'), '.').' درهم',
        };
    }

    public function memorizer(): BelongsTo
    {
        return $this->belongsTo(Memorizer::class);
    }
}
