<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/db.php';
require_once __DIR__ . '/../../backend/config/booking.php';
require_once __DIR__ . '/../../backend/config/service_images.php';
require_once __DIR__ . '/../../backend/config/full_text_search.php';

$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$formatRupiah = static fn($amount): string => 'Rp ' . number_format((float) $amount, 0, ',', '.');

$isLoggedIn = isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) && $_SESSION['user_id'] > 0;
$openingTime = substr(BOOKING_OPENING_TIME, 0, 5);
$closingTime = substr(BOOKING_CLOSING_TIME, 0, 5);

$query = trim((string) ($_GET['q'] ?? ''));
$sort = trim((string) ($_GET['sort'] ?? ''));
$allowedSorts = ['relevance', 'name-asc', 'price-asc', 'price-desc', 'duration-asc'];
if (!in_array($sort, $allowedSorts, true)) {
    $sort = $query !== '' ? 'relevance' : 'name-asc';
}
if ($sort === 'relevance' && $query === '') {
    $sort = 'name-asc';
}

$services = [];
$addonsByService = [];
$totalActiveServices = 0;
$pageError = '';

try {
    $hasImageColumn = ensureServiceImageColumns($pdo);
    $imageSelect = $hasImageColumn ? ', md5(s.image_data) AS image_version' : ', NULL AS image_version';
    $addonImageSelect = $hasImageColumn ? ', md5(ads.image_data) AS image_version' : ', NULL AS image_version';

    $totalActiveServices = (int) $pdo->query("SELECT COUNT(*) FROM service WHERE status = 'active'")->fetchColumn();

    $where = ["s.status = 'active'"];
    $params = [];
    $rankSelect = '0::double precision AS search_rank';

    if ($query !== '') {
        $serviceFts = buildFtsMatchCondition(ftsServiceVectorExpression('s'), 'service', $query, $params);
        $addonFts = buildFtsMatchCondition(ftsAdditionalServiceVectorExpression('ads'), 'addon', $query, $params);
        $where[] = "(
            {$serviceFts}
            OR EXISTS (
                SELECT 1
                FROM additional_service ads
                WHERE ads.service_id = s.service_id
                  AND ads.status = 'active'
                  AND {$addonFts}
            )
        )";

        $serviceRank = buildFtsRankExpression(ftsServiceVectorExpression('s'), 'service', $query, $params);
        $addonRank = buildFtsRankExpression(ftsAdditionalServiceVectorExpression('ads_r'), 'addon', $query, $params);
        $rankSelect = "GREATEST(
            {$serviceRank},
            COALESCE((
                SELECT MAX({$addonRank})
                FROM additional_service ads_r
                WHERE ads_r.service_id = s.service_id
                  AND ads_r.status = 'active'
            ), 0) * 0.85
        ) AS search_rank";
    }

    $orderByMap = [
        'relevance' => 'search_rank DESC, s.service_name ASC',
        'price-asc' => 's.price ASC, s.service_name ASC',
        'price-desc' => 's.price DESC, s.service_name ASC',
        'duration-asc' => 's.duration_minutes ASC, s.price ASC, s.service_name ASC',
        'name-asc' => 's.service_name ASC',
    ];
    $orderBy = $orderByMap[$sort] ?? 's.service_name ASC';

    $stmt = $pdo->prepare(
        "SELECT
            s.service_id,
            s.service_name,
            s.description,
            s.price,
            s.duration_minutes{$imageSelect},
            {$rankSelect}
         FROM service s
         WHERE " . implode(' AND ', $where) . "
         ORDER BY {$orderBy}"
    );
    $stmt->execute($params);

    $services = array_map(static function (array $row): array {
        $row['service_id'] = (int) $row['service_id'];
        $row['price'] = (float) $row['price'];
        $row['duration_minutes'] = (int) $row['duration_minutes'];
        $row['image_url'] = buildServiceImageUrl('service', $row['service_id'], $row['image_version'] ?? null);
        unset($row['image_version'], $row['search_rank']);
        return $row;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));

    $serviceIds = array_column($services, 'service_id');
    if ($serviceIds !== []) {
        $placeholders = [];
        $addonParams = [];
        foreach ($serviceIds as $idx => $sid) {
            $key = 'sid_' . $idx;
            $placeholders[] = ':' . $key;
            $addonParams[$key] = $sid;
        }
        $addonStmt = $pdo->prepare(
            "SELECT
                ads.additional_service_id,
                ads.service_id,
                ads.additional_service_name,
                ads.additional_service_price{$addonImageSelect}
             FROM additional_service ads
             WHERE ads.status = 'active'
               AND ads.service_id IN (" . implode(', ', $placeholders) . ")
             ORDER BY ads.additional_service_name ASC"
        );
        foreach ($addonParams as $key => $val) {
            $addonStmt->bindValue(':' . $key, $val, PDO::PARAM_INT);
        }
        $addonStmt->execute();

        foreach ($addonStmt->fetchAll(PDO::FETCH_ASSOC) as $addon) {
            $parentServiceId = (int) ($addon['service_id'] ?? 0);
            if ($parentServiceId < 1) {
                continue;
            }
            $addon['additional_service_id'] = (int) $addon['additional_service_id'];
            $addon['additional_service_price'] = (float) $addon['additional_service_price'];
            $addon['image_url'] = buildServiceImageUrl(
                'additional_service',
                $addon['additional_service_id'],
                $addon['image_version'] ?? null
            );
            unset($addon['image_version']);
            $addonsByService[$parentServiceId][] = $addon;
        }
    }
} catch (PDOException $e) {
    error_log('Customer services page error: ' . $e->getMessage());
    $pageError = 'Daftar layanan gagal dimuat. Silakan coba lagi beberapa saat lagi.';
}

