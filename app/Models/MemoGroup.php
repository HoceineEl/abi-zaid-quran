<?php

namespace App\Models;

use App\Enums\Days;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class MemoGroup extends Model
{
    use HasFactory;

    protected $fillable = ['number', 'name', 'price', 'teacher_id', 'days'];

    protected $casts = [
        'days' => 'array',
    ];

    public function memorizers(): HasMany
    {
        return $this->hasMany(Memorizer::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function scopeOfTeacher(Builder $query, int $teacherId): Builder
    {
        return $query->where('teacher_id', $teacherId);
    }

    /**
     * Keep only the dates that fall on this group's working days (all dates when none are set).
     */
    public function workingDatesIn(Collection $dates): Collection
    {
        $workingDays = collect($this->days ?? [])
            ->filter()
            ->map(fn ($day) => strtolower((string) $day));

        if ($workingDays->isEmpty()) {
            return $dates->values();
        }

        return $dates
            ->filter(fn (Carbon $date) => $workingDays->contains(strtolower($date->englishDayOfWeek)))
            ->values();
    }

    public function getArabicDaysAttribute(): string
    {
        if (! $this->days) {
            return '';
        }

        $arabicDays = array_map(
            fn ($day) => Days::from($day)->getLabel(),
            $this->days
        );

        return implode(' و ', $arabicDays);
    }
}
