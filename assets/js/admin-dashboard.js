initAdminShell('dashboard', ['Manajemen Studio', 'Portal Administrasi']);

const reservationBody = document.getElementById('res-body');
const actionForm = document.getElementById('reservation-action-form');
const dateFilter = document.getElementById('date-filter');
const periodInput = document.getElementById('period-input');

if (dateFilter && dateFilter.form) {
  dateFilter.addEventListener('change', () => {
    if (periodInput) periodInput.value = 'date';
    dateFilter.form.requestSubmit();
  });
}

if (reservationBody && actionForm) {
  reservationBody.addEventListener('click', async event => {
    const button = event.target.closest('[data-act]');
    if (!button) return;
    const row = button.closest('.reservation-row');
    if (!row) return;

    if (button.dataset.act === 'detail') {
      const customerMessage = (row.dataset.message || '').trim();
      const additionalService = (row.dataset.additionalService || '').trim();
      const additionalServicePrice = Number(row.dataset.additionalServicePrice || 0);
      const timeRange = row.dataset.endTime
        ? `${row.dataset.time}–${row.dataset.endTime} WIB`
        : `${row.dataset.time} WIB`;

      const additionalServiceRow = additionalService !== ''
        ? `<dt class="text-slate-500">Layanan tambahan</dt><dd class="col-span-2 font-semibold">${esc(additionalService)}${additionalServicePrice > 0 ? ` <span class="font-normal text-slate-500">(${esc(rupiah(additionalServicePrice))})</span>` : ''}</dd>`
        : `<dt class="text-slate-500">Layanan tambahan</dt><dd class="col-span-2 font-normal text-slate-400">Tidak ada</dd>`;

      const detailsBefore = [
        ['Pelanggan', row.dataset.name],
        ['Telepon', row.dataset.phone],
        ['Layanan', row.dataset.service],
      ];
      const detailsAfter = [
        ['Tanggal', row.dataset.date],
        ['Jam', timeRange],
        ['Total', rupiah(row.dataset.price)],
        ['Pembayaran', row.dataset.paymentLabel || 'Belum dibayar'],
        ['Status reservasi', row.dataset.status],
      ];
      const messageRow = customerMessage !== ''
        ? `<dt class="text-slate-500">Pesan untuk barber</dt><dd class="col-span-2 whitespace-pre-wrap rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-900">${esc(customerMessage)}</dd>`
        : `<dt class="text-slate-500">Pesan untuk barber</dt><dd class="col-span-2 font-normal text-slate-400">Tidak ada pesan</dd>`;

      const renderRows = items => items
        .map(([label, value]) => `<dt class="text-slate-500">${esc(label)}</dt><dd class="col-span-2 font-semibold">${esc(value)}</dd>`)
        .join('');

      document.getElementById('detail-body').innerHTML =
        renderRows(detailsBefore) + additionalServiceRow + renderRows(detailsAfter) + messageRow;
      openModal('detail-modal');
      return;
    }

    if (button.dataset.act === 'pay') {
      document.getElementById('action-reservation-id').value = row.dataset.id;
      document.getElementById('reservation-action').value = 'mark_paid';
      actionForm.requestSubmit();
    }
  });
}

