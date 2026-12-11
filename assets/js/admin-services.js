initAdminShell('services', ['Manajemen Studio', 'Portal Administrasi', 'Layanan']);

const serviceForm = document.getElementById('update-form');
const addonForm = document.getElementById('update-addon-form');
const serviceActionForm = document.getElementById('service-action-form');
const serviceActionType = document.getElementById('service-action-type');
const serviceActionId = document.getElementById('service-action-id');
const serviceActionAddonId = document.getElementById('service-action-addon-id');

function submitServiceAction(action, id, isAddon = false) {
  serviceActionType.value = action;
  if (isAddon) {
    serviceActionId.value = '';
    if (serviceActionAddonId) serviceActionAddonId.value = id;
  } else {
    serviceActionId.value = id;
    if (serviceActionAddonId) serviceActionAddonId.value = '';
  }
  serviceActionForm.requestSubmit();
}

function renderModalPreview(previewEl, imageUrl) {
  if (!previewEl) return;
  previewEl.replaceChildren();
  if (imageUrl) {
    const img = document.createElement('img');
    img.src = imageUrl;
    img.alt = 'Preview foto';
    previewEl.append(img);
  } else {
    const icon = document.createElement('span');
    icon.className = 'material-symbols-outlined text-[24px] text-slate-400';
    icon.textContent = 'image';
    previewEl.append(icon);
  }
}

function bindModalImageInput(inputId, previewId, removeWrapId, removeCheckboxId) {
  const input = document.getElementById(inputId);
  const preview = document.getElementById(previewId);
  const removeWrap = document.getElementById(removeWrapId);
  const removeCheckbox = document.getElementById(removeCheckboxId);
  let currentSavedUrl = '';

  const reset = savedUrl => {
    currentSavedUrl = savedUrl || '';
    if (input) input.value = '';
    if (removeCheckbox) removeCheckbox.checked = false;
    if (removeWrap) {
      removeWrap.classList.toggle('hidden', !currentSavedUrl);
      removeWrap.classList.toggle('inline-flex', Boolean(currentSavedUrl));
    }
    renderModalPreview(preview, currentSavedUrl);
  };

  input?.addEventListener('change', () => {
    const file = input.files && input.files[0];
    if (!file) {
      renderModalPreview(preview, removeCheckbox?.checked ? '' : currentSavedUrl);
      return;
    }
    if (file.size > 2 * 1024 * 1024) {
      input.value = '';
      alert('Ukuran foto maksimal 2 MB.');
      renderModalPreview(preview, removeCheckbox?.checked ? '' : currentSavedUrl);
      return;
    }
    if (removeCheckbox) removeCheckbox.checked = false;
    const reader = new FileReader();
    reader.onload = () => renderModalPreview(preview, String(reader.result || ''));
    reader.readAsDataURL(file);
  });

  removeCheckbox?.addEventListener('change', () => {
    if (removeCheckbox.checked) {
      if (input) input.value = '';
      renderModalPreview(preview, '');
    } else {
      renderModalPreview(preview, currentSavedUrl);
    }
  });

  return { reset };
}

const serviceImageControl = bindModalImageInput('f-image', 'f-image-preview', 'f-remove-image-wrap', 'f-remove-image');
const addonImageControl = bindModalImageInput('fa-image', 'fa-image-preview', 'fa-remove-image-wrap', 'fa-remove-image');

document.getElementById('svc-body').addEventListener('click', async event => {
  const button = event.target.closest('[data-act]');
  if (!button) return;

  if (button.dataset.act === 'additional') {
    await openAdditionalServicesModal(button.dataset.id, button.dataset.name, button.dataset.status || 'active');
    return;
  }

  if (button.dataset.act === 'edit') {
    document.getElementById('f-id').value = button.dataset.id;
    document.getElementById('f-name').value = button.dataset.name;
    document.getElementById('f-price').value = Number(button.dataset.price).toLocaleString('id-ID');
    document.getElementById('f-desc').value = button.dataset.description;
    document.getElementById('f-duration').value = button.dataset.duration || '30';
    document.getElementById('f-error').classList.add('hidden');
    serviceImageControl.reset(button.dataset.image || '');
    openModal('update-modal');
    return;
  }

  if (button.dataset.act === 'deactivate') {
    const confirmed = await confirmDialog({
      title: 'Nonaktifkan layanan?',
      message: `"${button.dataset.name}" akan dipindahkan ke daftar Layanan Tidak Aktif dan tidak tampil di halaman booking.`,
      okLabel: 'Nonaktifkan',
      danger: false,
    });
    if (!confirmed) return;
    submitServiceAction('deactivate', button.dataset.id);
  }
});

