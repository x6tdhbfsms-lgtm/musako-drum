<?php

namespace App\Actions;

use App\Enums\AccountStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LessonType;
use App\Enums\RegularScheduleOccurrenceStatus;
use App\Enums\ReservationStatus;
use App\Models\LessonEnrollment;
use App\Models\RegularScheduleOccurrence;
use App\Models\ReservationRequest;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WithdrawStudent
{
    public function __construct(private readonly ChangeRegularScheduleOccurrenceStatus $changeOccurrenceStatus) {}

    public function handle(StudentProfile $student, User $actor): void
    {
        DB::transaction(function () use ($student, $actor): void {
            $student = StudentProfile::query()->lockForUpdate()->findOrFail($student->id);
            $user = User::query()->lockForUpdate()->findOrFail($student->user_id);
            if ($user->account_status === AccountStatus::Withdrawn) {
                return;
            }

            $now = now();
            $enrollments = LessonEnrollment::query()
                ->where('student_profile_id', $student->id)
                ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Paused, EnrollmentStatus::Pending])
                ->lockForUpdate()
                ->get();

            $occurrences = RegularScheduleOccurrence::query()
                ->where('student_profile_id', $student->id)
                ->where('starts_at', '>=', $now)
                ->whereIn('status', [
                    RegularScheduleOccurrenceStatus::Draft,
                    RegularScheduleOccurrenceStatus::Conflict,
                    RegularScheduleOccurrenceStatus::Confirmed,
                ])
                ->orderBy('starts_at')
                ->lockForUpdate()
                ->get();

            foreach ($occurrences as $occurrence) {
                $status = $occurrence->status === RegularScheduleOccurrenceStatus::Confirmed
                    ? RegularScheduleOccurrenceStatus::Cancelled
                    : RegularScheduleOccurrenceStatus::Skipped;
                $this->changeOccurrenceStatus->handle($occurrence, $actor, $status, '生徒の退会処理');
            }

            $regularEnrollmentIds = $enrollments
                ->filter(fn (LessonEnrollment $enrollment): bool => $enrollment->lesson_type === LessonType::Regular)
                ->modelKeys();
            if ($regularEnrollmentIds !== []) {
                ReservationRequest::query()
                    ->whereIn('lesson_enrollment_id', $regularEnrollmentIds)
                    ->whereIn('status', [ReservationStatus::Pending, ReservationStatus::Approved])
                    ->whereHas('lessonSlot', fn ($slots) => $slots->where('starts_at', '>=', $now))
                    ->lockForUpdate()
                    ->get()
                    ->each(fn (ReservationRequest $reservation) => $reservation->update([
                        'status' => ReservationStatus::Cancelled,
                        'cancelled_at' => $now,
                        'cancellation_reason' => '生徒の退会処理',
                    ]));
            }

            foreach ($enrollments as $enrollment) {
                $enrollment->update([
                    'status' => EnrollmentStatus::Ended,
                    'ends_on' => today(config('app.timezone')),
                ]);
            }

            $user->update(['account_status' => AccountStatus::Withdrawn]);
        }, 3);
    }
}
