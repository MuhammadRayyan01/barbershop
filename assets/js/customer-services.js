(() => {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('service-search-form');
    const grid = document.getElementById('services-catalog-grid');
    const searchInput = document.getElementById('service-search');
    const sortSelect = document.getElementById('service-sort');
    const countLabel = document.getElementById('service-count-label');
    const emptyState = document.getElementById('services-empty-search');
    const errorBox = document.getElementById('services-search-error');
    const resetButton = document.getElementById('service-search-reset');

    if (!grid || !searchInput) return;

    const isLoggedIn = grid.dataset.loggedIn === '1';
    let totalActiveServices = Number(grid.dataset.totalServices || 0);
    let debounceTimer = null;
    let activeController = null;
    let requestSeq = 0;
    let userPickedSort = false;

    const formatRupiah = (amount) =>
      `Rp ${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(amount) || 0)}`;

    const buildBookingUrl = (serviceId = null, addonId = null) => {
      const params = new URLSearchParams();
      if (!isLoggedIn) {
        params.set('next', 'booking');
      }
      if (serviceId && Number(serviceId) > 0) {
        params.set('service_id', String(serviceId));
        if (addonId && Number(addonId) > 0) {
          params.set('additional_service_id', String(addonId));
        }
      }
      const queryString = params.toString();
      if (!isLoggedIn) {
        return `../login.php?${queryString}`;
      }
      return `../booking/booking.php${queryString ? `?${queryString}` : ''}`;
    };

    const el = (tag, className, text) => {
      const node = document.createElement(tag);
      if (className) node.className = className;
      if (text !== undefined) node.textContent = text;
      return node;
    };

    const renderServiceCard = (service) => {
      const serviceId = Number(service.service_id);
      const addons = Array.isArray(service.additional_services) ? service.additional_services : [];

      const article = el(
        'article',
        'service-catalog-card flex flex-col overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-md',
      );

      // Media wrapper
      const media = el('div', 'relative aspect-[16/10] w-full overflow-hidden bg-[#e8f3ee]');
      if (typeof service.image_url === 'string' && service.image_url !== '') {
        const img = el('img', 'h-full w-full object-cover transition duration-300');
        img.src = service.image_url;
        img.alt = service.service_name || '';
        img.loading = 'lazy';
        media.append(img);
      } else {
        const placeholder = el(
          'div',
          'flex h-full w-full flex-col items-center justify-center gap-2 bg-gradient-to-br from-[#e8f3ee] to-[#d6e9df] text-[#0d3b36]/70',
        );
        const icon = el('span', 'material-symbols-rounded text-4xl', 'content_cut');
        icon.setAttribute('aria-hidden', 'true');
        placeholder.append(icon, el('span', 'text-xs font-semibold tracking-wide uppercase', 'Pemon Grooming'));
        media.append(placeholder);
      }

      const durationBadge = el(
        'span',
        'absolute right-3 top-3 inline-flex items-center gap-1 rounded-full bg-white/95 px-3 py-1 text-xs font-bold text-[#0d3b36] shadow-sm',
      );
      const clockIcon = el('span', 'material-symbols-rounded text-sm', 'schedule');
      clockIcon.setAttribute('aria-hidden', 'true');
      durationBadge.append(clockIcon, el('span', '', `${Number(service.duration_minutes) || 0} menit`));
      media.append(durationBadge);

      // Body
      const body = el('div', 'flex flex-1 flex-col p-5');
      const header = el('div', 'flex items-start justify-between gap-3');
      header.append(
        el('h2', 'text-lg font-extrabold leading-snug text-[#0d3b36]', service.service_name || ''),
        el('p', 'shrink-0 text-right text-base font-extrabold text-[#0d3b36]', formatRupiah(service.price)),
      );
      body.append(header);

      const descText = service.description && String(service.description).trim() !== ''
        ? String(service.description)
        : 'Layanan perawatan rambut dan grooming oleh barber berpengalaman Pemon Barbershop.';
      body.append(el('p', 'mt-2.5 text-sm leading-relaxed text-gray-600 whitespace-pre-line', descText));

      if (addons.length > 0) {
        const addonBox = el('div', 'mt-4 rounded-xl border border-gray-100 bg-[#f8fbf9] p-3.5');
        addonBox.append(
          el('p', 'text-[11px] font-bold uppercase tracking-wider text-gray-500', `Layanan Tambahan Opsional (${addons.length})`),
        );
        const list = el('ul', 'mt-2 space-y-2');
        addons.forEach((addon) => {
          const item = el('li', 'flex items-center justify-between gap-2 text-xs');
          const link = el('a', 'group flex min-w-0 flex-1 items-center gap-2 text-[#0d3b36] hover:underline');
          link.href = buildBookingUrl(serviceId, addon.additional_service_id);
          link.title = `Pesan ${service.service_name || ''} + ${addon.additional_service_name || ''}`;

          if (typeof addon.image_url === 'string' && addon.image_url !== '') {
            const thumb = el('img', 'h-6 w-6 shrink-0 rounded-md object-cover border border-gray-200');
            thumb.src = addon.image_url;
            thumb.alt = '';
            thumb.loading = 'lazy';
            link.append(thumb);
          } else {
            const addIconWrap = el('span', 'inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-[#e8f3ee] text-[#0d3b36]');
            addIconWrap.setAttribute('aria-hidden', 'true');
            addIconWrap.append(el('span', 'material-symbols-rounded text-sm', 'add'));
            link.append(addIconWrap);
          }

          link.append(el('span', 'truncate font-medium', addon.additional_service_name || ''));
          item.append(
            link,
            el('span', 'shrink-0 font-bold text-[#0d3b36]', `+${formatRupiah(addon.additional_service_price)}`),
          );
          list.append(item);
        });
        addonBox.append(list);
        body.append(addonBox);
      }

      const footer = el('div', 'mt-auto pt-5');
      const bookBtn = el(
        'a',
        'inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#0d3b36] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#082724]',
      );
      bookBtn.href = buildBookingUrl(serviceId);
      const arrow = el('span', '', '→');
      arrow.setAttribute('aria-hidden', 'true');
      bookBtn.append(el('span', '', 'Pesan Layanan Ini'), arrow);
      footer.append(bookBtn);
      body.append(footer);

      article.append(media, body);
      return article;
    };

    const syncUrl = (query, sortMode) => {
      const url = new URL(window.location.href);
      if (query) {
        url.searchParams.set('q', query);
      } else {
        url.searchParams.delete('q');
      }
      const isDefaultSort = (!query && sortMode === 'name-asc') || (query && sortMode === 'relevance');
      if (sortMode && !isDefaultSort) {
        url.searchParams.set('sort', sortMode);
      } else {
        url.searchParams.delete('sort');
      }
      window.history.replaceState({}, '', url);
    };

    const fetchServices = async () => {
      const query = (searchInput.value || '').trim();
      let sortMode = sortSelect?.value || (query ? 'relevance' : 'name-asc');

      if (!query && sortMode === 'relevance') {
        sortMode = 'name-asc';
        if (sortSelect) sortSelect.value = 'name-asc';
      }

      syncUrl(query, sortMode);

      if (activeController) {
        activeController.abort();
      }
      activeController = new AbortController();
      const seq = ++requestSeq;

      if (errorBox) {
        errorBox.classList.add('hidden');
        errorBox.textContent = '';
      }

      const params = new URLSearchParams({ include_addons: '1', sort: sortMode });
      if (query) params.set('q', query);

      try {
        const response = await fetch(`../../backend/api/services.php?${params.toString()}`, {
          credentials: 'same-origin',
          headers: { Accept: 'application/json' },
          signal: activeController.signal,
        });
        const result = await response.json();
        if (seq !== requestSeq) return;
        if (!response.ok || !result.success || !Array.isArray(result.data)) {
          throw new Error(result.message || 'Pencarian layanan gagal dimuat.');
        }

        const services = result.data;
        const meta = result.meta || {};
        if (typeof meta.total_active_services === 'number') {
          totalActiveServices = meta.total_active_services;
        }
        const matchedAddons = typeof meta.matched_addons === 'number'
          ? meta.matched_addons
          : services.reduce((sum, s) => sum + (Array.isArray(s.additional_services) ? s.additional_services.length : 0), 0);

        grid.replaceChildren(...services.map(renderServiceCard));
        grid.classList.toggle('hidden', services.length === 0);

        if (countLabel) {
          if (query) {
            countLabel.textContent = `Menampilkan ${services.length} dari ${totalActiveServices} layanan`;
          } else {
            countLabel.textContent = `${services.length} layanan${matchedAddons > 0 ? ` · ${matchedAddons} tambahan` : ''}`;
          }
        }

        if (emptyState) {
          emptyState.classList.toggle('hidden', services.length > 0);
        }
      } catch (err) {
        if (err?.name === 'AbortError' || seq !== requestSeq) return;
        if (errorBox) {
          errorBox.textContent = err?.message || 'Pencarian layanan gagal dimuat. Silakan coba lagi.';
          errorBox.classList.remove('hidden');
        }
      }
    };

    const scheduleSearch = () => {
      if (debounceTimer) window.clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(fetchServices, 220);
    };

    form?.addEventListener('submit', (event) => {
      event.preventDefault();
      if (debounceTimer) window.clearTimeout(debounceTimer);
      fetchServices();
    });

    searchInput.addEventListener('input', () => {
      const hasQuery = searchInput.value.trim() !== '';
      if (sortSelect && !userPickedSort) {
        sortSelect.value = hasQuery ? 'relevance' : 'name-asc';
      }
      scheduleSearch();
    });

    sortSelect?.addEventListener('change', () => {
      userPickedSort = true;
      if (debounceTimer) window.clearTimeout(debounceTimer);
      fetchServices();
    });

    resetButton?.addEventListener('click', () => {
      searchInput.value = '';
      userPickedSort = false;
      if (sortSelect) sortSelect.value = 'name-asc';
      searchInput.focus();
      if (debounceTimer) window.clearTimeout(debounceTimer);
      fetchServices();
    });
  });
})();
