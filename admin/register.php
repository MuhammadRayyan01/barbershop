<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/middleware/require_admin_page.php';
require_once __DIR__ . '/../backend/config/csrf.php';

$adminPageTitle = 'Tambah Admin | Pemon Barbershop';
$adminPageScript = '../assets/js/admin-register.js';
$csrfToken = getCsrfToken();
$errors = [];
$values = ['full_name' => '', 'username' => '', 'email' => ''];
$created = false;
$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    requireValidCsrfToken(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '');

    foreach ($values as $field => $_) {
        $values[$field] = trim((string) ($_POST[$field] ?? ''));
    }
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    if ($values['full_name'] === '' || $values['username'] === '' || $values['email'] === '' || !is_string($password) || $password === '' || !is_string($passwordConfirm) || $passwordConfirm === '') {
        $errors[] = 'Semua kolom wajib diisi.';
    }
    if (strlen($values['full_name']) > 150 || strlen($values['username']) > 50 || strlen($values['email']) > 254) {
        $errors[] = 'Nama, username, atau email melebihi batas panjang.';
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
            $check = $pdo->prepare('SELECT 1 FROM admin WHERE username = :username OR email = :email LIMIT 1');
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
                $created = true;
                $values = ['full_name' => '', 'username' => '', 'email' => ''];
            }
        } catch (PDOException $e) {
            error_log('Admin registration error: ' . $e->getMessage());
            $errors[] = $e->getCode() === '23505'
                ? 'Username atau email sudah terdaftar sebagai admin.'
                : 'Pendaftaran admin gagal diproses. Silakan coba lagi.';
        }
    }
}

require __DIR__ . '/includes/header.php';
?>

<main class="lg:ml-72 px-4 sm:px-8 py-8">
  <div class="max-w-3xl">
    <div class="mb-6">
      <p class="text-xs font-semibold uppercase tracking-widest text-slate-500">Manajemen Admin</p>
      <h1 class="mt-1 text-2xl sm:text-3xl font-extrabold">Tambah Admin</h1>
      <p class="mt-1 text-sm text-slate-500">Buat akun administrator baru untuk mengakses portal manajemen.</p>
    </div>

    <section class="rounded-2xl bg-white p-6 shadow-sm sm:p-8">
      <?php if ($created): ?>
        <p role="status" class="mb-6 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">Akun admin berhasil didaftarkan.</p>
      <?php endif; ?>
      <?php if ($errors): ?>
        <div role="alert" class="mb-6 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">
          <ul class="list-inside list-disc space-y-1"><?php foreach ($errors as $error): ?><li><?= $escape($error) ?></li><?php endforeach; ?></ul>
        </div>
      <?php endif; ?>

      <form method="post" action="register.php" class="space-y-5">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <div>
          <label for="full_name" class="mb-2 block text-sm font-semibold">Nama Lengkap</label>
          <input id="full_name" name="full_name" type="text" maxlength="150" autocomplete="name" required value="<?= $escape($values['full_name']) ?>" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
          <div>
            <label for="username" class="mb-2 block text-sm font-semibold">Username</label>
            <input id="username" name="username" type="text" maxlength="50" autocomplete="username" required value="<?= $escape($values['username']) ?>" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
          </div>
          <div>
            <label for="email" class="mb-2 block text-sm font-semibold">Email</label>
            <input id="email" name="email" type="email" maxlength="254" autocomplete="email" required value="<?= $escape($values['email']) ?>" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
          </div>
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
          <div>
            <label for="password" class="mb-2 block text-sm font-semibold">Kata Sandi</label>
            <input id="password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
            <p class="mt-1 text-xs text-slate-500">12–72 karakter</p>
          </div>
          <div>
            <label for="password_confirm" class="mb-2 block text-sm font-semibold">Konfirmasi Kata Sandi</label>
            <input id="password_confirm" name="password_confirm" type="password" minlength="12" maxlength="72" autocomplete="new-password" required class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/20">
          </div>
        </div>
        <div class="flex justify-end border-t border-slate-100 pt-4">
          <button type="submit" class="rounded-xl bg-[#0d3b36] px-5 py-3 text-sm font-bold text-white transition hover:bg-[#082724]">Daftarkan Admin</button>
        </div>
      </form>
    </section>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>


