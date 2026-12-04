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

  const showMessage = (text, isError = false) => {
    message.textContent = text;
    message.className = `rounded-xl px-4 py-3 text-sm ${isError ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-800'}`;
  };

  const updateSubmitState = () => {
    submitButton.disabled = !(slotSelect.value && consent?.checked);
  };

  const loadSlots = async () => {
    slotSelect.disabled = true;
    submitButton.disabled = true;
    slotSelect.replaceChildren(new Option('Memuat slot…', ''));
    message.classList.add('hidden');
    if (!dateInput.value) return;

    try {
      const response = await fetch(`../backend/api/availability.php?date=${encodeURIComponent(dateInput.value)}`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.message || 'Slot gagal dimuat.');

      const availableSlots = (Array.isArray(result.data) ? result.data : [])
        .filter(slot => slot.is_available === 'available' && !slot.is_full && Number(slot.remaining_capacity) > 0);
      slotSelect.replaceChildren(new Option(
        availableSlots.length ? 'Pilih slot tujuan' : 'Tidak ada slot yang tersedia',
        '',
      ));
      for (const slot of availableSlots) {
        slotSelect.add(new Option(
          `${slot.start_time}–${slot.end_time} · ${slot.remaining_capacity} kapasitas tersisa`,
          String(slot.slot_id),
        ));
      }
      slotSelect.disabled = availableSlots.length === 0;
      showMessage(availableSlots.length
        ? 'Pembayaran dan layanan tetap mengikuti reservasi ini.'
        : 'Tanggal ini tidak memiliki slot terbuka. Pilih tanggal lain.', availableSlots.length === 0);
    } catch (error) {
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
      dialog.showModal();
    });
  });

  dateInput.addEventListener('change', loadSlots);
  slotSelect.addEventListener('change', updateSubmitState);
  consent.addEventListener('change', updateSubmitState);
  document.getElementById('close-reschedule')?.addEventListener('click', () => dialog.close());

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

