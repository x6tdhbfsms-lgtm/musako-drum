<?php

namespace App\Actions;

use App\Enums\AccountStatus;
use App\Models\LessonSlot;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PermanentlyDeleteWithdrawnStudent
{
    public function handle(StudentProfile $student): void
    {
        DB::transaction(function () use ($student): void {
            $student = StudentProfile::query()->lockForUpdate()->findOrFail($student->id);
            $user = User::query()->lockForUpdate()->findOrFail($student->user_id);

            if ($user->account_status !== AccountStatus::Withdrawn) {
                throw ValidationException::withMessages([
                    'student' => '在籍中・休止中の生徒は削除できません。先に退会処理をしてください。',
                ]);
            }

            $enrollmentIds = DB::table('lesson_enrollments')->where('student_profile_id', $student->id)->pluck('id');
            $batchIds = DB::table('regular_schedule_batches')->whereIn('lesson_enrollment_id', $enrollmentIds)->pluck('id');
            $occurrenceIds = DB::table('regular_schedule_occurrences')->where('student_profile_id', $student->id)->pluck('id');
            $studentLessonSlotIds = DB::table('reservation_requests')
                ->join('lesson_slots', 'lesson_slots.id', '=', 'reservation_requests.lesson_slot_id')
                ->where('reservation_requests.student_profile_id', $student->id)
                ->distinct()
                ->pluck('lesson_slots.id');

            DB::table('regular_schedule_audits')
                ->whereIn('regular_schedule_batch_id', $batchIds)
                ->orWhereIn('regular_schedule_occurrence_id', $occurrenceIds)
                ->delete();

            DB::table('transfer_requests')->where('student_profile_id', $student->id)->delete();
            DB::table('membership_status_requests')->where('student_profile_id', $student->id)->delete();
            DB::table('contract_change_requests')->where('student_profile_id', $student->id)->delete();
            DB::table('personal_information_change_requests')->where('student_profile_id', $student->id)->delete();
            DB::table('payment_method_change_requests')->where('student_profile_id', $student->id)->delete();
            DB::table('inquiries')->where('student_profile_id', $student->id)->delete();
            DB::table('regular_schedule_notification_deliveries')->where('student_profile_id', $student->id)->delete();

            $admissionTrialIds = DB::table('admission_applications')
                ->where('converted_student_profile_id', $student->id)
                ->whereNotNull('trial_lesson_request_id')
                ->pluck('trial_lesson_request_id');
            DB::table('admission_applications')->where('converted_student_profile_id', $student->id)->delete();
            DB::table('trial_lesson_requests')->whereIn('id', $admissionTrialIds)->delete();

            DB::table('regular_schedule_occurrences')->where('student_profile_id', $student->id)->delete();
            DB::table('regular_schedule_batches')->whereIn('lesson_enrollment_id', $enrollmentIds)->delete();

            $invoiceIds = DB::table('monthly_invoices')->where('student_profile_id', $student->id)->pluck('id');
            DB::table('payment_records')->whereIn('monthly_invoice_id', $invoiceIds)->delete();
            DB::table('monthly_invoices')->whereIn('id', $invoiceIds)->delete();

            DB::table('reservation_requests')->where('student_profile_id', $student->id)->delete();
            LessonSlot::query()
                ->whereIn('id', $studentLessonSlotIds)
                ->whereDoesntHave('reservationRequests')
                ->whereDoesntHave('trialLessonRequests')
                ->whereDoesntHave('requestedTransferRequests')
                ->delete();
            DB::table('lesson_enrollments')->where('student_profile_id', $student->id)->delete();

            if (DB::getSchemaBuilder()->hasTable('notifications')) {
                DB::table('notifications')
                    ->where('notifiable_type', User::class)
                    ->where('notifiable_id', $user->id)
                    ->delete();
            }
            if (DB::getSchemaBuilder()->hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $student->delete();
            $user->delete();
        }, 3);
    }
}
