<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/middleware/require_customer.php';
require_once __DIR__ . '/../../backend/config/db.php';
require_once __DIR__ . '/../../backend/config/csrf.php';

$escape = static fn($value): string =>
    htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

$csrfToken = getCsrfToken();

$services = [];
$additionalServices = [];
$pageError = '';

// Retrieve active services
try {
    $stmt = $pdo->query(
        "SELECT
            service_id,
            service_name,
            description,
            price,
            duration_minutes
         FROM service
         WHERE status = 'active'
         ORDER BY service_name"
    );

    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Booking service list error: ' . $e->getMessage());
    $pageError = 'Failed to load the service list.';
}

// Retrieved additional services
try {
    $stmt = $pdo->query(
        "SELECT additional_service_id, service_id, additional_service_name, additional_service_price
         FROM additional_service
         ORDER BY additional_service_name"
    );
    $additionalServices = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Booking additional service list error: ' . $e->getMessage());
    $pageError = 'Failed to load additional services.';
}
// Default selected service
$selectedServiceId = (int) ($services[0]['service_id'] ?? 0);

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

    <nav aria-label="Booking steps" class="flex flex-wrap items-center gap-2 text-xs md:text-sm text-gray-400 font-medium px-2">
        <span class="text-[#0d3b36] font-bold" aria-current="step">
            <strong class="text-[#0d3b36]">1</strong>
            Service &amp; Time
        </span>

        <span aria-hidden="true">/</span>

        <span>
            <strong class="text-gray-400">2</strong>
            Confirmation &amp; Payment
        </span>

        <span aria-hidden="true">/</span>

        <span>
            <strong class="text-gray-400">3</strong>
            Booking Receipt
        </span>
    </nav>

    <div class="space-y-4">

        <div class="flex justify-between items-center px-1">
            <h2 class="text-xs font-bold uppercase tracking-wider text-gray-500">
                Reservation Details
            </h2>

            <span class="text-xs font-bold text-gray-400 tracking-wider">
                STEP 1/3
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
                value=""
            >

            <input
                type="hidden"
                name="slot_id"
                id="selected-slot-id"
                value=""
            >

            <!-- Service selection -->
            <div class="max-w-4xl mx-auto grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">

                <?php if ($services === []): ?>

                    <p class="col-span-full rounded-xl bg-white p-5 text-sm text-gray-500">
                        No active services are available for booking yet.
                    </p>

                <?php else: ?>

                    <?php foreach ($services as $service): ?>

                        <?php
                        $serviceId = (int) $service['service_id'];
                        $isSelected = $serviceId === $selectedServiceId;
                        ?>

                        <button
                            type="button"
                            aria-pressed="<?= $isSelected ? 'true' : 'false' ?>"
                            data-service-id="<?= $serviceId ?>"
                            class="service-option aspect-square overflow-hidden rounded-2xl bg-white p-4 text-left shadow-sm transition-all duration-200 flex flex-col justify-between
                            <?= $isSelected
                                ? 'border-2 border-[#0d3b36]'
                                : 'border border-gray-200 hover:border-[#0d3b36]' ?>"
                        >
                            <span>
                                <span class="block text-sm font-bold leading-tight text-[#0d3b36]">
                                    <?= $escape($service['service_name']) ?>
                                </span>

                                <span class="mt-2 block text-[11px] text-gray-600">
                                    <?= $escape($service['description'] ?: 'Barber service') ?>
                                </span>
                                <span class="mt-2 inline-flex rounded-full bg-[#e8f3ee] px-2.5 py-1 text-[10px] font-semibold text-[#0d3b36]">
                                    <?= (int) $service['duration_minutes'] ?> min
                                </span>
                                <span class="mt-2 inline-flex rounded-full bg-[#e8f3ee] px-2.5 py-1 text-[10px] font-semibold text-[#0d3b36]">
                                    <?= (int) $service['duration_minutes'] ?> menit
                                </span>

                            </span>

                            <span>
                                <span class="block text-[10px] text-gray-400">
                                    Service fee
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
                        </button>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

            <!-- Additional service selection -->
            <section class="max-w-4xl mx-auto w-full space-y-3" aria-labelledby="additional-service-title">
                <div>
                    <h3 id="additional-service-title" class="text-xs font-bold uppercase tracking-wider text-gray-500">
                        Additional Services <span class="font-normal normal-case">(optional)</span>
                    </h3>
                    <p class="mt-1 text-xs text-gray-500">Choose any optional add-on service you would like.</p>
                </div>
                <div id="additional-services-container" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    <button
                        type="button"
                        aria-pressed="true"
                        data-additional-service-id=""
                        data-service-id=""
                        class="additional-service-option aspect-square overflow-hidden rounded-2xl bg-white p-4 text-left shadow-sm transition-all duration-200 flex flex-col justify-between border-2 border-[#0d3b36]"
                    >
                        <span>
                            <span class="block text-sm font-bold leading-tight text-[#0d3b36]">No Add-on</span>
                            <span class="mt-2 block text-[11px] text-gray-600">Continue with the main service only.</span>
                        </span>
                        <span>
                            <span class="block text-[10px] text-gray-400">Add-on fee</span>
                            <span class="text-sm font-bold text-[#0d3b36]">Rp 0</span>
                        </span>
                    </button>
                    <?php foreach ($additionalServices as $additionalService): ?>
                        <button
                            type="button"
                            aria-pressed="false"
                            data-additional-service-id="<?= (int) $additionalService['additional_service_id'] ?>"
                            data-service-id="<?= (int) $additionalService['service_id'] ?>"
                            class="additional-service-option aspect-square overflow-hidden rounded-2xl bg-white p-4 text-left shadow-sm transition-all duration-200 flex flex-col justify-between border border-gray-200 hover:border-[#0d3b36]"
                        >
                            <span>
                                <span class="block text-sm font-bold leading-tight text-[#0d3b36]"><?= $escape($additionalService['additional_service_name']) ?></span>
                                <span class="mt-2 block text-[11px] text-gray-600">Add-on for the selected main service.</span>
                            </span>
                            <span>
                                <span class="block text-[10px] text-gray-400">Add-on fee</span>
                                <span class="text-sm font-bold text-[#0d3b36]">Rp <?= number_format((float) $additionalService['additional_service_price'], 0, ',', '.') ?></span>
                            </span>
                        </button>
                    <?php endforeach; ?>
                </div>
                <p id="additional-service-empty" class="hidden text-xs text-gray-500">No additional services available for this main service.</p>
            </section>

             <!-- Booking date -->
            <div>
                <label
                    for="booking-date"
                    class="block text-xs font-bold text-[#12372a] mb-2"
                >
                    Reservation Date
                </label>

                <input
                    id="booking-date"
                    name="booking_date"
                    type="date"
                    required
                    class="w-full sm:w-auto bg-white border border-gray-200 text-gray-700 px-4 py-2 rounded-xl text-sm focus:outline-none focus:border-[#12372a]"
                >

                <p class="text-[11px] text-gray-500 mt-2">
