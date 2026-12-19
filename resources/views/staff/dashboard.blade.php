@extends('layouts.app')
@section('title', 'スケジュール | MUSAKO')
@section('content')
@php
    $filterQuery = array_filter(['teacher_profile_id' => request('teacher_profile_id'), 'venue_id' => request('venue_id'), 'reservation_status' => request('reservation_status')], fn ($value) => $value !== null && $value !== '');
    $periodLabel = match ($calendarView) { 'week' => $calendarRange->start->format('n/j').'〜'.$calendarRange->end->format('n/j'), 'day' => $calendarRange->focus->format('Y年n月j日'), default => $calendarRange->focus->format('Y年 n月') };
@endphp
<div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"><div><p class="text-sm font-semibold tracking-widest text-amber-700">STAFF SCHEDULE</p><h1 class="mt-1 text-2xl font-bold sm:text-4xl">レッスンスケジュール</h1><p class="mt-2 text-sm text-stone-600">予約・振替・出欠状況をカレンダーでまとめて確認できます。</p></div><a href="{{ route('staff.lesson-slots.create') }}" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-stone-900 px-5 font-semibold text-white">＋ レッスン枠を作成</a></div>
@if ($errors->any())<div class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>@endif

@if ($notificationSummary)<a href="{{ route('staff.notifications.index') }}" class="mt-5 grid gap-3 rounded-2xl border {{ $notificationSummary['upcoming_pause_deadlines'] > 0 ? 'border-red-300 bg-red-50' : 'border-amber-200 bg-amber-50' }} p-4 shadow-sm transition hover:border-amber-400 sm:grid-cols-[1fr_auto] sm:items-center sm:p-5" aria-label="通知一覧を開く">
    <div><div class="flex items-center gap-2"><h2 class="text-lg font-bold">通知一覧</h2>@if ($notificationSummary['pending_requests'] + $notificationSummary['upcoming_pause_deadlines'] > 0)<span class="grid size-7 place-items-center rounded-full bg-red-600 text-sm font-black text-white">{{ min(99, $notificationSummary['pending_requests'] + $notificationSummary['upcoming_pause_deadlines']) }}</span>@endif</div><p class="mt-1 text-sm text-stone-600">生徒の申請と休会期限をまとめて確認できます。</p></div>
    <div class="grid grid-cols-2 gap-2 text-center"><span class="rounded-xl bg-white/80 px-4 py-2 text-sm font-semibold">申請・問い合わせ<strong class="ml-2 text-lg">{{ $notificationSummary['pending_requests'] }}</strong></span><span class="rounded-xl bg-white/80 px-4 py-2 text-sm font-semibold {{ $notificationSummary['upcoming_pause_deadlines'] > 0 ? 'text-red-800' : '' }}">休会期限<strong class="ml-2 text-lg">{{ $notificationSummary['upcoming_pause_deadlines'] }}</strong></span></div>
</a>@endif

<section class="mt-6 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5" aria-label="カレンダー操作">
    <form method="get" action="{{ route('staff.dashboard') }}" class="grid gap-3 md:grid-cols-2 lg:grid-cols-4"><input type="hidden" name="view" value="{{ $calendarView }}"><input type="hidden" name="date" value="{{ $calendarRange->focus->format('Y-m-d') }}">
        <label class="grid min-w-0 gap-1 text-xs font-semibold text-stone-600 lg:col-span-2">会場<select name="venue_id" class="min-h-11 min-w-0 w-full rounded-xl border border-stone-300 bg-white px-3 text-sm"><option value="">すべての会場</option>@foreach ($venues as $venue)<option value="{{ $venue->id }}" @selected((string) $venueFilterId === (string) $venue->id)>{{ $venue->name }}</option>@endforeach</select></label>
        <label class="grid min-w-0 gap-1 text-xs font-semibold text-stone-600">予約状態<select name="reservation_status" class="min-h-11 min-w-0 w-full rounded-xl border border-stone-300 bg-white px-3 text-sm"><option value="">すべての状態</option>@foreach (['pending' => '承認待ち', 'approved' => '予約確定', 'rejected' => '却下', 'cancelled' => 'キャンセル'] as $value => $label)<option value="{{ $value }}" @selected($reservationStatus?->value === $value)>{{ $label }}</option>@endforeach</select></label>
        <div class="flex items-end gap-2"><button class="min-h-11 flex-1 rounded-xl bg-amber-400 px-4 text-sm font-bold">絞り込む</button><a href="{{ route('staff.dashboard', ['view' => $calendarView, 'date' => $calendarRange->focus->format('Y-m-d')]) }}" class="inline-flex min-h-11 items-center rounded-xl border border-stone-300 px-3 text-sm">解除</a></div>
    </form>
