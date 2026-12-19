document.querySelectorAll('[data-calendar-date]').forEach((input) => {
    input.addEventListener('change', () => {
        if (input.value && input.validity.valid) {
            input.form?.requestSubmit();
        }
    });
});

document.querySelectorAll('[data-transfer-calendar]').forEach((calendar) => {
    const weeks = [...calendar.querySelectorAll('[data-transfer-week]')];
    const choices = [...calendar.querySelectorAll('[name="requested_starts_at[]"]')];
    const previous = calendar.querySelector('[data-week-prev]');
    const next = calendar.querySelector('[data-week-next]');
    const heading = calendar.querySelector('[data-week-heading]');
    const summary = calendar.querySelector('[data-transfer-selection]');
    const submit = calendar.querySelector('[data-transfer-submit]');
    const policy = calendar.querySelector('[data-transfer-policy]');
    const deadlinePassed = calendar.dataset.transferDeadlinePassed === 'true';
    const selectionPopup = calendar.querySelector('[data-transfer-selection-popup]');
    calendar.querySelector('[data-transfer-popup-close]').addEventListener('click', () => {
        selectionPopup.hidden = true;
    });
    const specialHandling = calendar.querySelector('[name="special_handling"]');
    const reason = calendar.querySelector('[name="reason"]');
    const updateReasonRequirement = () => {
        reason.required = specialHandling.checked;
        calendar.querySelector('[data-transfer-reason-label]').textContent = specialHandling.checked
            ? '特例の理由（必須）' : '理由（任意）';
    };
    let weekIndex = 0;

    const showWeek = (index) => {
        weekIndex = index;
        weeks.forEach((week, i) => { week.hidden = i !== index; });
        previous.disabled = index === 0;
        next.disabled = index === weeks.length - 1;
        heading.textContent = weeks[index].dataset.weekTitle;
    };
    const updateSelection = () => {
        const selected = choices.filter((choice) => choice.checked);
        choices.forEach((choice) => {
            const order = selected.indexOf(choice);
            choice.closest('label').querySelector('[data-slot-priority]').textContent = order < 0 ? '' : `第${order + 1}希望 · `;
            choice.disabled = !choice.checked && selected.length >= 3;
        });
        submit.disabled = selected.length === 0 || (deadlinePassed && !specialHandling.checked);
        policy.hidden = selected.length === 0;
        selectionPopup.hidden = selected.length === 0;
        calendar.querySelector('[data-transfer-popup-time]').textContent = selected.map((choice, index) => `第${index + 1}希望：${choice.dataset.slotTime}`).join(' ／ ');
        calendar.querySelector('[data-transfer-popup-venue]').textContent = selected.map((choice) => choice.dataset.slotVenue).join(' ／ ');
        summary.textContent = selected.length
            ? '選択中：' + selected.map((choice, index) => `第${index + 1}希望 ${choice.dataset.slotSummary}`).join('　｜　')
            : '週間の表から希望の空き枠を選択してください。';
    };
    specialHandling.addEventListener('change', () => {
        updateReasonRequirement();
        updateSelection();
    });
    updateReasonRequirement();

    calendar.querySelector('[data-week-controls]').hidden = false;
    previous.addEventListener('click', () => showWeek(Math.max(0, weekIndex - 1)));
    next.addEventListener('click', () => showWeek(Math.min(weeks.length - 1, weekIndex + 1)));
    choices.forEach((choice) => choice.addEventListener('change', updateSelection));
    const selectedWeek = choices.find((choice) => choice.checked)?.closest('[data-transfer-week]');
    showWeek(Math.max(0, weeks.indexOf(selectedWeek)));
    updateSelection();
});

document.querySelectorAll('[data-staff-admission]').forEach((form) => {
    const course = form.elements.namedItem('course_id');
    course.addEventListener('change', () => {
        const selected = course.selectedOptions[0];
        form.elements.namedItem('lesson_minutes').value = selected.dataset.minutes;
        const venue = form.elements.namedItem('venue_id');
        const matching = [...venue.options].find((option) => option.dataset.room === selected.dataset.room);
        if (matching) venue.value = matching.value;
        if (selected.dataset.room === 'music_room') form.elements.namedItem('pricing_category').value = 'standard';
    });
});