<<<<<<< HEAD
                    Pilih tanggal untuk melihat ketersediaan.
                    Jam operasional 10.00–22.00, dengan interval 1 jam.
=======
                    Select a date to check availability.
                    Operating hours: 10:00–22:00 WIB, in 1-hour intervals.
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
                </p>
            </div>

            <!-- Available time slots -->
            <div>
                <div class="flex justify-between items-center mb-2">
                    <label class="text-xs font-bold text-[#12372a]">
                        Available Time Slots
                    </label>

                    <span class="text-[11px] text-gray-400">
                        WIB Timezone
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
                        Loading schedule availability…
                    </p>
                </div>
            </div>

            <!-- Booking information -->
            <div
                id="summary-text"
                class="rounded-xl bg-white p-4 text-xs text-gray-600"
            >
                Select a reservation date and time.
            </div>

            <div class="rounded-2xl bg-white p-4 shadow-sm">
                <label for="customer-message" class="block text-sm font-semibold text-[#0d3b36]">
                    Note for the barber <span class="font-normal text-gray-400">(optional)</span>
                </label>
                <p class="mt-1 text-xs text-gray-500">Share any preferences or details your barber should know before your session.</p>
                <textarea id="customer-message" name="customer_message" rows="3" maxlength="500" placeholder="Example: please keep the sides short and faded." class="mt-3 w-full resize-y rounded-xl border border-gray-200 px-3 py-3 text-sm text-gray-800 outline-none focus:border-[#0d3b36] focus:ring-2 focus:ring-[#0d3b36]/10"></textarea>
                <p class="mt-1 text-right text-xs text-gray-400"><span id="customer-message-count">0</span>/500</p>
            </div>

            <!-- Booking actions -->
            <div class="flex flex-col sm:flex-row justify-between items-center gap-4 pt-2">

                <span class="text-xs text-gray-500 flex items-center gap-1">
                    Instant confirmation with no admin fee
                </span>

                <div class="flex gap-3 w-full sm:w-auto">

                    <a
                        href="../dashboard/index.php"
                        class="px-4 py-2 border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50 text-center"
                    >
                        &larr; Back
                    </a>

                    <button
                        id="continue-booking"
                        type="submit"
                        disabled
<<<<<<< HEAD
                        class="px-5 py-2 bg-gray-400 text-white rounded-xl text-xs font-bold text-center transition-colors disabled:cursor-not-allowed"
=======
                        class="px-5 py-2 bg-[#0d3b36] disabled:bg-gray-400 hover:bg-[#082724] disabled:hover:bg-gray-400 text-white rounded-xl text-xs font-bold text-center transition-colors duration-200 disabled:cursor-not-allowed"
>>>>>>> 4328a1ff32848deaf3250284469f68df37c22c4c
                    >
                        Continue to Payment &rarr;
                    </button>

                </div>
            </div>

        </form>
    </div>
</main>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
