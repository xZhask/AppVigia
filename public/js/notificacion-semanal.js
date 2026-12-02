/**
 * Notificación semanal (2026-10-17): habilita "Cerrar SE" al confirmar (y con
 * motivo si el cierre es tardío), pide confirmación en una ventana antes de
 * enviar, abre las ventanas de solicitar reapertura y de reabrir, y filtra
 * "Solo con casos". El servidor revalida todo.
 */
document.addEventListener('DOMContentLoaded', function () {
  function abrir(modal) {
    if (!modal) return;
    modal.hidden = false;
    var foco = modal.querySelector('textarea, .btn-primary');
    if (foco) foco.focus();
  }
  function cerrarModales() {
    document.querySelectorAll('.modal-fondo').forEach(function (m) { m.hidden = true; });
  }
  document.querySelectorAll('.modal-fondo').forEach(function (modal) {
    modal.addEventListener('click', function (e) {
      if (e.target === modal || e.target.closest('[data-cerrar-modal]')) cerrarModales();
    });
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrarModales(); });
  document.querySelectorAll('[data-abrir-modal]').forEach(function (boton) {
    boton.addEventListener('click', function () { abrir(document.getElementById(boton.dataset.abrirModal)); });
  });

  var form = document.getElementById('formCierre');
  if (form) {
    var confirmo = document.getElementById('confirmoCierre');
    var motivo = document.getElementById('motivoTardio');
    var boton = document.getElementById('btnCerrar');
    // data-bloqueado: faltan días del registro de febriles (obligatorio desde 2026-11-15).
    var listo = function () { return !boton.dataset.bloqueado && confirmo.checked && (!motivo || motivo.value.trim() !== ''); };
    // Qué falta, bajo el botón (2026-12-02), en el orden del formulario.
    var falta = document.getElementById('faltaCierre');
    var queFalta = function () {
      if (boton.dataset.bloqueado) return 'Falta notificar días del registro de febriles (ver el aviso de arriba).';
      if (motivo && motivo.value.trim() === '') return 'Escribe el motivo del cierre tardío.';
      if (!confirmo.checked) return 'Marca la confirmación de que no hay más casos.';
      return '';
    };
    var actualizar = function () {
      boton.disabled = !listo();
      if (falta) { falta.textContent = queFalta(); falta.hidden = !falta.textContent; }
    };
    confirmo.addEventListener('change', actualizar);
    if (motivo) motivo.addEventListener('input', actualizar);
    actualizar();
    var confirmado = false;
    form.addEventListener('submit', function (e) {
      if (confirmado) return;
      e.preventDefault();
      if (listo()) abrir(document.getElementById('modalCierre'));
    });
    document.getElementById('confirmarCierre').addEventListener('click', function () {
      confirmado = true;
      this.disabled = true;
      form.submit();
    });
  }

  var modalReabrir = document.getElementById('modalReabrir');
  document.querySelectorAll('[data-reabrir]').forEach(function (boton) {
    boton.addEventListener('click', function () {
      modalReabrir.querySelector('[name="establecimiento_id"]').value = boton.dataset.reabrir;
      modalReabrir.querySelector('[data-nombre-est]').textContent = boton.dataset.nombre;
      modalReabrir.querySelector('textarea').value = '';
      abrir(modalReabrir);
    });
  });

  document.querySelectorAll('form[data-confirmar]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirmar)) e.preventDefault(); });
  });

  // Buscador de establecimiento o red (2026-11-25): Enter no enviaba el
  // formulario porque el selector de redes con búsqueda agrega un segundo
  // campo de texto, y con dos el navegador no hace el envío implícito.
  // Como en Fichas: filtra al dejar de escribir y con Enter, y tras recargar
  // el foco vuelve al buscador.
  document.querySelectorAll('form.ns-filtros').forEach(function (filtros) {
    var buscador = filtros.querySelector('input[name="q"]');
    if (!buscador) return;
    var inicial = buscador.value;
    var espera = null;
    var aplicar = function () {
      clearTimeout(espera);
      if (buscador.value.trim() === inicial.trim()) return;
      try { sessionStorage.setItem('vigiaNsBuscadorFoco', '1'); } catch (e) {}
      filtros.submit();
    };
    buscador.addEventListener('input', function () {
      clearTimeout(espera);
      espera = setTimeout(aplicar, 450);
    });
    buscador.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); aplicar(); }
    });
    try {
      if (sessionStorage.getItem('vigiaNsBuscadorFoco')) {
        sessionStorage.removeItem('vigiaNsBuscadorFoco');
        buscador.focus();
        buscador.setSelectionRange(buscador.value.length, buscador.value.length);
      }
    } catch (e) {}
  });

  var solo = document.getElementById('soloConCasos');
  if (solo) {
    var aplicar = function () {
      document.querySelectorAll('.ns-enf tbody tr.cero').forEach(function (fila) { fila.hidden = solo.checked; });
    };
    try { solo.checked = localStorage.getItem('vigia-ns-solo-casos') === '1'; } catch (e) {}
    aplicar();
    solo.addEventListener('change', function () {
      aplicar();
      try { localStorage.setItem('vigia-ns-solo-casos', solo.checked ? '1' : '0'); } catch (e) {}
    });
  }
});
