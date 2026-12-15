<?php

namespace Tests\Feature;

use App\Enums\AdmissionApplicationStatus;
use App\Enums\LessonType;
use App\Enums\PriceRateKind;
use App\Enums\PricingCategory;
use App\Enums\TrialLessonStatus;
use App\Models\AdmissionApplication;
use App\Models\Course;
use App\Models\LessonSlot;
use App\Models\PriceRate;
use App\Models\RegularScheduleOccurrence;
use App\Models\ReservationRequest;
use App\Models\TeacherProfile;
use App\Models\TrialLessonRequest;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\AdmissionApplicationNotification;
use App\Notifications\InitialPasswordSetupNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdmissionApplicationFlowTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_registration_automatically_assigns_mogi_without_a_teacher_selector(): void
    {
        TeacherProfile::factory()->create(['display_name' => '別の試験講師']);
        $teacher = TeacherProfile::factory()->create(['display_name' => '茂木']);
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('staff.admission-applications.create'))->assertOk()
            ->assertSee('<input type="hidden" name="teacher_profile_id" value="'.$teacher->id.'">', false)
            ->assertDontSee('<select name="teacher_profile_id"', false);
    }

    #[TestWith(['2026-10-01'])]
    #[TestWith(['2026-11-01'])]
    public function test_approval_confirms_lessons_through_two_months_ahead(string $startsOn): void
    {
        Notification::fake();
        PriceRate::factory()->create(['kind' => PriceRateKind::StudioPerLesson, 'pricing_category' => null, 'monthly_lesson_count' => null, 'amount' => 1610, 'effective_from' => '2026-01-01']);
        $this->travelTo(now()->setDate(2026, 10, 22)->setTime(10, 0));
        $admin = User::factory()->admin()->create();
        $application = AdmissionApplication::factory()->create(['preferred_start_date' => $startsOn, 'weekday' => 0, 'starts_at_time' => '12:00:00', 'monthly_lesson_count' => 2]);
        $this->actingAs($admin)->patch(route('staff.admission-applications.update', $application), ['status' => 'approved'])->assertSessionHas('success');
        $studentId = $application->fresh()->converted_student_profile_id;
        $dates = RegularScheduleOccurrence::where('student_profile_id', $studentId)->orderBy('starts_at')->get();
        $this->assertSame(['2026-11-01 12:00', '2026-11-15 12:00', '2026-12-06 12:00', '2026-12-20 12:00'], $dates->map(fn ($row) => $row->starts_at->format('Y-m-d H:i'))->all());
        $this->assertTrue($dates->every(fn ($row) => $row->status->value === 'confirmed'));
        $this->assertSame(4, ReservationRequest::where('student_profile_id', $studentId)->where('status', 'approved')->count());
        $this->patch(route('staff.admission-applications.update', $application), ['status' => 'approved'])->assertSessionHasErrors('status');
        $this->assertSame(4, RegularScheduleOccurrence::where('student_profile_id', $studentId)->count());
    }

    public function test_conflicting_admission_returns_error_without_partial_student_or_reservations(): void
    {
        Notification::fake();
        $this->travelTo('2026-10-25 10:00:00');
        $admin = User::factory()->admin()->create();
        $application = AdmissionApplication::factory()->create(['preferred_start_date' => '2026-11-01', 'weekday' => 0, 'starts_at_time' => '12:00:00']);
        LessonSlot::factory()->create([
            'teacher_profile_id' => $application->teacher_profile_id,
            'venue_id' => $application->venue_id,
            'starts_at' => '2026-11-01 12:00:00',
            'ends_at' => '2026-11-01 13:00:00',
        ]);
        $this->actingAs($admin)->patch(route('staff.admission-applications.update', $application), ['status' => 'approved'])
            ->assertSessionHasErrors('occurrences');
        $this->assertSame(AdmissionApplicationStatus::Pending, $application->fresh()->status);
        $this->assertDatabaseMissing('users', ['email' => $application->email_normalized]);
        $this->assertDatabaseCount('regular_schedule_occurrences', 0);
        $this->assertDatabaseCount('reservation_requests', 0);
        Notification::assertNothingSent();
    }

    public function test_completed_trial_can_open_and_submit_admission_application(): void
    {
        Notification::fake();
        $token = 'admission-access-token';
        $trial = TrialLessonRequest::factory()->create([
            'status' => TrialLessonStatus::Completed,
            'completed_at' => now(),
            'active_slot_key' => null,
            'access_token_hash' => hash('sha256', $token),
        ]);

        $this->get(route('admissions.create', [$trial->public_reference, 'wrong']))->assertNotFound();
        $this->get(route('admissions.create', [$trial->public_reference, $token]))->assertOk()->assertSee('入会申込み');

        $response = $this->post(route('admissions.store', [$trial->public_reference, $token]), $this->validPayload($trial));

        $application = AdmissionApplication::query()->sole();
        $response->assertRedirectToRoute('admissions.complete', $application->public_reference);
        $this->assertSame(AdmissionApplicationStatus::Pending, $application->status);
        $this->assertDatabaseCount('student_profiles', 0);
        Notification::assertNotSentTo(new AnonymousNotifiable, AdmissionApplicationNotification::class);
    }

    public function test_admission_form_rejects_duplicate_and_sensitive_submission(): void
    {
        $token = 'admission-access-token';
        $trial = TrialLessonRequest::factory()->create(['status' => TrialLessonStatus::Completed, 'active_slot_key' => null, 'access_token_hash' => hash('sha256', $token)]);

        $this->post(route('admissions.store', [$trial->public_reference, $token]), [
            ...$this->validPayload($trial),
            'notes' => '口座番号を送ります',
        ])->assertSessionHasErrors('notes');
        $this->post(route('admissions.store', [$trial->public_reference, $token]), $this->validPayload($trial))->assertRedirect();
        $this->post(route('admissions.store', [$trial->public_reference, $token]), $this->validPayload($trial))->assertSessionHasErrors('login_name');

        $this->assertDatabaseCount('admission_applications', 1);
    }

    public function test_admin_approval_creates_student_account_and_regular_enrollment_with_password_setup(): void
    {
        PriceRate::factory()->create(['kind' => PriceRateKind::StudioPerLesson, 'pricing_category' => null, 'monthly_lesson_count' => null, 'amount' => 1610, 'effective_from' => '2026-01-01']);

        Notification::fake();
        $admin = User::factory()->admin()->create();
        $application = AdmissionApplication::factory()->create([
            'lesson_type' => LessonType::Regular,
            'pricing_category' => PricingCategory::Standard,
            'monthly_lesson_count' => 4,
            'weekday' => 3,
            'starts_at_time' => '18:00:00',
        ]);

        $this->actingAs($admin)->patch(route('staff.admission-applications.update', $application), [
            'status' => 'approved',
            'pricing_category' => PricingCategory::Junior->value,
        ])->assertSessionHas('success');

        $application->refresh();
        $this->assertSame(AdmissionApplicationStatus::Approved, $application->status);
        $this->assertModelExists($application->convertedUser);
        $this->assertModelExists($application->convertedStudentProfile);
        $this->assertModelExists($application->convertedLessonEnrollment);
        $this->assertSame(PricingCategory::Junior, $application->convertedLessonEnrollment->pricing_category);
        $this->assertSame(4, $application->convertedLessonEnrollment->monthly_lesson_limit);
        $this->assertSame(3, $application->convertedLessonEnrollment->weekday);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertNotNull($application->convertedUser->login_name);
        Notification::assertNotSentTo(new AnonymousNotifiable, InitialPasswordSetupNotification::class);
    }

    public function test_flex_approval_creates_enrollment_without_fixed_schedule(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $application = AdmissionApplication::factory()->create(['lesson_type' => LessonType::Flex, 'weekday' => null, 'starts_at_time' => null]);

        $this->actingAs($admin)->patch(route('staff.admission-applications.update', $application), ['status' => 'approved'])->assertSessionHas('success');

        $enrollment = $application->refresh()->convertedLessonEnrollment;
        $this->assertSame(LessonType::Flex, $enrollment->lesson_type);
        $this->assertNull($enrollment->weekday);
        $this->assertNull($enrollment->starts_at_time);
        $this->assertDatabaseMissing('regular_schedule_batches', ['lesson_enrollment_id' => $enrollment->id]);
    }

    public function test_existing_email_stops_conversion_and_teacher_cannot_approve(): void
    {
        $application = AdmissionApplication::factory()->create(['email' => 'Existing@Example.test', 'email_normalized' => 'existing@example.test']);
        User::factory()->create(['email' => 'existing@example.test']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->patch(route('staff.admission-applications.update', $application), ['status' => 'approved'])->assertSessionHasErrors('email');
        $this->assertNull($application->refresh()->converted_user_id);

        $teacher = TeacherProfile::factory()->create();
        $this->actingAs($teacher->user)->patch(route('staff.admission-applications.update', $application), ['status' => 'approved'])->assertForbidden();
    }

    public function test_admin_can_reject_and_teacher_can_view_without_processing(): void
    {
        Notification::fake();
        $application = AdmissionApplication::factory()->create();
        $teacher = TeacherProfile::factory()->create();

        $this->actingAs($teacher->user)->get(route('staff.admission-applications.show', $application))->assertOk();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->patch(route('staff.admission-applications.update', $application), ['status' => 'rejected', 'rejection_reason' => '受入調整が必要'])->assertSessionHas('success');

        $this->assertSame(AdmissionApplicationStatus::Rejected, $application->refresh()->status);
        $this->assertSame('受入調整が必要', $application->rejection_reason);
        Notification::assertNotSentTo(new AnonymousNotifiable, AdmissionApplicationNotification::class);
    }

    public function test_staff_password_link_is_single_use(): void
    {
        $user = User::factory()->admin()->unverified()->create(['email' => 'staff-reset@example.test']);
        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Secure-password-2026!',
            'password_confirmation' => 'Secure-password-2026!',
        ])->assertRedirectToRoute('login');

        $this->assertTrue(Hash::check('Secure-password-2026!', $user->refresh()->password));
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Another-password-2026!',
            'password_confirmation' => 'Another-password-2026!',
        ])->assertSessionHasErrors('email');
    }

    public function test_admin_direct_registration_creates_account_and_contract_without_trial_link(): void
    {
        Notification::fake();
        $this->seed();
        $admin = User::factory()->admin()->create();
        $payload = $this->validPayload(TrialLessonRequest::factory()->create());
        $payload['course_id'] = Course::where('code', 'INDIVIDUAL-60')->sole()->id;
        $payload['venue_id'] = Venue::where('code', 'MUSAKO')->sole()->id;
        unset($payload['login_name']);
        unset($payload['address'], $payload['postal_code']);
        $payload['regular_week_pattern'] = '2,4';
        $this->actingAs($admin)->get(route('staff.admission-applications.create'))->assertOk()->assertSee('新規生徒登録');
        foreach (['1', '2,2', '2,5'] as $invalidPattern) {
            $this->post(route('staff.admission-applications.store'), [...$payload, 'regular_week_pattern' => $invalidPattern])->assertSessionHasErrors('regular_week_pattern');
        }
        $this->assertDatabaseCount('admission_applications', 0);
        $response = $this->post(route('staff.admission-applications.store'), $payload)->assertSessionHasNoErrors();
        $application = AdmissionApplication::sole();
        $this->assertNull($application->trial_lesson_request_id);
        $this->assertSame(AdmissionApplicationStatus::Approved, $application->status);
        $this->assertSame('student001', $application->convertedUser->login_name);
        $this->assertNull($application->convertedUser->email);
        $this->assertSame(2, (int) $application->convertedLessonEnrollment->monthly_lesson_limit);
        $this->assertSame([2, 4], $application->convertedLessonEnrollment->regular_week_numbers);
        $this->assertSame([2, 4], RegularScheduleOccurrence::where('lesson_enrollment_id', $application->converted_lesson_enrollment_id)->orderBy('week_number')->pluck('week_number')->unique()->values()->all());
        $response->assertRedirectToRoute('staff.students.show', $application->converted_student_profile_id);
        Notification::assertNotSentTo(new AnonymousNotifiable, InitialPasswordSetupNotification::class);
        $this->assertDatabaseCount('admission_applications', 1);
    }

    public function test_admin_can_register_four_lessons_with_different_weekdays(): void
    {
        $this->travelTo('2026-12-15 10:00:00');
        $this->seed();
        $admin = User::factory()->admin()->create();
        $payload = $this->validPayload(TrialLessonRequest::factory()->create());
        $payload['course_id'] = Course::where('code', 'INDIVIDUAL-60')->sole()->id;
        $payload['venue_id'] = Venue::where('code', 'MUSAKO')->sole()->id;
        unset($payload['login_name'], $payload['address'], $payload['postal_code']);
        $payload['monthly_lesson_count'] = 4;
        $payload['regular_week_pattern'] = '1:5,2:1,3:5,4:1';
        $payload['weekday'] = 5;

        $this->actingAs($admin)
            ->post(route('staff.admission-applications.store'), $payload)
            ->assertSessionHasNoErrors();

        $enrollment = AdmissionApplication::sole()->convertedLessonEnrollment;
        $this->assertSame([
            ['week' => 1, 'weekday' => 5],
            ['week' => 2, 'weekday' => 1],
            ['week' => 3, 'weekday' => 5],
            ['week' => 4, 'weekday' => 1],
        ], $enrollment->regular_week_numbers);
        $this->assertSame('第1・第3金曜日、第2・第4月曜日', $enrollment->regularScheduleLabel());
        $this->assertSame([1, 11, 15, 25], RegularScheduleOccurrence::query()
            ->where('lesson_enrollment_id', $enrollment->id)
            ->whereDate('lesson_entitlement_month', '2027-01-01')
            ->orderBy('week_number')
            ->get()->map(fn ($occurrence) => $occurrence->starts_at->day)->all());
    }

    public function test_direct_registration_required_fields_have_japanese_labels(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('staff.admission-applications.store'), [])
            ->assertSessionHasErrors([
                'teacher_profile_id' => '講師を入力・選択してください。',
                'venue_id' => '会場を入力・選択してください。',
                'name' => '氏名を入力・選択してください。',
            ]);
    }

    public function test_non_admin_cannot_directly_register_students(): void
    {
        foreach ([User::factory()->create(), TeacherProfile::factory()->create()->user] as $user) {
            $this->actingAs($user)->get(route('staff.admission-applications.create'))->assertForbidden();
            $this->post(route('staff.admission-applications.store'), [])->assertForbidden();
        }
    }

    public function test_direct_registration_rejects_course_duration_venue_and_junior_mismatch(): void
    {
        Notification::fake();
        $this->seed();
        $payload = $this->validPayload(TrialLessonRequest::factory()->create());
        $payload['course_id'] = Course::where('code', 'DEMO-ELECTRONIC-30')->sole()->id;
        $payload['venue_id'] = Venue::where('code', 'MUSAKO')->sole()->id;
        $payload['pricing_category'] = 'junior';
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('staff.admission-applications.store'), $payload)
            ->assertSessionHasErrors(['lesson_minutes', 'venue_id', 'pricing_category']);
        $this->assertDatabaseCount('admission_applications', 0);
        Notification::assertNothingSent();
    }

    public function test_staff_registration_rejects_quarter_hour_fixed_starts_for_electronic_lessons(): void
    {
        $this->seed();
        $payload = $this->validPayload(TrialLessonRequest::factory()->create());
        $course = Course::where('code', 'DEMO-ELECTRONIC-30')->sole();
        $venue = Venue::all()->first(fn ($venue) => $venue->termsRoomType() === 'music_room');
        $payload = [...$payload, 'course_id' => $course->id, 'venue_id' => $venue->id, 'lesson_minutes' => 30];
        $this->actingAs(User::factory()->admin()->create());
        foreach (['18:15', '18:45'] as $time) {
            $this->post(route('staff.admission-applications.store'), [...$payload, 'starts_at_time' => $time])
                ->assertSessionHasErrors(['starts_at_time' => '固定レッスンの開始時間は00分・30分から選択してください。']);
        }
        $this->assertDatabaseCount('admission_applications', 0);
        $this->post(route('staff.admission-applications.store'), [...$payload, 'starts_at_time' => '18:30'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('18:30', substr(AdmissionApplication::sole()->convertedLessonEnrollment->starts_at_time, 0, 5));
    }

    /** @return array<string, mixed> */
    private function validPayload(TrialLessonRequest $trial): array
    {
        $course = $trial->lessonSlot->course ?? Course::factory()->create();
        $venue = $trial->lessonSlot->venue ?? Venue::factory()->create();
        $teacher = $trial->lessonSlot->teacherProfile ?? TeacherProfile::factory()->create();

        return [
            'login_name' => 'admission-student', 'password' => 'Admission-pass-2026', 'password_confirmation' => 'Admission-pass-2026',
            'name' => $trial->name,
            'name_kana' => $trial->name_kana,
            'email' => $trial->email,
            'phone' => $trial->phone,
            'postal_code' => '184-0004',
            'address' => '東京都小金井市本町1-1-1',
            'course_id' => $course->id,
            'lesson_type' => 'regular',
            'pricing_category' => 'standard',
            'monthly_lesson_count' => 2,
            'lesson_minutes' => 60,
            'venue_id' => $venue->id,
            'teacher_profile_id' => $teacher->id,
            'preferred_start_date' => now()->addMonth()->startOfMonth()->toDateString(),
            'weekday' => 3,
            'starts_at_time' => '18:00',
            'notes' => '入会希望です。',
            'privacy_accepted' => '1',
            'website' => '',
        ];
    }
}
