<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/middleware/require_admin_page.php';
require_once __DIR__ . '/../backend/config/csrf.php';

$adminPageTitle = 'Profil Admin | Pemon Barbershop';
$adminPageScript = '../assets/js/admin-profile.js';
$csrfToken = getCsrfToken();
$adminId = (int) $_SESSION['admin_id'];
$errors = [];
$success = '';
$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

$stmt = $pdo->prepare('SELECT username FROM admin WHERE admin_id = :id');
$stmt->execute(['id' => $adminId]);
$currentUsername = (string) $stmt->fetchColumn();
$username = $currentUsername;


if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireValidCsrfToken(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '');
    $username = trim((string) ($_POST['username'] ?? ''));
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($username === '' || strlen($username) < 3 || strlen($username) > 50) {
        $errors[] = 'Username harus terdiri dari 3 sampai 50 karakter.';
    }
    if (!is_string($currentPassword) || $currentPassword === '') {
        $errors[] = 'Masukkan password saat ini untuk menyimpan perubahan.';
    }
    if (!is_string($newPassword) || !is_string($confirmPassword)) {
        $errors[] = 'Password baru tidak valid.';
    } elseif ($newPassword !== '' && (strlen($newPassword) < 12 || strlen($newPassword) > 72)) {
        $errors[] = 'Password baru harus terdiri dari 12 sampai 72 karakter.';
    } elseif ($newPassword !== '' && $newPassword !== $confirmPassword) {
        $errors[] = 'Konfirmasi password baru tidak cocok.';
    }

    if (!$errors) {
        try {
            $check = $pdo->prepare('SELECT username, password_hash FROM admin WHERE admin_id = :id');
            $check->execute(['id' => $adminId]);
            $admin = $check->fetch(PDO::FETCH_ASSOC);
            if (!$admin || !password_verify($currentPassword, $admin['password_hash'])) {
                $errors[] = 'Password saat ini salah.';
            } else {
                $duplicate = $pdo->prepare('SELECT 1 FROM admin WHERE username = :username AND admin_id <> :id LIMIT 1');
                $duplicate->execute(['username' => $username, 'id' => $adminId]);
                if ($duplicate->fetchColumn()) {
                    $errors[] = 'Username tersebut sudah digunakan admin lain.';
                } else {
                    if ($newPassword !== '') {
                        $update = $pdo->prepare('UPDATE admin SET username = :username, password_hash = :hash, updated_at = CURRENT_TIMESTAMP WHERE admin_id = :id');
                        $update->execute(['username' => $username, 'hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $adminId]);
                    } else {
                        $update = $pdo->prepare('UPDATE admin SET username = :username, updated_at = CURRENT_TIMESTAMP WHERE admin_id = :id');
                        $update->execute(['username' => $username, 'id' => $adminId]);
                    }
                    $currentUsername = $username;
                    $_SESSION['admin_username'] = $username;
                    $success = 'Profil admin berhasil diperbarui.';
                    session_regenerate_id(true);
                }
            }
        } catch (PDOException $e) {
            error_log('Admin profile update error: ' . $e->getMessage());
            $errors[] = $e->getCode() === '23505' ? 'Username tersebut sudah digunakan.' : 'Profil admin gagal diperbarui. Coba lagi.';
        }
    }
}

require __DIR__ . '/includes/header.php';
?>
<main class="lg:ml-72 px-4 sm:px-8 py-8">
  <div class="max-w-3xl">
    <div class="mb-6">
      <p class="text-xs font-semibold uppercase tracking-widest text-slate-500">Pengaturan Akun</p>
      <h1 class="mt-1 text-2xl sm:text-3xl font-extrabold">Profil Admin</h1>
      <p class="mt-1 text-sm text-slate-500">Perbarui username dan password akun administrator kamu.</p>
    </div>
    <section class="rounded-2xl bg-white p-6 shadow-sm sm:p-8">
      <?php if ($success !== ''): ?><p role="status" class="mb-6 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800"><?= $escape($success) ?></p><?php endif; ?>
      <?php if ($errors): ?><div role="alert" class="mb-6 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700"><ul class="list-inside list-disc space-y-1"><?php foreach ($errors as $error): ?><li><?= $escape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
      <form method="post" action="profile.php" class="space-y-5">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <div>
          <label for="username" class="mb-2 block text-sm font-semibold">Username Admin</label>
          <input id="username" name="username" type="text" minlength="3" maxlength="50" autocomplete="username" required value="<?= $escape($username) ?>" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
          <p class="mt-1 text-xs text-slate-500">Username ini digunakan saat login ke halaman admin.</p>
        </div>
        <div class="border-t border-slate-100 pt-5">
          <h2 class="font-bold text-slate-900">Ubah Password</h2>
          <p class="mt-1 text-xs text-slate-500">Kosongkan password baru jika tidak ingin menggantinya.</p>
        </div>
        <div>
          <label for="new_password" class="mb-2 block text-sm font-semibold">Password Baru</label>
          <input id="new_password" name="new_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20" placeholder="Minimal 12 karakter">
        </div>
        <div>
          <label for="confirm_password" class="mb-2 block text-sm font-semibold">Konfirmasi Password Baru</label>
          <input id="confirm_password" name="confirm_password" type="password" maxlength="72" autocomplete="new-password" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
        </div>
        <div class="border-t border-slate-100 pt-5">
          <label for="current_password" class="mb-2 block text-sm font-semibold">Password Saat Ini <span class="text-red-500">*</span></label>
          <input id="current_password" name="current_password" type="password" autocomplete="current-password" required class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20" placeholder="Verifikasi dengan password saat ini">
        </div>
        <button type="submit" class="rounded-xl bg-[#0d3b36] px-5 py-3 text-sm font-bold text-white transition hover:bg-[#082724]">Simpan Perubahan</button>
      </form>
    </section>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>