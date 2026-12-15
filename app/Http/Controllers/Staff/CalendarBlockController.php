<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCalendarBlockRequest;
use App\Models\CalendarBlock;
use Illuminate\Http\RedirectResponse;

class CalendarBlockController extends Controller
{
    public function store(StoreCalendarBlockRequest $request): RedirectResponse
    {
        CalendarBlock::query()->create([
            ...$request->validated(),
            'reason' => $request->validated('reason') ?: '予約不可',
            'created_by_user_id' => $request->user()->id,
        ]);

        return redirect()->route('staff.dashboard', [
            'view' => 'week',
            'date' => substr($request->validated('starts_at'), 0, 10),
        ])->with('success', '選択した時間を予約不可にしました。');
    }
}
