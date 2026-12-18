/* Filtro de la librería: sin dependencias. */
document.querySelectorAll('[data-tbi-library]').forEach(function (lib) {
  var buttons = lib.querySelectorAll('[data-filter]');
  var items = lib.querySelectorAll('.tbi-pub');
  buttons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var f = btn.getAttribute('data-filter');
      buttons.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
      items.forEach(function (li) {
        li.hidden = f !== '' && li.getAttribute('data-tags').split('|').indexOf(f) === -1;
      });
    });
  });
});
