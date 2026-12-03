<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/session.php';
require_once __DIR__ . '/../backend/config/csrf.php';
$csrfToken = getCsrfToken();
$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$resetMode = preg_match('/^[a-f0-9]{64}$/', $token) === 1;
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Lupa Password Admin | Pemon Barbershop</title>
  <link rel="stylesheet" href="../assets/css/tailwind.css">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>body{font-family:'Plus Jakarta Sans',sans-serif}</style>
</head>
<body class="min-h-screen bg-[#f8f8fd] text-slate-900 flex items-center justify-center p-5">
  <main class="w-full max-w-md rounded-2xl bg-white p-7 sm:p-8 shadow-lg">
    <a href="login.php" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-[#0d3b36] mb-6"><span aria-hidden="true">←</span> Kembali ke Login</a>
    <h1 class="text-2xl font-extrabold"> <?= $resetMode ? 'Buat Password Baru' : 'Lupa Password Admin' ?></h1>
    <p class="mt-2 text-sm text-slate-500"><?= $resetMode ? 'Masukkan password baru untuk akun admin.' : 'Masukkan email yang terdaftar pada akun admin. Kami akan mengirim tautan reset password.' ?></p>
    <div id="reset-feedback" class="hidden mt-5 rounded-xl px-4 py-3 text-sm" role="status"></div>
    <form id="admin-reset-form" class="mt-6 space-y-4">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <?php if ($resetMode): ?>
        <div><label for="password" class="mb-2 block text-sm font-semibold">Password Baru</label><input id="password" name="password" type="password" minlength="12" maxlength="72" required autocomplete="new-password" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm"></div>
        <div><label for="password_confirm" class="mb-2 block text-sm font-semibold">Konfirmasi Password Baru</label><input id="password_confirm" name="password_confirm" type="password" minlength="12" maxlength="72" required autocomplete="new-password" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm"></div>
      <?php else: ?>
        <div><label for="email" class="mb-2 block text-sm font-semibold">Email Admin</label><input id="email" name="email" type="email" maxlength="254" required autocomplete="email" placeholder="nama@email.com" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm"></div>
      <?php endif; ?>
      <button type="submit" class="w-full rounded-xl bg-[#0d3b36] px-5 py-3 text-sm font-bold text-white hover:bg-[#082724]"><?= $resetMode ? 'Simpan Password Baru' : 'Kirim Tautan Reset' ?></button>
    </form>
  </main>
  <script>window.ADMIN_RESET_MODE = <?= $resetMode ? 'true' : 'false' ?>;</script>
  <script src="../assets/js/admin-forgot-password.js"></script>
</body>
</html>
