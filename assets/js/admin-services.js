initAdminShell('services', ['Manajemen Studio', 'Portal Administrasi', 'Layanan']);

const serviceForm = document.getElementById('update-form');
const serviceActionForm = document.getElementById('service-action-form');
const serviceActionType = document.getElementById('service-action-type');
const serviceActionId = document.getElementById('service-action-id');

const ADDITIONAL_API_URL = '../backend/api/admin_additional_services.php';
const additionalModal = document.getElementById('additional-services-modal');
const additionalParentName = document.getElementById('additional-parent-name');
const additionalParentStatus = document.getElementById('additional-parent-status');
const additionalFeedback = document.getElementById('additional-feedback');
const additionalForm = document.getElementById('additional-form');
const additionalFormTitle = document.getElementById('additional-form-title');
const addParentIdInput = document.getElementById('add-svc-parent-id');
const addEditIdInput = document.getElementById('add-svc-edit-id');
const addNameInput = document.getElementById('add-svc-name');
const addPriceInput = document.getElementById('add-svc-price');
const addCancelEditBtn = document.getElementById('add-svc-cancel-edit');
const addSubmitBtn = document.getElementById('add-svc-submit');
const addSubmitLabel = document.getElementById('add-svc-submit-label');
const additionalActiveList = document.getElementById('additional-active-list');
const additionalInactiveList = document.getElementById('additional-inactive-list');
const additionalActiveCount = document.getElementById('additional-active-count');
const additionalInactiveCount = document.getElementById('additional-inactive-count');

const SERVICE_NAME_PATTERN = /^[\p{L}]+(?:\s+[\p{L}]+)*$/u;

let currentAdditionalServiceId = 0;
let currentAdditionalCsrfToken = additionalModal?.dataset.csrfToken || '';
let additionalRequestBusy = false;

function submitServiceAction(action, id) {
  serviceActionType.value = action;
  serviceActionId.value = id;
  serviceActionForm.requestSubmit();
}

function showAdditionalFeedback(message, isSuccess) {
  if (!additionalFeedback) return;
  additionalFeedback.textContent = message;
  additionalFeedback.className = `rounded-xl px-4 py-3 text-sm ${
    isSuccess
      ? 'border border-emerald-200 bg-emerald-50 text-emerald-800'
      : 'border border-red-200 bg-red-50 text-red-700'
  }`;
}

function clearAdditionalFeedback() {
  if (!additionalFeedback) return;
  additionalFeedback.textContent = '';
  additionalFeedback.className = 'hidden rounded-xl px-4 py-3 text-sm';
}

function resetAdditionalForm() {
  if (addEditIdInput) addEditIdInput.value = '';
  if (addNameInput) addNameInput.value = '';
  if (addPriceInput) addPriceInput.value = '';
  if (additionalFormTitle) additionalFormTitle.textContent = 'Tambah Layanan Tambahan';
  if (addSubmitLabel) addSubmitLabel.textContent = 'Simpan Tambahan';
  if (addCancelEditBtn) addCancelEditBtn.classList.add('hidden');
}

function setAdditionalEditMode(item) {
  if (addEditIdInput) addEditIdInput.value = String(item.id);
  if (addNameInput) addNameInput.value = item.name;
  if (addPriceInput) addPriceInput.value = Number(item.price || 0).toLocaleString('id-ID');
  if (additionalFormTitle) additionalFormTitle.textContent = 'Edit Layanan Tambahan';
  if (addSubmitLabel) addSubmitLabel.textContent = 'Simpan Perubahan';
  if (addCancelEditBtn) addCancelEditBtn.classList.remove('hidden');
  clearAdditionalFeedback();
  addNameInput?.focus();
}

function updateServiceBadge(serviceId, totalCount) {
  document.querySelectorAll(`[data-additional-badge="${serviceId}"]`).forEach(badge => {
    badge.textContent = String(totalCount);
  });
}