</section>

<section class="mt-5" aria-labelledby="staff-calendar-title">
    <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
        <div class="flex flex-wrap items-center gap-2"><a href="{{ route('staff.dashboard', ['view' => $calendarView, 'date' => $calendarRange->previousFocus()->format('Y-m-d'), ...$filterQuery]) }}" class="grid min-h-11 min-w-11 place-items-center rounded-xl border border-stone-300 bg-white" aria-label="前の期間">←</a><h2 id="staff-calendar-title" class="min-w-36 text-center text-xl font-bold">{{ $periodLabel }}</h2><a href="{{ route('staff.dashboard', ['view' => $calendarView, 'date' => $calendarRange->nextFocus()->format('Y-m-d'), ...$filterQuery]) }}" class="grid min-h-11 min-w-11 place-items-center rounded-xl border border-stone-300 bg-white" aria-label="次の期間">→</a><form method="get" action="{{ route('staff.dashboard') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="view" value="{{ $calendarView }}">
            @foreach ($filterQuery as $key => $filterValue)<input type="hidden" name="{{ $key }}" value="{{ $filterValue }}">@endforeach
            <label class="sr-only" for="calendar-date">表示する日付</label>
            <input id="calendar-date" data-calendar-date type="date" name="date" required value="{{ $calendarRange->focus->format('Y-m-d') }}" class="min-h-11 min-w-0 rounded-xl border border-stone-300 bg-white px-3 text-sm">
        </form></div>
        <div class="grid grid-cols-3 rounded-xl border border-stone-300 bg-white p-1 text-sm font-semibold">@foreach (['month' => '月', 'week' => '週', 'day' => '日'] as $value => $label)<a href="{{ route('staff.dashboard', ['view' => $value, 'date' => ($value === 'month' ? $calendarRange->focus : today())->format('Y-m-d'), ...$filterQuery]) }}" class="grid min-h-10 min-w-16 place-items-center rounded-lg {{ $calendarView === $value ? 'bg-stone-900 text-white' : 'hover:bg-stone-100' }}">{{ $label }}表示</a>@endforeach</div>
    </div>

    @if (auth()->user()->role->value === 'admin' && $calendarView !== 'month')
        <p class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-900">空いている時間を同じ日付内でドラッグすると、予約不可の範囲をまとめて登録できます。クリックでレッスン枠を作成する操作はそのまま使えます。</p><p data-calendar-block-selection-error hidden role="alert" class="mt-2 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800">営業時間外を含む範囲は選択できません。営業時間内の時間だけをドラッグしてください。</p>
    @endif

    @if ($calendarView === 'month')
        <div class="mt-3 flex flex-wrap gap-4 text-xs text-stone-600"><span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-amber-500"></span>studio34</span><span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-sky-500"></span>電子ドラムコース</span><span>開始時刻・生徒名を表示／クリックで詳細</span></div>
        <div class="mt-4 hidden overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm md:block"><div class="grid grid-cols-7 border-b border-stone-200 bg-stone-50 text-center text-xs font-semibold text-stone-500">@foreach (['日','月','火','水','木','金','土'] as $dayName)<div class="py-3">{{ $dayName }}</div>@endforeach</div><div class="grid grid-cols-7">@foreach ($calendarDays as $day) @php($daySlots = $calendarSlotsByDay->get($day->format('Y-m-d'), collect())) <section class="min-h-40 min-w-0 border-b border-r border-stone-100 p-2 {{ $day->month !== $calendarRange->focus->month ? 'bg-stone-50' : '' }}"><div class="flex items-center justify-between"><a href="{{ route('staff.dashboard', ['view' => 'day', 'date' => $day->format('Y-m-d'), ...$filterQuery]) }}" class="text-xs font-bold {{ $day->isToday() ? 'grid size-7 place-items-center rounded-full bg-stone-900 text-white' : '' }}">{{ $day->day }}</a>@if ($day->endOfDay()->isFuture())<a href="{{ route('staff.lesson-slots.create', ['starts_at' => $day->format('Y-m-d').'T'.sprintf('%02d:00', \App\Services\LessonOperatingHours::hours($day)[0])]) }}" class="text-base text-stone-400" aria-label="{{ $day->format('n月j日') }}に枠を作成">＋</a>@endif</div><div class="mt-2 grid gap-1">@foreach ($daySlots->take(9) as $slot) @include('staff.calendar._month-slot', ['slot' => $slot]) @endforeach @if ($daySlots->count() > 9)<a href="{{ route('staff.dashboard', ['view' => 'day', 'date' => $day->format('Y-m-d'), ...$filterQuery]) }}" class="rounded-lg bg-stone-100 px-2 py-2 text-xs font-bold text-stone-700">全{{ $daySlots->count() }}コマを見る →</a>@endif</div></section> @endforeach</div></div>
    @else
        <div class="mt-4 hidden max-h-[75vh] overflow-auto rounded-2xl border border-stone-200 bg-white shadow-sm md:block">
            @if ($calendarView === 'week')
                <p class="p-3 text-sm text-stone-600">平日12:00〜21:00／土日10:00〜20:00（時間外は新規作成できません）</p><div class="min-w-[64rem]"><div class="sticky top-0 z-10 grid grid-cols-[4rem_repeat(7,minmax(8rem,1fr))] border-b border-stone-200 bg-stone-50"><div></div>@foreach ($calendarDays as $day)<a href="{{ route('staff.dashboard', ['view' => 'day', 'date' => $day->format('Y-m-d'), ...$filterQuery]) }}" class="border-l border-stone-200 py-3 text-center text-sm font-bold">{{ $day->format('n/j') }}<span class="ml-1 text-xs text-stone-400">{{ ['日','月','火','水','木','金','土'][$day->dayOfWeek] }}</span></a>@endforeach</div>@foreach ($timelineHours as $hour)<div class="grid min-h-20 grid-cols-[4rem_repeat(7,minmax(8rem,1fr))] border-b border-stone-100"><div class="pr-2 pt-2 text-right text-xs font-semibold text-stone-400">{{ sprintf('%02d:00', $hour) }}</div>@foreach ($calendarDays as $day) @php($hourSlots = $calendarSlotsByDay->get($day->format('Y-m-d'), collect())->filter(fn ($slot) => $slot->starts_at->hour === $hour)) @php($cellStart = $day->copy()->setTime($hour, 0)) @php($cellEnd = $cellStart->copy()->addHour()) @php($calendarBlock = $calendarBlocksByDay->get($day->format('Y-m-d'), collect())->first(fn ($block) => $block->starts_at->lt($cellEnd) && $block->ends_at->gt($cellStart))) <div data-calendar-block-cell data-date="{{ $day->format('Y-m-d') }}" data-hour="{{ $hour }}" data-allowed="{{ \App\Services\LessonOperatingHours::allows($cellStart, $cellEnd) ? '1' : '0' }}" class="relative min-w-0 border-l border-stone-100 p-1.5 {{ \App\Services\LessonOperatingHours::allows($cellStart, $cellEnd) ? 'hover:bg-amber-50' : 'bg-stone-100' }}">@if ($calendarBlock)<div aria-label="予約不可：{{ $calendarBlock->reason }}" title="予約不可：{{ $calendarBlock->reason }}" class="pointer-events-none absolute inset-0 z-0" style="background-image:repeating-linear-gradient(135deg,rgba(190,24,93,.12) 0,rgba(190,24,93,.12) 8px,transparent 8px,transparent 16px)"></div>@endif @if (\App\Services\LessonOperatingHours::allows($cellStart, $cellEnd))<a data-calendar-create-link href="{{ route('staff.lesson-slots.create', ['starts_at' => $day->format('Y-m-d').'T'.sprintf('%02d:00', $hour)]) }}" class="absolute inset-0 p-1.5 text-right text-xs text-stone-400 focus-visible:ring-2 focus-visible:ring-amber-500" aria-label="{{ $day->format('n月j日') }} {{ $hour }}時の枠を作成">＋</a>@else<span class="text-xs text-stone-400">時間外</span>@endif<div class="pointer-events-none relative z-10 mt-4 grid gap-1 [&>*]:pointer-events-auto">@foreach ($hourSlots as $slot) @include('staff.calendar._slot', ['slot' => $slot, 'compact' => true]) @endforeach</div></div> @endforeach</div>@endforeach</div>
            @else
                <div>@foreach ($timelineHours as $hour) @php($hourSlots = $calendarSlotsByDay->get($calendarRange->focus->format('Y-m-d'), collect())->filter(fn ($slot) => $slot->starts_at->hour === $hour)) @php($cellStart = $calendarRange->focus->copy()->setTime($hour, 0)) @php($cellEnd = $cellStart->copy()->addHour()) @php($calendarBlock = $calendarBlocksByDay->get($calendarRange->focus->format('Y-m-d'), collect())->first(fn ($block) => $block->starts_at->lt($cellEnd) && $block->ends_at->gt($cellStart))) <div class="grid min-h-24 grid-cols-[4rem_1fr] border-b border-stone-100"><div class="pr-2 pt-3 text-right text-xs font-semibold text-stone-400">{{ sprintf('%02d:00', $hour) }}</div><div data-calendar-block-cell data-date="{{ $calendarRange->focus->format('Y-m-d') }}" data-hour="{{ $hour }}" data-allowed="{{ \App\Services\LessonOperatingHours::allows($cellStart, $cellEnd) ? '1' : '0' }}" class="relative border-l border-stone-100 p-2 hover:bg-amber-50">@if ($calendarBlock)<div aria-label="予約不可：{{ $calendarBlock->reason }}" title="予約不可：{{ $calendarBlock->reason }}" class="pointer-events-none absolute inset-0 z-0" style="background-image:repeating-linear-gradient(135deg,rgba(190,24,93,.12) 0,rgba(190,24,93,.12) 8px,transparent 8px,transparent 16px)"></div>@endif @if (\App\Services\LessonOperatingHours::allows($cellStart, $cellEnd))<a data-calendar-create-link href="{{ route('staff.lesson-slots.create', ['starts_at' => $calendarRange->focus->format('Y-m-d').'T'.sprintf('%02d:00', $hour)]) }}" class="absolute inset-0 p-2 text-right text-xs font-semibold text-stone-400 focus-visible:ring-2 focus-visible:ring-amber-500">＋ この時間に枠作成</a>@else<span class="text-xs text-stone-400">時間外の既存予定</span>@endif<div class="pointer-events-none relative z-10 mt-5 grid gap-2 [&>*]:pointer-events-auto">@foreach ($hourSlots as $slot) @include('staff.calendar._slot', ['slot' => $slot, 'compact' => false]) @endforeach</div></div></div> @endforeach</div>
            @endif
        </div>
    @endif

    <div class="mt-4 md:hidden">
        @if ($calendarView === 'month')<div class="rounded-2xl border border-stone-200 bg-white p-3 shadow-sm"><div class="grid grid-cols-7 text-center text-[11px] font-semibold text-stone-400">@foreach (['日','月','火','水','木','金','土'] as $dayName)<span class="py-1">{{ $dayName }}</span>@endforeach</div><div class="mt-1 grid grid-cols-7 gap-1">@foreach ($calendarDays as $day)<a href="{{ route('staff.dashboard', ['view' => 'day', 'date' => $day->format('Y-m-d'), ...$filterQuery]) }}" class="relative grid min-h-11 place-items-center rounded-xl text-sm font-semibold {{ $day->isToday() ? 'bg-stone-900 text-white' : ($day->month === $calendarRange->focus->month ? 'hover:bg-stone-100' : 'text-stone-300') }}">{{ $day->day }}@if ($calendarSlotsByDay->has($day->format('Y-m-d')))<span class="absolute bottom-1 size-1 rounded-full bg-amber-500"></span>@endif</a>@endforeach</div></div><p class="mt-3 text-center text-sm text-stone-500">日付を選ぶと当日の時間割を表示します。</p>
        @else<div class="grid gap-5">@forelse ($calendarSlotsByDay as $date => $daySlots)<section><div class="flex items-center justify-between"><h3 class="font-bold">{{ $daySlots->first()->starts_at->format('n月j日') }}（{{ ['日','月','火','水','木','金','土'][$daySlots->first()->starts_at->dayOfWeek] }}）</h3><a href="{{ route('staff.lesson-slots.create', ['starts_at' => $date.'T'.sprintf('%02d:00', \App\Services\LessonOperatingHours::hours($daySlots->first()->starts_at)[0])]) }}" class="text-sm font-semibold text-amber-700">＋ 枠作成</a></div><div class="mt-2 grid gap-3">@foreach ($daySlots as $slot) @include('staff.calendar._slot', ['slot' => $slot, 'compact' => false]) @endforeach</div></section>@empty<div class="rounded-2xl border border-dashed border-stone-300 bg-white p-10 text-center text-stone-500">この期間のレッスン枠はありません。</div>@endforelse</div>@endif
    </div>