const addonBody = document.getElementById('addon-svc-body');
if (addonBody) {
  addonBody.addEventListener('click', async event => {
    const button = event.target.closest('[data-addon-act]');
    if (!button) return;

    if (button.dataset.addonAct === 'edit') {
      document.getElementById('fa-id').value = button.dataset.id;
      document.getElementById('fa-service-id').value = button.dataset.serviceId || '';
      document.getElementById('fa-name').value = button.dataset.name || '';
      document.getElementById('fa-price').value = Number(button.dataset.price || 0).toLocaleString('id-ID');
      document.getElementById('fa-error').classList.add('hidden');
      addonImageControl.reset(button.dataset.image || '');
      openModal('update-addon-modal');
      return;
    }

    if (button.dataset.addonAct === 'delete') {
      const confirmed = await confirmDialog({
        title: 'Hapus layanan tambahan?',
        message: `"${button.dataset.name}" akan dihapus permanen dari daftar layanan tambahan.`,
        okLabel: 'Hapus',
        danger: true,
      });
      if (!confirmed) return;
      submitServiceAction('delete_additional_service', button.dataset.id, true);
    }
  });
}

const inactiveBody = document.getElementById('inactive-svc-body');
if (inactiveBody) {
  inactiveBody.addEventListener('click', async event => {
    const button = event.target.closest('[data-act]');
    if (!button) return;

    if (button.dataset.act === 'additional') {
      await openAdditionalServicesModal(button.dataset.id, button.dataset.name, button.dataset.status || 'inactive');
      return;
    }

    if (button.dataset.act === 'activate') {
      const confirmed = await confirmDialog({
        title: 'Aktifkan kembali layanan?',
        message: `"${button.dataset.name}" akan tampil kembali di halaman booking pelanggan.`,
        okLabel: 'Aktifkan',
        danger: false,
      });
      if (!confirmed) return;
      submitServiceAction('activate', button.dataset.id);
      return;
    }

    if (button.dataset.act === 'delete') {
      const confirmed = await confirmDialog({
        title: 'Hapus layanan permanen?',
        message: `"${button.dataset.name}" akan dihapus permanen dari database dan tidak dapat dikembalikan.`,
        okLabel: 'Hapus permanen',
        danger: true,
      });
      if (!confirmed) return;
      submitServiceAction('delete', button.dataset.id);
    }
  });
}

if (additionalModal) {
  additionalModal.addEventListener('click', async event => {
    const button = event.target.closest('[data-add-act]');
    if (!button) return;

    const action = button.dataset.addAct;
    const itemId = Number(button.dataset.id) || 0;
    const itemName = button.dataset.name || '';
    if (!itemId) return;

    if (action === 'edit') {
      setAdditionalEditMode({
        id: itemId,
        name: itemName,
        price: Number(button.dataset.price || 0),
      });
      return;
    }

    if (action === 'deactivate') {
      const confirmed = await confirmDialog({
        title: 'Nonaktifkan layanan tambahan?',
        message: `"${itemName}" akan disembunyikan dari pilihan layanan tambahan di halaman booking.`,
        okLabel: 'Nonaktifkan',
        danger: false,
      });
      if (!confirmed) return;
      if (addEditIdInput && Number(addEditIdInput.value) === itemId) {
        resetAdditionalForm();
      }
      await sendAdditionalServiceMutation({
        action: 'deactivate',
        additional_service_id: itemId,
      });
      return;
    }

    if (action === 'activate') {
      const confirmed = await confirmDialog({
        title: 'Aktifkan kembali layanan tambahan?',
        message: `"${itemName}" akan tampil kembali sebagai pilihan tambahan di halaman booking.`,
        okLabel: 'Aktifkan',
        danger: false,
      });
      if (!confirmed) return;
      await sendAdditionalServiceMutation({
        action: 'activate',
        additional_service_id: itemId,
      });
      return;
    }

    if (action === 'delete') {
      const confirmed = await confirmDialog({
        title: 'Hapus layanan tambahan permanen?',
        message: `"${itemName}" akan dihapus permanen dari database dan tidak dapat dikembalikan.`,
        okLabel: 'Hapus permanen',
        danger: true,
      });
      if (!confirmed) return;
      await sendAdditionalServiceMutation({
        action: 'delete',
        additional_service_id: itemId,
      });
    }
  });
}