function renderAdditionalServices(payload) {
  const items = Array.isArray(payload?.items) ? payload.items : [];
  const activeItems = items.filter(item => item.status !== 'inactive');
  const inactiveItems = items.filter(item => item.status === 'inactive');

  if (additionalActiveCount) additionalActiveCount.textContent = `${activeItems.length} aktif`;
  if (additionalInactiveCount) additionalInactiveCount.textContent = `${inactiveItems.length} tidak aktif`;
  updateServiceBadge(currentAdditionalServiceId, items.length);

  if (additionalActiveList) {
    if (activeItems.length === 0) {
      additionalActiveList.innerHTML =
        '<p class="rounded-xl border border-dashed border-slate-200 px-4 py-5 text-center text-xs text-slate-400">Belum ada layanan tambahan aktif untuk layanan ini.</p>';
    } else {
      additionalActiveList.innerHTML = activeItems
        .map(
          item => `
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-100 bg-white px-4 py-3 shadow-sm">
              <div class="min-w-0">
                <p class="font-semibold text-sm text-slate-900">${esc(item.additional_service_name)}</p>
                <p class="text-xs font-bold text-[#0d3b36] mt-0.5">${rupiah(item.additional_service_price)}</p>
              </div>
              <div class="flex items-center gap-2">
                <button type="button"
                        data-add-act="edit"
                        data-id="${item.additional_service_id}"
                        data-name="${esc(item.additional_service_name)}"
                        data-price="${item.additional_service_price}"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-100 text-emerald-900 text-xs font-semibold hover:bg-emerald-200">
                  <span class="material-symbols-outlined text-[15px]">edit</span>Update
                </button>
                <button type="button"
                        data-add-act="deactivate"
                        data-id="${item.additional_service_id}"
                        data-name="${esc(item.additional_service_name)}"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-amber-50 text-amber-800 text-xs font-semibold hover:bg-amber-100">
                  <span class="material-symbols-outlined text-[15px]">inventory_2</span>Nonaktifkan
                </button>
              </div>
            </div>`
        )
        .join('');
    }
  }

  if (additionalInactiveList) {
    if (inactiveItems.length === 0) {
      additionalInactiveList.innerHTML =
        '<p class="rounded-xl border border-dashed border-slate-200 px-4 py-4 text-center text-xs text-slate-400">Tidak ada layanan tambahan yang dinonaktifkan.</p>';
    } else {
      additionalInactiveList.innerHTML = inactiveItems
        .map(
          item => `
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50 px-4 py-3">
              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <p class="font-semibold text-sm text-slate-600">${esc(item.additional_service_name)}</p>
                  <span class="rounded-full bg-slate-200/80 px-2 py-0.5 text-[10px] font-semibold text-slate-600">Tidak aktif</span>
                </div>
                <p class="text-xs font-semibold text-slate-500 mt-0.5">${rupiah(item.additional_service_price)}</p>
              </div>
              <div class="flex items-center gap-2">
                <button type="button"
                        data-add-act="activate"
                        data-id="${item.additional_service_id}"
                        data-name="${esc(item.additional_service_name)}"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 text-emerald-900 text-xs font-semibold hover:bg-emerald-100">
                  <span class="material-symbols-outlined text-[15px]">check_circle</span>Aktifkan
                </button>
                <button type="button"
                        data-add-act="delete"
                        data-id="${item.additional_service_id}"
                        data-name="${esc(item.additional_service_name)}"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs font-semibold hover:bg-red-100">
                  <span class="material-symbols-outlined text-[15px]">delete</span>Hapus
                </button>
              </div>
            </div>`
        )
        .join('');
    }
  }
}

async function openAdditionalServicesModal(serviceId, serviceName, serviceStatus) {
  currentAdditionalServiceId = Number(serviceId) || 0;
  if (!currentAdditionalServiceId || !additionalModal) return;

  if (addParentIdInput) addParentIdInput.value = String(currentAdditionalServiceId);
  if (additionalParentName) additionalParentName.textContent = serviceName || '-';
  if (additionalParentStatus) {
    const isInactive = serviceStatus === 'inactive';
    additionalParentStatus.textContent = isInactive ? 'Tidak aktif' : 'Aktif';
    additionalParentStatus.className = isInactive
      ? 'rounded-full bg-slate-200 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700'
      : 'rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800';
  }

  resetAdditionalForm();
  clearAdditionalFeedback();
  if (additionalActiveList) {
    additionalActiveList.innerHTML = '<p class="py-5 text-center text-xs text-slate-400">Memuat layanan tambahan...</p>';
  }
  if (additionalInactiveList) {
    additionalInactiveList.innerHTML = '';
  }

  openModal('additional-services-modal');

  try {
    const response = await fetch(`${ADDITIONAL_API_URL}?service_id=${encodeURIComponent(currentAdditionalServiceId)}`, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      cache: 'no-store',
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || !result.success) {
      throw new Error(result.message || 'Gagal memuat daftar layanan tambahan.');
    }
    if (result.csrf_token) {
      currentAdditionalCsrfToken = result.csrf_token;
    }
    renderAdditionalServices(result.data);
  } catch (error) {
    showAdditionalFeedback(error.message || 'Daftar layanan tambahan gagal dimuat.', false);
    if (additionalActiveList) {
      additionalActiveList.innerHTML = '<p class="py-4 text-center text-xs text-red-600">Gagal memuat data.</p>';
    }
  }
}

async function sendAdditionalServiceMutation(payload) {
  if (additionalRequestBusy) return null;
  additionalRequestBusy = true;
  if (addSubmitBtn) addSubmitBtn.disabled = true;

  try {
    const response = await fetch(ADDITIONAL_API_URL, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-Token': currentAdditionalCsrfToken,
      },
      body: JSON.stringify(payload),
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || !result.success) {
      throw new Error(result.message || 'Perubahan layanan tambahan gagal disimpan.');
    }
    renderAdditionalServices(result.data);
    showAdditionalFeedback(result.message || 'Perubahan berhasil disimpan.', true);
    return result;
  } catch (error) {
    showAdditionalFeedback(error.message || 'Tidak dapat terhubung ke server.', false);
    return null;
  } finally {
    additionalRequestBusy = false;
    if (addSubmitBtn) addSubmitBtn.disabled = false;
  }
}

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

    if (!name || !SERVICE_NAME_PATTERN.test(name)) {
      showAdditionalFeedback('Nama layanan tambahan hanya boleh berisi huruf dan spasi (tanpa angka atau simbol).', false);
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

serviceForm.addEventListener('submit', event => {
  const name = document.getElementById('f-name').value.trim();
  const price = digitsOnly(document.getElementById('f-price').value);
  const duration = Number(document.getElementById('f-duration').value);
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
  document.getElementById('f-price').value = price;
});

if (serviceForm.dataset.reopen === '1') {
  document.getElementById('f-error').textContent = 'Periksa kembali data layanan sebelum disimpan.';
  document.getElementById('f-error').classList.remove('hidden');
  openModal('update-modal');
}
