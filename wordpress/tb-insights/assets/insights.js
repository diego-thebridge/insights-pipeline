(function () {
  var root = document.querySelector('.ins-page'); if (!root) return;
  root.classList.add('ins-js');
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* Aparición de bloques */
  var rev = document.querySelectorAll('.ins-reveal');
  if ('IntersectionObserver' in window && !reduce) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); } });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    rev.forEach(function (el) { io.observe(el); });
  } else { rev.forEach(function (el) { el.classList.add('is-in'); }); }

  /* Frase del digest que se pinta de gris a negro al hacer scroll */
  var paint = document.querySelector('[data-paint]');
  if (paint && !reduce) {
    var words = paint.querySelectorAll('span');
    paint.classList.add('is-paint');
    var tick = function () {
      var r = paint.getBoundingClientRect(), vh = window.innerHeight;
      var p = Math.min(1, Math.max(0, (vh * 0.85 - r.top) / (r.height + vh * 0.35)));
      var n = Math.round(p * words.length);
      for (var i = 0; i < words.length; i++) words[i].classList.toggle('on', i < n);
    };
    window.addEventListener('scroll', tick, { passive: true }); window.addEventListener('resize', tick); tick();
  }

  /* Cuadros de diálogo (Uso de IA y Privacidad) */
  root.querySelectorAll('[data-dialog]').forEach(function (t) {
    var d = document.getElementById(t.getAttribute('data-dialog'));
    if (!d || typeof d.showModal !== 'function') return;
    t.addEventListener('click', function (e) { e.preventDefault(); d.showModal(); });
    d.querySelector('[data-close]').addEventListener('click', function () { d.close(); });
    d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
  });

  /* Dashboard: filtro por vector */
  var chips = document.querySelectorAll('.ins-chip');
  chips.forEach(function (c) {
    c.addEventListener('click', function () {
      var v = c.getAttribute('data-v');
      chips.forEach(function (b) { var on = b === c; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
      document.querySelectorAll('.ins-table tbody tr').forEach(function (tr) {
        tr.classList.toggle('is-hidden', v !== 'all' && tr.getAttribute('data-v') !== v);
      });
    });
  });

  /* ===== LIBRERÍA =====
     La lista llega del plugin TB Insights (window.TBI_PUBS), generada desde el JSON del pipeline. Cada publicación:
     id (único), t (título), u (enlace), p (publisher), v (vectores), tier (A/B/C),
     g (ámbito geográfico), d (fecha AAAA-MM-DD), pdf (enlace al PDF o vacío). */
  var PUBS = (window.TBI_PUBS || []).slice();

  var GEO = { 'Spain': 'España', 'United States': 'EE. UU.', 'EU': 'UE', 'Global': 'Global' };
  var MES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sept', 'oct', 'nov', 'dic'];
  var ARROW = '<svg class="ins-ico" aria-hidden="true" focusable="false" viewBox="0 0 32 32" fill="none"><path d="M22.1099 11.894L10.1866 23.8174L9 22.6019L20.9523 10.6785H13.0806V9H23.7885V19.7079H22.1099V11.894Z" fill="currentColor"/></svg>';
  var sec = document.getElementById('libreria');
  if (!sec) return;
  var list = sec.querySelector('[data-list]'), q = sec.querySelector('[data-f="q"]'), sels = sec.querySelectorAll('select[data-f]');
  var elCount = sec.querySelector('[data-count]'), elPage = sec.querySelector('[data-page]'), elShow = sec.querySelector('[data-showing]');
  var bPrev = sec.querySelector('[data-prev]'), bNext = sec.querySelector('[data-next]');
  var SIZE = 10, page = 1, target = null;
  PUBS.sort(function (a, b) { return a.d < b.d ? 1 : a.d > b.d ? -1 : 0; });

  var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var norm = function (s) { return String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
  var fdate = function (d) { var p = d.split('-'); return +p[2] + ' ' + MES[+p[1] - 1] + ' ' + p[0]; };
  PUBS.forEach(function (o) { o._s = norm([o.t, o.p, o.g.join(' '), o.g.map(function (g) { return GEO[g] || g; }).join(' ')].join(' ')); });

  function filtered() {
    var f = { q: norm(q.value.trim()) };
    sels.forEach(function (s) { f[s.getAttribute('data-f')] = s.value; });
    return PUBS.filter(function (o) {
      return (!f.q || o._s.indexOf(f.q) > -1) && (!f.p || o.p === f.p) && (!f.v || o.v.indexOf(f.v) > -1) && (!f.tier || o.tier === f.tier);
    });
  }
  function row(o) {
    var tags = o.v.map(function (v) { return '<span class="tb-wb-tag tb-wb-tag--grey">' + v.toUpperCase() + '</span>'; }).join('') +
      o.g.map(function (g) { return '<span class="tb-wb-tag tb-wb-tag--grey">' + esc(GEO[g] || g) + '</span>'; }).join('');
    return '<article class="ins-row' + (o.id === target ? ' is-target' : '') + '" id="pub-' + esc(o.id) + '">' +
      '<div class="ins-row__main"><h3 class="ins-row__t"><a href="' + esc(o.u) + '" target="_blank" rel="noopener">' + esc(o.t) + '</a></h3><div class="ins-row__tags">' + tags + '</div></div>' +
      '<div class="ins-row__pub">' + esc(o.p) + '</div>' +
      '<div class="ins-row__tier"><span class="tb-wb-tag tb-wb-tag--grey">Tier ' + esc(o.tier) + '</span></div>' +
      '<time class="ins-row__date" datetime="' + esc(o.d) + '">' + fdate(o.d) + '</time>' +
      '<div class="ins-row__act">' + (o.pdf ? '<a class="ins-pdf" href="' + esc(o.pdf) + '" target="_blank" rel="noopener" aria-label="PDF de ' + esc(o.t) + '">PDF</a>' : '') +
      '<a class="ins-go" href="' + esc(o.u) + '" target="_blank" rel="noopener" aria-label="Ver original: ' + esc(o.t) + '">' + ARROW + '</a></div></article>';
  }
  function render() {
    var all = filtered(), n = all.length, pages = Math.max(1, Math.ceil(n / SIZE));
    page = Math.min(Math.max(1, page), pages);
    var a = (page - 1) * SIZE, b = Math.min(a + SIZE, n);
    list.innerHTML = n ? all.slice(a, b).map(row).join('') : '<p class="ins-empty">Ningún resultado con esos filtros.</p>';
    elCount.textContent = n + (n === 1 ? ' publicación' : ' publicaciones') + ' · más recientes primero';
    elPage.textContent = 'Página ' + page + ' de ' + pages;
    elShow.textContent = n ? 'Mostrando ' + (a + 1) + '–' + b + ' de ' + n : 'Sin resultados';
    bPrev.disabled = page <= 1; bNext.disabled = page >= pages;
  }
  function go(p, scroll) { page = p; render(); if (scroll) sec.querySelector('.ins-libmeta').scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' }); }
  q.addEventListener('input', function () { target = null; go(1); });
  sels.forEach(function (s) { s.addEventListener('change', function () { target = null; go(1); }); });
  bPrev.addEventListener('click', function () { go(page - 1, true); });
  bNext.addEventListener('click', function () { go(page + 1, true); });

  /* Enlaces «Fuente» del digest: abren la publicación en la librería */
  function openPub(id) {
    var i = -1; for (var k = 0; k < PUBS.length; k++) if (PUBS[k].id === id) { i = k; break; }
    if (i < 0) return false;
    q.value = ''; sels.forEach(function (s) { s.value = ''; });
    target = id; page = Math.floor(i / SIZE) + 1; render();
    var el = document.getElementById('pub-' + id);
    if (el) el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' });
    return true;
  }
  document.querySelectorAll('[data-pub]').forEach(function (a) {
    a.addEventListener('click', function (e) { if (openPub(a.getAttribute('data-pub'))) { e.preventDefault(); history.replaceState(null, '', '#pub-' + a.getAttribute('data-pub')); } });
  });
  render();
  if (location.hash.indexOf('#pub-') === 0) openPub(location.hash.slice(5));
})();
