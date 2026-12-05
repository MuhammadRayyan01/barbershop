<?php
require_once __DIR__ . '/../backend/middleware/require_admin_page.php';
require_once __DIR__ . '/../backend/config/csrf.php';

$csrfToken = getCsrfToken();
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$query = trim((string) ($_GET['q'] ?? ''));
$pageError = '';
$editData = ['service_id' => '', 'service_name' => '', 'price' => '', 'description' => '', 'duration_minutes' => '30'];
$reopenEdit = false;
$flashMessage = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);

if ($requestMethod === 'POST') {
    requireValidCsrfToken(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '');
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'deactivate') {
            $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$serviceId || $serviceId < 1) {
                throw new InvalidArgumentException('ID layanan tidak valid.');
            }
            $stmt = $pdo->prepare("UPDATE service SET status = 'inactive', updated_at = CURRENT_TIMESTAMP WHERE service_id = :id AND status = 'active'");
            $stmt->execute(['id' => $serviceId]);
            if ($stmt->rowCount() === 0) throw new InvalidArgumentException('Layanan aktif tidak ditemukan.');
            $_SESSION['admin_flash'] = 'Layanan berhasil dinonaktifkan dan dipindahkan ke daftar layanan tidak aktif.';
            header('Location: services.php');
            exit;
        }

        if ($action === 'activate') {
            $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$serviceId || $serviceId < 1) {
                throw new InvalidArgumentException('ID layanan tidak valid.');
            }
            $stmt = $pdo->prepare("UPDATE service SET status = 'active', updated_at = CURRENT_TIMESTAMP WHERE service_id = :id AND status = 'inactive'");
            $stmt->execute(['id' => $serviceId]);
            if ($stmt->rowCount() === 0) throw new InvalidArgumentException('Layanan tidak aktif tidak ditemukan.');
            $_SESSION['admin_flash'] = 'Layanan berhasil diaktifkan kembali.';
            header('Location: services.php');
            exit;
        }

        if ($action === 'delete') {
            $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$serviceId || $serviceId < 1) {
                throw new InvalidArgumentException('ID layanan tidak valid.');
            }
            $pdo->beginTransaction();
            $checkStmt = $pdo->prepare("SELECT service_id FROM service WHERE service_id = :id AND status = 'inactive' FOR UPDATE");
            $checkStmt->execute(['id' => $serviceId]);
            if (!$checkStmt->fetchColumn()) {
                throw new InvalidArgumentException('Hanya layanan tidak aktif yang dapat dihapus.');
            }

            $resCountStmt = $pdo->prepare('SELECT COUNT(*) FROM reservation WHERE service_id = :id');
            $resCountStmt->execute(['id' => $serviceId]);
            if ((int) $resCountStmt->fetchColumn() > 0) {
                throw new InvalidArgumentException('Layanan tidak dapat dihapus permanen karena masih tercatat pada riwayat reservasi. Biarkan layanan tetap berstatus tidak aktif.');
            }

            $addResCountStmt = $pdo->prepare('SELECT COUNT(*) FROM reservation r JOIN additional_service ads ON ads.additional_service_id = r.additional_service_id WHERE ads.service_id = :id');
            $addResCountStmt->execute(['id' => $serviceId]);
            if ((int) $addResCountStmt->fetchColumn() > 0) {
                throw new InvalidArgumentException('Layanan tidak dapat dihapus permanen karena layanan tambahannya masih tercatat pada riwayat reservasi.');
            }

            $addHoldCountStmt = $pdo->prepare('SELECT COUNT(*) FROM booking_hold bh JOIN additional_service ads ON ads.additional_service_id = bh.additional_service_id WHERE ads.service_id = :id');
            $addHoldCountStmt->execute(['id' => $serviceId]);
            if ((int) $addHoldCountStmt->fetchColumn() > 0) {
                throw new InvalidArgumentException('Layanan tidak dapat dihapus permanen karena layanan tambahannya masih tercatat pada riwayat booking.');
            }

            $addRasCountStmt = $pdo->prepare('SELECT COUNT(*) FROM reservation_additional_services ras JOIN additional_service ads ON ads.additional_service_id = ras.additional_service_id WHERE ads.service_id = :id');
            $addRasCountStmt->execute(['id' => $serviceId]);
            if ((int) $addRasCountStmt->fetchColumn() > 0) {
                throw new InvalidArgumentException('Layanan tidak dapat dihapus permanen karena layanan tambahannya masih tercatat pada detail reservasi.');
            }

            $delAddStmt = $pdo->prepare('DELETE FROM additional_service WHERE service_id = :id');
            $delAddStmt->execute(['id' => $serviceId]);

            $delStmt = $pdo->prepare("DELETE FROM service WHERE service_id = :id AND status = 'inactive'");
            $delStmt->execute(['id' => $serviceId]);
            $pdo->commit();

            $_SESSION['admin_flash'] = 'Layanan berhasil dihapus permanen.';
            header('Location: services.php');
            exit;
        }

        if ($action !== 'update') throw new InvalidArgumentException('Aksi tidak valid.');
        $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['service_name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $priceText = preg_replace('/\D+/', '', (string) ($_POST['price'] ?? ''));
        $durationMinutes = filter_var($_POST['duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        $editData = ['service_id' => $serviceId ?: '', 'service_name' => $name, 'price' => $priceText, 'description' => $description, 'duration_minutes' => $_POST['duration_minutes'] ?? ''];
        $nameLen = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($name === '' || $nameLen > 255 || preg_match('/^[^\p{C}]+$/u', $name) !== 1) {
            throw new InvalidArgumentException('Nama layanan wajib diisi dan maksimal 255 karakter.');
        }
        if (!$serviceId || $serviceId < 1 || $priceText === '' || (float) $priceText > 99999999.99 || strlen($description) > 10000 || $durationMinutes === false || $durationMinutes < 15 || $durationMinutes > 60) {
            throw new InvalidArgumentException('Periksa kembali nama, harga, deskripsi, dan durasi (15–60 menit).');
        }

        $stmt = $pdo->prepare("UPDATE service SET service_name = :name, description = :description, price = :price, duration_minutes = :duration_minutes, updated_at = CURRENT_TIMESTAMP WHERE service_id = :id AND status = 'active' RETURNING service_id");
        $stmt->execute([
            'name' => $name,
            'description' => $description === '' ? null : $description,
            'price' => $priceText,
            'duration_minutes' => $durationMinutes,
            'id' => $serviceId,
        ]);
        if (!$stmt->fetchColumn()) throw new InvalidArgumentException('Layanan aktif tidak ditemukan.');
        $_SESSION['admin_flash'] = 'Layanan berhasil diperbarui.';
        header('Location: services.php');
        exit;
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pageError = $e->getMessage();
        $reopenEdit = $action === 'update';
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Admin service form error: ' . $e->getMessage());
        $pageError = $e->getCode() === '23503'
            ? 'Layanan tidak dapat dihapus permanen karena masih terhubung dengan data lain.'
            : 'Perubahan layanan gagal disimpan.';
        $reopenEdit = $action === 'update';
    }
}

$services = [];
$inactiveServices = [];
try {
    $additionalCountsJoin = "
        LEFT JOIN (
            SELECT service_id,
                   COUNT(*) AS additional_total_count,
                   COUNT(*) FILTER (WHERE status = 'active') AS additional_active_count
            FROM additional_service
            GROUP BY service_id
        ) ads_counts ON ads_counts.service_id = s.service_id
    ";
    if ($query === '') {
        $stmt = $pdo->query("SELECT s.service_id, s.service_name, s.description, s.price, s.duration_minutes, s.status,
                COALESCE(ads_counts.additional_total_count, 0) AS additional_total_count,
                COALESCE(ads_counts.additional_active_count, 0) AS additional_active_count
            FROM service s
            {$additionalCountsJoin}
            WHERE s.status IN ('active', 'inactive')
            ORDER BY s.service_name");
    } else {
        $stmt = $pdo->prepare("SELECT s.service_id, s.service_name, s.description, s.price, s.duration_minutes, s.status,
                COALESCE(ads_counts.additional_total_count, 0) AS additional_total_count,
                COALESCE(ads_counts.additional_active_count, 0) AS additional_active_count
            FROM service s
            {$additionalCountsJoin}
            WHERE s.status IN ('active', 'inactive')
              AND (
                to_tsvector('simple', COALESCE(s.service_name, '') || ' ' || COALESCE(s.description, '')) @@ websearch_to_tsquery('simple', :search_query)
                OR s.service_name ILIKE :partial_name
                OR COALESCE(s.description, '') ILIKE :partial_description
              )
            ORDER BY s.service_name");
        $stmt->execute([
            'search_query' => $query,
            'partial_name' => '%' . $query . '%',
            'partial_description' => '%' . $query . '%',
        ]);
    }
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($row['status'] === 'inactive') {
            $inactiveServices[] = $row;
        } else {
            $services[] = $row;
        }
    }
} catch (PDOException $e) {
    error_log('Admin service list page error: ' . $e->getMessage());
    $services = [];
    $inactiveServices = [];
    $pageError = 'Daftar layanan gagal dimuat.';
}

$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$adminPageTitle = 'Services | Pemon Admin';
$adminPageScript = '../assets/js/admin-services.js';
?>
<?php require __DIR__ . '/includes/header.php'; ?>

  <main class="lg:ml-72 px-4 sm:px-8 py-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="max-w-xl">
        <h1 class="text-2xl sm:text-3xl font-extrabold">Kelola &amp; Perbarui Layanan</h1>
        <p class="text-sm text-slate-500 mt-1">Atur tarif dan deskripsi layanan untuk reservasi.</p>
      </div>
      <a href="add-service.php" class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-[#0d3b36] hover:bg-[#082724] text-white text-sm font-bold">
        <span class="material-symbols-outlined text-[18px]">add</span>Tambah Layanan Baru
      </a>
    </div>

    <div class="flex flex-wrap items-center gap-3 mt-6">
      <form id="service-search-form" method="get" action="services.php" class="flex flex-1 min-w-[260px] items-center gap-2 bg-white rounded-xl px-4 py-3 shadow-sm">
        <span class="material-symbols-outlined text-[20px] text-slate-500">search</span>
        <input id="search" name="q" type="search" value="<?= $escape($query) ?>" placeholder="Cari nama atau deskripsi layanan..." class="w-full bg-transparent outline-none text-sm">
        <?php if ($query !== ''): ?><a id="clear-search" href="services.php" class="text-slate-400 hover:text-slate-700" aria-label="Hapus pencarian"><span class="material-symbols-outlined text-[18px]">close</span></a><?php endif; ?>
        <button type="submit" class="rounded-lg bg-[#0d3b36] px-3 py-2 text-xs font-semibold text-white">Cari</button>
      </form>
      <span id="total-chip" class="px-3 py-2 rounded-lg bg-indigo-50 text-xs font-semibold text-slate-700">Menampilkan <?= count($services) ?> layanan aktif</span>
    </div>
    <?php if ($pageError !== ''): ?><p class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"><?= $escape($pageError) ?></p><?php endif; ?>
    <?php if ($flashMessage !== ''): ?><p class="mt-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800"><?= $escape($flashMessage) ?></p><?php endif; ?>

    <section class="bg-white rounded-2xl shadow-sm mt-5 overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5">
        <div>
          <h2 class="text-lg font-bold">Layanan Aktif</h2>
          <p class="mt-1 text-sm text-slate-500">Layanan yang sedang tampil dan dapat dipilih pelanggan di halaman booking.</p>
        </div>
        <span class="rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800"><?= count($services) ?> aktif</span>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[980px]">
          <thead class="bg-indigo-50/60 text-[11px] tracking-wider text-slate-500 uppercase">
            <tr>
              <th class="text-left font-semibold px-4 py-3">Service Name</th>
              <th class="text-left font-semibold px-4 py-3">Description</th>
              <th class="text-center font-semibold px-4 py-3">Durasi</th>
              <th class="text-right font-semibold px-4 py-3">Price</th>
              <th class="text-right font-semibold px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody id="svc-body" class="divide-y divide-slate-100">
            <?php if ($services === []): ?>
              <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">Belum ada layanan aktif.</td></tr>
            <?php else: foreach ($services as $service): ?>
              <tr class="service-row hover:bg-slate-50" data-name="<?= $escape($service['service_name']) ?>" data-description="<?= $escape($service['description'] ?? '') ?>">
                <td class="px-4 py-5 font-semibold w-52 service-name"><?= $escape($service['service_name']) ?></td>
                <td class="px-4 py-5 text-xs text-slate-600 max-w-sm service-description"><?= $escape($service['description'] ?? '-') ?></td>
                <td class="px-4 py-5 text-center whitespace-nowrap"><?= (int) $service['duration_minutes'] ?> menit</td>
                <td class="px-4 py-5 text-right font-bold whitespace-nowrap service-price">Rp <?= number_format((float) $service['price'], 0, ',', '.') ?></td>
                <td class="px-4 py-5">
                  <div class="flex items-center justify-end gap-2">
                    <button type="button" data-act="additional" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" data-status="active" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-50 text-slate-700 text-xs font-semibold hover:bg-indigo-100 whitespace-nowrap"><span class="material-symbols-outlined text-[16px]">playlist_add</span><span>Tambahan</span><span data-additional-badge="<?= (int) $service['service_id'] ?>" class="rounded-full bg-white px-1.5 py-0.5 text-[10px] font-bold text-[#0d3b36]"><?= (int) $service['additional_total_count'] ?></span></button>
                    <button type="button" data-act="edit" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" data-price="<?= $escape($service['price']) ?>" data-description="<?= $escape($service['description'] ?? '') ?>" data-duration="<?= (int) $service['duration_minutes'] ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-900 text-xs font-semibold hover:bg-emerald-200 whitespace-nowrap"><span class="material-symbols-outlined text-[16px]">edit</span>Update</button>
                    <button type="button" data-act="deactivate" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-50 text-amber-800 text-xs font-semibold hover:bg-amber-100 whitespace-nowrap"><span class="material-symbols-outlined text-[16px]">inventory_2</span>Nonaktifkan</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="bg-white rounded-2xl shadow-sm mt-6 overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5">
        <div>
          <h2 class="text-lg font-bold">Layanan Tidak Aktif</h2>
          <p class="mt-1 text-sm text-slate-500">Layanan ini disembunyikan dari halaman booking. Anda dapat mengaktifkannya kembali atau menghapusnya permanen.</p>
        </div>
        <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600"><?= count($inactiveServices) ?> tidak aktif</span>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[980px]">
          <thead class="bg-slate-50 text-[11px] tracking-wider text-slate-500 uppercase">
            <tr>
              <th class="text-left font-semibold px-4 py-3">Service Name</th>
              <th class="text-left font-semibold px-4 py-3">Description</th>
              <th class="text-center font-semibold px-4 py-3">Durasi</th>
              <th class="text-right font-semibold px-4 py-3">Price</th>
              <th class="text-right font-semibold px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody id="inactive-svc-body" class="divide-y divide-slate-100">
            <?php if ($inactiveServices === []): ?>
              <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">Tidak ada layanan yang dinonaktifkan.</td></tr>
            <?php else: foreach ($inactiveServices as $service): ?>
              <tr class="service-row hover:bg-slate-50">
                <td class="px-4 py-5 font-semibold w-52 text-slate-600">
                  <p><?= $escape($service['service_name']) ?></p>
                  <span class="mt-1 inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">Tidak aktif</span>
                </td>
                <td class="px-4 py-5 text-xs text-slate-500 max-w-sm"><?= $escape($service['description'] ?? '-') ?></td>
                <td class="px-4 py-5 text-center whitespace-nowrap text-slate-500"><?= (int) $service['duration_minutes'] ?> menit</td>
                <td class="px-4 py-5 text-right font-semibold whitespace-nowrap text-slate-600">Rp <?= number_format((float) $service['price'], 0, ',', '.') ?></td>
                <td class="px-4 py-5">
                  <div class="flex items-center justify-end gap-2">
                    <button type="button" data-act="additional" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" data-status="inactive" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-50 text-slate-700 text-xs font-semibold hover:bg-indigo-100 whitespace-nowrap"><span class="material-symbols-outlined text-[16px]">playlist_add</span><span>Tambahan</span><span data-additional-badge="<?= (int) $service['service_id'] ?>" class="rounded-full bg-white px-1.5 py-0.5 text-[10px] font-bold text-[#0d3b36]"><?= (int) $service['additional_total_count'] ?></span></button>
                    <button type="button" data-act="activate" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-900 text-xs font-semibold hover:bg-emerald-100 whitespace-nowrap"><span class="material-symbols-outlined text-[16px]">check_circle</span>Aktifkan</button>
                    <button type="button" data-act="delete" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs font-semibold hover:bg-red-100 whitespace-nowrap"><span class="material-symbols-outlined text-[16px]">delete</span>Hapus</button>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </section>

  </main>

  <div id="update-modal" class="modal hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/40 backdrop-blur-sm p-4">
    <form id="update-form" method="post" action="services.php" data-reopen="<?= $reopenEdit ? '1' : '0' ?>" class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden" novalidate>
      <div class="flex items-center justify-between px-6 py-4 bg-indigo-50/60">
        <h3 class="font-bold text-lg flex items-center gap-2"><span class="material-symbols-outlined">edit_note</span>Update Layanan</h3>
        <button type="button" data-close-modal class="p-1 rounded-lg hover:bg-white/70"><span class="material-symbols-outlined">close</span></button>
      </div>
      <div class="px-6 py-5 space-y-5">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <input type="hidden" name="action" value="update">
        <input type="hidden" id="f-id" name="service_id" value="<?= $escape($editData['service_id']) ?>">
        <div>
          <div class="flex justify-between mb-2"><label for="f-name" class="text-sm font-semibold">Service Name</label><span class="text-[11px] text-slate-400">Maks. 255 karakter</span></div>
          <div class="flex items-center gap-3 bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 focus-within:ring-2 focus-within:ring-[#0d3b36]/40">
            <span class="material-symbols-outlined text-[20px] text-slate-500">content_cut</span>
            <input id="f-name" name="service_name" type="text" maxlength="255" value="<?= $escape($editData['service_name']) ?>" class="w-full bg-transparent outline-none text-sm">
          </div>
        </div>
        <div>
          <div class="flex justify-between mb-2"><label for="f-price" class="text-sm font-semibold">Price</label><span class="text-[11px] px-2 py-0.5 rounded bg-emerald-100 text-emerald-800">Rupiah (IDR)</span></div>
          <div class="flex items-center gap-3 bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 focus-within:ring-2 focus-within:ring-[#0d3b36]/40">
            <span class="material-symbols-outlined text-[20px] text-slate-500">payments</span>
            <span class="text-sm text-slate-500">Rp</span>
            <input id="f-price" name="price" type="text" value="<?= $escape($editData['price']) ?>" inputmode="numeric" class="w-full bg-transparent outline-none text-sm">
          </div>
        </div>
        <div>
          <div class="flex justify-between mb-2"><label for="f-duration" class="text-sm font-semibold">Durasi layanan</label><span class="text-[11px] text-slate-400">15–60 menit</span></div>
          <div class="flex items-center gap-3 bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 focus-within:ring-2 focus-within:ring-[#0d3b36]/40">
            <span class="material-symbols-outlined text-[20px] text-slate-500">schedule</span>
            <input id="f-duration" name="duration_minutes" type="number" min="15" max="60" step="5" value="<?= $escape($editData['duration_minutes']) ?>" required class="w-full bg-transparent outline-none text-sm">
            <span class="text-sm text-slate-500">menit</span>
          </div>
        </div>
        <div>
          <label for="f-desc" class="text-sm font-semibold block mb-2">Deskripsi Singkat</label>
          <textarea id="f-desc" name="description" rows="3" class="w-full bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 outline-none text-sm focus:ring-2 focus:ring-[#0d3b36]/40"><?= $escape($editData['description']) ?></textarea>
        </div>
        <p id="f-error" class="hidden text-sm text-red-600 bg-red-50 rounded-lg px-4 py-2"></p>
      </div>
      <div class="px-6 py-4 border-t border-slate-100 flex justify-end gap-2">
        <button type="button" data-close-modal class="px-5 py-2.5 rounded-xl bg-slate-100 text-sm font-semibold text-slate-600 hover:bg-slate-200">Batal</button>
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0d3b36] hover:bg-[#082724] text-white text-sm font-bold">Update</button>
      </div>
    </form>
  </div>

  <div id="additional-services-modal" data-csrf-token="<?= $escape($csrfToken) ?>" class="modal hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/40 backdrop-blur-sm p-4">
    <section class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
      <div class="flex items-start justify-between gap-4 px-6 py-4 bg-indigo-50/60 border-b border-slate-100">
        <div>
          <h3 class="font-bold text-lg flex items-center gap-2">
            <span class="material-symbols-outlined">playlist_add</span>
            <span>Layanan Tambahan</span>
          </h3>
          <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-600">
            <span>Layanan utama: <strong id="additional-parent-name" class="text-slate-900">-</strong></span>
            <span id="additional-parent-status" class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-800">Aktif</span>
          </div>
        </div>
        <button type="button" data-close-modal class="p-1 rounded-lg hover:bg-white/70" aria-label="Tutup">
          <span class="material-symbols-outlined">close</span>
        </button>
      </div>

      <div class="px-6 py-5 space-y-5 overflow-y-auto">
        <div id="additional-feedback" class="hidden rounded-xl px-4 py-3 text-sm" role="status" aria-live="polite"></div>

        <form id="additional-form" class="rounded-2xl border border-slate-200 bg-[#f8f8fd] p-4 space-y-4" novalidate>
          <input type="hidden" id="add-svc-parent-id" value="">
          <input type="hidden" id="add-svc-edit-id" value="">
          <div class="flex items-center justify-between gap-2">
            <h4 id="additional-form-title" class="text-sm font-bold text-slate-900">Tambah Layanan Tambahan</h4>
            <button type="button" id="add-svc-cancel-edit" class="hidden text-xs font-semibold text-slate-500 hover:text-slate-800">Batal edit</button>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <div class="flex justify-between items-center mb-1.5">
                <label for="add-svc-name" class="text-xs font-semibold text-slate-700">Nama layanan tambahan</label>
                <span class="text-[10px] text-slate-400">Maks. 255 karakter</span>
              </div>
              <input id="add-svc-name" type="text" maxlength="255" placeholder="Contoh: Hot Towel" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm outline-none focus:ring-2 focus:ring-[#0d3b36]/30">
            </div>
            <div>
              <div class="flex justify-between items-center mb-1.5">
                <label for="add-svc-price" class="text-xs font-semibold text-slate-700">Harga</label>
                <span class="text-[10px] text-emerald-700 font-semibold">IDR</span>
              </div>
              <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 focus-within:ring-2 focus-within:ring-[#0d3b36]/30">
                <span class="text-xs text-slate-500">Rp</span>
                <input id="add-svc-price" type="text" inputmode="numeric" placeholder="0" class="w-full bg-transparent text-sm outline-none">
              </div>
            </div>
          </div>
          <div class="flex justify-end">
            <button type="submit" id="add-svc-submit" class="inline-flex items-center gap-1.5 rounded-xl bg-[#0d3b36] hover:bg-[#082724] px-4 py-2 text-xs font-bold text-white disabled:opacity-60 disabled:cursor-not-allowed">
              <span class="material-symbols-outlined text-[16px]">add</span>
              <span id="add-svc-submit-label">Simpan Tambahan</span>
            </button>
          </div>
        </form>

        <div class="space-y-4">
          <div>
            <div class="flex items-center justify-between gap-2 mb-2.5">
              <h4 class="text-sm font-bold text-slate-900">Layanan Tambahan Aktif</h4>
              <span id="additional-active-count" class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">0 aktif</span>
            </div>
            <div id="additional-active-list" class="space-y-2"></div>
          </div>

          <div class="border-t border-slate-100 pt-4">
            <div class="flex items-center justify-between gap-2 mb-2.5">
              <h4 class="text-sm font-bold text-slate-700">Layanan Tambahan Tidak Aktif</h4>
              <span id="additional-inactive-count" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">0 tidak aktif</span>
            </div>
            <div id="additional-inactive-list" class="space-y-2"></div>
          </div>
        </div>
      </div>

      <div class="px-6 py-3.5 border-t border-slate-100 flex justify-end">
        <button type="button" data-close-modal class="px-5 py-2 rounded-xl bg-slate-100 text-sm font-semibold text-slate-600 hover:bg-slate-200">Tutup</button>
      </div>
    </section>
  </div>

  <form id="service-action-form" method="post" action="services.php" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
    <input type="hidden" id="service-action-type" name="action" value="deactivate">
    <input type="hidden" id="service-action-id" name="service_id">
  </form>

<?php require __DIR__ . '/includes/footer.php'; ?>