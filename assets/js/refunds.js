initAdminShell('refunds', ['Manajemen Studio', 'Portal Administrasi', 'Pengembalian Dana & Nota']);

const refundBody = document.getElementById('ref-body');
const refundForm = document.getElementById('refund-action-form');
const filterForm = document.getElementById('refund-filter-form');
const statusFilter = document.getElementById('status-filter');
const rangeFilter = document.getElementById('range-filter');
const singleDateWrap = document.getElementById('single-date-wrap');
const singleDateInput = document.getElementById('date-filter');
const customRangeWrap = document.getElementById('custom-range-wrap');
const startDateInput = document.getElementById('start-date');
const endDateInput = document.getElementById('end-date');

function syncDateFilterControls(shouldSubmitOnAll = false) {
  if (!rangeFilter) return;
  const mode = rangeFilter.value;
  const isDay = mode === 'day';
  const isCustom = mode === 'custom';

  if (singleDateWrap) {
    singleDateWrap.classList.toggle('hidden', !isDay);
    singleDateWrap.classList.toggle('flex', isDay);
  }
  if (singleDateInput) {
    singleDateInput.disabled = !isDay;
  }

  if (customRangeWrap) {
    customRangeWrap.classList.toggle('hidden', !isCustom);
    customRangeWrap.classList.toggle('flex', isCustom);
  }
  if (startDateInput) startDateInput.disabled = !isCustom;
  if (endDateInput) endDateInput.disabled = !isCustom;

  if (shouldSubmitOnAll && mode === 'all' && filterForm) {
    filterForm.requestSubmit();
  }
}

if (rangeFilter) {
  syncDateFilterControls(false);
  rangeFilter.addEventListener('change', () => {
    syncDateFilterControls(true);
    if (rangeFilter.value === 'day' && singleDateInput) {
      singleDateInput.focus();
    } else if (rangeFilter.value === 'custom' && startDateInput) {
      startDateInput.focus();
    }
  });
}

if (singleDateInput && filterForm) {
  singleDateInput.addEventListener('change', () => {
    if (rangeFilter?.value === 'day') {
      filterForm.requestSubmit();
    }
  });
}

if (statusFilter && filterForm) {
  statusFilter.addEventListener('change', () => {
    filterForm.requestSubmit();
  });
}

refundBody.addEventListener('click', async event => {
  const button = event.target.closest('[data-act]');
  if (!button) return;
  const row = button.closest('.refund-row');
  if (!row) return;

  if (button.dataset.act === 'invoice') {
    const details = [
      ['No. Invoice', row.dataset.invoice], ['Pelanggan', row.dataset.name],
      ['Telepon', row.dataset.phone], ['Layanan', row.dataset.service],
      ...(row.dataset.date ? [['Tanggal', row.dataset.date]] : []),
      ['Total Bayar', rupiah(row.dataset.price)],
      ['Metode Refund', row.dataset.refundMethod === 'manual' ? 'Manual (transfer toko)' : 'Midtrans Gateway'],
      ...(row.dataset.refundDestination ? [['Tujuan Refund', row.dataset.refundDestination]] : []),
      ...(row.dataset.refundReason ? [['Alasan', row.dataset.refundReason]] : []),
      ['Status', row.dataset.state],
    ];
    document.getElementById('invoice-body').innerHTML = details
      .map(([label, value]) => `<dt class="text-slate-500">${esc(label)}</dt><dd class="col-span-2 font-semibold">${esc(value)}</dd>`)
      .join('');
    openModal('invoice-modal');
    return;
  }

  const destinationText = row.dataset.refundDestination
    ? ` ke ${row.dataset.refundDestination}`
    : ' (pelanggan belum mengisi rekening/e-wallet tujuan — konfirmasi terlebih dahulu)';

  const confirmed = await confirmDialog({
    title: 'Konfirmasi refund manual?',
    message: `Pastikan dana ${rupiah(row.dataset.price)} benar-benar sudah dikirim kepada ${row.dataset.name}${destinationText}.`,
    okLabel: 'Dana sudah dikirim',
  });
  if (!confirmed) return;
  document.getElementById('refund-reservation-id').value = row.dataset.id;
  refundForm.requestSubmit();
});

document.getElementById('btn-print').addEventListener('click', () => window.print());
