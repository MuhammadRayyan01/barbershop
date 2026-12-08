<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/middleware/require_customer.php';
require_once __DIR__ . '/../../backend/config/db.php';
require_once __DIR__ . '/../../backend/config/csrf.php';
require_once __DIR__ . '/../../backend/config/service_images.php';

$escape = static fn($value): string =>
    htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

$csrfToken = getCsrfToken();
$hasImageColumn = ensureServiceImageColumns($pdo);

$services = [];
$additionalServices = [];
$pageError = '';

// Retrieve active services
try {
    $imageSelect = $hasImageColumn ? ', md5(image_data) AS image_version' : ', NULL AS image_version';
    $stmt = $pdo->query(
        "SELECT
            service_id,
            service_name,
            description,
            price,
            duration_minutes{$imageSelect}
         FROM service
         WHERE status = 'active'
         ORDER BY service_name"
    );

    $services = array_map(static function (array $row): array {
        $row['image_url'] = buildServiceImageUrl('service', (int) $row['service_id'], $row['image_version'] ?? null);
        return $row;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));

} catch (PDOException $e) {
    error_log('Booking service list error: ' . $e->getMessage());
    $pageError = 'Daftar layanan gagal dimuat.';
}

// Retrieved additional services
try {
    $addonImageSelect = $hasImageColumn ? ', md5(image_data) AS image_version' : ', NULL AS image_version';
    $stmt = $pdo->query(
        "SELECT additional_service_id, service_id, additional_service_name, additional_service_price{$addonImageSelect}
         FROM additional_service
         WHERE status = 'active'
         ORDER BY additional_service_name"
    );
    $additionalServices = array_map(static function (array $row): array {
        $row['image_url'] = buildServiceImageUrl('additional_service', (int) $row['additional_service_id'], $row['image_version'] ?? null);
        return $row;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));
} catch (PDOException $e) {
    error_log('Booking additional service list error: ' . $e->getMessage());
    $pageError = 'Daftar layanan tambahan gagal dimuat.';
}
// Default selected service (supports pre-selection via ?service_id=&additional_service_id=)
$requestedServiceId = filter_var($_GET['service_id'] ?? null, FILTER_VALIDATE_INT);
$requestedAddonId = filter_var($_GET['additional_service_id'] ?? null, FILTER_VALIDATE_INT);
$selectedServiceId = (int) ($services[0]['service_id'] ?? 0);
$selectedServiceIndex = 0;

if ($requestedServiceId !== false && $requestedServiceId > 0) {
    foreach ($services as $idx => $serviceRow) {
        if ((int) $serviceRow['service_id'] === $requestedServiceId) {
            $selectedServiceId = $requestedServiceId;
            $selectedServiceIndex = $idx;
            break;
        }
    }
}

$initialVisibleServices = $selectedServiceIndex >= 4
    ? (int) (ceil(($selectedServiceIndex + 1) / 4) * 4)
    : 4;

$selectedAdditionalServiceId = '';
if ($requestedAddonId !== false && $requestedAddonId > 0 && $selectedServiceId > 0) {
    foreach ($additionalServices as $addonRow) {
        if (
            (int) $addonRow['additional_service_id'] === $requestedAddonId
            && (int) $addonRow['service_id'] === $selectedServiceId
        ) {
            $selectedAdditionalServiceId = (string) $requestedAddonId;
            break;
        }
    }
}

$userPageTitle = 'Booking | Pemon Barbershop';
$userActivePage = 'booking';
$userBodyClass = 'min-h-screen bg-[#f4f7f5] p-4 text-[#0d3b36] sm:p-6 flex flex-col';
$userShowProfileEdit = false;

$userPageScripts = [
    '../../assets/js/booking-availability.js'
];

require __DIR__ . '/../../includes/header.php';
?>