</section>

@if (auth()->user()->role->value === 'admin' && $calendarView !== 'month')
<dialog data-calendar-block-dialog class="w-[min(92vw,32rem)] rounded-2xl border border-stone-200 p-0 shadow-2xl backdrop:bg-stone-950/40">
    <form method="post" action="{{ route('staff.calendar-blocks.store') }}" class="grid gap-4 p-5 sm:p-6">
        @csrf
        <div><h2 class="text-xl font-bold">予約不可の時間を登録</h2><p data-calendar-block-summary class="mt-1 text-sm text-stone-600"></p></div>
        <label class="grid gap-1 text-sm font-semibold">開始<input data-calendar-block-start name="starts_at" type="datetime-local" step="3600" required class="min-h-11 rounded-xl border-stone-300"></label>
        <label class="grid gap-1 text-sm font-semibold">終了<input data-calendar-block-end name="ends_at" type="datetime-local" step="3600" required class="min-h-11 rounded-xl border-stone-300"></label>
        <label class="grid gap-1 text-sm font-semibold">理由（任意）<input name="reason" maxlength="255" placeholder="予約不可" class="min-h-11 rounded-xl border-stone-300"></label>
        <div class="flex justify-end gap-2"><button type="button" data-calendar-block-cancel class="min-h-11 rounded-xl border border-stone-300 px-4 font-semibold">戻る</button><button class="min-h-11 rounded-xl bg-rose-700 px-4 font-bold text-white">予約不可にする</button></div>
    </form>
