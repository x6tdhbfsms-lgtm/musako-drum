<?php

namespace Tests\Feature;

use App\Enums\LessonSlotStatus;
use App\Enums\UserRole;
use App\Models\CalendarBlock;
use App\Models\LessonSlot;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StaffCalendarBlockTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_block_a_dragged_time_range_and_students_cannot_book_inside_it(): void
    {
        $this->travelTo('2026-12-15 10:00:00');
        $teacher = TeacherProfile::factory()->create();
        $slot = LessonSlot::factory()->for($teacher)->create([
            'starts_at' => '2026-12-20 12:00:00',
            'ends_at' => '2026-12-20 13:00:00',
            'status' => LessonSlotStatus::Open,
        ]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->post(route('staff.calendar-blocks.store'), [
            'starts_at' => '2026-12-20T12:00',
            'ends_at' => '2026-12-20T13:00',
            'reason' => '教室都合',
        ])->assertRedirect(route('staff.dashboard', ['view' => 'week', 'date' => '2026-12-20']));

        $this->assertDatabaseHas('calendar_blocks', ['reason' => '教室都合']);
        $this->assertTrue(CalendarBlock::blocksSlot($slot));

        $student = StudentProfile::factory()->create();
        $this->actingAs($student->user)
            ->get(route('student.lesson-slots.index', ['date' => '2026-12-20']))
            ->assertOk()
            ->assertViewHas('lessonSlotsByDay', fn ($byDay): bool => $byDay->flatten()->isEmpty());
    }

    public function test_teacher_cannot_create_calendar_blocks(): void
    {
        $this->actingAs(TeacherProfile::factory()->create()->user)
            ->post(route('staff.calendar-blocks.store'), [
                'starts_at' => '2026-12-20T12:00',
                'ends_at' => '2026-12-20T13:00',
            ])
            ->assertForbidden();
    }
}
