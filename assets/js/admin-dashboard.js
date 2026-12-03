initAdminShell('dashboard', ['Manajemen Studio', 'Portal Administrasi']);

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
      ['Pelanggan', row.dataset.name], ['Telepon', row.dataset.phone], ['Layanan', row.dataset.service],
      ['Tanggal', row.dataset.date], ['Jam', `${row.dataset.time} WIB`],
      ['Total', rupiah(row.dataset.price)], ['Pembayaran', row.dataset.paid === '1' ? 'Lunas' : 'Belum dibayar'],
      ['Status reservasi', row.dataset.status],
    ];
    const messageRow = customerMessage !== ''
      ? `<dt class="text-slate-500">Pesan untuk barber</dt><dd class="col-span-2 whitespace-pre-wrap rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-900">${esc(customerMessage)}</dd>`
      : `<dt class="text-slate-500">Pesan untuk barber</dt><dd class="col-span-2 font-normal text-slate-400">Tidak ada pesan</dd>`;
    document.getElementById('detail-body').innerHTML = details
      .map(([label, value]) => `<dt class="text-slate-500">${esc(label)}</dt><dd class="col-span-2 font-semibold">${esc(value)}</dd>`)
      .join('') + messageRow;
    openModal('detail-modal');
    return;
  }

  if (button.dataset.act === 'pay') {
    document.getElementById('action-reservation-id').value = row.dataset.id;
    document.getElementById('reservation-action').value = 'mark_paid';
    actionForm.requestSubmit();
  }
});

