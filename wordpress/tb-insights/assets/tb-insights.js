/* TB Insights · filtros del dashboard y de la librería. Sin dependencias. */
(function () {
  function vectorButtons(root, onChange) {
    var buttons = root.querySelectorAll('.tbi-filters [data-vector]');
    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        buttons.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
        onChange(btn.getAttribute('data-vector'));
      });
    });
  }

  // Dashboard: filtro por vector
  document.querySelectorAll('[data-tbi-dashboard]').forEach(function (dash) {
    var cards = dash.querySelectorAll('.tbi-metric');
    vectorButtons(dash, function (v) {
      cards.forEach(function (c) { c.hidden = v !== '' && c.getAttribute('data-vector') !== v; });
    });
  });

  // Librería: búsqueda + publisher + vector + tier + paginación
  document.querySelectorAll('[data-tbi-library]').forEach(function (lib) {
    var perPage = parseInt(lib.getAttribute('data-per-page'), 10) || 10;
    var items = Array.prototype.slice.call(lib.querySelectorAll('.tbi-pub'));
    var q = lib.querySelector('[data-search]');
    var pub = lib.querySelector('[data-publisher]');
    var vec = lib.querySelector('[data-vector-select]');
    var tier = lib.querySelector('[data-tier]');
    var count = lib.querySelector('[data-count]');
    var prev = lib.querySelector('[data-prev]');
    var next = lib.querySelector('[data-next]');
    var pageLabel = lib.querySelector('[data-page]');
    var page = 0;
    var matches = items;

    function norm(s) {
      return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }

    function filter() {
      var text = norm(q.value.trim());
      matches = items.filter(function (li) {
        return (!text || norm(li.getAttribute('data-search')).indexOf(text) !== -1)
          && (!pub.value || li.getAttribute('data-publisher') === pub.value)
          && (!vec.value || li.getAttribute('data-vectors').split('|').indexOf(vec.value) !== -1)
          && (!tier.value || li.getAttribute('data-tier') === tier.value);
      });
      page = 0;
      render();
    }

    function render() {
      var pages = Math.max(1, Math.ceil(matches.length / perPage));
      page = Math.min(page, pages - 1);
      items.forEach(function (li) { li.hidden = true; });
      matches.slice(page * perPage, (page + 1) * perPage).forEach(function (li) { li.hidden = false; });
      count.textContent = matches.length === items.length
        ? items.length + ' publicaciones'
        : matches.length + ' de ' + items.length + ' publicaciones';
      pageLabel.textContent = 'Página ' + (page + 1) + ' de ' + pages;
      prev.disabled = page === 0;
      next.disabled = page >= pages - 1;
    }

    q.addEventListener('input', filter);
    [pub, vec, tier].forEach(function (el) { el.addEventListener('change', filter); });
    prev.addEventListener('click', function () { page--; render(); lib.scrollIntoView({ block: 'start' }); });
    next.addEventListener('click', function () { page++; render(); lib.scrollIntoView({ block: 'start' }); });

    // Enlace directo a una publicación (#pub-...): abre la página donde está
    if (location.hash.indexOf('#pub-') === 0) {
      var i = items.indexOf(lib.querySelector(location.hash));
      if (i >= 0) { page = Math.floor(i / perPage); }
    }
    render();
  });
})();
