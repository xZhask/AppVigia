// Formulario de usuario: el jefe de red elige una red; los demás roles, un establecimiento.
(function () {
  var rol = document.querySelector('select[name="rol"]');
  if (!rol) return;
  function aplicar() {
    var esJefe = rol.value === 'JEFE_RED';
    // Estadística DIRSAPOL (2026-12-19): nacional, sin establecimiento ni red.
    var esEstadistica = rol.value === 'ESTADISTICA';
    document.querySelectorAll('[data-solo-jefe-red]').forEach(function (c) { c.hidden = !esJefe; });
    document.querySelectorAll('[data-no-jefe-red]').forEach(function (c) { c.hidden = esJefe || esEstadistica; });
  }
  rol.addEventListener('change', aplicar);
  aplicar();
})();