$buildBookingUrl = static function (?int $serviceId = null, ?int $addonId = null) use ($isLoggedIn): string {
    $params = [];
    if ($serviceId !== null && $serviceId > 0) {
        $params['service_id'] = $serviceId;
        if ($addonId !== null && $addonId > 0) {
            $params['additional_service_id'] = $addonId;
        }
    }

    if (!$isLoggedIn) {
        $loginParams = array_merge(['next' => 'booking'], $params);
        return '../login.php?' . http_build_query($loginParams);
    }

    return '../booking/booking.php' . ($params !== [] ? '?' . http_build_query($params) : '');
};

$serviceCount = count($services);
$totalAddonCount = array_sum(array_map('count', $addonsByService));

// Page-specific settings used by includes/header.php and includes/footer.php
$userPageTitle = 'Daftar Layanan | Pemon Barbershop';
$userActivePage = 'services';
$userAssetPrefix = '../../';
$userBodyClass = 'min-h-screen bg-[#f4f7f5] p-4 text-[#0d3b36] sm:p-6 flex flex-col';
$userPageScripts = ['../../assets/js/customer-services.js'];

require_once __DIR__ . '/../../includes/header.php';
?>
  <main class="mx-auto w-full max-w-6xl flex-1 py-6 space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-xs font-semibold uppercase tracking-widest text-gray-500">Pemon Barbershop</p>
        <h1 class="mt-1 text-2xl font-extrabold sm:text-3xl">Daftar Layanan</h1>
        <p class="mt-2 max-w-2xl text-sm text-gray-600">
          Lihat pilihan layanan grooming, estimasi durasi, tarif, dan layanan tambahan yang tersedia sebelum menentukan jadwal kunjungan Anda.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a href="schedule.php" class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-semibold text-[#0d3b36] hover:bg-gray-50">
          <span class="material-symbols-rounded text-lg" aria-hidden="true">calendar_month</span>
          <span>Lihat Jadwal</span>
        </a>
        <a href="<?= $escape($buildBookingUrl()) ?>" class="inline-flex items-center gap-2 rounded-xl bg-[#0d3b36] px-5 py-3 text-sm font-semibold text-white hover:bg-[#082724]">
          <span>Buat Reservasi</span>
          <span aria-hidden="true">&rarr;</span>
        </a>
      </div>
    </div>

    <?php if ($pageError !== ''): ?>
      <div role="alert" class="rounded-2xl border border-red-100 bg-red-50 px-5 py-4 text-sm text-red-700">
        <?= $escape($pageError) ?>
      </div>
    <?php elseif ($totalActiveServices === 0): ?>
      <section class="rounded-2xl border border-gray-100 bg-white px-6 py-12 text-center shadow-sm">
        <span class="material-symbols-rounded mx-auto inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-[#e8f3ee] text-2xl text-[#0d3b36]" aria-hidden="true">content_cut</span>
        <h2 class="mt-4 text-lg font-bold text-[#0d3b36]">Belum ada layanan aktif</h2>
        <p class="mt-1 text-sm text-gray-600">Katalog layanan sedang diperbarui. Silakan cek kembali beberapa saat lagi atau hubungi studio melalui WhatsApp.</p>
      </section>
    <?php else: ?>
      <form
        id="service-search-form"
        method="get"
        action="services.php"
        class="flex flex-col gap-3 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between"
        aria-label="Filter katalog layanan"
      >
        <div class="relative flex-1">
          <label class="sr-only" for="service-search">Cari layanan</label>
          <span class="material-symbols-rounded pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-lg text-gray-400" aria-hidden="true">search</span>
          <input
            id="service-search"
            name="q"
            type="search"
            value="<?= $escape($query) ?>"
            placeholder="Cari nama layanan, deskripsi, atau layanan tambahan..."
            class="w-full rounded-xl bg-[#f8fbf9] py-2.5 pl-10 pr-4 text-sm text-[#0d3b36] outline-none ring-1 ring-gray-200/80 transition focus:ring-2 focus:ring-[#0d3b36]/30"
          >
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 sm:justify-end">
          <div class="flex items-center gap-2">
            <label for="service-sort" class="text-xs font-semibold text-gray-500">Urutkan</label>
            <select
              id="service-sort"
              name="sort"
              class="rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-semibold text-[#0d3b36] outline-none focus:border-[#0d3b36]"
            >
              <option value="relevance" <?= $sort === 'relevance' ? 'selected' : '' ?>>Paling relevan</option>
              <option value="name-asc" <?= $sort === 'name-asc' ? 'selected' : '' ?>>Nama (A–Z)</option>
              <option value="price-asc" <?= $sort === 'price-asc' ? 'selected' : '' ?>>Harga terendah</option>
              <option value="price-desc" <?= $sort === 'price-desc' ? 'selected' : '' ?>>Harga tertinggi</option>
              <option value="duration-asc" <?= $sort === 'duration-asc' ? 'selected' : '' ?>>Durasi tercepat</option>
            </select>
          </div>
          <p id="service-count-label" class="rounded-full bg-[#e8f3ee] px-3 py-1.5 text-xs font-semibold text-[#0d3b36]">
            <?php if ($query !== ''): ?>
              Menampilkan <?= $serviceCount ?> dari <?= $totalActiveServices ?> layanan
            <?php else: ?>
              <?= $serviceCount ?> layanan<?= $totalAddonCount > 0 ? ' · ' . $totalAddonCount . ' tambahan' : '' ?>
            <?php endif; ?>
          </p>
        </div>
      </form>

      <div id="services-search-error" role="alert" class="hidden rounded-2xl border border-red-100 bg-red-50 px-5 py-4 text-sm text-red-700"></div>

      <div
        id="services-catalog-grid"
        data-logged-in="<?= $isLoggedIn ? '1' : '0' ?>"
        data-total-services="<?= $totalActiveServices ?>"
        class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3<?= $services === [] ? ' hidden' : '' ?>"
      >
        <?php foreach ($services as $service):
            $serviceId = $service['service_id'];
            $serviceAddons = $addonsByService[$serviceId] ?? [];
            $hasImage = is_string($service['image_url']) && $service['image_url'] !== '';
        ?>
          <article class="service-catalog-card flex flex-col overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="relative aspect-[16/10] w-full overflow-hidden bg-[#e8f3ee]">
              <?php if ($hasImage): ?>
                <img
                  src="<?= $escape($service['image_url']) ?>"
                  alt="<?= $escape($service['service_name']) ?>"
                  loading="lazy"
                  class="h-full w-full object-cover transition duration-300"
                >
              <?php else: ?>
                <div class="flex h-full w-full flex-col items-center justify-center gap-2 bg-gradient-to-br from-[#e8f3ee] to-[#d6e9df] text-[#0d3b36]/70">
                  <span class="material-symbols-rounded text-4xl" aria-hidden="true">content_cut</span>
                  <span class="text-xs font-semibold tracking-wide uppercase">Pemon Grooming</span>
                </div>
              <?php endif; ?>
              <span class="absolute right-3 top-3 inline-flex items-center gap-1 rounded-full bg-white/95 px-3 py-1 text-xs font-bold text-[#0d3b36] shadow-sm">
                <span class="material-symbols-rounded text-sm" aria-hidden="true">schedule</span>
                <span><?= $escape($service['duration_minutes']) ?> menit</span>
              </span>
            </div>

            <div class="flex flex-1 flex-col p-5">
              <div class="flex items-start justify-between gap-3">
                <h2 class="text-lg font-extrabold leading-snug text-[#0d3b36]">
                  <?= $escape($service['service_name']) ?>
                </h2>
                <p class="shrink-0 text-right text-base font-extrabold text-[#0d3b36]">
                  <?= $escape($formatRupiah($service['price'])) ?>
                </p>
              </div>

              <p class="mt-2.5 text-sm leading-relaxed text-gray-600 whitespace-pre-line">
                <?= $escape($service['description'] ?: 'Layanan perawatan rambut dan grooming oleh barber berpengalaman Pemon Barbershop.') ?>
              </p>

              <?php if ($serviceAddons !== []): ?>
                <div class="mt-4 rounded-xl border border-gray-100 bg-[#f8fbf9] p-3.5">
                  <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500">
                    Layanan Tambahan Opsional (<?= count($serviceAddons) ?>)
                  </p>
                  <ul class="mt-2 space-y-2">
                    <?php foreach ($serviceAddons as $addon): ?>
                      <li class="flex items-center justify-between gap-2 text-xs">
                        <a
                          href="<?= $escape($buildBookingUrl($serviceId, $addon['additional_service_id'])) ?>"
                          class="group flex min-w-0 flex-1 items-center gap-2 text-[#0d3b36] hover:underline"
                          title="Pesan <?= $escape($service['service_name']) ?> + <?= $escape($addon['additional_service_name']) ?>"
                        >
                          <?php if (is_string($addon['image_url']) && $addon['image_url'] !== ''): ?>
                            <img
                              src="<?= $escape($addon['image_url']) ?>"
                              alt=""
                              loading="lazy"
                              class="h-6 w-6 shrink-0 rounded-md object-cover border border-gray-200"
                            >
                          <?php else: ?>
                            <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-[#e8f3ee] text-[#0d3b36]" aria-hidden="true">
                              <span class="material-symbols-rounded text-sm">add</span>
                            </span>
                          <?php endif; ?>
                          <span class="truncate font-medium"><?= $escape($addon['additional_service_name']) ?></span>
                        </a>
                        <span class="shrink-0 font-bold text-[#0d3b36]">
                          +<?= $escape($formatRupiah($addon['additional_service_price'])) ?>
                        </span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              <?php endif; ?>

              <div class="mt-auto pt-5">
                <a
                  href="<?= $escape($buildBookingUrl($serviceId)) ?>"
                  class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#0d3b36] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#082724]"
                >
                  <span>Pesan Layanan Ini</span>
                  <span aria-hidden="true">&rarr;</span>
                </a>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <section id="services-empty-search" class="<?= $services === [] ? '' : 'hidden ' ?>rounded-2xl border border-dashed border-gray-200 bg-white px-6 py-10 text-center">
        <p class="text-sm font-semibold text-[#0d3b36]">Layanan tidak ditemukan</p>
        <p class="mt-1 text-xs text-gray-500">Coba kata kunci lain atau reset pencarian untuk melihat seluruh layanan.</p>
        <button
          id="service-search-reset"
          type="button"
          class="mt-4 rounded-xl border border-gray-200 px-4 py-2 text-xs font-semibold text-[#0d3b36] hover:bg-gray-50"
        >
          Reset Pencarian
        </button>
      </section>
    <?php endif; ?>

    <section class="flex flex-col items-start justify-between gap-4 rounded-2xl border border-[#d2e8dd] bg-[#eaf4ef] p-5 sm:flex-row sm:items-center sm:p-6">
      <div>
        <h2 class="text-sm font-bold text-[#0d3b36]">Siap menentukan jadwal kunjungan?</h2>
        <p class="mt-1 text-xs text-gray-600">
          Jam operasional setiap hari <?= $escape($openingTime) ?>–<?= $escape($closingTime) ?> WIB. Harga dan durasi yang tampil sesuai katalog aktif tanpa biaya admin tersembunyi.
        </p>
      </div>
      <a href="schedule.php" class="shrink-0 whitespace-nowrap rounded-xl bg-white px-4 py-2.5 text-xs font-bold text-[#0d3b36] shadow-sm transition hover:bg-gray-50">
        Cek Ketersediaan Jadwal &rarr;
      </a>
    </section>
  </main>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
