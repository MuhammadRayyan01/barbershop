<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/middleware/require_customer.php';

$userPageTitle = 'Reservation Confirmed | Pemon Barbershop';
$userActivePage = '';
$userBodyClass = 'min-h-screen bg-[#f4f7f5] p-4 text-[#0d3b36] sm:p-6 flex flex-col';

$apiUrl = '../../backend/api/booking_success.php';

$reservationId = filter_input(
    INPUT_GET,
    'reservation_id',
    FILTER_VALIDATE_INT
);

if ($reservationId === false || $reservationId === null || $reservationId < 1) {
    $reservationId = '';
}

require_once __DIR__ . '/../../includes/header.php';
?>

<main
    id="booking-success"
    class="mx-auto w-full max-w-3xl flex-1 py-8"
    data-api-url="<?= htmlspecialchars($apiUrl, ENT_QUOTES, 'UTF-8') ?>"
    data-reservation-id="<?= htmlspecialchars((string) $reservationId, ENT_QUOTES, 'UTF-8') ?>"
>
    <div id="success-loading" class="py-16 text-center">
        <p class="text-sm text-gray-600">Loading reservation information...</p>
    </div>

    <section
        id="success-error"
        class="hidden rounded-2xl border border-red-100 bg-white p-6 text-center shadow-sm"
        role="alert"
    >
        <h1 class="text-xl font-bold text-red-700">
            Reservation could not be displayed
        </h1>

        <p id="success-error-message" class="mt-2 text-sm text-gray-600"></p>

        <a
            href="booking.php"
            class="mt-5 inline-flex rounded-xl bg-[#0d3b36] px-5 py-3 text-sm font-semibold text-white"
        >
            Back to Booking
        </a>
    </section>

    <div id="success-content" class="hidden">
        <nav aria-label="Booking steps" class="mb-6 flex flex-wrap items-center justify-center gap-2 text-xs md:text-sm text-gray-400 font-medium px-2">
            <span class="text-gray-500">
                <strong class="text-gray-700">1</strong>
                Service &amp; Time
            </span>

            <span aria-hidden="true">/</span>

            <span class="text-gray-500">
                <strong class="text-gray-700">2</strong>
                Confirmation &amp; Payment
            </span>

            <span aria-hidden="true">/</span>

            <span class="text-[#0d3b36] font-bold" aria-current="step">
                <strong class="text-[#0d3b36]">3</strong>
                Booking Receipt
            </span>
        </nav>

        <div class="mb-6 text-center">
            <p class="mb-4 text-xs font-semibold uppercase tracking-widest text-gray-500">
                Step 3 of 3
            </p>

            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[#0d3b36] text-xl font-bold text-white">
                ✓
            </span>

            <h1 class="mt-4 text-2xl font-extrabold">
                Reservation created successfully
            </h1>

            <p class="mt-2 text-sm text-gray-600">
                Save this booking code for your visit.
            </p>
        </div>

        <section class="space-y-6 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm sm:p-8">

            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-gray-100 pb-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-widest text-gray-500">
                        Pemon Studio Senopati
                    </p>

                    <p class="mt-1 text-sm text-gray-600">
                        Jl. Senopati No. 42, Kebayoran Baru, South Jakarta
                    </p>
                </div>

                <div class="text-left sm:text-right">
                    <p class="text-xs text-gray-500">Booking code</p>
                    <p id="booking-code" class="font-bold">-</p>
                </div>
            </div>

            <dl class="grid gap-5 text-sm sm:grid-cols-2">

                <div>
                    <dt class="text-xs text-gray-500">Service</dt>
                    <dd id="booking-service" class="mt-1 font-semibold">-</dd>
                </div>

                <div id="booking-additional-service-row" class="hidden">
                    <dt class="text-xs text-gray-500">Additional service</dt>
                    <dd id="booking-additional-service" class="mt-1 font-semibold">-</dd>
                </div>

                <div>
                    <dt class="text-xs text-gray-500">Customer name</dt>
                    <dd id="booking-name" class="mt-1 font-semibold">-</dd>
                </div>

                <div>
                    <dt class="text-xs text-gray-500">Date</dt>
                    <dd id="booking-date" class="mt-1 font-semibold">-</dd>
                </div>

                <div>
                    <dt class="text-xs text-gray-500">Time</dt>
                    <dd id="booking-time" class="mt-1 font-semibold">-</dd>
                </div>

                <div>
                    <dt class="text-xs text-gray-500">Phone number</dt>
                    <dd id="booking-phone" class="mt-1 font-semibold">-</dd>
                </div>

                <div>
                    <dt class="text-xs text-gray-500">Total</dt>
                    <dd id="booking-total" class="mt-1 font-semibold">-</dd>
                </div>

            </dl>

            <div class="rounded-xl bg-[#f8f8fd] p-4">
                <p class="text-xs text-gray-500">Payment status</p>

                <span
                    id="booking-payment-status"
                    class="mt-2 inline-flex rounded-full px-3 py-1 text-xs font-semibold"
                >
                    -
                </span>

                <p id="booking-payment-note" class="mt-2 hidden text-xs text-gray-600">
                    Status updates automatically based on Midtrans payment confirmation.
                </p>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row">
                <a
                    id="booking-invoice-link"
                    href="#"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex flex-1 justify-center rounded-xl bg-[#0d3b36] px-5 py-3 text-sm font-bold text-white hover:bg-[#082724]"
                >
                    Print ticket / receipt
                </a>

                <a
                    href="../dashboard/index.php"
                    class="inline-flex flex-1 justify-center rounded-xl border border-gray-200 px-5 py-3 text-sm font-semibold text-gray-700 hover:bg-gray-50"
                >
                    Back to dashboard
                </a>
            </div>

        </section>
    </div>
</main>

<script src="../../assets/js/success.js" defer></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
