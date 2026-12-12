(() => {
  const form = document.getElementById('reservation-search-form');
  const input = document.getElementById('reservation-search');
  const reset = document.getElementById('reservation-search-reset');
  const loading = document.getElementById('reservation-loading');
  const sections = document.getElementById('reservation-sections');
  const error = document.getElementById('reservation-page-error');
  const csrfToken = sections?.dataset.csrfToken || '';
  const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

  const isTruthyFlag = value => value === true || value === 'true' || value === 't' || value === 1 || value === '1';

  const element = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  };

  function promptRefundDestination(existing = null) {
    return new Promise(resolve => {
      const overlay = element('div', 'fixed inset-0 z-[100] flex items-center justify-center bg-black/40 p-4');
      const modal = element('div', 'w-full max-w-md rounded-2xl bg-white p-6 shadow-xl');
      modal.setAttribute('role', 'dialog');
      modal.setAttribute('aria-modal', 'true');

      modal.append(
        element('h2', 'text-lg font-bold text-[#123f3a]', 'Tujuan Pengembalian Dana Manual'),
        element('p', 'mt-2 text-sm text-gray-600', 'Masukkan rekening bank atau e-wallet Anda agar barbershop dapat mengirimkan pengembalian dana.')
      );

      const form = element('form', 'mt-4 space-y-3');
      const makeField = (labelText, name, placeholder, value) => {
        const label = element('label', 'block text-xs font-semibold text-gray-700', labelText);
        const field = document.createElement('input');
        field.type = 'text';
        field.name = name;
        field.required = true;
        field.placeholder = placeholder;
        field.value = value || '';
        field.className = 'mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal text-gray-900 outline-none focus:border-[#0d3b36]';
        label.append(field);
        return { label, field };
      };

      const channelField = makeField('Bank atau E-Wallet', 'channel', 'BCA, Mandiri, GoPay, OVO, DANA', existing?.channel);
      const accountField = makeField('Nomor Rekening / Nomor HP E-Wallet', 'account', '1234567890 atau 08123456789', existing?.account);
      const nameField = makeField('Nama Pemilik Rekening / Akun', 'name', 'Nama sesuai rekening/akun', existing?.name);
      const validationMsg = element('p', 'hidden text-xs font-medium text-red-600');

      const footer = element('div', 'mt-5 flex justify-end gap-2');
      const cancelBtn = element('button', 'rounded-lg px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-100', 'Batal');
      cancelBtn.type = 'button';
      const saveBtn = element('button', 'rounded-lg bg-[#0d3b36] px-4 py-2 text-sm font-semibold text-white hover:bg-[#082724]', 'Simpan');
      saveBtn.type = 'submit';
      footer.append(cancelBtn, saveBtn);

      form.append(channelField.label, accountField.label, nameField.label, validationMsg, footer);
      modal.append(form);
      overlay.append(modal);
      document.body.append(overlay);

      const close = val => {
        overlay.remove();
        resolve(val);
      };

      cancelBtn.addEventListener('click', () => close(null));
      overlay.addEventListener('click', event => { if (event.target === overlay) close(null); });
      form.addEventListener('submit', event => {
        event.preventDefault();
        const channel = channelField.field.value.trim();
        const account = accountField.field.value.trim();
        const name = nameField.field.value.trim();
        if (channel.length < 2 || account.length < 4 || name.length < 2) {
          validationMsg.textContent = 'Mohon lengkapi seluruh data rekening atau e-wallet.';
          validationMsg.classList.remove('hidden');
          return;
        }
        close({ channel, account, name });
      });
      channelField.field.focus();
    });
  }

  async function submitRefundAction(reservation, button, isDestinationUpdate = false) {
    if (!csrfToken) {
      error.textContent = 'Token keamanan tidak ditemukan. Silakan muat ulang halaman.';
      error.classList.remove('hidden');
      return;
    }

    const existing = reservation.refund_destination_channel && reservation.refund_destination_account && reservation.refund_destination_name
      ? {
          channel: reservation.refund_destination_channel,
          account: reservation.refund_destination_account,
          name: reservation.refund_destination_name,
        }
      : null;

    let refundDestination = null;
    if (isDestinationUpdate) {
      refundDestination = await promptRefundDestination(existing);
      if (!refundDestination) return;
    }

    const originalText = button.textContent;
    button.disabled = true;
    button.textContent = 'Memproses...';

    try {
      const payload = { reservation_id: Number(reservation.reservation_id) };
      if (refundDestination) payload.refund_destination = refundDestination;

      const response = await fetch('../../backend/api/cancel_reservation.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify(payload),
      });
      const result = await response.json();
      if (!response.ok || !result.success) {
        throw new Error(result.message || 'Gagal memperbarui status refund.');
      }
      await loadReservations(input.value.trim());
    } catch (actionError) {
      error.textContent = actionError.message || 'Gagal memperbarui status refund.';
      error.classList.remove('hidden');
      button.disabled = false;
      button.textContent = originalText;
    }
  }

  const dateLabel = value => {
    const [year, month, day] = String(value).slice(0, 10).split('-').map(Number);
    return `${day} ${monthNames[month - 1]} ${year}`;
  };

  const money = value => `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value) || 0)}`;

  function renderReservation(reservation) {
    const article = element('article', 'flex flex-col gap-4 px-5 py-5 sm:flex-row sm:items-center sm:justify-between');
    const details = element('div');
    const heading = element('div', 'flex flex-wrap items-center gap-2');
    heading.append(element('h3', 'font-bold', reservation.service_name || 'Layanan'));

    const slotDate = String(reservation.slot_date).slice(0, 10);
    const appointmentAt = new Date(`${slotDate}T${reservation.start_time}+07:00`);
    const isUpcoming = reservation.reservation_status === 'active' && appointmentAt >= new Date();
    const cancelled = reservation.reservation_status !== 'active';
    heading.append(element('span', `rounded-full px-2.5 py-1 text-[11px] font-semibold ${cancelled ? 'bg-rose-50 text-rose-700' : (isUpcoming ? 'bg-emerald-50 text-emerald-800' : 'bg-gray-100 text-gray-700')}`, cancelled ? 'Dibatalkan' : (isUpcoming ? 'Mendatang' : 'Selesai')));

    const paymentStatus = String(reservation.payment_status || 'pending').toLowerCase();
    const paymentLabels = {
      paid: ['Lunas', 'bg-emerald-50 text-emerald-800'],
      pending: ['Menunggu pembayaran', 'bg-amber-50 text-amber-800'],
      'verification pending': ['Menunggu verifikasi', 'bg-amber-50 text-amber-800'],
      failed: ['Gagal', 'bg-rose-50 text-rose-700'],
      refunded: ['Refund selesai', 'bg-gray-100 text-gray-700'],
      cancelled: ['Dibatalkan', 'bg-gray-100 text-gray-700'],
    };
    const [paymentLabel, paymentClass] = paymentLabels[paymentStatus] || ['Belum dibayar', 'bg-gray-100 text-gray-700'];
    heading.append(element('span', `rounded-full px-2.5 py-1 text-[11px] font-semibold ${paymentClass}`, paymentLabel));
    details.append(heading);
    details.append(element('p', 'mt-2 text-sm text-gray-600', `${dateLabel(slotDate)} · ${String(reservation.start_time).slice(0, 5)}–${String(reservation.end_time).slice(0, 5)} WIB`));
    if (reservation.additional_service_name) {
      details.append(element('p', 'mt-1 text-xs text-gray-500', `Layanan tambahan: ${reservation.additional_service_name}`));
    }
    if (reservation.customer_message) {
      details.append(element('p', 'mt-2 max-w-xl whitespace-pre-wrap rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600', 'Pesan Anda: ' + reservation.customer_message));
    }
    if (reservation.old_slot_date && reservation.old_start_time) {
      let scheduleMessage = `Jadwal diubah oleh barbershop dari ${dateLabel(reservation.old_slot_date)} pukul ${String(reservation.old_start_time).slice(0, 5)} WIB. Gunakan jadwal terbaru di atas.`;
      if (reservation.schedule_change_reason) scheduleMessage += ` Alasan: ${reservation.schedule_change_reason}.`;
      details.append(element('p', 'mt-2 rounded-lg border border-amber-100 bg-amber-50 px-3 py-2 text-xs text-amber-900', scheduleMessage));
    }

    if (reservation.admin_cancelled_at && reservation.refund_status !== 'completed' && paymentStatus !== 'refunded') {
      let message = 'Reservasi ini dibatalkan oleh admin.';
      if (reservation.refund_status === 'pending') {
        message = reservation.refund_method === 'manual'
          ? 'Reservasi dibatalkan oleh admin. Pengembalian dana akan dikirim manual oleh barbershop.'
          : 'Reservasi dibatalkan oleh admin. Pembayaran akan dikembalikan ke bank atau e-wallet yang Anda gunakan.';
      }
      details.append(element('p', 'mt-2 rounded-lg border border-rose-100 bg-rose-50 px-3 py-2 text-xs text-rose-800', message));
    } else if (reservation.refund_status && reservation.refund_status !== 'not_requested' && paymentStatus !== 'refunded') {
      const refundText = reservation.refund_status === 'failed'
        ? 'Pengembalian dana gagal, silakan hubungi barbershop.'
        : (reservation.refund_method === 'manual'
            ? 'Refund manual menunggu pengiriman oleh barbershop.'
            : 'Pengembalian dana sedang diproses.');
      details.append(element('p', 'mt-2 rounded-lg border border-amber-100 bg-amber-50 px-3 py-2 text-xs text-amber-900', refundText));
    }

    if (
      reservation.refund_method === 'manual' &&
      reservation.refund_destination_channel &&
      reservation.refund_destination_account &&
      reservation.refund_destination_name
    ) {
      details.append(element(
        'p',
        'mt-1 text-xs text-gray-600',
        `Tujuan refund: ${reservation.refund_destination_channel} ${reservation.refund_destination_account} (a.n. ${reservation.refund_destination_name})`
      ));
    }
    details.append(element('p', 'mt-1 text-xs text-gray-500', `Kode booking: PMN-${reservation.reservation_id}`));

    const actions = element('div', 'flex flex-wrap items-center justify-between gap-2 sm:justify-end');
    actions.append(element('p', 'text-sm font-bold mr-2', money(reservation.total_payment ?? (Number(reservation.service_price) + Number(reservation.additional_service_price || 0)))));
    if (isTruthyFlag(reservation.can_retry_refund)) {
      const retryBtn = element('button', 'rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100 disabled:opacity-50', 'Periksa / Coba Lagi Refund');
      retryBtn.type = 'button';
      retryBtn.addEventListener('click', () => submitRefundAction(reservation, retryBtn, false));
      actions.append(retryBtn);
    } else if (isTruthyFlag(reservation.can_edit_refund_destination)) {
      const hasDest = Boolean(reservation.refund_destination_channel && reservation.refund_destination_account && reservation.refund_destination_name);
      const destBtn = element('button', 'rounded-lg border border-[#d2e8dd] bg-[#eaf4ef] px-3 py-2 text-xs font-semibold text-[#0d3b36] hover:bg-gray-50 disabled:opacity-50', hasDest ? 'Ubah Tujuan Refund' : 'Isi Tujuan Refund');
      destBtn.type = 'button';
      destBtn.addEventListener('click', () => submitRefundAction(reservation, destBtn, true));
      actions.append(destBtn);
    }
    const detail = element('a', 'rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50', 'Detail');
    detail.href = `../booking/success.php?reservation_id=${encodeURIComponent(reservation.reservation_id)}`;
    actions.append(detail);
    article.append(details, actions);
    return { article, isUpcoming };
  }

  function renderList(container, reservations, emptyText) {
    container.replaceChildren();
    if (!reservations.length) {
      container.append(element('p', 'px-5 py-8 text-center text-sm text-gray-500', emptyText));
      return;
    }
    reservations.forEach(reservation => container.append(renderReservation(reservation).article));
  }

  async function loadReservations(query = '') {
    loading.classList.remove('hidden');
    sections.classList.add('hidden');
    error.classList.add('hidden');
    const params = new URLSearchParams();
    if (query) params.set('q', query);
    try {
      const response = await fetch(`../../backend/api/reservation.php${params.size ? `?${params}` : ''}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!response.ok || !result.success || !Array.isArray(result.data)) throw new Error(result.message || 'Riwayat reservasi gagal dimuat. Silakan coba lagi.');
      const upcoming = [];
      const history = [];
      result.data.forEach(reservation => (renderReservation(reservation).isUpcoming ? upcoming : history).push(reservation));
      document.getElementById('upcoming-count').textContent = `${upcoming.length} reservasi`;
      document.getElementById('history-count').textContent = `${history.length} reservasi`;
      renderList(document.getElementById('upcoming-list'), upcoming, query ? 'Tidak ada reservasi mendatang yang cocok.' : 'Belum ada reservasi mendatang.');
      renderList(document.getElementById('history-list'), history, query ? 'Tidak ada riwayat yang cocok.' : 'Belum ada reservasi yang selesai atau dibatalkan.');
      sections.classList.remove('hidden');
    } catch (loadError) {
      error.textContent = loadError.message || 'Riwayat reservasi gagal dimuat. Silakan coba lagi.';
      error.classList.remove('hidden');
    } finally {
      loading.classList.add('hidden');
    }
  }

  const initialQuery = new URLSearchParams(window.location.search).get('q') || '';
  input.value = initialQuery;
  reset.classList.toggle('hidden', !initialQuery);
  form.addEventListener('submit', event => {
    event.preventDefault();
    const query = input.value.trim();
    const url = new URL(window.location.href);
    query ? url.searchParams.set('q', query) : url.searchParams.delete('q');
    window.history.replaceState({}, '', url);
    reset.classList.toggle('hidden', !query);
    loadReservations(query);
  });
  reset.addEventListener('click', () => {
    input.value = '';
    const url = new URL(window.location.href);
    url.searchParams.delete('q');
    window.history.replaceState({}, '', url);
    reset.classList.add('hidden');
    loadReservations();
  });
  loadReservations(initialQuery);
})();