<main class="max-w-6xl w-full mx-auto my-6 space-y-6">

    <nav aria-label="Tahapan reservasi" class="flex flex-wrap items-center gap-2 text-xs md:text-sm text-gray-400 font-medium px-2">
        <span class="text-[#0d3b36] font-bold" aria-current="step">
            <strong class="text-[#0d3b36]">1</strong>
            Pilih Layanan &amp; Waktu
        </span>

        <span aria-hidden="true">/</span>

        <span>
            <strong class="text-gray-400">2</strong>
            Konfirmasi &amp; Pembayaran
        </span>

        <span aria-hidden="true">/</span>

        <span>
            <strong class="text-gray-400">3</strong>
            Nota Reservasi
        </span>
    </nav>

    <div class="space-y-4">

        <div class="flex justify-between items-center px-1">
            <h2 class="text-xs font-bold uppercase tracking-wider text-gray-500">
                Detail Reservasi
            </h2>

            <span class="text-xs font-bold text-gray-400 tracking-wider">
                LANGKAH 1/3
            </span>
        </div>

        <?php if ($pageError !== ''): ?>
            <p
                role="alert"
                class="rounded-xl bg-red-50 px-4 py-3 text-xs text-red-700"
            >
                <?= $escape($pageError) ?>
            </p>
        <?php endif; ?>

        <form
            id="booking-form"
            method="post"
            action="booking.php"
            class="space-y-4"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= $escape($csrfToken) ?>"
            >

            <input
                type="hidden"
                name="service_id"
                id="selected-service-id"
                value="<?= $selectedServiceId ?>"
            >

            <input
                type="hidden"
                name="additional_service_id"
                id="selected-additional-service-id"
                value="<?= $escape($selectedAdditionalServiceId) ?>"
            >

            <input
                type="hidden"
                name="slot_id"
                id="selected-slot-id"
                value=""
            >

            <!-- Service selection -->
            <section class="max-w-4xl mx-auto w-full space-y-3" aria-label="Pilih layanan utama">
                <div id="services-container" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">

                    <?php if ($services === []): ?>

                        <p class="col-span-full rounded-xl bg-white p-5 text-sm text-gray-500">
                            Belum ada layanan aktif yang dapat dipesan.
                        </p>

                    <?php else: ?>

                        <?php foreach ($services as $index => $service): ?>

                            <?php
                            $serviceId = (int) $service['service_id'];
                            $isSelected = $serviceId === $selectedServiceId;
                            $serviceImageUrl = $service['image_url'] ?? null;
                            $hasServiceImage = is_string($serviceImageUrl) && $serviceImageUrl !== '';
                            ?>

                            <button
                                type="button"
                                aria-pressed="<?= $isSelected ? 'true' : 'false' ?>"
                                data-service-id="<?= $serviceId ?>"
                                class="service-option aspect-square overflow-hidden rounded-2xl bg-white <?= $hasServiceImage ? 'flex flex-col' : 'p-4 flex flex-col justify-between' ?> text-left shadow-sm transition-all duration-200
                                <?= $isSelected
                                    ? 'border-2 border-[#0d3b36]'
                                    : 'border border-gray-200 hover:border-[#0d3b36]' ?><?= $index >= $initialVisibleServices ? ' hidden' : '' ?>"
                            >
                                <?php if ($hasServiceImage): ?>
                                    <span class="booking-card-media">
                                        <img
                                            src="<?= $escape($serviceImageUrl) ?>"
                                            alt="<?= $escape($service['service_name']) ?>"
                                            loading="lazy"
                                        >
                                        <span class="booking-card-duration">
                                            <?= (int) $service['duration_minutes'] ?> menit
                                        </span>
                                    </span>

                                    <span class="booking-card-body">
                                        <span class="booking-card-title">
                                            <?= $escape($service['service_name']) ?>
                                        </span>
                                        <span class="booking-card-desc">
                                            <?= $escape($service['description'] ?: 'Layanan barber') ?>
                                        </span>
                                        <span class="booking-card-price-row">
                                            <span class="booking-card-price-label">Biaya</span>
                                            <span class="booking-card-price">
                                                Rp <?= number_format(
                                                    (float) $service['price'],
                                                    0,
                                                    ',',
                                                    '.'
                                                ) ?>
                                            </span>
                                        </span>
                                    </span>
                                <?php else: ?>
                                    <span>
                                        <span class="block text-sm font-bold leading-tight text-[#0d3b36]">
                                            <?= $escape($service['service_name']) ?>
                                        </span>

                                        <span class="mt-2 block text-[11px] text-gray-600">
                                            <?= $escape($service['description'] ?: 'Layanan barber') ?>
                                        </span>
                                        <span class="mt-2 inline-flex rounded-full bg-[#e8f3ee] px-2.5 py-1 text-[10px] font-semibold text-[#0d3b36]">
                                            <?= (int) $service['duration_minutes'] ?> menit
                                        </span>

                                    </span>

                                    <span>
                                        <span class="block text-[10px] text-gray-400">
                                            Biaya layanan
                                        </span>

                                        <span class="text-sm font-bold text-[#0d3b36]">
                                            Rp <?= number_format(
                                                (float) $service['price'],
                                                0,
                                                ',',
                                                '.'
                                            ) ?>
                                        </span>
                                    </span>
                                <?php endif; ?>
                            </button>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

                <div class="services-actions" id="booking-services-actions"<?= count($services) > 4 ? '' : ' hidden' ?>>
                    <button
                        type="button"
                        id="booking-services-toggle"
                        class="button button-light button-small"
                        aria-controls="services-container"
                        aria-expanded="false"
                    >
                        <span id="booking-services-toggle-label">Muat lebih banyak<?= count($services) > 4 ? ' (' . (count($services) - 4) . ' lainnya)' : '' ?></span>
                        <span class="material-symbols-rounded text-base" id="booking-services-toggle-icon" aria-hidden="true">expand_more</span>
                    </button>
                </div>
            </section>

            <!-- Additional service selection -->
            <section class="max-w-4xl mx-auto w-full space-y-3" aria-labelledby="additional-service-title">
                <div>
                    <h3 id="additional-service-title" class="text-xs font-bold uppercase tracking-wider text-gray-500">
                        Layanan Tambahan <span class="font-normal normal-case">(opsional)</span>
                    </h3>
                    <p class="mt-1 text-xs text-gray-500">Pilih kartu layanan tambahan yang Anda inginkan.</p>
                </div>
                <div id="additional-services-container" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    <button
                        type="button"
                        aria-pressed="<?= $selectedAdditionalServiceId === '' ? 'true' : 'false' ?>"
                        data-additional-service-id=""
                        data-service-id=""
                        class="additional-service-option aspect-square overflow-hidden rounded-2xl bg-white p-4 text-left shadow-sm transition-all duration-200 flex flex-col justify-between <?= $selectedAdditionalServiceId === '' ? 'border-2 border-[#0d3b36]' : 'border border-gray-200 hover:border-[#0d3b36]' ?>"
                    >
                        <span>
                            <span class="block text-sm font-bold leading-tight text-[#0d3b36]">Tanpa Tambahan</span>
                            <span class="mt-2 block text-[11px] text-gray-600">Lanjutkan hanya dengan layanan utama.</span>
                        </span>
                        <span>
                            <span class="block text-[10px] text-gray-400">Biaya tambahan</span>
                            <span class="text-sm font-bold text-[#0d3b36]">Rp 0</span>
                        </span>
                    </button>
                    <?php
                    $visibleAddonCount = 1;
                    $matchingAddonTotal = 1;
                    foreach ($additionalServices as $additionalService):
                        $matchesInitialService = (int) $additionalService['service_id'] === $selectedServiceId;
                        $isInitiallyVisible = false;
                        if ($matchesInitialService) {
                            $matchingAddonTotal++;
                            if ($visibleAddonCount < 4) {
                                $isInitiallyVisible = true;
                                $visibleAddonCount++;
                            }
                        }
                        $addonImageUrl = $additionalService['image_url'] ?? null;
                        $hasAddonImage = is_string($addonImageUrl) && $addonImageUrl !== '';
                        $isAddonSelected = $selectedAdditionalServiceId !== ''
                            && (string) $additionalService['additional_service_id'] === $selectedAdditionalServiceId;
                        if ($isAddonSelected) {
                            $isInitiallyVisible = true;
                        }
                    ?>
                        <button
                            type="button"
                            aria-pressed="<?= $isAddonSelected ? 'true' : 'false' ?>"
                            data-additional-service-id="<?= (int) $additionalService['additional_service_id'] ?>"
                            data-additional-service-name="<?= $escape($additionalService['additional_service_name']) ?>"
                            data-service-id="<?= (int) $additionalService['service_id'] ?>"
                            class="additional-service-option aspect-square overflow-hidden rounded-2xl bg-white <?= $hasAddonImage ? 'flex flex-col' : 'p-4 flex flex-col justify-between' ?> text-left shadow-sm transition-all duration-200 <?= $isAddonSelected ? 'border-2 border-[#0d3b36]' : 'border border-gray-200 hover:border-[#0d3b36]' ?><?= $isInitiallyVisible ? '' : ' hidden' ?>"
                        >
                            <?php if ($hasAddonImage): ?>
                                <span class="booking-card-media">
                                    <img
                                        src="<?= $escape($addonImageUrl) ?>"
                                        alt="<?= $escape($additionalService['additional_service_name']) ?>"
                                        loading="lazy"
                                    >
                                </span>
                                <span class="booking-card-body">
                                    <span class="booking-card-title"><?= $escape($additionalService['additional_service_name']) ?></span>
                                    <span class="booking-card-desc">Layanan tambahan</span>
                                    <span class="booking-card-price-row">
                                        <span class="booking-card-price-label">Tambahan</span>
                                        <span class="booking-card-price">Rp <?= number_format((float) $additionalService['additional_service_price'], 0, ',', '.') ?></span>
                                    </span>
                                </span>
                            <?php else: ?>
                                <span>
                                    <span class="block text-sm font-bold leading-tight text-[#0d3b36]"><?= $escape($additionalService['additional_service_name']) ?></span>
                                    <span class="mt-2 block text-[11px] text-gray-600">Tambahan untuk layanan utama yang dipilih.</span>
                                </span>
                                <span>
                                    <span class="block text-[10px] text-gray-400">Biaya tambahan</span>
                                    <span class="text-sm font-bold text-[#0d3b36]">Rp <?= number_format((float) $additionalService['additional_service_price'], 0, ',', '.') ?></span>
                                </span>
                            <?php endif; ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <div class="services-actions" id="booking-addons-actions"<?= $matchingAddonTotal > 4 ? '' : ' hidden' ?>>
                    <button
                        type="button"
                        id="booking-addons-toggle"
                        class="button button-light button-small"
                        aria-controls="additional-services-container"
                        aria-expanded="false"
                    >
                        <span id="booking-addons-toggle-label">Muat lebih banyak<?= $matchingAddonTotal > 4 ? ' (' . ($matchingAddonTotal - 4) . ' lainnya)' : '' ?></span>
                        <span class="material-symbols-rounded text-base" id="booking-addons-toggle-icon" aria-hidden="true">expand_more</span>
                    </button>
                </div>
                <p id="additional-service-empty" class="hidden text-xs text-gray-500">Tidak ada layanan tambahan untuk layanan utama ini.</p>
            </section>

             <!-- Booking date -->
            <div>
                <label
                    for="booking-date"
                    class="block text-xs font-bold text-[#12372a] mb-2"
                >
                    Tanggal Reservasi
                </label>

                <input
                    id="booking-date"
                    name="booking_date"
                    type="date"
                    required
                    class="w-full sm:w-auto bg-white border border-gray-200 text-gray-700 px-4 py-2 rounded-xl text-sm focus:outline-none focus:border-[#12372a]"
                >

                <p class="text-[11px] text-gray-500 mt-2">
                    Pilih tanggal untuk melihat ketersediaan.
                    Jam operasional 10.00–22.00, dengan interval 1 jam.
                </p>
            </div>

            <!-- Available time slots -->
            <div>
                <div class="flex justify-between items-center mb-2">
                    <label class="text-xs font-bold text-[#12372a]">
                        Slot Waktu Tersedia
                    </label>

                    <span class="text-[11px] text-gray-400">
                        Zona Waktu WIB
                    </span>
                </div>

                <div
                    id="time-group"
                    class="grid grid-cols-3 sm:grid-cols-4 lg:grid-cols-6 gap-2"
                    aria-live="polite"
                >
                    <p
                        id="slot-message"
                        class="col-span-full text-xs text-gray-500"
                    >
                        Memuat ketersediaan jadwal…
                    </p>
                </div>
            </div>

            <!-- Booking information -->
            <div
                id="summary-text"
                class="rounded-xl bg-white p-4 text-xs text-gray-600"
            >
                Pilih tanggal dan waktu reservasi.
            </div>

            <div class="rounded-2xl bg-white p-4 shadow-sm">
                <label for="customer-message" class="block text-sm font-semibold text-[#0d3b36]">
                    Pesan untuk barber <span class="font-normal text-gray-400">(opsional)</span>
                </label>
                <p class="mt-1 text-xs text-gray-500">Tuliskan preferensi atau informasi yang perlu diketahui sebelum layanan dimulai.</p>
                <textarea id="customer-message" name="customer_message" rows="3" maxlength="500" placeholder="Contoh: bagian samping ingin dibuat tipis." class="mt-3 w-full resize-y rounded-xl border border-gray-200 px-3 py-3 text-sm text-gray-800 outline-none focus:border-[#0d3b36] focus:ring-2 focus:ring-[#0d3b36]/10"></textarea>
                <p class="mt-1 text-right text-xs text-gray-400"><span id="customer-message-count">0</span>/500</p>
            </div>

            <!-- Booking actions -->
            <div class="flex flex-col sm:flex-row justify-between items-center gap-4 pt-2">

                <span class="text-xs text-gray-500 flex items-center gap-1">
                    Konfirmasi instan tanpa biaya admin
                </span>

                <div class="flex gap-3 w-full sm:w-auto">

                    <a
                        href="../dashboard/index.php"
                        class="px-4 py-2 border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50 text-center"
                    >
                        &larr; Kembali
                    </a>

                    <button
                        id="continue-booking"
                        type="submit"
                        disabled
                        class="px-5 py-2 bg-[#0d3b36] disabled:bg-gray-400 hover:bg-[#082724] disabled:hover:bg-gray-400 text-white rounded-xl text-xs font-bold text-center transition-colors duration-200 disabled:cursor-not-allowed"
                    >
                        Lanjut ke Pembayaran &rarr;
                    </button>

                </div>
            </div>

        </form>
    </div>
</main>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
