initAdminShell('register', ['Manajemen Studio', 'Portal Administrasi', 'Tambah Admin']);

document.addEventListener('DOMContentLoaded', () => {
  const editIdInput = document.getElementById('edit-admin-id');
  const editFullNameInput = document.getElementById('edit-full-name');
  const editUsernameInput = document.getElementById('edit-username');
  const editEmailInput = document.getElementById('edit-email');
  const editPasswordInput = document.getElementById('edit-password');
  const editPasswordConfirmInput = document.getElementById('edit-password-confirm');
  const deleteForm = document.getElementById('delete-admin-form');
  const deleteIdInput = document.getElementById('delete-admin-id');

  document.querySelectorAll('.edit-admin-btn').forEach(button => {
    button.addEventListener('click', () => {
      if (editIdInput) editIdInput.value = button.dataset.id || '';
      if (editFullNameInput) editFullNameInput.value = button.dataset.fullName || '';
      if (editUsernameInput) editUsernameInput.value = button.dataset.username || '';
      if (editEmailInput) editEmailInput.value = button.dataset.email || '';
      if (editPasswordInput) editPasswordInput.value = '';
      if (editPasswordConfirmInput) editPasswordConfirmInput.value = '';
      openModal('edit-admin-modal');
    });
  });

  document.querySelectorAll('.delete-admin-btn').forEach(button => {
    button.addEventListener('click', async () => {
      const adminId = button.dataset.id || '';
      const fullName = button.dataset.fullName || 'admin ini';
      if (!adminId || !deleteForm || !deleteIdInput) return;

      const confirmed = await confirmDialog({
        title: 'Hapus akun admin?',
        message: `Akun administrator "${fullName}" akan dihapus secara permanen dan tidak bisa lagi masuk ke portal admin.`,
        okLabel: 'Hapus',
        danger: true,
      });
      if (!confirmed) return;

      deleteIdInput.value = adminId;
      deleteForm.requestSubmit();
    });
  });
});
