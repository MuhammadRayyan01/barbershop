initAdminShell('dashboard', ['Studio Management', 'Administration Portal']);

const reservationBody = document.getElementById('res-body');
const actionForm = document.getElementById('reservation-action-form');

reservationBody.addEventListener('click', async event => {
  const button = event.target.closest('[data-act]');
  if (!button) return;
  const row = button.closest('.reservation-row');
  if (!row) return;

  if (button.dataset.act === 'detail') {
    const customerMessage = (row.dataset.message || '').trim();
    const details = [
      ['Customer', row.dataset.name], ['Phone', row.dataset.phone], ['Service', row.dataset.service],
      ['Date', row.dataset.date], ['Time', `${row.dataset.time} WIB`],
      ['Total', rupiah(row.dataset.price)], ['Payment', row.dataset.paid === '1' ? 'Paid' : 'Unpaid'],
      ['Reservation status', row.dataset.status],
    ];
    const messageRow = customerMessage !== ''
      ? `<dt class="text-slate-500">Note for barber</dt><dd class="col-span-2 whitespace-pre-wrap rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-900">${esc(customerMessage)}</dd>`
      : `<dt class="text-slate-500">Note for barber</dt><dd class="col-span-2 font-normal text-slate-400">No note provided</dd>`;
    document.getElementById('detail-body').innerHTML = details
      .map(([label, value]) => `<dt class="text-slate-500">${esc(label)}</dt><dd class="col-span-2 font-semibold">${esc(value)}</dd>`)
      .join('') + messageRow;
    openModal('detail-modal');
    return;
  }

  const action = button.dataset.act === 'pay' ? 'mark_paid' : 'cancel';
  if (action === 'cancel') {
    const confirmed = await confirmDialog({
      title: 'Cancel reservation?',
      message: `${row.dataset.name}'s reservation will be cancelled. Refunds will be processed according to the payment method, and the customer will see the updated status on their dashboard.`,
      okLabel: 'Cancel Reservation',
      danger: true,
    });
    if (!confirmed) return;

    const cancelButton = button;
    cancelButton.disabled = true;
    try {
      const response = await fetch('../backend/api/cancel_reservation.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-Token': actionForm.querySelector('[name="csrf_token"]').value,
        },
        body: JSON.stringify({ reservation_id: Number(row.dataset.id) }),
      });
      const result = await response.json();
      if (!response.ok || !result.success) {
        throw new Error(result.message || 'Failed to cancel reservation.');
      }

      let notice = document.getElementById('admin-action-notice');
      if (!notice) {
        notice = document.createElement('div');
        notice.id = 'admin-action-notice';
        notice.className = 'fixed right-5 top-20 z-[70] max-w-md rounded-xl bg-emerald-700 px-5 py-3 text-sm font-semibold text-white shadow-lg';
        document.body.appendChild(notice);
      }
      notice.textContent = result.message || 'Reservation cancelled and refund status updated.';
      window.setTimeout(() => window.location.reload(), 1100);
    } catch (error) {
      cancelButton.disabled = false;
      let notice = document.getElementById('admin-action-notice');
      if (!notice) {
        notice = document.createElement('div');
        notice.id = 'admin-action-notice';
        notice.className = 'fixed right-5 top-20 z-[70] max-w-md rounded-xl bg-red-700 px-5 py-3 text-sm font-semibold text-white shadow-lg';
        document.body.appendChild(notice);
      }
      notice.textContent = error.message || 'Failed to cancel reservation.';
    }
    return;
  }

  document.getElementById('action-reservation-id').value = row.dataset.id;
  document.getElementById('reservation-action').value = action;
  actionForm.requestSubmit();
});

