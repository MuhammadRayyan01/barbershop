<?php
require_once __DIR__ . '/../backend/middleware/require_admin_page.php';
require_once __DIR__ . '/../backend/config/csrf.php';
require_once __DIR__ . '/../backend/config/service_images.php';
require_once __DIR__ . '/../backend/config/full_text_search.php';

$hasImageColumn = ensureServiceImageColumns($pdo);
$csrfToken = getCsrfToken();
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$query = trim((string) ($_GET['q'] ?? ''));
$pageError = '';
$editData = ['service_id' => '', 'service_name' => '', 'price' => '', 'description' => '', 'duration_minutes' => '30', 'image_url' => ''];
$editAddonData = ['additional_service_id' => '', 'service_id' => '', 'additional_service_name' => '', 'additional_service_price' => '', 'image_url' => ''];
$reopenEdit = false;
$reopenAddonEdit = false;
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

        if ($action === 'update_additional_service') {
            $addonId = filter_var($_POST['additional_service_id'] ?? null, FILTER_VALIDATE_INT);
            $parentServiceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
            $addonName = trim((string) ($_POST['additional_service_name'] ?? ''));
            $addonPriceText = preg_replace('/\D+/', '', (string) ($_POST['additional_service_price'] ?? ''));
            $removeAddonImage = ($_POST['remove_image'] ?? '') === '1';
            $editAddonData = [
                'additional_service_id' => $addonId ?: '',
                'service_id' => $parentServiceId ?: '',
                'additional_service_name' => $addonName,
                'additional_service_price' => $addonPriceText,
                'image_url' => '',
            ];

            if (!$addonId || $addonId < 1 || !$parentServiceId || $parentServiceId < 1) {
                throw new InvalidArgumentException('Data layanan tambahan atau layanan utama tidak valid.');
            }
            if ($addonName === '' || strlen($addonName) > 255 || preg_match('/^[\p{L}]+(?:\s+[\p{L}]+)*$/u', $addonName) !== 1) {
                throw new InvalidArgumentException('Nama layanan tambahan hanya boleh berisi huruf dan spasi (tanpa angka atau simbol).');
            }
            if ($addonPriceText === '' || (float) $addonPriceText > 99999999.99) {
                throw new InvalidArgumentException('Periksa kembali harga layanan tambahan.');
            }

            $parentStmt = $pdo->prepare('SELECT service_id FROM service WHERE service_id = :id');
            $parentStmt->execute(['id' => $parentServiceId]);
            if (!$parentStmt->fetchColumn()) {
                throw new InvalidArgumentException('Layanan utama tidak ditemukan.');
            }

            $uploadedAddonImage = processUploadedServiceImage('additional_service_image');
            if (($uploadedAddonImage !== null || $removeAddonImage) && !$hasImageColumn) {
                throw new InvalidArgumentException('Kolom foto layanan belum tersedia di database. Jalankan migrasi terlebih dahulu.');
            }

            if ($hasImageColumn && $uploadedAddonImage !== null) {
                $stmt = $pdo->prepare('UPDATE additional_service SET service_id = :service_id, additional_service_name = :name, additional_service_price = :price, image_data = :image_data WHERE additional_service_id = :id RETURNING additional_service_id');
                $stmt->execute([
                    'service_id' => $parentServiceId,
                    'name' => $addonName,
                    'price' => $addonPriceText,
                    'image_data' => $uploadedAddonImage,
                    'id' => $addonId,
                ]);
            } elseif ($hasImageColumn && $removeAddonImage) {
                $stmt = $pdo->prepare('UPDATE additional_service SET service_id = :service_id, additional_service_name = :name, additional_service_price = :price, image_data = NULL WHERE additional_service_id = :id RETURNING additional_service_id');
                $stmt->execute([
                    'service_id' => $parentServiceId,
                    'name' => $addonName,
                    'price' => $addonPriceText,
                    'id' => $addonId,
                ]);
            } else {
                $stmt = $pdo->prepare('UPDATE additional_service SET service_id = :service_id, additional_service_name = :name, additional_service_price = :price WHERE additional_service_id = :id RETURNING additional_service_id');
                $stmt->execute([
                    'service_id' => $parentServiceId,
                    'name' => $addonName,
                    'price' => $addonPriceText,
                    'id' => $addonId,
                ]);
            }

            if (!$stmt->fetchColumn()) {
                throw new InvalidArgumentException('Layanan tambahan tidak ditemukan.');
            }
            $_SESSION['admin_flash'] = 'Layanan tambahan berhasil diperbarui.';
            header('Location: services.php');
            exit;
        }

        if ($action === 'delete_additional_service') {
            $addonId = filter_var($_POST['additional_service_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$addonId || $addonId < 1) {
                throw new InvalidArgumentException('ID layanan tambahan tidak valid.');
            }

            $resCountStmt = $pdo->prepare('SELECT COUNT(*) FROM reservation WHERE additional_service_id = :id');
            $resCountStmt->execute(['id' => $addonId]);
            if ((int) $resCountStmt->fetchColumn() > 0) {
                throw new InvalidArgumentException('Layanan tambahan tidak dapat dihapus karena masih tercatat pada riwayat reservasi.');
            }

            $holdCountStmt = $pdo->prepare('SELECT COUNT(*) FROM booking_hold WHERE additional_service_id = :id');
            $holdCountStmt->execute(['id' => $addonId]);
            if ((int) $holdCountStmt->fetchColumn() > 0) {
                throw new InvalidArgumentException('Layanan tambahan tidak dapat dihapus karena masih tercatat pada data booking.');
            }

            $delStmt = $pdo->prepare('DELETE FROM additional_service WHERE additional_service_id = :id');
            $delStmt->execute(['id' => $addonId]);
            if ($delStmt->rowCount() === 0) {
                throw new InvalidArgumentException('Layanan tambahan tidak ditemukan.');
            }

            $_SESSION['admin_flash'] = 'Layanan tambahan berhasil dihapus.';
            header('Location: services.php');
            exit;
        }

        if ($action !== 'update') throw new InvalidArgumentException('Aksi tidak valid.');
        $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['service_name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $priceText = preg_replace('/\D+/', '', (string) ($_POST['price'] ?? ''));
        $durationMinutes = filter_var($_POST['duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        $removeImage = ($_POST['remove_image'] ?? '') === '1';
        $editData = ['service_id' => $serviceId ?: '', 'service_name' => $name, 'price' => $priceText, 'description' => $description, 'duration_minutes' => $_POST['duration_minutes'] ?? '', 'image_url' => ''];
        if ($name === '' || strlen($name) > 255 || preg_match('/^[\p{L}]+(?:\s+[\p{L}]+)*$/u', $name) !== 1) {
            throw new InvalidArgumentException('Nama layanan hanya boleh berisi huruf dan spasi (tanpa angka atau simbol).');
        }
        if (!$serviceId || $serviceId < 1 || $priceText === '' || (float) $priceText > 99999999.99 || strlen($description) > 10000 || $durationMinutes === false || $durationMinutes < 15 || $durationMinutes > 60) {
            throw new InvalidArgumentException('Periksa kembali nama, harga, deskripsi, dan durasi (15–60 menit).');
        }

        $uploadedImage = processUploadedServiceImage('service_image');
        if (($uploadedImage !== null || $removeImage) && !$hasImageColumn) {
            throw new InvalidArgumentException('Kolom foto layanan belum tersedia di database. Jalankan migrasi terlebih dahulu.');
        }

        if ($hasImageColumn && $uploadedImage !== null) {
            $stmt = $pdo->prepare("UPDATE service SET service_name = :name, description = :description, price = :price, duration_minutes = :duration_minutes, image_data = :image_data, updated_at = CURRENT_TIMESTAMP WHERE service_id = :id AND status = 'active' RETURNING service_id");
            $stmt->execute([
                'name' => $name,
                'description' => $description === '' ? null : $description,
                'price' => $priceText,
                'duration_minutes' => $durationMinutes,
                'image_data' => $uploadedImage,
                'id' => $serviceId,
            ]);
        } elseif ($hasImageColumn && $removeImage) {
            $stmt = $pdo->prepare("UPDATE service SET service_name = :name, description = :description, price = :price, duration_minutes = :duration_minutes, image_data = NULL, updated_at = CURRENT_TIMESTAMP WHERE service_id = :id AND status = 'active' RETURNING service_id");
            $stmt->execute([
                'name' => $name,
                'description' => $description === '' ? null : $description,
                'price' => $priceText,
                'duration_minutes' => $durationMinutes,
                'id' => $serviceId,
            ]);
        } else {
            $stmt = $pdo->prepare("UPDATE service SET service_name = :name, description = :description, price = :price, duration_minutes = :duration_minutes, updated_at = CURRENT_TIMESTAMP WHERE service_id = :id AND status = 'active' RETURNING service_id");
            $stmt->execute([
                'name' => $name,
                'description' => $description === '' ? null : $description,
                'price' => $priceText,
                'duration_minutes' => $durationMinutes,
                'id' => $serviceId,
            ]);
        }
        if (!$stmt->fetchColumn()) throw new InvalidArgumentException('Layanan aktif tidak ditemukan.');
        $_SESSION['admin_flash'] = 'Layanan berhasil diperbarui.';
        header('Location: services.php');
        exit;
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pageError = $e->getMessage();
        $reopenEdit = $action === 'update';
        $reopenAddonEdit = $action === 'update_additional_service';
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Admin service form error: ' . $e->getMessage());
        $pageError = $e->getCode() === '23503'
            ? 'Layanan tidak dapat dihapus permanen karena masih terhubung dengan data lain.'
            : 'Perubahan layanan gagal disimpan.';
        $reopenEdit = $action === 'update';
        $reopenAddonEdit = $action === 'update_additional_service';
    }
}

$services = [];
$inactiveServices = [];
$additionalServices = [];
$allParentServices = [];
try {
    $imageSelect = $hasImageColumn ? 'md5(s.image_data) AS image_version' : 'NULL AS image_version';
    if ($query === '') {
        $stmt = $pdo->query("SELECT s.service_id, s.service_name, s.description, s.price, s.duration_minutes, s.status, {$imageSelect} FROM service s WHERE s.status IN ('active', 'inactive') ORDER BY s.service_name");
    } else {
        $serviceParams = [];
        $serviceFtsCondition = buildFtsMatchCondition(ftsServiceVectorExpression('s'), 'service', $query, $serviceParams);
        $serviceRankExpr = buildFtsRankExpression(ftsServiceVectorExpression('s'), 'service', $query, $serviceParams);
        $stmt = $pdo->prepare("SELECT s.service_id, s.service_name, s.description, s.price, s.duration_minutes, s.status, {$imageSelect},
                {$serviceRankExpr} AS search_rank
            FROM service s
            WHERE s.status IN ('active', 'inactive')
              AND {$serviceFtsCondition}
            ORDER BY search_rank DESC, s.service_name");
        $stmt->execute($serviceParams);
    }
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $row['image_url'] = buildServiceImageUrl('service', (int) $row['service_id'], $row['image_version'] ?? null);
        if ($row['status'] === 'inactive') {
            $inactiveServices[] = $row;
        } else {
            $services[] = $row;
        }
    }

    $parentStmt = $pdo->query("SELECT service_id, service_name, status FROM service ORDER BY service_name");
    $allParentServices = $parentStmt->fetchAll(PDO::FETCH_ASSOC);

    $addonImageSelect = $hasImageColumn ? 'md5(ads.image_data) AS image_version' : 'NULL AS image_version';
    if ($query === '') {
        $addonStmt = $pdo->query("SELECT ads.additional_service_id, ads.service_id, ads.additional_service_name, ads.additional_service_price, s.service_name AS parent_service_name, {$addonImageSelect}
            FROM additional_service ads
            LEFT JOIN service s ON s.service_id = ads.service_id
            ORDER BY ads.additional_service_name");
    } else {
        $addonParams = [];
        $addonFtsCondition = buildFtsMatchCondition(ftsAdditionalServiceVectorExpression('ads'), 'addon', $query, $addonParams);
        $parentFtsCondition = buildFtsMatchCondition(ftsServiceVectorExpression('s'), 'parent', $query, $addonParams);
        $addonRankExpr = buildFtsRankExpression(ftsAdditionalServiceVectorExpression('ads'), 'addon', $query, $addonParams);
        $parentRankExpr = buildFtsRankExpression(ftsServiceVectorExpression('s'), 'parent', $query, $addonParams);
        $addonStmt = $pdo->prepare("SELECT ads.additional_service_id, ads.service_id, ads.additional_service_name, ads.additional_service_price, s.service_name AS parent_service_name, {$addonImageSelect},
                GREATEST({$addonRankExpr}, COALESCE({$parentRankExpr}, 0) * 0.8) AS search_rank
            FROM additional_service ads
            LEFT JOIN service s ON s.service_id = ads.service_id
            WHERE {$addonFtsCondition}
               OR (s.service_id IS NOT NULL AND {$parentFtsCondition})
            ORDER BY search_rank DESC, ads.additional_service_name");
        $addonStmt->execute($addonParams);
    }
    foreach ($addonStmt->fetchAll(PDO::FETCH_ASSOC) as $addonRow) {
        $addonRow['image_url'] = buildServiceImageUrl('additional_service', (int) $addonRow['additional_service_id'], $addonRow['image_version'] ?? null);
        $additionalServices[] = $addonRow;
    }
} catch (PDOException $e) {
    error_log('Admin service list page error: ' . $e->getMessage());
    $services = [];
    $inactiveServices = [];
    $additionalServices = [];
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
                <td class="px-4 py-5 font-semibold w-64 service-name">
                  <div class="flex items-center gap-3">
                    <?php if (!empty($service['image_url'])): ?>
                      <img src="<?= $escape($service['image_url']) ?>" alt="<?= $escape($service['service_name']) ?>" loading="lazy" class="admin-service-thumb">
                    <?php else: ?>
                      <span class="admin-service-thumb-placeholder" aria-hidden="true"><span class="material-symbols-outlined text-[18px]">content_cut</span></span>
                    <?php endif; ?>
                    <span><?= $escape($service['service_name']) ?></span>
                  </div>
                </td>
                <td class="px-4 py-5 text-xs text-slate-600 max-w-sm service-description"><?= $escape($service['description'] ?? '-') ?></td>
                <td class="px-4 py-5 text-center whitespace-nowrap"><?= (int) $service['duration_minutes'] ?> menit</td>
                <td class="px-4 py-5 text-right font-bold whitespace-nowrap service-price">Rp <?= number_format((float) $service['price'], 0, ',', '.') ?></td>
                <td class="px-4 py-5">
                  <div class="flex items-center justify-end gap-2">
                    <button type="button" data-act="edit" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" data-price="<?= $escape($service['price']) ?>" data-description="<?= $escape($service['description'] ?? '') ?>" data-duration="<?= (int) $service['duration_minutes'] ?>" data-image="<?= $escape($service['image_url'] ?? '') ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-900 text-xs font-semibold hover:bg-emerald-200"><span class="material-symbols-outlined text-[16px]">edit</span>Update</button>
                    <button type="button" data-act="deactivate" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-50 text-amber-800 text-xs font-semibold hover:bg-amber-100"><span class="material-symbols-outlined text-[16px]">inventory_2</span>Nonaktifkan</button>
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
          <h2 class="text-lg font-bold">Layanan Tambahan</h2>
          <p class="mt-1 text-sm text-slate-500">Kelola nama, harga, layanan utama, dan foto gaya opsional untuk setiap layanan tambahan.</p>
        </div>
        <span class="rounded-full bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-slate-700"><?= count($additionalServices) ?> layanan tambahan</span>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[780px]">
          <thead class="bg-indigo-50/60 text-[11px] tracking-wider text-slate-500 uppercase">
            <tr>
              <th class="text-left font-semibold px-4 py-3">Layanan Tambahan</th>
              <th class="text-left font-semibold px-4 py-3">Layanan Utama</th>
              <th class="text-right font-semibold px-4 py-3">Price</th>
              <th class="text-right font-semibold px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody id="addon-svc-body" class="divide-y divide-slate-100">
            <?php if ($additionalServices === []): ?>
              <tr><td colspan="4" class="px-4 py-10 text-center text-slate-500">Belum ada layanan tambahan.</td></tr>
            <?php else: foreach ($additionalServices as $addon): ?>
              <tr class="service-row hover:bg-slate-50">
                <td class="px-4 py-5 font-semibold w-72">
                  <div class="flex items-center gap-3">
                    <?php if (!empty($addon['image_url'])): ?>
                      <img src="<?= $escape($addon['image_url']) ?>" alt="<?= $escape($addon['additional_service_name']) ?>" loading="lazy" class="admin-service-thumb">
                    <?php else: ?>
                      <span class="admin-service-thumb-placeholder" aria-hidden="true"><span class="material-symbols-outlined text-[18px]">spa</span></span>
                    <?php endif; ?>
                    <span><?= $escape($addon['additional_service_name']) ?></span>
                  </div>
                </td>
                <td class="px-4 py-5 text-xs text-slate-600"><?= $escape($addon['parent_service_name'] ?? '-') ?></td>
                <td class="px-4 py-5 text-right font-bold whitespace-nowrap">Rp <?= number_format((float) $addon['additional_service_price'], 0, ',', '.') ?></td>
                <td class="px-4 py-5">
                  <div class="flex items-center justify-end gap-2">
                    <button
                      type="button"
                      data-addon-act="edit"
                      data-id="<?= (int) $addon['additional_service_id'] ?>"
                      data-service-id="<?= (int) $addon['service_id'] ?>"
                      data-name="<?= $escape($addon['additional_service_name']) ?>"
                      data-price="<?= $escape($addon['additional_service_price']) ?>"
                      data-image="<?= $escape($addon['image_url'] ?? '') ?>"
                      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-900 text-xs font-semibold hover:bg-emerald-200"
                    ><span class="material-symbols-outlined text-[16px]">edit</span>Update</button>
                    <button
                      type="button"
                      data-addon-act="delete"
                      data-id="<?= (int) $addon['additional_service_id'] ?>"
                      data-name="<?= $escape($addon['additional_service_name']) ?>"
                      class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs font-semibold hover:bg-red-100"
                    ><span class="material-symbols-outlined text-[16px]">delete</span>Hapus</button>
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
                <td class="px-4 py-5 font-semibold w-64 text-slate-600">
                  <div class="flex items-center gap-3">
                    <?php if (!empty($service['image_url'])): ?>
                      <img src="<?= $escape($service['image_url']) ?>" alt="<?= $escape($service['service_name']) ?>" loading="lazy" class="admin-service-thumb opacity-75">
                    <?php else: ?>
                      <span class="admin-service-thumb-placeholder" aria-hidden="true"><span class="material-symbols-outlined text-[18px]">content_cut</span></span>
                    <?php endif; ?>
                    <div>
                      <p><?= $escape($service['service_name']) ?></p>
                      <span class="mt-1 inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">Tidak aktif</span>
                    </div>
                  </div>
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
    <form id="update-form" method="post" action="services.php" enctype="multipart/form-data" data-reopen="<?= $reopenEdit ? '1' : '0' ?>" class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden" novalidate>
      <div class="flex items-center justify-between px-6 py-4 bg-indigo-50/60">
        <h3 class="font-bold text-lg flex items-center gap-2"><span class="material-symbols-outlined">edit_note</span>Update Layanan</h3>
        <button type="button" data-close-modal class="p-1 rounded-lg hover:bg-white/70"><span class="material-symbols-outlined">close</span></button>
      </div>
      <div class="admin-modal-body px-6 py-5 space-y-5">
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
        <div>
          <div class="flex justify-between mb-2">
            <label for="f-image" class="text-sm font-semibold">Foto Gaya <span class="font-normal text-slate-400">(opsional)</span></label>
            <span class="text-[11px] text-slate-400">JPG, PNG, WebP · Maks. 2 MB</span>
          </div>
          <div class="admin-upload-box">
            <div class="admin-upload-preview" id="f-image-preview">
              <span class="material-symbols-outlined text-[24px] text-slate-400">image</span>
            </div>
            <div class="flex-1 min-w-0 space-y-2">
              <input id="f-image" name="service_image" type="file" accept="image/jpeg,image/png,image/webp" class="w-full text-xs text-slate-600">
              <label id="f-remove-image-wrap" class="hidden items-center gap-2 text-xs text-red-600 font-semibold cursor-pointer">
                <input id="f-remove-image" name="remove_image" type="checkbox" value="1">
                <span>Hapus foto saat ini</span>
              </label>
            </div>
          </div>
        </div>
        <p id="f-error" class="hidden text-sm text-red-600 bg-red-50 rounded-lg px-4 py-2"></p>
      </div>
      <div class="px-6 py-4 border-t border-slate-100 flex justify-end gap-2">
        <button type="button" data-close-modal class="px-5 py-2.5 rounded-xl bg-slate-100 text-sm font-semibold text-slate-600 hover:bg-slate-200">Batal</button>
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0d3b36] hover:bg-[#082724] text-white text-sm font-bold">Update</button>
      </div>
    </form>
  </div>

  <div id="update-addon-modal" class="modal hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/40 backdrop-blur-sm p-4">
    <form id="update-addon-form" method="post" action="services.php" enctype="multipart/form-data" data-reopen="<?= $reopenAddonEdit ? '1' : '0' ?>" class="bg-white rounded-2xl shadow-xl w-full max-w-lg overflow-hidden" novalidate>
      <div class="flex items-center justify-between px-6 py-4 bg-indigo-50/60">
        <h3 class="font-bold text-lg flex items-center gap-2"><span class="material-symbols-outlined">edit_note</span>Update Layanan Tambahan</h3>
        <button type="button" data-close-modal class="p-1 rounded-lg hover:bg-white/70"><span class="material-symbols-outlined">close</span></button>
      </div>
      <div class="admin-modal-body px-6 py-5 space-y-5">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <input type="hidden" name="action" value="update_additional_service">
        <input type="hidden" id="fa-id" name="additional_service_id" value="<?= $escape($editAddonData['additional_service_id']) ?>">
        <div>
          <label for="fa-service-id" class="text-sm font-semibold block mb-2">Layanan Utama</label>
          <select id="fa-service-id" name="service_id" required class="w-full bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 outline-none text-sm focus:ring-2 focus:ring-[#0d3b36]/40">
            <option value="">Pilih layanan utama</option>
            <?php foreach ($allParentServices as $parent): ?>
              <option value="<?= (int) $parent['service_id'] ?>" <?= (string) $editAddonData['service_id'] === (string) $parent['service_id'] ? 'selected' : '' ?>>
                <?= $escape($parent['service_name']) ?><?= $parent['status'] === 'inactive' ? ' (Tidak aktif)' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <div class="flex justify-between mb-2"><label for="fa-name" class="text-sm font-semibold">Nama Layanan Tambahan</label><span class="text-[11px] text-slate-400">Hanya huruf dan spasi</span></div>
          <div class="flex items-center gap-3 bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 focus-within:ring-2 focus-within:ring-[#0d3b36]/40">
            <span class="material-symbols-outlined text-[20px] text-slate-500">spa</span>
            <input id="fa-name" name="additional_service_name" type="text" value="<?= $escape($editAddonData['additional_service_name']) ?>" class="w-full bg-transparent outline-none text-sm">
          </div>
        </div>
        <div>
          <div class="flex justify-between mb-2"><label for="fa-price" class="text-sm font-semibold">Price</label><span class="text-[11px] px-2 py-0.5 rounded bg-emerald-100 text-emerald-800">Rupiah (IDR)</span></div>
          <div class="flex items-center gap-3 bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 focus-within:ring-2 focus-within:ring-[#0d3b36]/40">
            <span class="material-symbols-outlined text-[20px] text-slate-500">payments</span>
            <span class="text-sm text-slate-500">Rp</span>
            <input id="fa-price" name="additional_service_price" type="text" value="<?= $escape($editAddonData['additional_service_price']) ?>" inputmode="numeric" class="w-full bg-transparent outline-none text-sm">
          </div>
        </div>
        <div>
          <div class="flex justify-between mb-2">
            <label for="fa-image" class="text-sm font-semibold">Foto Gaya <span class="font-normal text-slate-400">(opsional)</span></label>
            <span class="text-[11px] text-slate-400">JPG, PNG, WebP · Maks. 2 MB</span>
          </div>
          <div class="admin-upload-box">
            <div class="admin-upload-preview" id="fa-image-preview">
              <span class="material-symbols-outlined text-[24px] text-slate-400">image</span>
            </div>
            <div class="flex-1 min-w-0 space-y-2">
              <input id="fa-image" name="additional_service_image" type="file" accept="image/jpeg,image/png,image/webp" class="w-full text-xs text-slate-600">
              <label id="fa-remove-image-wrap" class="hidden items-center gap-2 text-xs text-red-600 font-semibold cursor-pointer">
                <input id="fa-remove-image" name="remove_image" type="checkbox" value="1">
                <span>Hapus foto saat ini</span>
              </label>
            </div>
          </div>
        </div>
        <p id="fa-error" class="hidden text-sm text-red-600 bg-red-50 rounded-lg px-4 py-2"></p>
      </div>
      <div class="px-6 py-4 border-t border-slate-100 flex justify-end gap-2">
        <button type="button" data-close-modal class="px-5 py-2.5 rounded-xl bg-slate-100 text-sm font-semibold text-slate-600 hover:bg-slate-200">Batal</button>
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0d3b36] hover:bg-[#082724] text-white text-sm font-bold">Update</button>
      </div>
    </form>
  </div>

  <form id="service-action-form" method="post" action="services.php" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
    <input type="hidden" id="service-action-type" name="action" value="deactivate">
    <input type="hidden" id="service-action-id" name="service_id">
    <input type="hidden" id="service-action-addon-id" name="additional_service_id">
  </form>

<?php require __DIR__ . '/includes/footer.php'; ?>