document.addEventListener('DOMContentLoaded', () => {
  const dialog = document.getElementById('reschedule-dialog');
  const form = document.getElementById('reschedule-form');
  const dateInput = document.getElementById('reschedule-date');
  const slotSelect = document.getElementById('reschedule-slot');
  const reservationInput = document.getElementById('reschedule-id');
  const customerLabel = document.getElementById('reschedule-customer');
  const currentLabel = document.getElementById('reschedule-current');
  const message = document.getElementById('reschedule-message');
  const submitButton = document.getElementById('submit-reschedule');
  const consent = document.getElementById('reschedule-consent');
  const csrfToken = document.getElementById('admin-dashboard-csrf')?.value
    || document.querySelector('#reservation-action-form input[name="csrf_token"]')?.value
    || '';

  const showActionNotice = (text, isError = false) => {
    let notice = document.getElementById('admin-action-notice');
    if (!notice) {
      notice = document.createElement('div');
      notice.id = 'admin-action-notice';
      notice.setAttribute('role', 'status');
      notice.setAttribute('aria-live', 'polite');
      document.body.appendChild(notice);
    }
    notice.className = `fixed right-5 top-20 z-[70] max-w-md rounded-xl px-5 py-3 text-sm font-semibold text-white shadow-lg ${isError ? 'bg-red-700' : 'bg-emerald-700'}`;
    notice.textContent = text;
  };

  document.querySelectorAll('.cancel-affected-reservation').forEach(button => {
    button.addEventListener('click', async () => {
      const reservationId = Number(button.dataset.reservationId);
      const customerName = button.dataset.customer || 'pelanggan ini';
      if (!reservationId) return;

      const confirmed = await confirmDialog({
        title: 'Batalkan & refund reservasi?',
        message: `Reservasi ${customerName} akan dibatalkan. Pengembalian dana diproses sesuai metode pembayaran, dan pelanggan akan melihat statusnya di dashboard.`,
        okLabel: 'Batalkan & Refund',
        danger: true,
      });
      if (!confirmed) return;

      const originalLabel = button.textContent;
      button.disabled = true;
      button.textContent = 'Memproses…';

      try {
        const response = await fetch('../backend/api/cancel_reservation.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken,
          },
          body: JSON.stringify({ reservation_id: reservationId }),
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok || !result.success) {
          throw new Error(result.message || 'Reservasi gagal dibatalkan.');
        }

        showActionNotice(result.message || 'Reservasi dibatalkan dan status refund diperbarui.');
        window.setTimeout(() => window.location.reload(), 1100);
      } catch (error) {
        button.disabled = false;
        button.textContent = originalLabel;
        showActionNotice(error.message || 'Reservasi gagal dibatalkan.', true);
      }
    });
  });

  if (!dialog || !form || !dateInput || !slotSelect || !submitButton || !message) return;

  const calPrevBtn = document.getElementById('reschedule-cal-prev');
  const calNextBtn = document.getElementById('reschedule-cal-next');
  const calTodayBtn = document.getElementById('reschedule-cal-today');
  const calMonthLabel = document.getElementById('reschedule-cal-month');
  const calGrid = document.getElementById('reschedule-cal-grid');
  const calError = document.getElementById('reschedule-cal-error');
  const calDateLabel = document.getElementById('reschedule-cal-date-label');
  const calSlotSummary = document.getElementById('reschedule-cal-slot-summary');
  const calSlotsContainer = document.getElementById('reschedule-cal-slots');

  const MONTH_NAMES = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
  ];
  const WEEKDAY_NAMES = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

  const calendarState = {
    monthCache: new Map(),
    activeMonth: '',
    selectedDate: '',
    currentReservationDate: '',
    currentReservationHour: '',
    requestSeq: 0,
  };

  const pad2 = n => String(n).padStart(2, '0');

  const formatMonthLabel = monthKey => {
    const [year, month] = String(monthKey || '').split('-').map(Number);
    if (!year || !month || month < 1 || month > 12) return monthKey || '';
    return `${MONTH_NAMES[month - 1]} ${year}`;
  };

  const formatDateHeading = dateKey => {
    const [year, month, day] = String(dateKey || '').split('-').map(Number);
    if (!year || !month || !day) return dateKey || '';
    const dateObj = new Date(Date.UTC(year, month - 1, day));
    return `${WEEKDAY_NAMES[dateObj.getUTCDay()]}, ${pad2(day)} ${MONTH_NAMES[month - 1]} ${year}`;
  };

  const isCurrentReservationSlot = slot => Boolean(
    calendarState.currentReservationDate
    && calendarState.currentReservationHour
    && slot.slot_date === calendarState.currentReservationDate
    && String(slot.start_time || '').slice(0, 2) === calendarState.currentReservationHour
  );

  const isSlotSelectableForReschedule = slot => Boolean(
    slot
    && slot.is_future
    && slot.is_available === 'available'
    && Number(slot.remaining_capacity) > 0
    && !isCurrentReservationSlot(slot)
  );

  const showMessage = (text, isError = false) => {
    message.textContent = text;
    message.className = `rounded-xl px-4 py-3 text-sm ${isError ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-800'}`;
  };

  const updateSubmitState = () => {
    submitButton.disabled = !(slotSelect.value && consent?.checked);
  };

  const populateSlotSelectFromList = (slots, preferredSlotId = '', showNotice = true) => {
    const selectableSlots = (Array.isArray(slots) ? slots : []).filter(isSlotSelectableForReschedule);
    slotSelect.replaceChildren(new Option(
      selectableSlots.length ? 'Pilih slot tujuan' : 'Tidak ada slot yang tersedia',
      '',
    ));

    for (const slot of selectableSlots) {
      slotSelect.add(new Option(
        `${slot.start_time}–${slot.end_time} · ${slot.remaining_capacity} kapasitas tersisa`,
        String(slot.slot_id),
      ));
    }

    slotSelect.disabled = selectableSlots.length === 0;
    if (preferredSlotId && selectableSlots.some(slot => String(slot.slot_id) === String(preferredSlotId))) {
      slotSelect.value = String(preferredSlotId);
    } else {
      slotSelect.value = '';
    }

    updateSubmitState();

    if (showNotice) {
      showMessage(
        selectableSlots.length
          ? 'Pembayaran dan layanan tetap mengikuti reservasi ini.'
          : 'Tanggal ini tidak memiliki slot pengganti yang terbuka. Pilih tanggal lain.',
        selectableSlots.length === 0,
      );
    }
  };

  const renderCalendarSlots = (monthData, dateKey) => {
    if (!calSlotsContainer || !calDateLabel || !calSlotSummary) return;

    calDateLabel.textContent = dateKey ? formatDateHeading(dateKey) : 'Pilih tanggal';
    const daySlots = (monthData?.slots_by_date && dateKey && Array.isArray(monthData.slots_by_date[dateKey]))
      ? monthData.slots_by_date[dateKey]
      : [];

    const selectableCount = daySlots.filter(isSlotSelectableForReschedule).length;
    calSlotSummary.textContent = `${selectableCount} pilihan waktu dapat dipilih sebagai pengganti`;

    calSlotsContainer.replaceChildren();
    if (daySlots.length === 0) {
      const empty = document.createElement('div');
      empty.className = 'rounded-xl border border-dashed border-gray-200 bg-gray-50 p-4 text-xs text-gray-600';
      empty.textContent = 'Tidak ada slot reservasi yang akan datang pada tanggal ini.';
      calSlotsContainer.appendChild(empty);
      return;
    }

    const activeSlotId = dateInput.value === dateKey ? String(slotSelect.value || '') : '';

    daySlots.forEach(slot => {
      const bookedCount = Number(slot.booked_count || 0);
      const slotCapacity = Number(slot.capacity || 0);
      const remainingCapacity = Math.max(0, Number(slot.remaining_capacity ?? (slotCapacity - bookedCount)));
      const slotOpen = slot.is_available === 'available';
      const isCurrent = isCurrentReservationSlot(slot);
      const selectable = isSlotSelectableForReschedule(slot);
      const isSelected = selectable && activeSlotId !== '' && String(slot.slot_id) === activeSlotId;

      let statusLabel;
      let statusClass;
      if (isCurrent) {
        statusLabel = 'Jadwal saat ini';
        statusClass = 'bg-indigo-50 text-indigo-700';
      } else if (!slot.is_future) {
        statusLabel = 'Waktu lewat';
        statusClass = 'bg-gray-100 text-gray-600';
      } else if (!slotOpen) {
        statusLabel = 'Ditutup admin';
        statusClass = 'bg-rose-50 text-rose-700';
      } else if (remainingCapacity === 0) {
        statusLabel = 'Penuh';
        statusClass = 'bg-amber-50 text-amber-800';
      } else {
        statusLabel = `${remainingCapacity} dari ${slotCapacity} barber tersedia`;
        statusClass = 'bg-emerald-50 text-emerald-800';
      }

      const card = document.createElement(selectable ? 'button' : 'article');
      if (selectable) {
        card.type = 'button';
        card.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
      }
      card.className = [
        'w-full rounded-xl border p-3.5 text-left transition',
        isSelected
          ? 'border-2 border-[#0d3b36] bg-[#e8f3ee] shadow-sm'
          : selectable
            ? 'border-gray-100 bg-white shadow-sm hover:border-[#0d3b36] hover:bg-[#f6fbf8] cursor-pointer'
            : 'border-gray-100 bg-gray-50/70 opacity-75',
      ].join(' ');

      const topRow = document.createElement('div');
      topRow.className = 'flex flex-wrap items-start justify-between gap-2';

      const leftInfo = document.createElement('div');
      const timeTitle = document.createElement('p');
      timeTitle.className = 'text-sm font-bold text-[#0d3b36]';
      timeTitle.textContent = `${slot.start_time}–${slot.end_time}`;

      const capText = document.createElement('p');
      capText.className = 'mt-0.5 text-xs text-gray-600';
      capText.textContent = `${bookedCount} / ${slotCapacity} kapasitas terpakai`;

      leftInfo.append(timeTitle, capText);

      const badge = document.createElement('span');
      badge.className = `rounded-full px-2.5 py-1 text-[11px] font-semibold ${statusClass}`;
      badge.textContent = isSelected ? 'Dipilih' : statusLabel;

      topRow.append(leftInfo, badge);
      card.appendChild(topRow);

      if (selectable) {
        card.addEventListener('click', () => {
          dateInput.value = slot.slot_date;
          calendarState.selectedDate = slot.slot_date;
          populateSlotSelectFromList(daySlots, String(slot.slot_id), false);
          showMessage(`Slot ${formatDateHeading(slot.slot_date)} pukul ${slot.start_time}–${slot.end_time} WIB dipilih.`);
          renderCalendarGrid(monthData);
          renderCalendarSlots(monthData, slot.slot_date);
        });
      }

      calSlotsContainer.appendChild(card);
    });
  };

  const renderCalendarGrid = monthData => {
    if (!calGrid || !calMonthLabel || !monthData) return;

    calMonthLabel.textContent = formatMonthLabel(monthData.month);
    if (calPrevBtn) {
      calPrevBtn.disabled = !monthData.can_go_previous;
      calPrevBtn.dataset.month = monthData.previous_month || '';
    }
    if (calNextBtn) {
      calNextBtn.disabled = !monthData.can_go_next;
      calNextBtn.dataset.month = monthData.next_month || '';
    }
    if (calTodayBtn) {
      calTodayBtn.dataset.month = monthData.current_month || '';
      calTodayBtn.dataset.date = monthData.today || '';
    }

    const [year, month] = String(monthData.month).split('-').map(Number);
    const daysInMonth = Number(monthData.days_in_month || 0);
    const firstWeekday = Number(monthData.first_weekday || 1);
    const todayKey = String(monthData.today || '');
    const slotsByDate = monthData.slots_by_date || {};

    calGrid.replaceChildren();

    for (let blank = 1; blank < firstWeekday; blank += 1) {
      const spacer = document.createElement('span');
      spacer.setAttribute('aria-hidden', 'true');
      spacer.className = 'min-h-16 rounded-xl';
      calGrid.appendChild(spacer);
    }

    for (let day = 1; day <= daysInMonth; day += 1) {
      const dateKey = `${year}-${pad2(month)}-${pad2(day)}`;
      const daySlots = Array.isArray(slotsByDate[dateKey]) ? slotsByDate[dateKey] : [];
      const availableTimes = daySlots.filter(isSlotSelectableForReschedule).length;
      const isPast = dateKey < todayKey;
      const isToday = dateKey === todayKey;
      const isSelected = dateKey === calendarState.selectedDate;
      const isCurrentBookingDay = dateKey === calendarState.currentReservationDate;

      let dayStatus;
      if (isPast) {
        dayStatus = 'Sudah lewat';
      } else if (daySlots.length === 0) {
        dayStatus = isToday ? 'Tidak ada tersisa' : 'Belum tersedia';
      } else if (availableTimes > 0) {
        dayStatus = `${availableTimes} waktu tersedia`;
      } else {
        dayStatus = 'Tidak tersedia';
      }

      if (isPast) {
        const pastCell = document.createElement('div');
        pastCell.setAttribute('aria-disabled', 'true');
        pastCell.setAttribute('aria-label', `${day} ${formatMonthLabel(monthData.month)}, tanggal sudah lewat`);
        pastCell.className = 'flex min-h-16 cursor-not-allowed flex-col rounded-xl border border-gray-100 bg-gray-100 p-2 text-left text-gray-400 opacity-60';

        const dayNum = document.createElement('span');
        dayNum.className = 'text-xs font-medium';
        dayNum.textContent = String(day);

        const statusSpan = document.createElement('span');
        statusSpan.className = 'mt-auto text-[10px] font-semibold leading-tight';
        statusSpan.textContent = dayStatus;

        pastCell.append(dayNum, statusSpan);
        calGrid.appendChild(pastCell);
        continue;
      }

      const dayBtn = document.createElement('button');
      dayBtn.type = 'button';
      dayBtn.setAttribute('aria-label', `${day} ${formatMonthLabel(monthData.month)}, ${dayStatus}`);
      dayBtn.setAttribute('aria-current', isSelected ? 'date' : 'false');
      dayBtn.className = [
        'flex min-h-16 flex-col rounded-xl border p-2 text-left transition hover:border-[#0d3b36]',
        isSelected ? 'border-[#0d3b36] bg-[#e8f3ee]' : 'border-gray-100 bg-white',
      ].join(' ');

      const headRow = document.createElement('span');
      headRow.className = 'flex items-center justify-between gap-1';

      const dayNum = document.createElement('span');
      dayNum.className = `text-xs ${isToday ? 'font-extrabold text-[#0d3b36]' : 'font-medium text-gray-800'}`;
      dayNum.textContent = String(day);
      headRow.appendChild(dayNum);

      if (isCurrentBookingDay) {
        const dot = document.createElement('span');
        dot.className = 'h-1.5 w-1.5 shrink-0 rounded-full bg-indigo-500';
        dot.title = 'Tanggal reservasi saat ini';
        headRow.appendChild(dot);
      }

      const statusSpan = document.createElement('span');
      statusSpan.className = `mt-auto text-[10px] font-semibold leading-tight ${availableTimes > 0 ? 'text-[#0d3b36]' : 'text-gray-400'}`;
      statusSpan.textContent = dayStatus;

      dayBtn.append(headRow, statusSpan);
      dayBtn.addEventListener('click', () => {
        calendarState.selectedDate = dateKey;
        dateInput.value = dateKey;
        populateSlotSelectFromList(daySlots, '', true);
        renderCalendarGrid(monthData);
        renderCalendarSlots(monthData, dateKey);
      });

      calGrid.appendChild(dayBtn);
    }
  };

  const fetchCalendarMonth = async monthKey => {
    if (calendarState.monthCache.has(monthKey)) {
      return calendarState.monthCache.get(monthKey);
    }

    const url = monthKey
      ? `../backend/api/admin_schedule.php?month=${encodeURIComponent(monthKey)}`
      : '../backend/api/admin_schedule.php';
    const response = await fetch(url, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || !result.success || !result.data) {
      throw new Error(result.message || 'Ketersediaan kalender gagal dimuat.');
    }

    calendarState.monthCache.set(result.data.month, result.data);
    return result.data;
  };

  const loadCalendarMonth = async (monthKey, options = {}) => {
    const {
      targetDate = '',
      syncFormInput = false,
      preferredSlotId = '',
    } = options;
    const seq = ++calendarState.requestSeq;

    if (calError) {
      calError.classList.add('hidden');
      calError.textContent = '';
    }
    if (!calendarState.monthCache.has(monthKey) && calGrid) {
      calGrid.innerHTML = '<div class="col-span-7 rounded-xl border border-gray-100 bg-white px-4 py-10 text-center text-xs text-gray-500">Memuat ketersediaan kalender…</div>';
      if (calSlotSummary) calSlotSummary.textContent = 'Memuat ketersediaan jadwal…';
      if (calSlotsContainer) calSlotsContainer.replaceChildren();
    }

    try {
      const monthData = await fetchCalendarMonth(monthKey);
      if (seq !== calendarState.requestSeq) return;

      calendarState.activeMonth = monthData.month;
      const monthPrefix = `${monthData.month}-`;
      const defaultDate = monthData.today.startsWith(monthPrefix)
        ? monthData.today
        : `${monthData.month}-01`;

      let resolvedDate = defaultDate;
      if (targetDate && targetDate.startsWith(monthPrefix) && targetDate >= monthData.today) {
        resolvedDate = targetDate;
      }

      calendarState.selectedDate = resolvedDate;
      renderCalendarGrid(monthData);
      renderCalendarSlots(monthData, resolvedDate);

      if (syncFormInput) {
        dateInput.value = resolvedDate;
        const daySlots = monthData.slots_by_date?.[resolvedDate] || [];
        populateSlotSelectFromList(daySlots, preferredSlotId, true);
        renderCalendarSlots(monthData, resolvedDate);
      }
    } catch (error) {
      if (seq !== calendarState.requestSeq) return;
      if (calError) {
        calError.textContent = error.message || 'Ketersediaan kalender gagal dimuat.';
        calError.classList.remove('hidden');
      }
      if (calGrid) {
        calGrid.innerHTML = '<div class="col-span-7 rounded-xl border border-red-100 bg-red-50 px-4 py-8 text-center text-xs text-red-700">Kalender gagal dimuat. Anda tetap dapat memilih tanggal secara manual di formulir.</div>';
      }
      if (calSlotSummary) {
        calSlotSummary.textContent = 'Ketersediaan belum dapat dipastikan';
      }
    }
  };

  const loadSlots = async () => {
    slotSelect.disabled = true;
    submitButton.disabled = true;
    slotSelect.replaceChildren(new Option('Memuat slot…', ''));
    message.classList.add('hidden');
    if (!dateInput.value) return;

    const requestedDate = dateInput.value;
    const targetMonth = requestedDate.slice(0, 7);
    const seq = ++calendarState.requestSeq;
    try {
      const monthData = await fetchCalendarMonth(targetMonth);
      if (seq !== calendarState.requestSeq) return;
      if (monthData.month === targetMonth) {
        calendarState.activeMonth = monthData.month;
        calendarState.selectedDate = requestedDate;
        const daySlots = monthData.slots_by_date?.[requestedDate] || [];
        populateSlotSelectFromList(daySlots, '', true);
        renderCalendarGrid(monthData);
        renderCalendarSlots(monthData, requestedDate);
        return;
      }
    } catch {
      if (seq !== calendarState.requestSeq) return;
      // Fall back to single-date availability endpoint if monthly view fails.
    }

    try {
      const response = await fetch(`../backend/api/availability.php?date=${encodeURIComponent(requestedDate)}`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      const result = await response.json();
      if (seq !== calendarState.requestSeq) return;
      if (!response.ok || !result.success) throw new Error(result.message || 'Slot gagal dimuat.');

      const normalizedSlots = (Array.isArray(result.data) ? result.data : []).map(slot => ({
        ...slot,
        is_future: true,
      }));
      populateSlotSelectFromList(normalizedSlots, '', true);
    } catch (error) {
      if (seq !== calendarState.requestSeq) return;
      slotSelect.replaceChildren(new Option('Gagal memuat slot', ''));
      showMessage(error.message || 'Slot gagal dimuat.', true);
    }
  };

  document.querySelectorAll('.open-reschedule').forEach(button => {
    button.addEventListener('click', () => {
      reservationInput.value = button.dataset.reservationId || '';
      customerLabel.textContent = `Pelanggan: ${button.dataset.customer || ''}`;
      currentLabel.textContent = `Jadwal saat ini: ${button.dataset.current || ''}`;
      dateInput.value = '';
      consent.checked = false;
      slotSelect.replaceChildren(new Option('Pilih tanggal terlebih dahulu', ''));
      slotSelect.disabled = true;
      submitButton.disabled = true;
      message.className = 'hidden rounded-xl px-4 py-3 text-sm';

      calendarState.monthCache.clear();
      calendarState.currentReservationDate = button.dataset.currentDate || '';
      calendarState.currentReservationHour = button.dataset.currentHour || '';
      const initialMonth = calendarState.currentReservationDate
        ? calendarState.currentReservationDate.slice(0, 7)
        : '';

      dialog.showModal();
      loadCalendarMonth(initialMonth, {
        targetDate: calendarState.currentReservationDate,
        syncFormInput: false,
      });
    });
  });

  calPrevBtn?.addEventListener('click', () => {
    if (calPrevBtn.disabled || !calPrevBtn.dataset.month) return;
    loadCalendarMonth(calPrevBtn.dataset.month, { syncFormInput: false });
  });

  calNextBtn?.addEventListener('click', () => {
    if (calNextBtn.disabled || !calNextBtn.dataset.month) return;
    loadCalendarMonth(calNextBtn.dataset.month, { syncFormInput: false });
  });

  calTodayBtn?.addEventListener('click', () => {
    loadCalendarMonth(calTodayBtn.dataset.month || '', {
      targetDate: calTodayBtn.dataset.date || '',
      syncFormInput: true,
    });
  });

  dateInput.addEventListener('change', loadSlots);
  slotSelect.addEventListener('change', () => {
    updateSubmitState();
    const monthData = calendarState.monthCache.get(calendarState.activeMonth);
    if (monthData && calendarState.selectedDate) {
      renderCalendarSlots(monthData, calendarState.selectedDate);
    }
  });
  consent.addEventListener('change', updateSubmitState);
  document.getElementById('close-reschedule')?.addEventListener('click', () => dialog.close());
  document.getElementById('close-reschedule-top')?.addEventListener('click', () => dialog.close());

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (!reservationInput.value || !slotSelect.value || !consent.checked) return;
    submitButton.disabled = true;
    submitButton.textContent = 'Menyimpan…';
    try {
      const response = await fetch('../backend/api/admin_reschedule_reservation.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
          Accept: 'application/json',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
          reservation_id: Number(reservationInput.value),
          slot_id: Number(slotSelect.value),
          customer_agreed: consent.checked,
          reason: document.getElementById('reschedule-reason').value,
        }),
      });
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.message || 'Jadwal gagal dipindahkan.');
      showMessage(result.message || 'Jadwal reservasi berhasil dipindahkan.');
      window.setTimeout(() => window.location.reload(), 700);
    } catch (error) {
      showMessage(error.message || 'Jadwal gagal dipindahkan.', true);
      updateSubmitState();
    } finally {
      submitButton.textContent = 'Pindahkan reservasi';
    }
  });
});

