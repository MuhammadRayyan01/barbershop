initAdminShell('services', ['Studio Management', 'Administration Portal', 'Services']);

const serviceForm = document.getElementById('update-form');
const serviceActionForm = document.getElementById('service-action-form');
const serviceActionType = document.getElementById('service-action-type');
const serviceActionId = document.getElementById('service-action-id');

<<<<<<< HEAD
=======
function submitServiceAction(action, id) {
  serviceActionType.value = action;
  serviceActionId.value = id;
  serviceActionForm.requestSubmit();
}

>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
document.getElementById('svc-body').addEventListener('click', async event => {
  const button = event.target.closest('[data-act]');
  if (!button) return;

  if (button.dataset.act === 'edit') {
    document.getElementById('f-id').value = button.dataset.id;
    document.getElementById('f-name').value = button.dataset.name;
    document.getElementById('f-price').value = Number(button.dataset.price).toLocaleString('id-ID');
    document.getElementById('f-desc').value = button.dataset.description;
    document.getElementById('f-duration').value = button.dataset.duration || '30';
    document.getElementById('f-error').classList.add('hidden');
    openModal('update-modal');
    return;
  }

  if (button.dataset.act === 'deactivate') {
    const confirmed = await confirmDialog({
      title: 'Deactivate service?',
      message: `"${button.dataset.name}" will be moved to Inactive Services and hidden from the booking page.`,
      okLabel: 'Deactivate',
      danger: false,
    });
    if (!confirmed) return;
    submitServiceAction('deactivate', button.dataset.id);
  }
});

const inactiveBody = document.getElementById('inactive-svc-body');
if (inactiveBody) {
  inactiveBody.addEventListener('click', async event => {
    const button = event.target.closest('[data-act]');
    if (!button) return;

    if (button.dataset.act === 'activate') {
      const confirmed = await confirmDialog({
        title: 'Reactivate service?',
        message: `"${button.dataset.name}" will be visible again on the customer booking page.`,
        okLabel: 'Activate',
        danger: false,
      });
      if (!confirmed) return;
      submitServiceAction('activate', button.dataset.id);
      return;
    }

    if (button.dataset.act === 'delete') {
      const confirmed = await confirmDialog({
        title: 'Permanently delete service?',
        message: `"${button.dataset.name}" will be permanently deleted from the database and cannot be recovered.`,
        okLabel: 'Delete Permanently',
        danger: true,
      });
      if (!confirmed) return;
      submitServiceAction('delete', button.dataset.id);
    }
  });
}

document.getElementById('f-price').addEventListener('input', event => {
  const value = digitsOnly(event.target.value);
  event.target.value = value ? value.toLocaleString('id-ID') : '';
});

const SERVICE_NAME_PATTERN = /^[\p{L}]+(?:\s+[\p{L}]+)*$/u;

serviceForm.addEventListener('submit', event => {
  const name = document.getElementById('f-name').value.trim();
  const price = digitsOnly(document.getElementById('f-price').value);
  const duration = Number(document.getElementById('f-duration').value);
  const errorBox = document.getElementById('f-error');
<<<<<<< HEAD
  if (!name || !price || !Number.isInteger(duration) || duration < 15 || duration > 240) {
    event.preventDefault();
    errorBox.textContent = 'Nama, harga, dan durasi layanan harus valid (15–240 menit).';
=======
  if (!name || !SERVICE_NAME_PATTERN.test(name)) {
    event.preventDefault();
    errorBox.textContent = 'Service name may only contain letters and spaces (no numbers or symbols).';
    errorBox.classList.remove('hidden');
    return;
  }
  if (!price || !Number.isInteger(duration) || duration < 15 || duration > 240) {
    event.preventDefault();
    errorBox.textContent = 'Service name, price, and duration must be valid (15–240 minutes).';
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
    errorBox.classList.remove('hidden');
    return;
  }
  document.getElementById('f-price').value = price;
});

if (serviceForm.dataset.reopen === '1') {
  document.getElementById('f-error').textContent = 'Please check the service details before saving.';
  document.getElementById('f-error').classList.remove('hidden');
  openModal('update-modal');
}
