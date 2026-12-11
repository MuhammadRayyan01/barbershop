(() => {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const grid = document.getElementById('services-catalog-grid');
    const searchInput = document.getElementById('service-search');
    const sortSelect = document.getElementById('service-sort');
    const countLabel = document.getElementById('service-count-label');
    const emptyState = document.getElementById('services-empty-search');
    const resetButton = document.getElementById('service-search-reset');

    if (!grid) return;

    const cards = Array.from(grid.querySelectorAll('.service-catalog-card'));
    const totalCards = cards.length;
    const defaultCountText = countLabel?.textContent?.trim() || `${totalCards} layanan`;

    const compareCards = (a, b, sortMode) => {
      const nameA = a.dataset.name || '';
      const nameB = b.dataset.name || '';
      const priceA = Number(a.dataset.price || 0);
      const priceB = Number(b.dataset.price || 0);
      const durationA = Number(a.dataset.duration || 0);
      const durationB = Number(b.dataset.duration || 0);

      switch (sortMode) {
        case 'price-asc':
          return priceA - priceB || nameA.localeCompare(nameB, 'id');
        case 'price-desc':
          return priceB - priceA || nameA.localeCompare(nameB, 'id');
        case 'duration-asc':
          return durationA - durationB || priceA - priceB || nameA.localeCompare(nameB, 'id');
        case 'name-asc':
        default:
          return nameA.localeCompare(nameB, 'id');
      }
    };

    const applyFilters = () => {
      const query = (searchInput?.value || '').trim().toLowerCase();
      const sortMode = sortSelect?.value || 'name-asc';

      const sortedCards = [...cards].sort((a, b) => compareCards(a, b, sortMode));
      let visibleCount = 0;

      sortedCards.forEach((card) => {
        const haystack = card.dataset.search || '';
        const matches = query === '' || haystack.includes(query);
        card.classList.toggle('hidden', !matches);
        if (matches) {
          visibleCount += 1;
        }
        grid.appendChild(card);
      });

      if (countLabel) {
        countLabel.textContent = query === ''
          ? defaultCountText
          : `Menampilkan ${visibleCount} dari ${totalCards} layanan`;
      }

      if (emptyState) {
        emptyState.classList.toggle('hidden', visibleCount > 0);
      }
    };

    searchInput?.addEventListener('input', applyFilters);
    sortSelect?.addEventListener('change', applyFilters);
    resetButton?.addEventListener('click', () => {
      if (searchInput) {
        searchInput.value = '';
        searchInput.focus();
      }
      applyFilters();
    });
  });
})();
