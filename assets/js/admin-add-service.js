initAdminShell('add-service', ['Manajemen Studio', 'Portal Administrasi', 'Layanan', 'Tambah Layanan']);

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
  if (!name || !SERVICE_NAME_PATTERN.test(name)) {
    event.preventDefault();
    errorBox.textContent = 'Nama layanan hanya boleh berisi huruf dan spasi (tanpa angka atau simbol).';
    errorBox.classList.remove('hidden');
    return;
  }
  if (!price || !Number.isInteger(duration) || duration < 15 || duration > 60) {
    event.preventDefault();
    errorBox.textContent = 'Nama, harga, dan durasi layanan harus valid (15–60 menit).';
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
      additionalNameInput.setCustomValidity('Nama layanan tambahan hanya boleh berisi huruf dan spasi (tanpa angka atau simbol).');
      additionalNameInput.reportValidity();
    }
  });
}
