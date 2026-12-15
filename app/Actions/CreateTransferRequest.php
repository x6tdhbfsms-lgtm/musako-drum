<?php

namespace App\Actions;

use App\Enums\ApplicationStatus;
use App\Enums\LessonSlotStatus;
use App\Enums\ReservationStatus;
use App\Models\CalendarBlock;
use App\Models\LessonSlot;
use App\Models\ReservationRequest;
use App\Models\StudentProfile;
use App\Models\TransferRequest;
use App\Services\MusakoNotificationService;
use App\Services\TeacherBookingAvailability;
use App\Services\TransferTermsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateTransferRequest
{
    public function __construct(
        private readonly MusakoNotificationService $notifications,
        private readonly TeacherBookingAvailability $availability,
        private readonly TransferTermsService $terms,
    ) {}

    public function handle(
        StudentProfile $studentProfile,
        ReservationRequest $originalReservation,
        ?int $requestedLessonSlotId,
        ?string $reason,
        ?string $studentNote,
        bool $specialHandling = false,
        array $requestedLessonSlotIds = [],
    ): TransferRequest {
        $transferRequest = DB::transaction(function () use ($studentProfile, $originalReservation, $requestedLessonSlotId, $reason, $studentNote, $specialHandling, $requestedLessonSlotIds): TransferRequest {
            StudentProfile::query()->lockForUpdate()->findOrFail($studentProfile->id);
            $lockedReservation = ReservationRequest::query()
                ->with('lessonSlot')
                ->lockForUpdate()
                ->findOrFail($originalReservation->id);
            $requestedSlot = $requestedLessonSlotId === null ? null : LessonSlot::query()->lockForUpdate()->findOrFail($requestedLessonSlotId);
            foreach (array_unique($requestedLessonSlotIds) as $requestedId) {
                $candidate = LessonSlot::query()->lockForUpdate()->findOrFail($requestedId);
                if (CalendarBlock::blocksSlot($candidate)) {
                    throw ValidationException::withMessages(['requested_lesson_slot_ids' => '選択した振替先の時間は予約不可に設定されています。']);
                }
            }
            $this->assertCanRequest($studentProfile, $lockedReservation, $requestedSlot, $reason, $specialHandling);

            $submittedAt = CarbonImmutable::now(config('app.timezone'));
            $transferRequest = TransferRequest::create([
                'student_profile_id' => $studentProfile->id,
                'original_reservation_request_id' => $lockedReservation->id,
                'requested_lesson_slot_id' => $requestedSlot?->id,
                'requested_lesson_slot_ids' => array_values(array_unique($requestedLessonSlotIds ?: ($requestedSlot === null ? [] : [$requestedSlot->id]))),
                'status' => ApplicationStatus::Pending,
                'reason' => $specialHandling ? '【特例希望・講師確認必要】'.$reason : $reason,
                'student_note' => $studentNote,
                'requested_at' => $submittedAt,
            ]);

            $termsSnapshot = $this->terms->quote($transferRequest, $submittedAt);
            $termsSnapshot['basis'] = 'request_submission';
            $transferRequest->update(['terms_snapshot' => $termsSnapshot]);

            return $transferRequest->refresh();
        }, 3);

        $this->notifications->transferSubmitted($transferRequest);

        return $transferRequest;
    }

    public function assertCanRequest(
        StudentProfile $studentProfile,
        ReservationRequest $originalReservation,
        ?LessonSlot $requestedSlot,
        ?string $reason,
        bool $specialHandling = false,
    ): void {
        if ($originalReservation->student_profile_id !== $studentProfile->id
            || $originalReservation->status !== ReservationStatus::Approved) {
            throw ValidationException::withMessages(['reservation' => '承認済みのご自身の予約だけ振替申請できます。予約がキャンセル済みの場合は申請できません。']);
        }

        $this->terms->assertEligible($originalReservation, $requestedSlot ?? $originalReservation->lessonSlot, 'reservation');

        $now = CarbonImmutable::now(config('app.timezone'));
        if ($specialHandling && trim($reason ?? '') === '') {
            throw ValidationException::withMessages(['reason' => '特例を希望する場合は理由を入力してください。']);
        }
        if (! $specialHandling && $now->greaterThanOrEqualTo($originalReservation->transferRequestDeadline())) {
            throw ValidationException::withMessages(['reservation' => '振替申請期限（前日12:00）を過ぎています。期限後の振替は申請できません。']);
        }

        if ($requestedSlot !== null) {
            if (CalendarBlock::blocksSlot($requestedSlot)) {
                throw ValidationException::withMessages(['requested_lesson_slot_id' => '選択した枠は予約不可に設定されています。']);
            }
            if ($requestedSlot->id === $originalReservation->lesson_slot_id) {
                throw ValidationException::withMessages(['requested_lesson_slot_id' => '元の予約とは別の枠を選択してください。']);
            }

            if ($requestedSlot->status !== LessonSlotStatus::Open || ! $requestedSlot->starts_at->isFuture() || ! $requestedSlot->booking_audience->acceptsRegular()) {
                throw ValidationException::withMessages(['requested_lesson_slot_id' => '選択した枠は現在予約できません。空き枠を選び直してください。']);
            }

            if ($requestedSlot->exists) {
                $this->availability->assertAvailable($requestedSlot, 'requested_lesson_slot_id', $originalReservation->id);
                if ($requestedSlot->reservationRequests()->where('status', ReservationStatus::Approved)->count() >= $requestedSlot->capacity) {
                    throw ValidationException::withMessages(['requested_lesson_slot_id' => '選択した枠は満席です。空き枠を選び直してください。']);
                }

                if ($studentProfile->reservationRequests()->where('lesson_slot_id', $requestedSlot->id)->exists()) {
                    throw ValidationException::withMessages(['requested_lesson_slot_id' => '選択した枠にはすでに予約履歴があります。']);
                }
            }
        }

        if ($originalReservation->transferRequests()->where('status', ApplicationStatus::Pending)->exists()) {
            throw ValidationException::withMessages(['reservation' => 'この予約には承認待ちの振替申請があります。']);
        }
    }
}
