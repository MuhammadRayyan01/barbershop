// Dashboard-only JavaScript.
// The account dropdown, profile popup and logout are handled by assets/js/app.js
// (loaded by includes/header.php), so they are NOT repeated here.
document.addEventListener('DOMContentLoaded', () => {

    const dashboardName = document.getElementById('dashboard-nama');

    const reservationContainer = document.getElementById(
        'reservasi-container'
    );

    const reservationCount = document.getElementById(
        'jumlah-reservasi'
    );

    // Show the customer's name in the welcome message (profile is loaded by app.js).
    if (window.PemonAccount) {

        window.PemonAccount.onChange((profile) => {

            if (dashboardName) {
                dashboardName.textContent =
                    profile.full_name || profile.username || 'Pelanggan';
            }
        });

        window.PemonAccount.onError(() => {

            if (dashboardName) {
                dashboardName.textContent = 'Pelanggan';
            }
        });
    }

    function formatRupiah(value) {

        return new Intl.NumberFormat('id-ID', {

            style: 'currency',

            currency: 'IDR',

            maximumFractionDigits: 0

        }).format(Number(value) || 0);
    }

    function formatReservationDate(date, time) {

        const dateObject = new Date(`${date}T${time}+07:00`);

        if (Number.isNaN(dateObject.getTime())) {

            return `${date} ${time}`;
        }

        return new Intl.DateTimeFormat('id-ID', {

            dateStyle: 'long',

            timeStyle: 'short',

            timeZone: 'Asia/Jakarta'

        }).format(dateObject);
    }

    async function loadReservations() {

        if (!reservationContainer) {
            return;
        }

        try {

            const response = await fetch(
                '../../backend/api/reservation.php',
                {
                    method: 'GET',

                    headers: {
                        'Accept': 'application/json'
                    },

                    credentials: 'same-origin'
                }
            );


            const result = await response.json();

            if (response.status === 401) {

                window.location.href = '../login.php';

                return;
            }


            if (!response.ok || !result.success) {

                throw new Error(
                    result.message ||
                    'Unable to load reservation data.'
                );
            }


            const reservations = Array.isArray(result.data)
                ? result.data
                : [];

            const now = new Date();

            const upcomingReservations = reservations.filter(
                (reservation) => {

                    const appointment = new Date(
                        `${reservation.slot_date}T${reservation.start_time}+07:00`
                    );

                    return (

                        reservation.reservation_status === 'active' &&

                        !Number.isNaN(appointment.getTime()) &&

                        appointment >= now
                    );
                }
            ).sort((a, b) => {
                const timeA = new Date(`${a.slot_date}T${a.start_time}+07:00`);
                const timeB = new Date(`${b.slot_date}T${b.start_time}+07:00`);
                return timeA - timeB;
            });

            if (reservationCount) {

                reservationCount.textContent =
                    upcomingReservations.length;
            }

            reservationContainer.replaceChildren();

            if (upcomingReservations.length === 0) {
                const emptyState = document.createElement('div');
                emptyState.className = 'rounded-2xl bg-[#f8fbf9] px-5 py-8 text-center';

                const emptyMessage = document.createElement('p');
                emptyMessage.className = 'text-sm text-gray-600';
                emptyMessage.textContent = 'Belum ada jadwal mendatang. Saat siap, pilih layanan dan waktu yang cocok untukmu.';

                emptyState.appendChild(emptyMessage);
                reservationContainer.appendChild(emptyState);

                return;
            }

            const nextReservation = upcomingReservations[0];
            const nextAppointment = new Date(
                `${nextReservation.slot_date}T${nextReservation.start_time}+07:00`
            );
            const hoursUntilNextAppointment = (nextAppointment - now) / (1000 * 60 * 60);

            if (hoursUntilNextAppointment <= 24) {
                const reminder = document.createElement('div');
                reminder.setAttribute('role', 'status');
                reminder.className = 'mb-3 rounded-xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm text-emerald-900';

                const reminderTitle = document.createElement('p');
                reminderTitle.className = 'font-bold';
                reminderTitle.textContent = 'Pengingat reservasi';

                const reminderText = document.createElement('p');
                reminderText.className = 'mt-1';
                reminderText.textContent = `${nextReservation.service_name || 'Reservasi Anda'} dijadwalkan ${formatReservationDate(nextReservation.slot_date, nextReservation.start_time)}. Silakan datang 10 menit lebih awal.`;

                reminder.append(reminderTitle, reminderText);
                reservationContainer.appendChild(reminder);
            }

            upcomingReservations.slice(0, 3).forEach((reservation) => {

                const card = document.createElement('article');

                card.className =
                    'flex flex-col gap-4 rounded-2xl border border-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5';

                const details = document.createElement('div');

                const service = document.createElement('p');

                service.className = 'font-bold text-[#0d3b36]';

                service.textContent =
                    reservation.service_name || 'Layanan';

                const date = document.createElement('p');

                date.className = 'text-sm text-gray-600';

                date.textContent = formatReservationDate(

                    reservation.slot_date,

                    reservation.start_time
                );

                const additional = document.createElement('p');

                additional.className = 'mt-1 text-xs text-gray-500';

                additional.textContent =
                    reservation.additional_service_name

                        ? `Layanan tambahan: ${reservation.additional_service_name}`

                        : 'Tanpa layanan tambahan';

                const total = Number(reservation.total_payment) ||

                    (

                        Number(reservation.service_price || 0) +

                        Number(reservation.additional_service_price || 0)

                    );
                date.className = 'mt-1 text-sm text-gray-600';
                details.append(service, date, additional);

                const actions = document.createElement('div');
                actions.className = 'flex items-center justify-between gap-4 sm:justify-end';

                const amount = document.createElement('p');
                amount.className = 'text-sm font-bold text-[#0d3b36]';
                amount.textContent = formatRupiah(total);

                const detailLink = document.createElement('a');
                detailLink.href = `../booking/success.php?reservation_id=${encodeURIComponent(reservation.reservation_id)}`;
                detailLink.className = 'rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50';
                detailLink.textContent = 'Detail';

                actions.append(amount, detailLink);
                card.append(details, actions);
                reservationContainer.appendChild(card);

            });

            if (upcomingReservations.length > 3) {
                const allLink = document.createElement('a');
                allLink.href = 'reservations.php';
                allLink.className = 'inline-flex pt-1 text-sm font-semibold text-[#0d3b36] hover:underline';
                allLink.textContent = 'Lihat semua reservasi';
                reservationContainer.appendChild(allLink);
            }


        } catch (error) {

            console.error(
                'Reservation loading error:',
                error
            );

            reservationContainer.replaceChildren();
            const errorMessage = document.createElement('p');
            errorMessage.className = 'rounded-xl bg-red-50 p-4 text-sm text-red-700';
            errorMessage.textContent = 'Jadwal reservasi gagal dimuat. Coba muat ulang halaman.';
            reservationContainer.appendChild(errorMessage);
        }
    }

    loadReservations();

});
