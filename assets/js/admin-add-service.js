initAdminShell('add-service', ['Manajemen Studio', 'Portal Administrasi', 'Tambah Layanan']);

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
  if (!price || !Number.isInteger(duration) || duration < 15 || duration > 240) {
    event.preventDefault();
    errorBox.textContent = 'Nama, harga, dan durasi layanan harus valid (15–240 menit).';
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

function bindImagePreview(inputId, previewId, clearId) {
  const input = document.getElementById(inputId);
  const preview = document.getElementById(previewId);
  const clearBtn = document.getElementById(clearId);
  if (!input || !preview) return;

  const renderEmpty = () => {
    preview.replaceChildren();
    const icon = document.createElement('span');
    icon.className = 'material-symbols-outlined text-[24px] text-slate-400';
    icon.textContent = 'image';
    preview.append(icon);
    if (clearBtn) clearBtn.classList.add('hidden');
  };

  input.addEventListener('change', () => {
    const file = input.files && input.files[0];
    if (!file) {
      renderEmpty();
      return;
    }
    if (file.size > 2 * 1024 * 1024) {
      input.value = '';
      renderEmpty();
      alert('Ukuran foto maksimal 2 MB.');
      return;
    }
    const reader = new FileReader();
    reader.onload = () => {
      preview.replaceChildren();
      const img = document.createElement('img');
      img.src = String(reader.result || '');
      img.alt = 'Preview foto';
      preview.append(img);
      if (clearBtn) clearBtn.classList.remove('hidden');
    };
    reader.readAsDataURL(file);
  });

  clearBtn?.addEventListener('click', () => {
    input.value = '';
    renderEmpty();
  });
}

bindImagePreview('f-image', 'f-image-preview', 'f-image-clear');
bindImagePreview('additional-service-image', 'additional-image-preview', 'additional-image-clear');
