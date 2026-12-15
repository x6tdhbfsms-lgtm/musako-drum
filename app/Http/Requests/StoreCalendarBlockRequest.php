<?php

namespace App\Http\Requests;

use App\Enums\RegularScheduleOccurrenceStatus;
use App\Enums\UserRole;
use App\Models\CalendarBlock;
use App\Models\LessonSlot;
use App\Models\RegularScheduleOccurrence;
use App\Services\LessonOperatingHours;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreCalendarBlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'date_format:Y-m-d\\TH:i', 'after:now'],
            'ends_at' => ['required', 'date_format:Y-m-d\\TH:i', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('starts_at') || $validator->errors()->has('ends_at')) {
                return;
            }

            $start = CarbonImmutable::createFromFormat('!Y-m-d\\TH:i', $this->string('starts_at')->toString(), config('app.timezone'));
            $end = CarbonImmutable::createFromFormat('!Y-m-d\\TH:i', $this->string('ends_at')->toString(), config('app.timezone'));
            if (! $start->isSameDay($end) || ! LessonOperatingHours::allows($start, $end)) {
                $validator->errors()->add('starts_at', '予約不可の範囲は同じ日の営業時間内で選択してください。');

                return;
            }

            $overlaps = static fn ($query) => $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
            $reservedSlot = LessonSlot::query()->where($overlaps)->where(function ($query): void {
                $query->whereHas('reservationRequests', fn ($reservations) => $reservations->whereIn('status', ['pending', 'approved']))
                    ->orWhereHas('trialLessonRequests', fn ($requests) => $requests->whereIn('status', ['pending', 'approved']));
            })->exists();
            $confirmedRegular = RegularScheduleOccurrence::query()
                ->whereIn('status', [RegularScheduleOccurrenceStatus::Confirmed, RegularScheduleOccurrenceStatus::Conflict])
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
            $existingBlock = CalendarBlock::query()->where($overlaps)->exists();
            if ($reservedSlot || $confirmedRegular || $existingBlock) {
                $validator->errors()->add('starts_at', '予約済みレッスンまたは既存ブロックと重なるため選択できません。');
            }
        }];
    }
}
