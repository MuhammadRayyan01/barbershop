(() => {
    'use strict';

    const ONBOARDING_API_URL = '../../backend/api/onboarding.php';
    const RESERVATIONS_WAIT_TIMEOUT_MS = 2500;

    document.addEventListener('DOMContentLoaded', () => {
        const restartButton = document.getElementById('restart-dashboard-tour-btn');
        const csrfInput = document.getElementById('dashboard-csrf-token');
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = csrfInput?.value || csrfMeta?.content || '';

        let completionSaved = false;
        let isSavingCompletion = false;
        let activeDriver = null;

        function getDriverFactory() {
            return window.driver?.js?.driver || null;
        }

        function closeAccountDropdownIfOpen() {
            const accountMenu = document.getElementById('akun-menu');
            const accountButton = document.getElementById('akun-btn');
            if (accountMenu && !accountMenu.classList.contains('hidden')) {
                accountMenu.classList.add('hidden');
                accountButton?.setAttribute('aria-expanded', 'false');
            }
        }

        function hasOpenModal() {
            const modals = document.querySelectorAll('[role="dialog"], [role="alertdialog"]');
            for (const modal of modals) {
                const container = modal.closest('.fixed') || modal;
                if (!container.classList.contains('hidden')) {
                    return true;
                }
            }
            return false;
        }

        function waitForDashboardReservations() {
            if (window.__pemonDashboardReservationsReady) {
                return Promise.resolve();
            }

            return new Promise((resolve) => {
                let settled = false;
                const finish = () => {
                    if (settled) {
                        return;
                    }
                    settled = true;
                    window.clearTimeout(timerId);
                    document.removeEventListener('pemon:dashboard-reservations-ready', finish);
                    resolve();
                };

                const timerId = window.setTimeout(finish, RESERVATIONS_WAIT_TIMEOUT_MS);
                document.addEventListener('pemon:dashboard-reservations-ready', finish, { once: true });
            });
        }

        async function fetchOnboardingStatus() {
            try {
                const response = await fetch(ONBOARDING_API_URL, {
                    method: 'GET',
                    headers: {
                        Accept: 'application/json',
                    },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });

                if (response.status === 401) {
                    return null;
                }

                const result = await response.json().catch(() => null);
                if (!response.ok || !result?.success || !result.data) {
                    return null;
                }

                const completed = Boolean(result.data.dashboard_tour_completed);
                completionSaved = completed;
                return completed;
            } catch (error) {
                console.warn('Onboarding status check skipped:', error);
                return null;
            }
        }

        async function saveTourCompletion() {
            if (completionSaved || isSavingCompletion || !csrfToken) {
                return;
            }

            isSavingCompletion = true;

            try {
                const response = await fetch(ONBOARDING_API_URL, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken,
                    },
                    credentials: 'same-origin',
                    keepalive: true,
                    body: JSON.stringify({ completed: true }),
                });

                const result = await response.json().catch(() => null);
                if (response.ok && result?.success) {
                    completionSaved = true;
                }
            } catch (error) {
                console.warn('Unable to save onboarding status:', error);
            } finally {
                isSavingCompletion = false;
            }
        }

        function buildSteps() {
            const firstReservationCard = document.querySelector('#reservasi-container article');
            const reservationDetailsTarget =
                firstReservationCard || document.getElementById('tour-reservation-details');

            const reservationDetailsDescription = firstReservationCard
                ? 'Setiap kartu reservasi menampilkan informasi jadwal kunjungan, layanan tambahan, status pembayaran, serta tombol <strong>Detail</strong> untuk melihat rincian lengkap reservasi Anda.'
                : 'Di bagian ini, kartu reservasi Anda akan muncul lengkap dengan informasi jadwal kunjungan, layanan tambahan, status pembayaran, dan tombol <strong>Detail</strong> untuk melihat rinciannya.';

            return [
                {
                    element: '#tour-welcome',
                    popover: {
                        title: 'Selamat Datang di Pemon Barbershop',
                        description:
                            'Ini adalah dashboard akun Anda. Dari halaman ini, Anda dapat memantau reservasi mendatang, mengecek jadwal barber, dan mengelola kunjungan Anda dengan praktis.',
                        side: 'bottom',
                        align: 'start',
                    },
                },
                {
                    element: '#tour-nav-menu',
                    popover: {
                        title: 'Menu Navigasi Utama',
                        description:
                            'Gunakan menu navigasi ini untuk berpindah antar halaman utama:' +
                            '<ul class="pemon-tour-list">' +
                            '<li><strong>Dashboard</strong>: ringkasan akun dan reservasi terdekat Anda.</li>' +
                            '<li><strong>Layanan</strong>: lihat informasi layanan, durasi, harga, dan layanan tambahan.</li>' +
                            '<li><strong>Jadwal</strong>: cek ketersediaan tanggal dan jam barber.</li>' +
                            '<li><strong>Reservasi</strong>: lihat semua reservasi aktif serta riwayat kunjungan Anda.</li>' +
                            '</ul>',
                        side: 'bottom',
                        align: 'center',
                    },
                },
                {
                    element: '#tour-reservation-summary',
                    popover: {
                        title: 'Ringkasan Reservasi',
                        description:
                            'Angka ini menampilkan jumlah reservasi mendatang yang masih aktif, sehingga Anda dapat memantau jadwal kunjungan berikutnya dengan cepat.',
                        side: 'bottom',
                        align: 'start',
                    },
                },
                {
                    element: reservationDetailsTarget || '#tour-reservation-details',
                    popover: {
                        title: 'Detail Reservasi',
                        description: reservationDetailsDescription,
                        side: 'top',
                        align: 'center',
                    },
                },
                {
                    popover: {
                        title: 'Panduan Dashboard Selesai!',
                        description:
                            'Selamat, Anda telah menyelesaikan panduan singkat Pemon Barbershop. Jika suatu saat membutuhkan bantuan, klik tombol <strong>Panduan</strong> di bagian atas dashboard untuk memutar ulang panduan ini kapan saja.',
                    },
                },
            ];
        }

        function startTour({ persistOnExit = false } = {}) {
            const driverFactory = getDriverFactory();
            if (typeof driverFactory !== 'function') {
                return;
            }

            if (activeDriver && activeDriver.isActive()) {
                return;
            }

            closeAccountDropdownIfOpen();
            document.documentElement.classList.add('pemon-tour-running');

            const steps = buildSteps();

            const driverInstance = driverFactory({
                showProgress: true,
                progressText: 'Langkah {{current}} dari {{total}}',
                showButtons: ['next', 'previous', 'close'],
                nextBtnText: 'Lanjut',
                prevBtnText: 'Kembali',
                doneBtnText: 'Selesai',
                allowClose: true,
                allowKeyboardControl: true,
                disableActiveInteraction: true,
                smoothScroll: false,
                stagePadding: 8,
                stageRadius: 14,
                overlayColor: '#0d3b36',
                overlayOpacity: 0.45,
                popoverClass: 'pemon-tour-popover',
                steps,
                onPopoverRender: (popover, opts) => {
                    const currentDriver = opts?.driver || driverInstance;
                    const activeIndex = opts?.state?.activeIndex ?? 0;
                    const isLastStep = activeIndex >= steps.length - 1;

                    if (popover.closeButton) {
                        popover.closeButton.setAttribute('aria-label', 'Tutup panduan');
                    }

                    const existingSkip = popover.footerButtons?.querySelector('.pemon-tour-skip-btn');
                    if (existingSkip) {
                        existingSkip.remove();
                    }

                    if (popover.footerButtons && !isLastStep) {
                        const skipButton = document.createElement('button');
                        skipButton.type = 'button';
                        skipButton.className = 'pemon-tour-skip-btn';
                        skipButton.textContent = 'Lewati';
                        skipButton.addEventListener('click', () => {
                            currentDriver.destroy();
                        });

                        popover.footerButtons.insertBefore(
                            skipButton,
                            popover.previousButton || popover.footerButtons.firstChild
                        );
                    }
                },
                onDestroyed: () => {
                    activeDriver = null;
                    document.documentElement.classList.remove('pemon-tour-running');
                    if (persistOnExit || !completionSaved) {
                        saveTourCompletion();
                    }
                },
            });

            activeDriver = driverInstance;
            driverInstance.drive();
        }

        restartButton?.addEventListener('click', () => {
            startTour({ persistOnExit: !completionSaved });
        });

        window.PemonDashboardTour = {
            start: () => startTour({ persistOnExit: !completionSaved }),
        };

        Promise.all([fetchOnboardingStatus(), waitForDashboardReservations()]).then(
            ([completed]) => {
                if (completed === false && !hasOpenModal()) {
                    startTour({ persistOnExit: true });
                }
            }
        );
    });
})();
