@extends('layouts.app')
@section('title', '生徒一覧 | MUSAKO')
@section('content')
@if (auth()->user()->role->value === 'admin')
    <a href="{{ route('staff.admission-applications.create') }}" class="mb-4 inline-flex min-h-10 items-center rounded-lg bg-amber-400 px-4 py-2 text-sm font-bold">＋ 新規生徒登録</a>
@endif
<div>
    <p class="text-xs font-semibold tracking-widest text-amber-700">STUDENTS</p>
    <h1 class="mt-1 text-2xl font-bold">生徒一覧</h1>
</div>
<form method="get" action="{{ route('staff.students.index') }}" class="mt-4 flex flex-col gap-2 rounded-xl border border-stone-200 bg-white p-3 shadow-sm sm:flex-row">
    <label for="student-search" class="sr-only">生徒名またはログイン名で検索</label>
    <input id="student-search" name="q" type="search" value="{{ $studentSearch }}" maxlength="100" placeholder="生徒名・ログイン名で検索" class="min-h-11 min-w-0 flex-1 rounded-lg border border-stone-300 px-3 text-sm focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-200">
    <button type="submit" class="min-h-11 rounded-lg bg-stone-900 px-5 text-sm font-bold text-white hover:bg-stone-700">検索</button>
    @if ($studentSearch !== '')<a href="{{ route('staff.students.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-stone-300 px-4 text-sm font-semibold text-stone-700 hover:bg-stone-50">解除</a>@endif
</form>
@php
    $weekdays = ['日', '月', '火', '水', '木', '金', '土'];
    $accountStatusLabels = ['active' => '在籍', 'suspended' => '休止', 'withdrawn' => '退会'];
@endphp
@php
    $sections = [
        'electronic_drum' => '電子ドラムコース',
        'studio34' => 'studio34',
        'other' => 'その他・契約情報なし',
        'withdrawn' => '退会済み',
    ];
    $sectionColors = [
        'electronic_drum' => ['heading' => 'text-sky-800', 'card' => 'border-sky-200 bg-sky-50/60 hover:border-sky-400', 'status' => 'bg-sky-100 text-sky-800'],
        'studio34' => ['heading' => 'text-amber-800', 'card' => 'border-amber-200 bg-amber-50/60 hover:border-amber-400', 'status' => 'bg-amber-100 text-amber-800'],
        'other' => ['heading' => 'text-stone-700', 'card' => 'border-stone-200 bg-white hover:border-stone-400', 'status' => 'bg-stone-100 text-stone-600'],
        'withdrawn' => ['heading' => 'text-red-800', 'card' => 'border-red-200 bg-red-50/70 hover:border-red-400', 'status' => 'bg-red-100 text-red-800'],
    ];
@endphp
<div class="mt-4 space-y-5">
    @if ($students->isEmpty())
        <p class="rounded-xl border border-dashed border-stone-300 bg-white p-6 text-center text-sm text-stone-500">{{ $studentSearch !== '' ? '該当する生徒はいません。' : '表示できる生徒はいません。' }}</p>
    @else
        @foreach ($studentsByCourse as $group => $groupStudents)
            @if ($groupStudents->isNotEmpty())
            <section aria-labelledby="students-{{ $group }}">
                <div class="mb-2 flex items-center gap-2">
                    <h2 id="students-{{ $group }}" class="text-sm font-bold {{ $sectionColors[$group]['heading'] }}">{{ $sections[$group] }}</h2>
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $sectionColors[$group]['status'] }}">{{ $groupStudents->count() }}名</span>
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($groupStudents as $student)
                        @php
                            $currentEnrollments = $student->enrollments->filter(fn ($enrollment) => ! $enrollment->starts_on->isAfter(today(config('app.timezone'))));
                            $futureEnrollments = $student->enrollments->filter(fn ($enrollment) => $enrollment->starts_on->isAfter(today(config('app.timezone'))));
                        @endphp
                        <a href="{{ route('staff.students.show', $student) }}" class="grid min-w-0 gap-2 rounded-xl border px-3 py-2 shadow-sm {{ $sectionColors[$group]['card'] }} sm:grid-cols-[minmax(8rem,0.8fr)_minmax(0,1.4fr)] sm:items-center">
                            <div class="flex min-w-0 items-center justify-between gap-2 sm:block">
                                <strong class="truncate text-sm">{{ $student->user->name }}</strong>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $sectionColors[$group]['status'] }}">{{ $accountStatusLabels[$student->user->account_status->value] ?? $student->user->account_status->value }}</span>
                            </div>
                            <div class="min-w-0 text-xs leading-5 text-stone-700">
                                @if ($currentEnrollments->isEmpty() && $futureEnrollments->isEmpty())
                                    <p class="text-stone-500">現在有効な契約情報はありません。</p>
                                @endif
                                @foreach ($currentEnrollments as $enrollment)
                                    @php
                                        $schedule = $enrollment->lesson_type === App\Enums\LessonType::Flex
                                            ? 'フレックス'
                                            : ($enrollment->weekday === null
                                                ? '曜日未設定'
                                                : ($enrollment->regularScheduleLabel() ?? $weekdays[$enrollment->weekday].'曜日（週未設定）'));
                                    @endphp
                                    <p class="truncate">{{ $schedule }}</p>
                                @endforeach
                                @foreach ($futureEnrollments as $enrollment)
                                    @php
                                        $schedule = $enrollment->lesson_type === App\Enums\LessonType::Flex
                                            ? 'フレックス'
                                            : ($enrollment->weekday === null
                                                ? '曜日未設定'
                                                : ($enrollment->regularScheduleLabel() ?? $weekdays[$enrollment->weekday].'曜日（週未設定）'));
                                    @endphp
                                    <p class="truncate text-amber-800">{{ $enrollment->starts_on->format('n月j日開始') }} · {{ $schedule }}</p>
                                @endforeach
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
            @endif
        @endforeach
    @endif
</div>
<div class="mt-4">{{ $students->withQueryString()->links() }}</div>
@endsection
