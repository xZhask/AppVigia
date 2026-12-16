/**
 * Mapa de Reportes (2026-12-15): al pasar sobre un departamento muestra sus
 * casos y las IPRESS que notificaron; la fila de la tabla y el departamento
 * se resaltan juntos. Datos en #datosMapa (JSON por departamento).
 */
(function () {
  var raiz = document.getElementById('mapaReporte');
  var fuente = document.getElementById('datosMapa');
  if (!raiz || !fuente) return;
  var D = JSON.parse(fuente.textContent) || {};
  var lienzo = raiz.querySelector('.mapa-lienzo');
  var tip = raiz.querySelector('.mapa-tip');
  var MAX_IPRESS = 6;

  function esc(s) {
    return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
  }
  function casos(n) { return n + (n === 1 ? ' caso' : ' casos'); }

  function resaltar(clave, si) {
    raiz.querySelectorAll('[data-dep="' + clave + '"]').forEach(function (el) { el.classList.toggle('activo', si); });
  }

  function mostrar(path, ev) {
    if (!tip) return;
    var clave = path.getAttribute('data-dep');
    var d = D[clave];
    var html;
    if (d && d.casos) {
      html = '<b>' + esc(d.nombre) + '</b><span class="mapa-tip-n">' + casos(d.casos) + '</span>';
      html += '<ul>' + d.ipress.slice(0, MAX_IPRESS).map(function (r) {
        return '<li><span>' + esc(r[0]) + '</span><span class="mono">' + r[1] + '</span></li>';
      }).join('') + '</ul>';
      if (d.ipress.length > MAX_IPRESS) html += '<small>y ' + (d.ipress.length - MAX_IPRESS) + ' IPRESS más</small>';
    } else {
      html = '<b>' + esc(path.getAttribute('data-nombre') || '') + '</b><span class="mapa-tip-n">Sin casos</span>';
    }
    tip.innerHTML = html;
    tip.hidden = false;
    mover(ev);
  }

  function mover(ev) {
    if (!tip || tip.hidden || !ev || ev.clientX === undefined) return;
    var caja = lienzo.getBoundingClientRect();
    var x = ev.clientX - caja.left + 14;
    var y = ev.clientY - caja.top + 14;
    if (x + tip.offsetWidth > caja.width) x = Math.max(0, ev.clientX - caja.left - tip.offsetWidth - 14);
    if (y + tip.offsetHeight > caja.height) y = Math.max(0, caja.height - tip.offsetHeight);
    tip.style.left = x + 'px';
    tip.style.top = y + 'px';
  }

  raiz.querySelectorAll('svg path[data-dep]').forEach(function (path) {
    // El <title> queda para lectores de pantalla y la impresión; en pantalla
    // se usa el recuadro propio, sin el globo nativo encima.
    var titulo = path.querySelector('title');
    path.addEventListener('mouseenter', function (ev) {
      if (titulo) { path.setAttribute('aria-label', titulo.textContent); titulo.remove(); }
      resaltar(path.getAttribute('data-dep'), true);
      mostrar(path, ev);
    });
    path.addEventListener('mousemove', mover);
    path.addEventListener('mouseleave', function () {
      resaltar(path.getAttribute('data-dep'), false);
      if (tip) tip.hidden = true;
    });
  });

  raiz.querySelectorAll('tr[data-dep]').forEach(function (fila) {
    fila.addEventListener('mouseenter', function () { resaltar(fila.getAttribute('data-dep'), true); });
    fila.addEventListener('mouseleave', function () { resaltar(fila.getAttribute('data-dep'), false); });
  });
})();