<main class="lg:ml-72 px-4 sm:px-8 py-8"><div class="mb-6"><a href="dashboard.php" onclick="if (history.length > 1) { event.preventDefault(); history.back(); }" class="mb-4 inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-white hover:text-[#0d3b36]" aria-label="Kembali"><span class="material-symbols-outlined text-xl">arrow_back</span><span>Kembali</span></a><p class="text-xs font-semibold uppercase tracking-widest text-slate-500">Manajemen Admin</p><h1 class="mt-1 text-2xl sm:text-3xl font-extrabold">Tambah Admin</h1><p class="mt-1 text-sm text-slate-500">Tambahkan akun admin dan kelola akun yang sudah terdaftar.</p></div>
<?php if($created):?><p role="status" class="mb-5 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">Admin berhasil ditambahkan.</p><?php endif;?>
<?php if($errors):?><div role="alert" class="mb-5 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700"><ul class="list-inside list-disc"><?php foreach($errors as $error):?><li><?=$escape($error)?></li><?php endforeach;?></ul></div><?php endif;?>
<div class="admin-management-grid gap-6 items-start">
<section class="rounded-2xl bg-white p-6 shadow-sm"><h2 class="text-lg font-bold mb-5">Form Tambah Admin</h2><form method="post" action="register.php" class="space-y-4"><input type="hidden" name="csrf_token" value="<?=$escape($csrfToken)?>"><div><label for="full_name" class="mb-2 block text-sm font-semibold">Nama Lengkap</label><input id="full_name" name="full_name" required maxlength="150" value="<?=$escape($values['full_name'])?>" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm"></div><div><label for="username" class="mb-2 block text-sm font-semibold">Username</label><input id="username" name="username" required maxlength="50" value="<?=$escape($values['username'])?>" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm"></div><div><label for="email" class="mb-2 block text-sm font-semibold">Email</label><input id="email" name="email" type="email" required maxlength="254" value="<?=$escape($values['email'])?>" class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm"></div><div><label for="password" class="mb-2 block text-sm font-semibold">Kata Sandi</label><input id="password" name="password" type="password" minlength="12" maxlength="72" required class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm"><p class="mt-1 text-xs text-slate-500">12–72 karakter</p></div><div><label for="password_confirm" class="mb-2 block text-sm font-semibold">Konfirmasi Kata Sandi</label><input id="password_confirm" name="password_confirm" type="password" minlength="12" maxlength="72" required class="w-full rounded-xl border border-slate-200 bg-[#f8f8fd] px-4 py-3 text-sm"></div><button type="submit" class="w-full rounded-xl bg-[#0d3b36] px-5 py-3 text-sm font-bold text-white hover:bg-[#082724]">Daftarkan Admin</button></form></section>
<section class="rounded-2xl bg-white p-6 shadow-sm min-w-0"><div class="flex flex-wrap items-center justify-between gap-3 mb-5"><div><h2 class="text-lg font-bold">Daftar Admin</h2><p class="text-xs text-slate-500 mt-1">Akun admin yang sudah dibuat.</p></div><span id="admin-count" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Memuat...</span></div><div id="admin-list-feedback" class="hidden mb-4 rounded-xl px-4 py-3 text-sm"></div><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr class="border-b border-slate-100 text-xs uppercase tracking-wide text-slate-400"><th class="py-3 pr-3">Nama</th><th class="py-3 pr-3">Username</th><th class="py-3 pr-3">Email</th><th class="py-3 text-right">Aksi</th></tr></thead><tbody id="admin-list-body"><tr><td colspan="4" class="py-8 text-center text-slate-400">Memuat data admin...</td></tr></tbody></table></div></section></div></main>
<div id="edit-admin-modal" class="modal hidden fixed inset-0 z-[70] items-center justify-center bg-slate-900/50 p-4"><section class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl"><div class="flex justify-between items-center mb-5"><h2 class="text-lg font-bold">Edit Admin</h2><button type="button" data-close-modal class="text-2xl text-slate-400">&times;</button></div><form id="edit-admin-form" class="space-y-4"><input type="hidden" name="admin_id"><div><label class="mb-2 block text-sm font-semibold">Nama Lengkap</label><input name="full_name" required maxlength="255" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm"></div><div><label class="mb-2 block text-sm font-semibold">Username</label><input name="username" required maxlength="255" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm"></div><div><label class="mb-2 block text-sm font-semibold">Email</label><input name="email" type="email" required maxlength="255" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm"></div><div><label class="mb-2 block text-sm font-semibold">Password Baru (opsional)</label><input name="password" type="password" minlength="12" maxlength="72" placeholder="Kosongkan jika tidak diubah" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm"></div><div class="flex justify-end gap-2 pt-2"><button type="button" data-close-modal class="rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-semibold">Batal</button><button type="submit" class="rounded-xl bg-[#0d3b36] px-5 py-2.5 text-sm font-bold text-white">Simpan</button></div></form></section></div>
<?php require __DIR__.'/includes/footer.php';?>

