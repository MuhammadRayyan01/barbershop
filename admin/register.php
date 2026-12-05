<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/middleware/require_admin_page.php';
require_once __DIR__ . '/../backend/config/csrf.php';

$adminPageTitle = 'Tambah Admin | Pemon Barbershop';
$adminPageScript = '../assets/js/admin-register.js';
$csrfToken = getCsrfToken();
$currentAdminId = (int) ($_SESSION['admin_id'] ?? 0);
$errors = [];
$values = ['full_name' => '', 'username' => '', 'email' => ''];
$flashMessage = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);
$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireValidCsrfToken(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '');
    $action = (string) ($_POST['action'] ?? 'create');

    if ($action === 'create') {
        foreach ($values as $field => $_) {
            $values[$field] = trim((string) ($_POST[$field] ?? ''));
        }
        $values['email'] = strtolower($values['email']);
        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';

        if ($values['full_name'] === '' || $values['username'] === '' || $values['email'] === '' || !is_string($password) || $password === '' || !is_string($passwordConfirm) || $passwordConfirm === '') {
            $errors[] = 'Semua kolom wajib diisi.';
        }
        if ($values['username'] !== '' && (strlen($values['username']) < 3 || strlen($values['username']) > 50)) {
            $errors[] = 'Username harus terdiri dari 3 sampai 50 karakter.';
        }
        if (strlen($values['full_name']) > 150 || strlen($values['email']) > 254) {
            $errors[] = 'Nama atau email melebihi batas panjang.';
        }
        if ($values['email'] !== '' && filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Masukkan alamat email yang valid.';
        }
        if ($values['username'] !== '' && filter_var($values['username'], FILTER_VALIDATE_EMAIL) !== false) {
            $errors[] = 'Username tidak boleh berupa alamat email.';
        }
        if (is_string($password) && (strlen($password) < 12 || strlen($password) > 72)) {
            $errors[] = 'Kata sandi harus terdiri dari 12 sampai 72 karakter.';
        }
        if (is_string($password) && is_string($passwordConfirm) && $password !== $passwordConfirm) {
            $errors[] = 'Konfirmasi kata sandi tidak cocok.';
        }

        if (!$errors) {
            try {
                $check = $pdo->prepare('SELECT 1 FROM admin WHERE LOWER(username) = LOWER(:username) OR LOWER(email) = LOWER(:email) LIMIT 1');
                $check->execute(['username' => $values['username'], 'email' => $values['email']]);
                if ($check->fetchColumn()) {
                    $errors[] = 'Username atau email sudah terdaftar sebagai admin.';
                } else {
                    $insert = $pdo->prepare(
                        'INSERT INTO admin (username, email, password_hash, full_name)
                         VALUES (:username, :email, :password_hash, :full_name)'
                    );
                    $insert->execute([
                        'username' => $values['username'],
                        'email' => $values['email'],
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'full_name' => $values['full_name'],
                    ]);
                    $_SESSION['admin_flash'] = 'Akun admin berhasil didaftarkan.';
                    header('Location: register.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Admin registration error: ' . $e->getMessage());
                $errors[] = $e->getCode() === '23505'
                    ? 'Username atau email sudah terdaftar sebagai admin.'
                    : 'Pendaftaran admin gagal diproses. Silakan coba lagi.';
            }
        }
    } elseif ($action === 'update') {
        $targetAdminId = filter_var($_POST['admin_id'] ?? null, FILTER_VALIDATE_INT);
        $editFullName = trim((string) ($_POST['full_name'] ?? ''));
        $editUsername = trim((string) ($_POST['username'] ?? ''));
        $editEmail = strtolower(trim((string) ($_POST['email'] ?? '')));
        $editPassword = $_POST['password'] ?? '';
        $editPasswordConfirm = $_POST['password_confirm'] ?? '';

        if (!$targetAdminId || $targetAdminId < 1) {
            $errors[] = 'Akun admin tidak valid.';
        }
        if ($editFullName === '' || $editUsername === '' || $editEmail === '') {
            $errors[] = 'Nama lengkap, username, dan email wajib diisi.';
        }
        if ($editUsername !== '' && (strlen($editUsername) < 3 || strlen($editUsername) > 50)) {
            $errors[] = 'Username harus terdiri dari 3 sampai 50 karakter.';
        }
        if (strlen($editFullName) > 150 || strlen($editEmail) > 254) {
            $errors[] = 'Nama atau email melebihi batas panjang.';
        }
        if ($editEmail !== '' && filter_var($editEmail, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Masukkan alamat email yang valid.';
        }
        if ($editUsername !== '' && filter_var($editUsername, FILTER_VALIDATE_EMAIL) !== false) {
            $errors[] = 'Username tidak boleh berupa alamat email.';
        }
        if (!is_string($editPassword) || !is_string($editPasswordConfirm)) {
            $errors[] = 'Password baru tidak valid.';
        } elseif ($editPassword !== '' && (strlen($editPassword) < 12 || strlen($editPassword) > 72)) {
            $errors[] = 'Password baru harus terdiri dari 12 sampai 72 karakter.';
        } elseif ($editPassword !== '' && $editPassword !== $editPasswordConfirm) {
            $errors[] = 'Konfirmasi password baru tidak cocok.';
        }

        if (!$errors) {
            try {
                $check = $pdo->prepare(
                    'SELECT 1 FROM admin
                     WHERE (LOWER(username) = LOWER(:username) OR LOWER(email) = LOWER(:email))
                       AND admin_id <> :id
                     LIMIT 1'
                );
                $check->execute([
                    'username' => $editUsername,
                    'email' => $editEmail,
                    'id' => $targetAdminId,
                ]);
                if ($check->fetchColumn()) {
                    $errors[] = 'Username atau email sudah digunakan admin lain.';
                } else {
                    if ($editPassword !== '') {
                        $update = $pdo->prepare(
                            'UPDATE admin
                             SET full_name = :full_name,
                                 username = :username,
                                 email = :email,
                                 password_hash = :password_hash,
                                 updated_at = CURRENT_TIMESTAMP
                             WHERE admin_id = :id'
                        );
                        $update->execute([
                            'full_name' => $editFullName,
                            'username' => $editUsername,
                            'email' => $editEmail,
                            'password_hash' => password_hash($editPassword, PASSWORD_DEFAULT),
                            'id' => $targetAdminId,
                        ]);
                    } else {
                        $update = $pdo->prepare(
                            'UPDATE admin
                             SET full_name = :full_name,
                                 username = :username,
                                 email = :email,
                                 updated_at = CURRENT_TIMESTAMP
                             WHERE admin_id = :id'
                        );
                        $update->execute([
                            'full_name' => $editFullName,
                            'username' => $editUsername,
                            'email' => $editEmail,
                            'id' => $targetAdminId,
                        ]);
                    }

                    if ($update->rowCount() < 1) {
                        $errors[] = 'Akun admin tidak ditemukan.';
                    } else {
                        if ($editPassword !== '') {
                            try {
                                $pdo->prepare('DELETE FROM admin_password_reset_tokens WHERE admin_id = :id')
                                    ->execute(['id' => $targetAdminId]);
                            } catch (PDOException $tokenError) {
                                error_log('Admin reset token cleanup warning: ' . $tokenError->getMessage());
                            }
                        }
                        if ($targetAdminId === $currentAdminId) {
                            $_SESSION['admin_name'] = $editFullName;
                            $_SESSION['admin_username'] = $editUsername;
                            if ($editPassword !== '') {
                                session_regenerate_id(true);
                            }
                        }
                        $_SESSION['admin_flash'] = 'Data admin berhasil diperbarui.';
                        header('Location: register.php');
                        exit;
                    }
                }
            } catch (PDOException $e) {
                error_log('Admin update error: ' . $e->getMessage());
                $errors[] = $e->getCode() === '23505'
                    ? 'Username atau email sudah digunakan admin lain.'
                    : 'Data admin gagal diperbarui. Silakan coba lagi.';
            }
        }
    } elseif ($action === 'delete') {
        $targetAdminId = filter_var($_POST['admin_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$targetAdminId || $targetAdminId < 1) {
            $errors[] = 'Akun admin tidak valid.';
        } elseif ($targetAdminId === $currentAdminId) {
            $errors[] = 'Akun admin yang sedang login tidak dapat dihapus.';
        } else {
            try {
                $delete = $pdo->prepare('DELETE FROM admin WHERE admin_id = :id');
                $delete->execute(['id' => $targetAdminId]);
                if ($delete->rowCount() < 1) {
                    $errors[] = 'Akun admin tidak ditemukan.';
                } else {
                    $_SESSION['admin_flash'] = 'Akun admin berhasil dihapus.';
                    header('Location: register.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Admin delete error: ' . $e->getMessage());
                $errors[] = $e->getCode() === '23503'
                    ? 'Akun admin tidak dapat dihapus karena masih terkait dengan riwayat operasional.'
                    : 'Akun admin gagal dihapus. Silakan coba lagi.';
            }
        }
    } else {
        $errors[] = 'Aksi tidak valid.';
    }
}

$admins = [];
$listError = '';
try {
    $adminsStmt = $pdo->query('SELECT admin_id, full_name, username, email, created_at FROM admin ORDER BY admin_id ASC');
    $admins = $adminsStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Admin list load error: ' . $e->getMessage());
    $listError = 'Data daftar admin gagal dimuat.';
}

require __DIR__ . '/includes/header.php';
?>

<main class="lg:ml-72 px-4 sm:px-8 py-8">
  <div class="mb-6">
    <p class="text-xs font-semibold uppercase tracking-widest text-slate-500">Manajemen Admin</p>
    <h1 class="mt-1 text-2xl sm:text-3xl font-extrabold">Tambah Admin</h1>
    <p class="mt-1 text-sm text-slate-500">Tambahkan akun administrator baru dan lihat akun admin yang sudah terdaftar.</p>
  </div>

  <?php if ($flashMessage !== ''): ?>
    <p role="status" class="mb-5 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800"><?= $escape($flashMessage) ?></p>
  <?php endif; ?>
  <?php if ($errors): ?>
    <div role="alert" class="mb-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">
      <ul class="list-inside list-disc space-y-1"><?php foreach ($errors as $error): ?><li><?= $escape($error) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <div class="admin-management-grid gap-6 items-start">
    <section class="rounded-2xl bg-white p-6 shadow-sm">
      <h2 class="text-lg font-bold mb-5">Form Tambah Admin</h2>
      <form method="post" action="register.php" class="space-y-4">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <input type="hidden" name="action" value="create">
        <div>
          <label for="full_name" class="mb-2 block text-sm font-semibold">Nama Lengkap</label>
          <input id="full_name" name="full_name" type="text" maxlength="150" autocomplete="name" required value="<?= $escape($values['full_name']) ?>" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
        </div>
        <div>
          <label for="username" class="mb-2 block text-sm font-semibold">Username</label>
          <input id="username" name="username" type="text" minlength="3" maxlength="50" autocomplete="username" required value="<?= $escape($values['username']) ?>" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
        </div>
        <div>
          <label for="email" class="mb-2 block text-sm font-semibold">Email</label>
          <input id="email" name="email" type="email" maxlength="254" autocomplete="email" required value="<?= $escape($values['email']) ?>" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
        </div>
        <div>
          <label for="password" class="mb-2 block text-sm font-semibold">Kata Sandi</label>
          <input id="password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
          <p class="mt-1 text-xs text-slate-500">12–72 karakter</p>
        </div>
        <div>
          <label for="password_confirm" class="mb-2 block text-sm font-semibold">Konfirmasi Kata Sandi</label>
          <input id="password_confirm" name="password_confirm" type="password" minlength="12" maxlength="72" autocomplete="new-password" required class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
        </div>
        <button type="submit" class="w-full rounded-xl bg-[#0d3b36] px-5 py-3 text-sm font-bold text-white transition hover:bg-[#082724]">Daftarkan Admin</button>
      </form>
    </section>

    <section class="rounded-2xl bg-white p-6 shadow-sm min-w-0">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
          <h2 class="text-lg font-bold">Daftar Admin</h2>
          <p class="text-xs text-slate-500 mt-1">Akun admin yang sudah dibuat.</p>
        </div>
        <span id="admin-count" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600"><?= count($admins) ?> admin</span>
      </div>

      <?php if ($listError !== ''): ?>
        <p role="alert" class="mb-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700"><?= $escape($listError) ?></p>
      <?php endif; ?>

      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm min-w-[540px]">
          <thead>
            <tr class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-400">
              <th class="py-3 pr-3 font-semibold">Nama</th>
              <th class="py-3 pr-3 font-semibold">Username</th>
              <th class="py-3 pr-3 font-semibold">Email</th>
              <th class="py-3 text-right font-semibold">Aksi</th>
            </tr>
          </thead>
          <tbody id="admin-list-body" class="divide-y divide-slate-100">
            <?php if ($admins === []): ?>
              <tr><td colspan="4" class="py-8 text-center text-slate-400">Belum ada data akun admin.</td></tr>
            <?php else: foreach ($admins as $adminRow):
              $rowAdminId = (int) $adminRow['admin_id'];
              $isSelf = $rowAdminId === $currentAdminId;
            ?>
              <tr class="hover:bg-slate-50">
                <td class="py-3.5 pr-3">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-slate-900"><?= $escape($adminRow['full_name']) ?></span>
                    <?php if ($isSelf): ?>
                      <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800">Anda</span>
                    <?php endif; ?>
                  </div>
                </td>
                <td class="py-3.5 pr-3 font-mono text-xs text-slate-600"><?= $escape($adminRow['username']) ?></td>
                <td class="py-3.5 pr-3 text-slate-600"><?= $escape($adminRow['email']) ?></td>
                <td class="py-3.5 text-right">
                  <div class="flex justify-end gap-2">
                    <button type="button"
                            class="edit-admin-btn rounded-lg bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-indigo-100"
                            data-id="<?= $rowAdminId ?>"
                            data-full-name="<?= $escape($adminRow['full_name']) ?>"
                            data-username="<?= $escape($adminRow['username']) ?>"
                            data-email="<?= $escape($adminRow['email']) ?>">Edit</button>
                    <?php if (!$isSelf): ?>
                      <button type="button"
                              class="delete-admin-btn rounded-lg bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-100"
                              data-id="<?= $rowAdminId ?>"
                              data-full-name="<?= $escape($adminRow['full_name']) ?>">Hapus</button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</main>

<div id="edit-admin-modal" class="modal hidden fixed inset-0 z-[70] items-center justify-center bg-slate-900/50 p-4">
  <section class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
    <div class="flex justify-between items-center mb-5">
      <h2 class="text-lg font-bold">Edit Admin</h2>
      <button type="button" data-close-modal class="text-2xl text-slate-400 hover:text-slate-600" aria-label="Tutup">&times;</button>
    </div>
    <form id="edit-admin-form" method="post" action="register.php" class="space-y-4">
      <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="admin_id" id="edit-admin-id">
      <div>
        <label for="edit-full-name" class="mb-2 block text-sm font-semibold">Nama Lengkap</label>
        <input id="edit-full-name" name="full_name" required maxlength="150" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
      </div>
      <div>
        <label for="edit-username" class="mb-2 block text-sm font-semibold">Username</label>
        <input id="edit-username" name="username" required minlength="3" maxlength="50" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
      </div>
      <div>
        <label for="edit-email" class="mb-2 block text-sm font-semibold">Email</label>
        <input id="edit-email" name="email" type="email" required maxlength="254" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
      </div>
      <div>
        <label for="edit-password" class="mb-2 block text-sm font-semibold">Password Baru (opsional)</label>
        <input id="edit-password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" placeholder="Kosongkan jika tidak diubah" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
      </div>
      <div>
        <label for="edit-password-confirm" class="mb-2 block text-sm font-semibold">Konfirmasi Password Baru</label>
        <input id="edit-password-confirm" name="password_confirm" type="password" minlength="12" maxlength="72" autocomplete="new-password" placeholder="Ulangi password baru jika diubah" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" data-close-modal class="rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-200">Batal</button>
        <button type="submit" class="rounded-xl bg-[#0d3b36] px-5 py-2.5 text-sm font-bold text-white hover:bg-[#082724]">Simpan</button>
      </div>
    </form>
  </section>
</div>

<form id="delete-admin-form" method="post" action="register.php" class="hidden">
  <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
  <input type="hidden" name="action" value="delete">
  <input type="hidden" name="admin_id" id="delete-admin-id">
</form>

<?php require __DIR__ . '/includes/footer.php'; ?>
