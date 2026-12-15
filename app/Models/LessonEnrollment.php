<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use App\Enums\LessonType;
use App\Enums\PaymentMethod;
use App\Enums\PricingCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LessonEnrollment extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_profile_id', 'course_id', 'lesson_type', 'pricing_category', 'teacher_profile_id', 'venue_id', 'weekday', 'starts_at_time', 'regular_week_numbers',
        'monthly_lesson_limit', 'lesson_minutes', 'payment_method', 'status', 'starts_on', 'ends_on',
        'supersedes_lesson_enrollment_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'lesson_type' => LessonType::class,
            'pricing_category' => PricingCategory::class,
            'payment_method' => PaymentMethod::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'regular_week_numbers' => 'array',
        ];
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function teacherProfile(): BelongsTo
    {
        return $this->belongsTo(TeacherProfile::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function supersededEnrollment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_lesson_enrollment_id');
    }

    public function replacements(): HasMany
    {
        return $this->hasMany(self::class, 'supersedes_lesson_enrollment_id');
    }

    /** @return list<array{week:int,weekday:int}> */
    public function regularScheduleEntries(): array
    {
        $stored = $this->regular_week_numbers;
        $defaultWeeks = $this->monthly_lesson_limit === 2
            ? [1, 3]
            : ($this->monthly_lesson_limit ? range(1, min(4, (int) $this->monthly_lesson_limit)) : []);
        $entries = [];
        foreach (($stored ?: $defaultWeeks) as $item) {
            $week = is_array($item) ? (int) ($item['week'] ?? 0) : (int) $item;
            $weekday = is_array($item) ? (int) ($item['weekday'] ?? $this->weekday ?? -1) : (int) ($this->weekday ?? -1);
            if ($week >= 1 && $week <= 5 && $weekday >= 0 && $weekday <= 6) {
                $entries[] = ['week' => $week, 'weekday' => $weekday];
            }
        }

        return $entries;
    }

    public function regularScheduleLabel(): ?string
    {
        $entries = $this->regularScheduleEntries();
        if ($entries === [] || $this->lesson_type !== LessonType::Regular) {
            return null;
        }

        $weekdays = ['日', '月', '火', '水', '木', '金', '土'];

        return collect($entries)->groupBy('weekday')->map(
            fn ($items, $weekday) => collect($items)->map(fn ($item) => '第'.$item['week'])->implode('・').$weekdays[$weekday].'曜日',
        )->implode('、');
    }

    public function contractChangeRequests(): HasMany
    {
        return $this->hasMany(ContractChangeRequest::class);
    }

    public function regularScheduleBatches(): HasMany
    {
        return $this->hasMany(RegularScheduleBatch::class);
    }

    public function scopeActiveOn(Builder $query, mixed $date): Builder
    {
        return $query->where('status', EnrollmentStatus::Active)
            ->whereDate('starts_on', '<=', $date)
            ->where(fn (Builder $period) => $period->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date));
    }
}
