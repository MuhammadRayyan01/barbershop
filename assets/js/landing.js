(() => {
  'use strict';

  const bookingUrl = document.body.dataset.bookingUrl || '/user/login.php';
  const menuButton = document.getElementById('menu-toggle');
  const mainNav = document.getElementById('main-nav');
  menuButton?.addEventListener('click', () => {
    const isOpen = mainNav?.classList.toggle('is-open') ?? false;
    menuButton.setAttribute('aria-expanded', String(isOpen));
  });
  mainNav?.querySelectorAll('a').forEach(link => link.addEventListener('click', () => {
    mainNav.classList.remove('is-open');
    menuButton?.setAttribute('aria-expanded', 'false');
  }));

  const money = amount => new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0
  }).format(Number(amount) || 0);

  const servicesGrid = document.getElementById('services-grid');
  const servicesActions = document.getElementById('services-actions');
  const servicesLoadMoreBtn = document.getElementById('services-load-more');
  const servicesLoadMoreLabel = document.getElementById('services-load-more-label');
  const servicesLoadMoreIcon = document.getElementById('services-load-more-icon');
  const servicesNote = document.getElementById('services-note');
  const SERVICES_INITIAL_COUNT = 3;
  const SERVICES_FIRST_LOAD_STEP = 6;
  const SERVICES_FIRST_EXPAND_COUNT = SERVICES_INITIAL_COUNT + SERVICES_FIRST_LOAD_STEP;

  const createServiceCard = service => {
    const card = document.createElement('article');
    card.className = 'service-card';
    const top = document.createElement('div');
    top.className = 'service-top';
    const duration = document.createElement('span');
    duration.className = 'duration-chip';
    duration.textContent = `${Number(service.duration_minutes) || 30} menit`;
    const price = document.createElement('span');
    price.className = 'service-price';
    price.textContent = money(service.price);
    top.append(duration, price);
    const title = document.createElement('h3');
    title.textContent = service.service_name || 'Layanan';
    const description = document.createElement('p');
    description.textContent = service.description || 'Detail layanan tersedia saat melakukan reservasi.';
    let middle = null;
    if (service.image_url) {
      middle = document.createElement('div');
      middle.className = 'service-card-main';
      const thumb = document.createElement('img');
      thumb.className = 'service-card-thumb';
      thumb.src = service.image_url;
      thumb.alt = service.service_name || 'Foto layanan';
      thumb.loading = 'lazy';
      const copy = document.createElement('div');
      copy.className = 'service-card-copy';
      copy.append(title, description);
      middle.append(thumb, copy);
    }
    const bottom = document.createElement('div');
    bottom.className = 'service-bottom';
    const label = document.createElement('span');
    label.textContent = 'Harga sesuai katalog';
    const link = document.createElement('a');
    if (service.service_id) {
      const separator = bookingUrl.includes('?') ? '&' : '?';
      link.href = `${bookingUrl}${separator}service_id=${encodeURIComponent(service.service_id)}`;
    } else {
      link.href = bookingUrl;
    }
    link.textContent = 'Pilih layanan →';
    bottom.append(label, link);
    if (middle) {
      card.append(top, middle, bottom);
    } else {
      card.append(top, title, description, bottom);
    }
    return card;
  };

  if (servicesGrid) {
    let allServices = [];
    let visibleCount = SERVICES_INITIAL_COUNT;

    const renderServices = () => {
      servicesGrid.replaceChildren();
      const shownCount = Math.min(visibleCount, allServices.length);
      allServices.slice(0, shownCount).forEach(service => {
        servicesGrid.append(createServiceCard(service));
      });

      const remaining = allServices.length - shownCount;
      if (servicesNote) {
        servicesNote.textContent = `Menampilkan ${shownCount} dari ${allServices.length} layanan. Harga dan durasi berasal dari katalog layanan aktif.`;
      }

      if (servicesActions && servicesLoadMoreBtn) {
        if (allServices.length > SERVICES_INITIAL_COUNT) {
          servicesActions.hidden = false;
          const isExpanded = remaining <= 0;
          servicesLoadMoreBtn.setAttribute('aria-expanded', String(isExpanded));
          if (servicesLoadMoreLabel) {
            servicesLoadMoreLabel.textContent = isExpanded
              ? 'Tampilkan lebih sedikit'
              : `Muat lebih banyak (${remaining} lainnya)`;
          }
          if (servicesLoadMoreIcon) {
            servicesLoadMoreIcon.textContent = isExpanded ? 'expand_less' : 'expand_more';
          }
        } else {
          servicesActions.hidden = true;
        }
      }
    };

    servicesLoadMoreBtn?.addEventListener('click', () => {
      if (allServices.length <= SERVICES_INITIAL_COUNT) return;
      if (visibleCount < allServices.length) {
        visibleCount = visibleCount < SERVICES_FIRST_EXPAND_COUNT
          ? Math.min(SERVICES_FIRST_EXPAND_COUNT, allServices.length)
          : allServices.length;
        renderServices();
      } else {
        visibleCount = SERVICES_INITIAL_COUNT;
        renderServices();
        const section = document.getElementById('layanan');
        if (section && section.getBoundingClientRect().top < 0) {
          section.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      }
    });

    fetch('/backend/api/get_services.php', {headers: {'Accept': 'application/json'}})
      .then(response => {
        if (!response.ok) throw new Error('Gagal memuat layanan');
        return response.json();
      })
      .then(result => {
        if (result.status !== 'success' || !Array.isArray(result.data)) throw new Error('Data layanan tidak valid');
        allServices = result.data;
        visibleCount = SERVICES_INITIAL_COUNT;
        if (allServices.length === 0) {
          servicesGrid.replaceChildren();
          if (servicesActions) servicesActions.hidden = true;
          const empty = document.createElement('p');
          empty.className = 'loading-card';
          empty.textContent = 'Belum ada layanan aktif.';
          servicesGrid.append(empty);
          return;
        }
        renderServices();
      })
      .catch(error => {
        console.error('Landing services error:', error);
        servicesGrid.replaceChildren();
        if (servicesActions) servicesActions.hidden = true;
        const message = document.createElement('p');
        message.className = 'loading-card';
        message.textContent = 'Katalog layanan belum dapat dimuat. Silakan coba lagi nanti.';
        servicesGrid.append(message);
      });
  }

  const availabilityGrid = document.getElementById('slot-grid');
  const todayLabel = document.getElementById('today-label');
  if (availabilityGrid) {
    const now = new Date();
    const today = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(now);
    if (todayLabel) {
      todayLabel.textContent = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta', weekday: 'long', day: 'numeric', month: 'long'
      }).format(now) + ' · WIB';
    }
    fetch(`/backend/api/availability.php?date=${encodeURIComponent(today)}`, {
      headers: {'Accept': 'application/json'}
    }).then(response => {
      if (!response.ok) throw new Error('Gagal memuat ketersediaan');
      return response.json();
    }).then(result => {
      if (!result.success || !Array.isArray(result.data)) throw new Error('Data jadwal tidak valid');
      availabilityGrid.replaceChildren();
      const availableSlots = result.data.filter(slot => !slot.is_full);
      const visibleSlots = result.data.slice(0, 12);
      if (visibleSlots.length === 0) {
        const empty = document.createElement('p');
        empty.className = 'slot-message';
        empty.textContent = 'Tidak ada slot reservasi tersisa hari ini. Coba pilih tanggal lain saat membuat reservasi.';
        availabilityGrid.append(empty);
      } else {
        visibleSlots.forEach(slot => {
          const card = document.createElement('div');
          card.className = `slot-item${slot.is_full ? ' is-full' : ''}`;
          const time = document.createElement('strong');
          time.textContent = String(slot.start_time).slice(0, 5);
          const status = document.createElement('span');
          status.textContent = slot.is_full ? 'Penuh' : `${Number(slot.remaining_capacity)} tersedia`;
          card.append(time, status);
          availabilityGrid.append(card);
        });
      }
      const note = document.getElementById('availability-note');
      if (note) note.textContent = `${availableSlots.length} slot masih memiliki kapasitas. Ketersediaan dapat berubah saat reservasi dibuat.`;
    }).catch(error => {
      console.error('Landing availability error:', error);
      availabilityGrid.replaceChildren();
      const message = document.createElement('p');
      message.className = 'slot-message';
      message.textContent = 'Jadwal hari ini belum dapat dimuat. Buka halaman reservasi untuk memilih tanggal dan mengecek ketersediaan terbaru.';
      availabilityGrid.append(message);
    });
  }
})();
