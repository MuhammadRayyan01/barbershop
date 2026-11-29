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
                throw new InvalidArgumentException('Invalid service ID.');
            }
            $stmt = $pdo->prepare("UPDATE service SET status = 'inactive', updated_at = CURRENT_TIMESTAMP WHERE service_id = :id AND status = 'active'");
            $stmt->execute(['id' => $serviceId]);
            if ($stmt->rowCount() === 0) throw new InvalidArgumentException('Active service not found.');
            $_SESSION['admin_flash'] = 'Service deactivated and moved to Inactive Services.';
            header('Location: services.php');
            exit;
        }

        if ($action === 'activate') {
            $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$serviceId || $serviceId < 1) {
                throw new InvalidArgumentException('Invalid service ID.');
            }
            $stmt = $pdo->prepare("UPDATE service SET status = 'active', updated_at = CURRENT_TIMESTAMP WHERE service_id = :id AND status = 'inactive'");
            $stmt->execute(['id' => $serviceId]);
            if ($stmt->rowCount() === 0) throw new InvalidArgumentException('Inactive service not found.');
            $_SESSION['admin_flash'] = 'Service reactivated successfully.';
            header('Location: services.php');
            exit;
        }

        if ($action === 'delete') {
            $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$serviceId || $serviceId < 1) {
                throw new InvalidArgumentException('Invalid service ID.');
            }
            $pdo->beginTransaction();
            $checkStmt = $pdo->prepare("SELECT service_id FROM service WHERE service_id = :id AND status = 'inactive' FOR UPDATE");
            $checkStmt->execute(['id' => $serviceId]);
            if (!$checkStmt->fetchColumn()) {
                throw new InvalidArgumentException('Only inactive services can be deleted.');
            }

            $resCountStmt = $pdo->prepare('SELECT COUNT(*) FROM reservation WHERE service_id = :id');
            $resCountStmt->execute(['id' => $serviceId]);
            if ((int) $resCountStmt->fetchColumn() > 0) {
                throw new InvalidArgumentException('This service cannot be permanently deleted because it is referenced by existing reservation history. Keep it inactive instead.');
            }

            $addResCountStmt = $pdo->prepare('SELECT COUNT(*) FROM reservation r JOIN additional_service ads ON ads.additional_service_id = r.additional_service_id WHERE ads.service_id = :id');
            $addResCountStmt->execute(['id' => $serviceId]);
            if ((int) $addResCountStmt->fetchColumn() > 0) {
                throw new InvalidArgumentException('This service cannot be permanently deleted because its add-on services are referenced by existing reservation history.');
            }

            $delAddStmt = $pdo->prepare('DELETE FROM additional_service WHERE service_id = :id');
            $delAddStmt->execute(['id' => $serviceId]);

            $delStmt = $pdo->prepare("DELETE FROM service WHERE service_id = :id AND status = 'inactive'");
            $delStmt->execute(['id' => $serviceId]);
            $pdo->commit();

            $_SESSION['admin_flash'] = 'Service permanently deleted.';
            header('Location: services.php');
            exit;
        }

        if ($action !== 'update') throw new InvalidArgumentException('Invalid action.');
        $serviceId = filter_var($_POST['service_id'] ?? null, FILTER_VALIDATE_INT);
        $name = trim((string) ($_POST['service_name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $priceText = preg_replace('/\D+/', '', (string) ($_POST['price'] ?? ''));
        $durationMinutes = filter_var($_POST['duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        $editData = ['service_id' => $serviceId ?: '', 'service_name' => $name, 'price' => $priceText, 'description' => $description, 'duration_minutes' => $_POST['duration_minutes'] ?? ''];
<<<<<<< HEAD
        if (!$serviceId || $serviceId < 1 || $name === '' || strlen($name) > 255 || $priceText === '' || (float) $priceText > 99999999.99 || strlen($description) > 10000 || $durationMinutes === false || $durationMinutes < 15 || $durationMinutes > 240) {
            throw new InvalidArgumentException('Periksa kembali nama, harga, deskripsi, dan durasi (15–240 menit).');
=======
        if ($name === '' || strlen($name) > 255 || preg_match('/^[\p{L}]+(?:\s+[\p{L}]+)*$/u', $name) !== 1) {
            throw new InvalidArgumentException('Service name may only contain letters and spaces (no numbers or symbols).');
        }
        if (!$serviceId || $serviceId < 1 || $priceText === '' || (float) $priceText > 99999999.99 || strlen($description) > 10000 || $durationMinutes === false || $durationMinutes < 15 || $durationMinutes > 240) {
            throw new InvalidArgumentException('Please check the name, price, description, and duration (15–240 minutes).');
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
        }

        $stmt = $pdo->prepare("UPDATE service SET service_name = :name, description = :description, price = :price, duration_minutes = :duration_minutes, updated_at = CURRENT_TIMESTAMP WHERE service_id = :id AND status = 'active' RETURNING service_id");
        $stmt->execute([
            'name' => $name,
            'description' => $description === '' ? null : $description,
            'price' => $priceText,
            'duration_minutes' => $durationMinutes,
            'id' => $serviceId,
        ]);
        if (!$stmt->fetchColumn()) throw new InvalidArgumentException('Active service not found.');
        $_SESSION['admin_flash'] = 'Service updated successfully.';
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
            ? 'This service cannot be permanently deleted because it is still linked to other records.'
            : 'Failed to save service changes.';
        $reopenEdit = $action === 'update';
    }
}

$services = [];
$inactiveServices = [];
try {
    if ($query === '') {
<<<<<<< HEAD
        $stmt = $pdo->query("SELECT service_id, service_name, description, price, duration_minutes FROM service WHERE status = 'active' ORDER BY service_name");
    } else {
        $stmt = $pdo->prepare("SELECT service_id, service_name, description, price, duration_minutes
            FROM service
            WHERE status = 'active'
=======
        $stmt = $pdo->query("SELECT service_id, service_name, description, price, duration_minutes, status FROM service WHERE status IN ('active', 'inactive') ORDER BY service_name");
    } else {
        $stmt = $pdo->prepare("SELECT service_id, service_name, description, price, duration_minutes, status
            FROM service
            WHERE status IN ('active', 'inactive')
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
              AND (
                to_tsvector('simple', COALESCE(service_name, '') || ' ' || COALESCE(description, '')) @@ websearch_to_tsquery('simple', :search_query)
                OR service_name ILIKE :partial_name
                OR COALESCE(description, '') ILIKE :partial_description
              )
            ORDER BY service_name");
        $stmt->execute([
            'search_query' => $query,
            'partial_name' => '%' . $query . '%',
            'partial_description' => '%' . $query . '%',
        ]);
    }
<<<<<<< HEAD
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
=======
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($row['status'] === 'inactive') {
            $inactiveServices[] = $row;
        } else {
            $services[] = $row;
        }
    }
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
} catch (PDOException $e) {
    error_log('Admin service list page error: ' . $e->getMessage());
    $services = [];
    $inactiveServices = [];
    $pageError = 'Failed to load service list.';
}

$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$adminPageTitle = 'Services | Pemon Admin';
$adminPageScript = '../assets/js/admin-services.js';
?>
<?php require __DIR__ . '/includes/header.php'; ?>

  <main class="lg:ml-72 px-4 sm:px-8 py-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div class="max-w-xl">
        <h1 class="text-2xl sm:text-3xl font-extrabold">Manage &amp; Update Services</h1>
        <p class="text-sm text-slate-500 mt-1">Configure service pricing, duration, and descriptions for bookings.</p>
      </div>
      <a href="add-service.php" class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-[#0d3b36] hover:bg-[#082724] text-white text-sm font-bold">
        <span class="material-symbols-outlined text-[18px]">add</span>Add New Service
      </a>
    </div>

    <div class="flex flex-wrap items-center gap-3 mt-6">
      <form id="service-search-form" method="get" action="services.php" class="flex flex-1 min-w-[260px] items-center gap-2 bg-white rounded-xl px-4 py-3 shadow-sm">
        <span class="material-symbols-outlined text-[20px] text-slate-500">search</span>
<<<<<<< HEAD
        <input id="search" name="q" type="search" value="<?= $escape($query) ?>" placeholder="Cari nama atau deskripsi layanan..." class="w-full bg-transparent outline-none text-sm">
        <?php if ($query !== ''): ?><a id="clear-search" href="services.php" class="text-slate-400 hover:text-slate-700" aria-label="Hapus pencarian"><span class="material-symbols-outlined text-[18px]">close</span></a><?php endif; ?>
        <button type="submit" class="rounded-lg bg-[#0d3b36] px-3 py-2 text-xs font-semibold text-white">Cari</button>
      </form>
      <span id="total-chip" class="px-3 py-2 rounded-lg bg-indigo-50 text-xs font-semibold text-slate-700">Menampilkan <?= count($services) ?> layanan</span>
      <span class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-emerald-100 text-xs font-semibold text-emerald-900">
        <span class="w-1.5 h-1.5 rounded-full bg-emerald-700"></span>Data dari database
      </span>
=======
        <input id="search" name="q" type="search" value="<?= $escape($query) ?>" placeholder="Search service name or description..." class="w-full bg-transparent outline-none text-sm">
        <?php if ($query !== ''): ?><a id="clear-search" href="services.php" class="text-slate-400 hover:text-slate-700" aria-label="Clear search"><span class="material-symbols-outlined text-[18px]">close</span></a><?php endif; ?>
        <button type="submit" class="rounded-lg bg-[#0d3b36] px-3 py-2 text-xs font-semibold text-white">Search</button>
      </form>
      <span id="total-chip" class="px-3 py-2 rounded-lg bg-indigo-50 text-xs font-semibold text-slate-700">Showing <?= count($services) ?> active services</span>
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
    </div>
    <?php if ($pageError !== ''): ?><p class="mt-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700"><?= $escape($pageError) ?></p><?php endif; ?>
    <?php if ($flashMessage !== ''): ?><p class="mt-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800"><?= $escape($flashMessage) ?></p><?php endif; ?>

    <section class="bg-white rounded-2xl shadow-sm mt-5 overflow-hidden">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-5">
        <div>
          <h2 class="text-lg font-bold">Active Services</h2>
          <p class="mt-1 text-sm text-slate-500">Services currently visible and bookable by customers.</p>
        </div>
        <span class="rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-800"><?= count($services) ?> active</span>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[900px]">
          <thead class="bg-indigo-50/60 text-[11px] tracking-wider text-slate-500 uppercase">
            <tr>
              <th class="text-left font-semibold px-4 py-3">Service Name</th>
              <th class="text-left font-semibold px-4 py-3">Description</th>
<<<<<<< HEAD
              <th class="text-center font-semibold px-4 py-3">Durasi</th>
=======
              <th class="text-center font-semibold px-4 py-3">Duration</th>
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
              <th class="text-right font-semibold px-4 py-3">Price</th>
              <th class="text-right font-semibold px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody id="svc-body" class="divide-y divide-slate-100">
            <?php if ($services === []): ?>
<<<<<<< HEAD
              <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">Belum ada layanan aktif.</td></tr>
=======
              <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No active services yet.</td></tr>
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
            <?php else: foreach ($services as $service): ?>
              <tr class="service-row hover:bg-slate-50" data-name="<?= $escape($service['service_name']) ?>" data-description="<?= $escape($service['description'] ?? '') ?>">
                <td class="px-4 py-5 font-semibold w-52 service-name"><?= $escape($service['service_name']) ?></td>
                <td class="px-4 py-5 text-xs text-slate-600 max-w-sm service-description"><?= $escape($service['description'] ?? '-') ?></td>
<<<<<<< HEAD
                <td class="px-4 py-5 text-center whitespace-nowrap"><?= (int) $service['duration_minutes'] ?> menit</td>
                <td class="px-4 py-5 text-right font-bold whitespace-nowrap service-price">Rp <?= number_format((float) $service['price'], 0, ',', '.') ?></td>
                <td class="px-4 py-5">
                  <div class="flex items-center justify-end gap-3">
                    <button type="button" data-act="edit" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" data-price="<?= $escape($service['price']) ?>" data-description="<?= $escape($service['description'] ?? '') ?>" data-duration="<?= (int) $service['duration_minutes'] ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-900 text-xs font-semibold hover:bg-emerald-200"><span class="material-symbols-outlined text-[16px]">edit</span>Update</button>
                    <button type="button" data-act="deactivate" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" class="p-1 text-slate-500 hover:text-red-600" aria-label="Arsipkan" title="Nonaktifkan layanan"><span class="material-symbols-outlined text-[20px]">inventory_2</span></button>
=======
                <td class="px-4 py-5 text-center whitespace-nowrap"><?= (int) $service['duration_minutes'] ?> min</td>
                <td class="px-4 py-5 text-right font-bold whitespace-nowrap service-price">Rp <?= number_format((float) $service['price'], 0, ',', '.') ?></td>
                <td class="px-4 py-5">
                  <div class="flex items-center justify-end gap-2">
                    <button type="button" data-act="edit" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" data-price="<?= $escape($service['price']) ?>" data-description="<?= $escape($service['description'] ?? '') ?>" data-duration="<?= (int) $service['duration_minutes'] ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-900 text-xs font-semibold hover:bg-emerald-200"><span class="material-symbols-outlined text-[16px]">edit</span>Update</button>
                    <button type="button" data-act="deactivate" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-50 text-amber-800 text-xs font-semibold hover:bg-slate-100"><span class="material-symbols-outlined text-[16px]">inventory_2</span>Deactivate</button>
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
          <h2 class="text-lg font-bold">Inactive Services</h2>
          <p class="mt-1 text-sm text-slate-500">These services are hidden from the booking page. You can reactivate or permanently delete them here.</p>
        </div>
        <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600"><?= count($inactiveServices) ?> inactive</span>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[900px]">
          <thead class="bg-slate-50 text-[11px] tracking-wider text-slate-500 uppercase">
            <tr>
              <th class="text-left font-semibold px-4 py-3">Service Name</th>
              <th class="text-left font-semibold px-4 py-3">Description</th>
              <th class="text-center font-semibold px-4 py-3">Duration</th>
              <th class="text-right font-semibold px-4 py-3">Price</th>
              <th class="text-right font-semibold px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody id="inactive-svc-body" class="divide-y divide-slate-100">
            <?php if ($inactiveServices === []): ?>
              <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500">No inactive services.</td></tr>
            <?php else: foreach ($inactiveServices as $service): ?>
              <tr class="service-row hover:bg-slate-50">
                <td class="px-4 py-5 font-semibold w-52 text-slate-600">
                  <p><?= $escape($service['service_name']) ?></p>
                  <span class="mt-1 inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">Inactive</span>
                </td>
                <td class="px-4 py-5 text-xs text-slate-500 max-w-sm"><?= $escape($service['description'] ?? '-') ?></td>
                <td class="px-4 py-5 text-center whitespace-nowrap text-slate-500"><?= (int) $service['duration_minutes'] ?> min</td>
                <td class="px-4 py-5 text-right font-semibold whitespace-nowrap text-slate-600">Rp <?= number_format((float) $service['price'], 0, ',', '.') ?></td>
                <td class="px-4 py-5">
                  <div class="flex items-center justify-end gap-2">
                    <button type="button" data-act="activate" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-900 text-xs font-semibold hover:bg-emerald-100"><span class="material-symbols-outlined text-[16px]">check_circle</span>Activate</button>
                    <button type="button" data-act="delete" data-id="<?= (int) $service['service_id'] ?>" data-name="<?= $escape($service['service_name']) ?>" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs font-semibold hover:bg-red-100"><span class="material-symbols-outlined text-[16px]">delete</span>Delete</button>
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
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
        <h3 class="font-bold text-lg flex items-center gap-2"><span class="material-symbols-outlined">edit_note</span>Update Service</h3>
        <button type="button" data-close-modal class="p-1 rounded-lg hover:bg-white/70"><span class="material-symbols-outlined">close</span></button>
      </div>
      <div class="px-6 py-5 space-y-5">
        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
        <input type="hidden" name="action" value="update">
        <input type="hidden" id="f-id" name="service_id" value="<?= $escape($editData['service_id']) ?>">
        <div>
          <div class="flex justify-between mb-2"><label for="f-name" class="text-sm font-semibold">Service Name</label><span class="text-[11px] text-slate-400">Letters and spaces only</span></div>
          <div class="flex items-center gap-3 bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 focus-within:ring-2 focus-within:ring-[#0d3b36]/40">
            <span class="material-symbols-outlined text-[20px] text-slate-500">content_cut</span>
            <input id="f-name" name="service_name" type="text" value="<?= $escape($editData['service_name']) ?>" class="w-full bg-transparent outline-none text-sm">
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
<<<<<<< HEAD
          <div class="flex justify-between mb-2"><label for="f-duration" class="text-sm font-semibold">Durasi layanan</label><span class="text-[11px] text-slate-400">15–240 menit</span></div>
          <div class="flex items-center gap-3 bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 focus-within:ring-2 focus-within:ring-[#0d3b36]/40">
            <span class="material-symbols-outlined text-[20px] text-slate-500">schedule</span>
            <input id="f-duration" name="duration_minutes" type="number" min="15" max="240" step="5" value="<?= $escape($editData['duration_minutes']) ?>" required class="w-full bg-transparent outline-none text-sm">
            <span class="text-sm text-slate-500">menit</span>
          </div>
        </div>
        <div>
          <label for="f-desc" class="text-sm font-semibold block mb-2">Deskripsi Singkat</label>
=======
          <div class="flex justify-between mb-2"><label for="f-duration" class="text-sm font-semibold">Service Duration</label><span class="text-[11px] text-slate-400">15–240 minutes</span></div>
          <div class="flex items-center gap-3 bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 focus-within:ring-2 focus-within:ring-[#0d3b36]/40">
            <span class="material-symbols-outlined text-[20px] text-slate-500">schedule</span>
            <input id="f-duration" name="duration_minutes" type="number" min="15" max="240" step="5" value="<?= $escape($editData['duration_minutes']) ?>" required class="w-full bg-transparent outline-none text-sm">
            <span class="text-sm text-slate-500">minutes</span>
          </div>
        </div>
        <div>
          <label for="f-desc" class="text-sm font-semibold block mb-2">Short Description</label>
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
          <textarea id="f-desc" name="description" rows="3" class="w-full bg-[#f8f8fd] border border-slate-100 rounded-xl px-4 py-3 outline-none text-sm focus:ring-2 focus:ring-[#0d3b36]/40"><?= $escape($editData['description']) ?></textarea>
        </div>
        <p id="f-error" class="hidden text-sm text-red-600 bg-red-50 rounded-lg px-4 py-2"></p>
      </div>
      <div class="px-6 py-4 border-t border-slate-100 flex justify-end gap-2">
        <button type="button" data-close-modal class="px-5 py-2.5 rounded-xl bg-slate-100 text-sm font-semibold text-slate-600 hover:bg-slate-200">Cancel</button>
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0d3b36] hover:bg-[#082724] text-white text-sm font-bold">Update</button>
      </div>
    </form>
  </div>

  <form id="service-action-form" method="post" action="services.php" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
    <input type="hidden" id="service-action-type" name="action" value="deactivate">
    <input type="hidden" id="service-action-id" name="service_id">
  </form>

<?php require __DIR__ . '/includes/footer.php'; ?>