const blockDialog = document.querySelector('[data-calendar-block-dialog]');
if (blockDialog) {
    const cells = [...document.querySelectorAll('[data-calendar-block-cell]')];
    const startInput = blockDialog.querySelector('[data-calendar-block-start]');
    const endInput = blockDialog.querySelector('[data-calendar-block-end]');
    const selectionError = document.querySelector('[data-calendar-block-selection-error]');
    let gesture = null;
    let suppressClick = false;
    const clearCells = () => cells.forEach((cell) => cell.classList.remove('bg-rose-200', 'ring-2', 'ring-inset', 'ring-rose-500'));
    const paint = (origin, current) => {
        clearCells();
        if (!origin || !current) {
            return;
        }

        const first = Math.min(origin.hour, current.hour);
        const last = Math.max(origin.hour, current.hour);
        cells.filter((cell) => cell.dataset.date === origin.date && Number(cell.dataset.hour) >= first && Number(cell.dataset.hour) <= last)
            .forEach((cell) => cell.classList.add('bg-rose-200', 'ring-2', 'ring-inset', 'ring-rose-500'));
    };
    const stopGesture = () => {
        gesture = null;
        document.body.classList.remove('calendar-block-dragging');
    };
    const resetSelection = () => {
        clearCells();
    };
    document.addEventListener('pointerdown', (event) => {
        if (event.button !== 0 || gesture) {
            return;
        }

        const cell = event.target.closest('[data-calendar-block-cell]');
        const createLink = event.target.closest('[data-calendar-create-link]');
        if (!cell || cell.dataset.allowed !== '1' || (event.target.closest('a, button') && !createLink)) {
            return;
        }

        const origin = {date: cell.dataset.date, hour: Number(cell.dataset.hour)};
        gesture = {origin, current: origin, pointerId: event.pointerId, x: event.clientX, y: event.clientY, moved: false};
        if (selectionError) {
            selectionError.hidden = true;
        }
    });
    document.addEventListener('pointermove', (event) => {
        if (!gesture || event.pointerId !== gesture.pointerId) {
            return;
        }

        const distance = Math.hypot(event.clientX - gesture.x, event.clientY - gesture.y);
        const cell = document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-calendar-block-cell]');
        if (cell && cell.dataset.allowed === '1' && cell.dataset.date === gesture.origin.date) {
            gesture.current = {date: cell.dataset.date, hour: Number(cell.dataset.hour)};
        }

        if (distance > 6 || gesture.current.hour !== gesture.origin.hour) {
            gesture.moved = true;
            document.body.classList.add('calendar-block-dragging');
            event.preventDefault();
            paint(gesture.origin, gesture.current);
        }
    });
    document.addEventListener('click', (event) => {
        if (!suppressClick) {
            return;
        }

        suppressClick = false;
        event.preventDefault();
        event.stopPropagation();
    }, true);
    document.addEventListener('pointerup', (event) => {
        if (!gesture || event.pointerId !== gesture.pointerId) {
            return;
        }

        const selection = gesture;
        stopGesture();
        if (!selection.moved) {
            return;
        }

        suppressClick = true;
        window.setTimeout(() => { suppressClick = false; }, 0);
        const first = Math.min(selection.origin.hour, selection.current.hour);
        const last = Math.max(selection.origin.hour, selection.current.hour) + 1;
        const rangeIsAvailable = cells
            .filter((cell) => cell.dataset.date === selection.origin.date && Number(cell.dataset.hour) >= first && Number(cell.dataset.hour) < last)
            .every((cell) => cell.dataset.allowed === '1');
        if (!rangeIsAvailable) {
            resetSelection();
            if (selectionError) {
                selectionError.hidden = false;
            }
            return;
        }

        const pad = (hour) => String(hour).padStart(2, '0');
        startInput.value = `${selection.origin.date}T${pad(first)}:00`;
        endInput.value = `${selection.origin.date}T${pad(last)}:00`;
        blockDialog.querySelector('[data-calendar-block-summary]').textContent = `${selection.origin.date} ${pad(first)}:00〜${pad(last)}:00`;
        blockDialog.showModal();
    });
    document.addEventListener('pointercancel', (event) => {
        if (gesture && event.pointerId === gesture.pointerId) {
            stopGesture();
            resetSelection();
        }
    });
    blockDialog.querySelector('[data-calendar-block-cancel]')?.addEventListener('click', () => blockDialog.close());
    blockDialog.addEventListener('close', resetSelection);
}

// Keep the regular lesson selectors compact and consistent with the monthly count.
document.querySelectorAll('[data-staff-admission]').forEach((form) => {
    const pattern = form.elements.namedItem('regular_week_pattern');
    if (!pattern) return;
    const count = form.elements.namedItem('monthly_lesson_count');
    const type = form.elements.namedItem('lesson_type');
    const weekday = form.elements.namedItem('weekday');
    const time = form.elements.namedItem('starts_at_time');
    const rows = [...form.querySelectorAll('[data-weekday-schedule-row]')];
    let previousCount = Number(count.value);
    if (previousCount === 2 && !pattern.value && rows[1]) rows[1].querySelector('[data-schedule-week]').value = '3';
    const update = () => {
        const regular = type.value === 'regular';
        const n = Number(count.value);
        if (n !== previousCount) {
            const defaultWeeks = n === 2 ? [1, 3] : Array.from({length: Math.max(0, Math.min(4, n))}, (_, i) => i + 1);
            rows.forEach((row, index) => {
                if (defaultWeeks[index]) row.querySelector('[data-schedule-week]').value = String(defaultWeeks[index]);
            });
            previousCount = n;
        }
        rows.forEach((row, index) => {
            row.hidden = index >= Math.max(0, Math.min(4, n));
            row.querySelectorAll('select').forEach((input) => { input.disabled = !regular || row.hidden; });
        });
        [pattern, weekday, time].forEach((input) => { input.disabled = !regular; });
        const entries = rows.slice(0, Math.max(0, Math.min(4, n))).map((row) => ({
            week: row.querySelector('[data-schedule-week]').value,
            weekday: row.querySelector('[data-schedule-weekday]').value,
            label: row.querySelector('[data-schedule-week]').selectedOptions[0].text + (row.querySelector('[data-schedule-weekday]').value === '' ? '曜日未選択' : row.querySelector('[data-schedule-weekday]').selectedOptions[0].text),
        }));
        pattern.value = entries.every((entry) => entry.weekday !== '') ? entries.map((entry) => `${entry.week}:${entry.weekday}`).join(',') : '';
        weekday.value = entries[0]?.weekday ?? '';
        const label = entries.map((entry) => entry.label).join('、');
        form.querySelector('[data-schedule-summary]').textContent = regular
            ? '月' + count.value + '回 · ' + label + ' · ' + (time.value || '時間未選択')
            : 'フレックス：予約ごとに日時を調整します。';
    };
    [...rows.flatMap((row) => [...row.querySelectorAll('select')]), count, type, time].forEach((input) => input.addEventListener('change', update));
    update();
});
