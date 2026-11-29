initAdminShell('slots', ['Studio Management', 'Administration Portal', 'Date Time Slot']);

const bulkForm = document.getElementById('bulk-slots-form');
const statusText = document.getElementById('slot-changes-status');

if (bulkForm) {
  const selects = Array.from(bulkForm.querySelectorAll('.slot-capacity-select'));

  const updateChangeSummary = () => {
    let changedCount = 0;
    selects.forEach(select => {
      const changed = select.value !== select.dataset.initial;
      select.classList.toggle('border-[#0d3b36]', changed);
      select.classList.toggle('bg-emerald-50', changed);
      if (changed) changedCount++;
    });

    if (statusText) {
      statusText.textContent = changedCount > 0
        ? `${changedCount} slot(s) modified and unsaved.`
        : 'Edit multiple slots at once, then click Save Changes.';
      statusText.classList.toggle('text-emerald-800', changedCount > 0);
      statusText.classList.toggle('text-slate-500', changedCount === 0);
    }
  };

  bulkForm.addEventListener('change', event => {
    if (event.target.classList.contains('slot-capacity-select')) {
      updateChangeSummary();
    }
  });

  bulkForm.addEventListener('submit', async event => {
    if (bulkForm.dataset.confirmed === '1') {
      delete bulkForm.dataset.confirmed;
      return;
    }

    const closingHours = selects
      .filter(select => select.value === '0' && select.dataset.initial !== '0')
      .map(select => select.dataset.hour);

    if (closingHours.length === 0) return;

    event.preventDefault();
    const confirmed = await confirmDialog({
      title: 'Save & close time slots?',
      message: `Time slot(s) at ${closingHours.join(', ')} WIB will be closed and hidden from customer booking.`,
      okLabel: 'Save Changes',
      danger: true,
    });
    if (!confirmed) return;
    bulkForm.dataset.confirmed = '1';
    bulkForm.requestSubmit();
  });
}
