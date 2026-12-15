@extends('layouts.app')
@section('title', '新規生徒登録 | MUSAKO')
@section('content')
<div class="mx-auto max-w-4xl space-y-6">
<a href="{{ route('staff.students.index') }}" class="text-sm font-bold text-amber-700">← 生徒一覧</a>
<h1 class="text-2xl font-bold">新規生徒登録</h1>
<p class="text-sm text-stone-600">体験を経由せず入会登録できます。登録すると生徒アカウントと契約を作成します。ログイン名は登録時に自動発行されます。月2回は第1・第3週、月4回は第1〜4週が標準です。電子ドラム30分・45分ではキッズ料金も選択できます。</p>
<form data-staff-admission method="post" action="{{ route('staff.admission-applications.store') }}" class="space-y-6 rounded-3xl border border-stone-200 bg-white p-5 shadow-sm sm:p-8">@csrf
@if ($errors->any())<div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><ul class="list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="grid gap-5 sm:grid-cols-2">
<label class="grid gap-2 text-sm font-semibold">氏名<input name="name" required maxlength="100" value="{{ old('name') }}" class="min-h-12 rounded-xl border border-stone-300 px-3"></label>
<div class="grid content-start gap-2 text-sm"><span class="font-semibold">ログイン名</span><p class="min-h-12 rounded-xl border border-stone-200 bg-stone-50 px-3 py-3 font-mono">{{ $suggestedLoginName }}（登録時に自動採番）</p><span class="text-xs text-stone-500">現在の候補です。登録時に重複を再確認して確定します。</span></div>
<label class="grid gap-2 text-sm font-semibold">パスワード<input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password" class="min-h-12 rounded-xl border border-stone-300 px-3"><span class="text-xs font-normal text-stone-500">12文字以上</span></label>
<label class="grid gap-2 text-sm font-semibold">パスワード（確認）<input type="password" name="password_confirmation" required minlength="12" maxlength="72" autocomplete="new-password" class="min-h-12 rounded-xl border border-stone-300 px-3"></label>
<label class="grid gap-2 text-sm font-semibold">コース<select name="course_id" required class="min-h-12 rounded-xl border border-stone-300 bg-white px-3">@foreach ($courses as $course)<option data-minutes="{{ $course->default_lesson_minutes }}" data-room="{{ str_contains($course->code, 'ELECTRONIC-') ? 'music_room' : 'studio34' }}" value="{{ $course->id }}" @selected(old('course_id', $defaultCourse?->id) == $course->id)>{{ $course->name }}</option>@endforeach</select></label>
<label class="grid gap-2 text-sm font-semibold">契約タイプ<select name="lesson_type" required class="min-h-12 rounded-xl border border-stone-300 bg-white px-3">@foreach (App\Enums\LessonType::cases() as $type)<option value="{{ $type->value }}" @selected(old('lesson_type', 'regular') === $type->value)>{{ $type->label() }}</option>@endforeach</select></label>
<label class="grid gap-2 text-sm font-semibold">料金区分<select name="pricing_category" required class="min-h-12 rounded-xl border border-stone-300 bg-white px-3">@foreach (App\Enums\PricingCategory::cases() as $category)<option value="{{ $category->value }}" @selected(old('pricing_category', 'standard') === $category->value)>{{ $category->label() }}</option>@endforeach</select></label>
<label class="grid gap-2 text-sm font-semibold">月回数<input type="number" name="monthly_lesson_count" min="1" max="4" required value="{{ old('monthly_lesson_count', $defaultCourse?->default_monthly_lessons ?? 2) }}" class="min-h-12 rounded-xl border border-stone-300 px-3"></label>
<label class="grid gap-2 text-sm font-semibold">1回の時間（分）<input type="number" name="lesson_minutes" min="15" max="180" step="5" required value="{{ old('lesson_minutes', $defaultCourse?->default_lesson_minutes ?? 60) }}" class="min-h-12 rounded-xl border border-stone-300 px-3"></label>
<label class="grid gap-2 text-sm font-semibold">会場<select name="venue_id" required class="min-h-12 rounded-xl border border-stone-300 bg-white px-3"><option value="">選択してください</option>
@foreach ($venues as $venue)<option data-room="{{ $venue->termsRoomType() }}" value="{{ $venue->id }}" @selected(old('venue_id') == $venue->id)>{{ $venue->name }}</option>@endforeach</select></label>
<input type="hidden" name="teacher_profile_id" value="{{ old('teacher_profile_id', ($teachers->firstWhere('display_name', '茂木') ?? $teachers->sortBy('id')->first())?->id) }}">
<label class="grid gap-2 text-sm font-semibold">希望開始日<input type="date" name="preferred_start_date" required min="{{ now()->format('Y-m-d') }}" value="{{ old('preferred_start_date', now()->addMonth()->startOfMonth()->format('Y-m-d')) }}" class="min-h-12 rounded-xl border border-stone-300 px-3"></label>
<fieldset class="min-w-0 rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:col-span-2" data-fixed-schedule>
<legend class="px-2 text-sm font-bold">固定レッスン（レギュラー契約）</legend>
<input type="hidden" name="weekday" value="{{ old('weekday', '') }}">
<input type="hidden" name="regular_week_pattern" value="{{ old('regular_week_pattern', '') }}">
<div class="grid min-w-0 gap-3 sm:grid-cols-2" data-weekday-schedule-rows>
@for ($index = 0; $index < 4; $index++)
<div class="grid min-w-0 grid-cols-[1fr_1.4fr] items-end gap-3 rounded-xl border border-amber-100 bg-white p-3" data-weekday-schedule-row>
<label class="grid min-w-0 gap-2 text-sm font-semibold">週<select data-schedule-week class="min-h-11 min-w-0 w-full rounded-xl border border-stone-300 bg-white px-3">
@for ($week = 1; $week <= 4; $week++)<option value="{{ $week }}" @selected($index === $week - 1)>第{{ $week }}週</option>@endfor
</select></label>
<label class="grid min-w-0 gap-2 text-sm font-semibold">曜日<select data-schedule-weekday class="min-h-11 min-w-0 w-full rounded-xl border border-stone-300 bg-white px-3"><option value="">選択してください</option>
@foreach (['日','月','火','水','木','金','土'] as $value=>$label)<option value="{{ $value }}" @selected((string) old('weekday') === (string) $value)>{{ $label }}曜日</option>@endforeach</select></label>
</div>
@endfor
</div>
<label class="grid min-w-0 gap-2 text-sm font-semibold">開始時間<select name="starts_at_time" class="min-h-12 min-w-0 w-full rounded-xl border border-stone-300 bg-white px-3"><option value="">選択してください</option>
@for ($hour = 10; $hour <= 20; $hour++)
@foreach (['00', '30'] as $minute)
@php($time = sprintf('%02d:%s', $hour, $minute))
<option value="{{ $time }}" @selected(old('starts_at_time') === $time)>{{ $time }}</option>
@endforeach
@endfor
</select></label>
</div>
<p data-schedule-summary aria-live="polite" class="mt-3 text-sm font-bold text-amber-800">各回の週・曜日・開始時間を選択してください。</p>
<p class="mt-2 text-xs text-stone-600">週ごとに異なる曜日を設定できます（例：第1・第3金曜、第2・第4月曜）。第5週は対象外です。フレックスは固定日時不要です。</p>
</fieldset>
</div>
<label class="grid gap-2 text-sm font-semibold">備考（任意）<textarea name="notes" rows="4" maxlength="1000" class="rounded-xl border border-stone-300 p-3">{{ old('notes') }}</textarea></label><div class="absolute -left-[9999px]" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
<label class="flex items-start gap-3 rounded-xl bg-stone-50 p-4 text-sm"><input type="checkbox" name="privacy_accepted" value="1" required class="mt-1"><span><a href="{{ config('musako.privacy.policy_url') }}" target="_blank" class="font-bold underline">プライバシーポリシー</a>について本人の同意を確認しました。</span></label>
<button class="min-h-12 w-full rounded-xl bg-amber-400 px-6 font-bold">生徒を登録する</button></form></div>
<p class="mt-4 text-sm text-stone-600">キッズ（3〜7歳）は電子ドラム30分：1回2,750円、45分：1回3,800円。会場代は別途1回1,000円です。料金区分でキッズを選択すると自動適用されます。</p>
@endsection
