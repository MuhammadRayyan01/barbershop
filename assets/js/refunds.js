initAdminShell('refunds', ['Studio Management', 'Administration Portal', 'Refunds & Invoices']);

const refundBody = document.getElementById('ref-body');
const refundForm = document.getElementById('refund-action-form');

refundBody.addEventListener('click', async event => {
  const button = event.target.closest('[data-act]');
  if (!button) return;
  const row = button.closest('.refund-row');
  if (!row) return;

  if (button.dataset.act === 'invoice') {
    const details = [
      ['Invoice No.', row.dataset.invoice], ['Customer', row.dataset.name],
      ['Phone', row.dataset.phone], ['Service', row.dataset.service],
      ['Total Paid', rupiah(row.dataset.price)], ['Status', row.dataset.state],
    ];
    document.getElementById('invoice-body').innerHTML = details
      .map(([label, value]) => `<dt class="text-slate-500">${esc(label)}</dt><dd class="col-span-2 font-semibold">${esc(value)}</dd>`)
      .join('');
    openModal('invoice-modal');
    return;
  }

  const confirmed = await confirmDialog({
    title: 'Confirm manual refund?',
    message: `Please make sure ${rupiah(row.dataset.price)} has already been transferred to ${row.dataset.name}.`,
    okLabel: 'Funds Sent',
  });
  if (!confirmed) return;
  document.getElementById('refund-reservation-id').value = row.dataset.id;
  refundForm.requestSubmit();
});

document.getElementById('btn-print').addEventListener('click', () => window.print());
