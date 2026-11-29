initAdminShell('add-service', ['Studio Management', 'Administration Portal', 'Add Service']);

const addForm = document.getElementById('add-form');
const priceInput = document.getElementById('f-price');
const durationInput = document.getElementById('f-duration');

priceInput.addEventListener('input', event => {
  const value = digitsOnly(event.target.value);
  event.target.value = value ? value.toLocaleString('id-ID') : '';
});

const SERVICE_NAME_PATTERN = /^[\p{L}]+(?:\s+[\p{L}]+)*$/u;

addForm.addEventListener('submit', event => {
  const name = document.getElementById('f-name').value.trim();
  const price = digitsOnly(priceInput.value);
  const duration = Number(durationInput.value);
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
  priceInput.value = price;
});

const additionalNameInput = document.getElementById('additional-service-name');
if (additionalNameInput && additionalNameInput.form) {
  additionalNameInput.addEventListener('input', () => {
    additionalNameInput.setCustomValidity('');
  });
  additionalNameInput.form.addEventListener('submit', event => {
    const addName = additionalNameInput.value.trim();
    if (!addName || !SERVICE_NAME_PATTERN.test(addName)) {
      event.preventDefault();
      additionalNameInput.setCustomValidity('Additional service name may only contain letters and spaces (no numbers or symbols).');
      additionalNameInput.reportValidity();
    }
  });
}
