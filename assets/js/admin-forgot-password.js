'use strict';

document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('admin-reset-form');
  const feedback = document.getElementById('reset-feedback');
  if (!form || !feedback) return;

  const submitButton = form.querySelector('button[type="submit"]');
  const resetMode = Boolean(window.ADMIN_RESET_MODE);

  const showFeedback = (text, isSuccess) => {
    feedback.textContent = text;
    feedback.className = `mt-5 rounded-xl px-4 py-3 text-sm ${
      isSuccess
        ? 'border border-emerald-200 bg-emerald-50 text-emerald-800'
        : 'border border-red-200 bg-red-50 text-red-700'
    }`;
  };

  form.addEventListener('submit', async event => {
    event.preventDefault();
    feedback.textContent = '';
    feedback.className = 'hidden mt-5 rounded-xl px-4 py-3 text-sm';

    const csrfToken = form.elements.csrf_token?.value || '';
    const payload = {
      action: resetMode ? 'reset' : 'request',
      csrf_token: csrfToken,
    };

    if (resetMode) {
      const password = form.elements.password?.value || '';
      const confirmPassword = form.elements.password_confirm?.value || '';
      if (password.length < 12 || password.length > 72) {
        showFeedback('Password baru harus terdiri dari 12 sampai 72 karakter.', false);
        return;
      }
      if (password !== confirmPassword) {
        showFeedback('Konfirmasi password baru tidak cocok.', false);
        return;
      }
      payload.token = form.elements.token?.value || '';
      payload.password = password;
    } else {
      const email = (form.elements.email?.value || '').trim();
      if (!email) {
        showFeedback('Masukkan alamat email admin yang terdaftar.', false);
        return;
      }
      payload.email = email;
    }

    const defaultLabel = resetMode ? 'Simpan Password Baru' : 'Kirim Tautan Reset';
    if (submitButton) {
      submitButton.disabled = true;
      submitButton.textContent = 'Memproses...';
    }

    try {
      const response = await fetch('../backend/auth/admin_forgot_password.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-Token': csrfToken,
        },
        body: JSON.stringify(payload),
      });
      const result = await response.json().catch(() => ({}));
      if (!response.ok || !result.success) {
        throw new Error(result.message || 'Permintaan gagal diproses. Coba lagi.');
      }

      showFeedback(result.message || 'Permintaan berhasil diproses.', true);
      if (result.redirect) {
        form.reset();
        window.setTimeout(() => {
          window.location.href = result.redirect;
        }, 1800);
      }
    } catch (error) {
      showFeedback(error.message || 'Tidak dapat terhubung ke server.', false);
    } finally {
      if (submitButton) {
        submitButton.disabled = false;
        submitButton.textContent = defaultLabel;
      }
    }
  });
});