if (addCancelEditBtn) {
  addCancelEditBtn.addEventListener('click', () => {
    resetAdditionalForm();
    clearAdditionalFeedback();
  });
}

if (addPriceInput) {
  addPriceInput.addEventListener('input', event => {
    const rawDigits = String(event.target.value).replace(/\D/g, '');
    event.target.value = rawDigits === '' ? '' : Number(rawDigits).toLocaleString('id-ID');
  });
}

if (additionalForm) {
  additionalForm.addEventListener('submit', async event => {
    event.preventDefault();
    clearAdditionalFeedback();

    const name = (addNameInput?.value || '').trim();
    const rawPrice = String(addPriceInput?.value || '').replace(/\D/g, '');
    const editId = Number(addEditIdInput?.value || 0);

    if (!name || name.length > 255 || !SERVICE_NAME_PATTERN.test(name)) {
      showAdditionalFeedback('Nama layanan tambahan wajib diisi dan maksimal 255 karakter.', false);
      addNameInput?.focus();
      return;
    }
    if (rawPrice === '' || Number(rawPrice) > 99999999.99) {
      showAdditionalFeedback('Masukkan harga layanan tambahan yang valid.', false);
      addPriceInput?.focus();
      return;
    }

    const payload = editId > 0
      ? {
          action: 'update',
          additional_service_id: editId,
          additional_service_name: name,
          additional_service_price: rawPrice,
        }
      : {
          action: 'create',
          service_id: currentAdditionalServiceId,
          additional_service_name: name,
          additional_service_price: rawPrice,
        };

    const result = await sendAdditionalServiceMutation(payload);
    if (result?.success) {
      resetAdditionalForm();
    }
  });
}

document.getElementById('f-price').addEventListener('input', event => {
  const value = digitsOnly(event.target.value);
  event.target.value = value ? value.toLocaleString('id-ID') : '';
});

const addonPriceInput = document.getElementById('fa-price');
addonPriceInput?.addEventListener('input', event => {
  const value = digitsOnly(event.target.value);
  event.target.value = value ? value.toLocaleString('id-ID') : '';
});

const SERVICE_NAME_PATTERN = /^[\p{L}]+(?:\s+[\p{L}]+)*$/u;

serviceForm.addEventListener('submit', event => {
  const name = document.getElementById('f-name').value.trim();
  const price = digitsOnly(document.getElementById('f-price').value);
  const duration = Number(document.getElementById('f-duration').value);
  const errorBox = document.getElementById('f-error');
  if (!name || name.length > 255 || !SERVICE_NAME_PATTERN.test(name)) {
    event.preventDefault();
    errorBox.textContent = 'Nama layanan wajib diisi dan maksimal 255 karakter.';
    errorBox.classList.remove('hidden');
    return;
  }
  if (!price || !Number.isInteger(duration) || duration < 15 || duration > 60) {
    event.preventDefault();
    errorBox.textContent = 'Nama, harga, dan durasi layanan harus valid (15–60 menit).';
    errorBox.classList.remove('hidden');
    return;
  }
  document.getElementById('f-price').value = price;
});

addonForm?.addEventListener('submit', event => {
  const parentId = document.getElementById('fa-service-id').value;
  const name = document.getElementById('fa-name').value.trim();
  const price = digitsOnly(document.getElementById('fa-price').value);
  const errorBox = document.getElementById('fa-error');
  if (!parentId) {
    event.preventDefault();
    errorBox.textContent = 'Pilih layanan utama terlebih dahulu.';
    errorBox.classList.remove('hidden');
    return;
  }
  if (!name || !SERVICE_NAME_PATTERN.test(name)) {
    event.preventDefault();
    errorBox.textContent = 'Nama layanan tambahan hanya boleh berisi huruf dan spasi (tanpa angka atau simbol).';
    errorBox.classList.remove('hidden');
    return;
  }
  if (!price) {
    event.preventDefault();
    errorBox.textContent = 'Harga layanan tambahan harus valid.';
    errorBox.classList.remove('hidden');
    return;
  }
  document.getElementById('fa-price').value = price;
});

if (serviceForm.dataset.reopen === '1') {
  document.getElementById('f-error').textContent = 'Periksa kembali data layanan sebelum disimpan.';
  document.getElementById('f-error').classList.remove('hidden');
  openModal('update-modal');
}

if (addonForm?.dataset.reopen === '1') {
  document.getElementById('fa-error').textContent = 'Periksa kembali data layanan tambahan sebelum disimpan.';
  document.getElementById('fa-error').classList.remove('hidden');
  openModal('update-addon-modal');
}
