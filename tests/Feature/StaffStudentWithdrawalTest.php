<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LessonType;
use App\Enums\RegularScheduleBatchStatus;
use App\Enums\RegularScheduleOccurrenceStatus;
use App\Enums\ReservationStatus;
use App\Models\Course;
use App\Models\LessonEnrollment;
use App\Models\LessonSlot;
use App\Models\RegularScheduleAudit;
use App\Models\RegularScheduleBatch;
use App\Models\RegularScheduleOccurrence;
use App\Models\ReservationRequest;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Models\Venue;
use App\Services\RegularScheduleGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StaffStudentWithdrawalTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_withdrawal_cancels_future_regular_lessons_and_hides_them_from_calendar(): void
    {
        $this->travelTo('2026-09-01 10:00:00');
        $student = StudentProfile::factory()->create();
        $teacher = TeacherProfile::factory()->create();
        $venue = Venue::factory()->create();
        $course = Course::factory()->create();
        $enrollment = LessonEnrollment::factory()->create([
            'student_profile_id' => $student->id,
            'course_id' => $course->id,
            'lesson_type' => LessonType::Regular,
            'teacher_profile_id' => $teacher->id,
            'venue_id' => $venue->id,
            'weekday' => 5,
            'starts_at_time' => '14:00',
            'monthly_lesson_limit' => 1,
            'starts_on' => '2026-09-01',
        ]);
        $batch = RegularScheduleBatch::query()->create([
            'lesson_enrollment_id' => $enrollment->id,
            'entitlement_month' => '2026-10-01',
            'expected_count' => 2,
            'generated_count' => 2,
            'status' => RegularScheduleBatchStatus::Confirmed,
            'generated_at' => now(),
            'confirmed_at' => now(),
        ]);
        $slot = LessonSlot::factory()->create([
            'teacher_profile_id' => $teacher->id,
            'venue_id' => $venue->id,
            'course_id' => $course->id,
            'starts_at' => '2026-10-02 14:00:00',
            'ends_at' => '2026-10-02 15:00:00',
        ]);
        $occurrence = RegularScheduleOccurrence::query()->create([
            'regular_schedule_batch_id' => $batch->id,
            'lesson_enrollment_id' => $enrollment->id,
            'student_profile_id' => $student->id,
            'teacher_profile_id' => $teacher->id,
            'venue_id' => $venue->id,
            'course_id' => $course->id,
            'source_key' => '2026-10-02',
            'week_number' => 1,
            'starts_at' => '2026-10-02 14:00:00',
            'ends_at' => '2026-10-02 15:00:00',
            'lesson_entitlement_month' => '2026-10-01',
            'status' => RegularScheduleOccurrenceStatus::Confirmed,
            'confirmed_by_user_id' => $teacher->user_id,
            'confirmed_at' => now(),
        ]);
        $draftOccurrence = RegularScheduleOccurrence::query()->create([
            'regular_schedule_batch_id' => $batch->id,
            'lesson_enrollment_id' => $enrollment->id,
            'student_profile_id' => $student->id,
            'teacher_profile_id' => $teacher->id,
            'venue_id' => $venue->id,
            'course_id' => $course->id,
            'source_key' => '2026-10-09',
            'week_number' => 2,
            'starts_at' => '2026-10-09 14:00:00',
            'ends_at' => '2026-10-09 15:00:00',
            'lesson_entitlement_month' => '2026-10-01',
            'status' => RegularScheduleOccurrenceStatus::Draft,
        ]);
        $reservation = ReservationRequest::factory()->create([
            'student_profile_id' => $student->id,
            'lesson_slot_id' => $slot->id,
            'lesson_enrollment_id' => $enrollment->id,
            'regular_schedule_occurrence_id' => $occurrence->id,
            'status' => ReservationStatus::Approved,
            'lesson_entitlement_month' => '2026-10-01',
        ]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('staff.students.show', $student))->assertOk()->assertSee('退会処理');
        $this->get(route('staff.dashboard', ['view' => 'week', 'date' => '2026-10-02']))
            ->assertOk()
            ->assertSee($student->user->name);
        $this->patch(route('staff.students.withdraw', $student))->assertRedirect(route('staff.students.show', $student));

        $this->assertSame(AccountStatus::Withdrawn, $student->user->fresh()->account_status);
        $this->assertSame(EnrollmentStatus::Ended, $enrollment->fresh()->status);
        $this->assertSame('2026-09-01', $enrollment->fresh()->ends_on->toDateString());
        $this->assertSame(RegularScheduleOccurrenceStatus::Cancelled, $occurrence->fresh()->status);
        $this->assertSame(RegularScheduleOccurrenceStatus::Skipped, $draftOccurrence->fresh()->status);
        $this->assertSame(ReservationStatus::Cancelled, $reservation->fresh()->status);
        $this->assertNotNull($reservation->fresh()->cancelled_at);
        $this->assertSame(2, RegularScheduleAudit::query()->whereIn('action', ['cancelled', 'skipped'])->count());
        $this->assertSame(0, $batch->fresh()->generated_count);

        $this->get(route('staff.dashboard', ['view' => 'week', 'date' => '2026-10-02']))
            ->assertOk()
            ->assertDontSee($student->user->name);

        app(RegularScheduleGenerator::class)->generateMonth(CarbonImmutable::parse('2026-11-01'));
        $this->assertSame(2, RegularScheduleOccurrence::query()->where('student_profile_id', $student->id)->count());
    }

    public function test_teacher_cannot_withdraw_a_student(): void
    {
        $student = StudentProfile::factory()->create();
        $teacher = User::factory()->teacher()->create();

        $this->actingAs($teacher)->patch(route('staff.students.withdraw', $student))->assertForbidden();

        $this->assertSame(AccountStatus::Active, $student->user->fresh()->account_status);
    }
}