</dialog>
@endif

<section class="mt-6 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm" aria-labelledby="studio34-availability-title">
    <div class="p-4 sm:p-5">
        <h2 id="studio34-availability-title" class="text-lg font-bold">studio34 空き状況</h2>
        <p class="mt-1 text-sm text-stone-600">スタジオの空き状況を確認できます。</p>
    </div>
    <iframe
        src="https://studio34.mermaid-co.jp/availability/embed"
        title="studio34の空き状況カレンダー"
        class="block w-full border-0"
        style="height:460px;"
        loading="lazy"
        referrerpolicy="no-referrer"
    ></iframe>
</section>

<section class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="重要なお知らせ">
    <a href="{{ route('staff.dashboard', ['view' => 'day', 'date' => today()->format('Y-m-d')]) }}" class="rounded-2xl border border-stone-200 bg-white p-5 shadow-sm">
        <span class="text-sm font-semibold text-stone-600">本日のレッスン件数</span>
        <strong class="mt-1 block text-3xl">{{ $todayLessonCount }}</strong>
    </a>
    <a href="{{ route('staff.transfer-requests.index') }}" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 shadow-sm">
        <span class="text-sm font-semibold text-emerald-800">振替の承認待ち</span>
        <strong class="mt-1 block text-3xl">{{ $pendingTransferCount }}</strong>
    </a>
    <a href="{{ route('staff.transfer-requests.deferred') }}" class="rounded-2xl border {{ $overdueDeferredTransferCount > 0 ? 'border-red-300 bg-red-50' : 'border-violet-200 bg-violet-50' }} p-5 shadow-sm">
        <span class="flex items-center justify-between gap-2 text-sm font-semibold {{ $overdueDeferredTransferCount > 0 ? 'text-red-800' : 'text-violet-800' }}">
            保留中のレッスン
            @if ($overdueDeferredTransferCount > 0)<span class="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-red-600 text-lg font-black text-white" aria-label="前月以前の保留あり" title="前月以前の保留があります。確認してください。">！</span>@endif
        </span>
        <strong class="mt-1 block text-3xl">{{ $deferredTransferCount }}</strong>
        @if ($overdueDeferredTransferCount > 0)<span class="mt-1 block text-sm font-bold text-red-800">前月以前の保留が{{ $overdueDeferredTransferCount }}件あります</span>@endif
    </a>
    <a href="{{ route('staff.membership-status-requests.index') }}" class="rounded-2xl border border-sky-200 bg-sky-50 p-5 shadow-sm">
        <span class="text-sm font-semibold text-sky-800">在籍申請の承認待ち</span>
        <strong class="mt-1 block text-3xl">{{ $pendingMembershipCount }}</strong>
    </a>
    <a href="{{ route('staff.procedure-requests.index') }}" class="rounded-2xl border border-violet-200 bg-violet-50 p-5 shadow-sm">
        <span class="text-sm font-semibold text-violet-800">レッスン変更などの承認待ち</span>
        <strong class="mt-1 block text-3xl">{{ $pendingProcedureCount }}</strong>
    </a>
    <a href="{{ route('staff.inquiries.index') }}" class="rounded-2xl border border-orange-200 bg-orange-50 p-5 shadow-sm">
        <span class="text-sm font-semibold text-orange-800">未解決のお問い合わせ</span>
        <strong class="mt-1 block text-3xl">{{ $openInquiryCount }}</strong>
    </a>
</section>
@if ($billingSummary)<section class="mt-8 rounded-2xl border border-amber-200 bg-gradient-to-br from-amber-50 to-white p-5 shadow-sm"><div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-xs font-semibold tracking-widest text-amber-700">BILLING STATUS</p><h2 class="mt-1 text-xl font-bold">今月の請求状況</h2></div><a href="{{ route('staff.invoices.index') }}" class="min-h-11 rounded-xl bg-stone-900 px-5 py-3 text-center text-sm font-semibold text-white">請求管理</a></div><dl class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-5">@foreach ([['未確定', $billingSummary['draft'].'件'], ['未入金', $billingSummary['unpaid'].'件'], ['一部入金', $billingSummary['partial'].'件'], ['期限超過', $billingSummary['overdue'].'件'], ['未収金', '¥'.number_format($billingSummary['outstanding'])]] as [$label, $value])<div class="rounded-xl border border-stone-200 bg-white p-3"><dt class="text-xs text-stone-500">{{ $label }}</dt><dd class="mt-1 break-words text-lg font-bold">{{ $value }}</dd></div>@endforeach</dl></section>@endif


@endsection
