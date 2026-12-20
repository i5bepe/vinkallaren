// Filtrering och sortering av källarlistan, helt i webbläsaren.
(function () {
  const list = document.getElementById('list');
  if (!list) return;
  const rows = Array.from(list.children);
  const search = document.getElementById('f-search');
  const country = document.getElementById('f-country');
  const sort = document.getElementById('f-sort');
  const chips = Array.from(document.querySelectorAll('.chip'));
  const noHits = document.getElementById('no-hits');
  const nBottles = document.getElementById('n-bottles');
  const nWines = document.getElementById('n-wines');
  const drinkable = ['ready', 'soon', 'last', 'past'];

  const sorters = {
    name: (a, b) => a.dataset.name.localeCompare(b.dataset.name, 'sv') || a.dataset.vintage - b.dataset.vintage,
    end: (a, b) => a.dataset.end - b.dataset.end,
    vintage: (a, b) => (+a.dataset.vintage || 9999) - (+b.dataset.vintage || 9999),
    // Viner utan pris hamnar sist åt båda hållen.
    'price-desc': (a, b) => (a.dataset.value === '') - (b.dataset.value === '') || b.dataset.value - a.dataset.value,
    'price-asc': (a, b) => (a.dataset.value === '') - (b.dataset.value === '') || a.dataset.value - b.dataset.value,
    qty: (a, b) => b.dataset.qty - a.dataset.qty,
  };

  function apply() {
    const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
    const types = chips.filter(c => c.dataset.filter === 'type' && c.getAttribute('aria-pressed') === 'true')
      .map(c => c.dataset.value);
    const ready = chips.some(c => c.dataset.filter === 'ready' && c.getAttribute('aria-pressed') === 'true');
    let wines = 0, bottles = 0;
    for (const r of rows) {
      const d = r.dataset;
      const show = words.every(w => d.search.includes(w))
        && (!types.length || types.includes(d.type))
        && (!country.value || d.country === country.value)
        && (!ready || drinkable.includes(d.status));
      r.hidden = !show;
      if (show) { wines++; bottles += +d.qty; }
    }
    nWines.textContent = wines;
    nBottles.textContent = bottles;
    noHits.hidden = wines > 0;
  }

  function resort() {
    rows.sort(sorters[sort.value] || sorters.name);
    rows.forEach(r => list.appendChild(r));
  }

  chips.forEach(c => c.addEventListener('click', () => {
    c.setAttribute('aria-pressed', c.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
    apply();
  }));
  search.addEventListener('input', apply);
  country.addEventListener('change', apply);
  sort.addEventListener('change', resort);
})();
