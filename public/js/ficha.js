document.addEventListener('DOMContentLoaded', function () {
  var selectorEnfermedad = document.getElementById('diseaseSel');
  var contenedorClinico = document.getElementById('secciones-clinicas');

  // ---------- Peticion 2, Fase 4: resolucion de campos por clave ----------
  // cargar_fichas.php regenera campo_def.id en cada recarga; ficha.js no
  // puede seguir teniendo el numero pegado en el codigo. El servidor emite
  // <script type="application/json" id="mapaCampos"> con [clave => name] de
  // la enfermedad activa (ver campos-por-clave.php), y este mismo mapa se
  // reemplaza entero cada vez que cambia de enfermedad (mas abajo, en el
  // .then() del fetch de secciones-clinicas) para no quedarse con el de la
  // ficha anterior.
  var mapaCampos = {};
  var mapaCamposEl = document.getElementById('mapaCampos');
  if (mapaCamposEl) {
    try {
      mapaCampos = JSON.parse(mapaCamposEl.textContent || '{}');
    } catch (e) {
      mapaCampos = {};
    }
  }

  function campoPorClave(clave) {
    return mapaCampos[clave] || '';
  }

  function renumerarSeccionesSiguientes() {
    if (!contenedorClinico) return;
    var siguiente = document.getElementById('numeroSiguienteSeccion');
    var numero = siguiente ? parseInt(siguiente.value, 10) : NaN;
    if (isNaN(numero)) return;
    // Sigue después del último número visible anterior: B26 pinta secciones
    // propias antes del bloque clínico que el servidor no cuenta.
    Array.prototype.forEach.call(document.querySelectorAll('.section-num'), function (anterior) {
      var posicion = contenedorClinico.compareDocumentPosition(anterior);
      var antes = (posicion & Node.DOCUMENT_POSITION_PRECEDING) || (posicion & Node.DOCUMENT_POSITION_CONTAINED_BY);
      var valor = parseInt(anterior.textContent, 10);
      if (antes && anterior.offsetParent && !isNaN(valor) && valor >= numero) numero = valor + 1;
    });

    // Las tarjetas ocultas (Antecedentes o Laboratorio de una ficha que no
    // los usa) no cuentan: dejaban saltos en la numeración (2026-10-21).
    var el = contenedorClinico.nextElementSibling;
    while (el) {
      if (el.classList && el.classList.contains('section') && !el.hidden && getComputedStyle(el).display !== 'none') {
        var num = el.querySelector('.section-num');
        if (num) num.textContent = numero++;
      }
      el = el.nextElementSibling;
    }
  }
  renumerarSeccionesSiguientes();

  // Diagnósticos no sujetos a vigilancia (2026-12-10): sus secciones de
  // hipertensión y obesidad dependen del diagnóstico; la oculta no cuenta
  // ("3 Atención, 4 Obesidad", no "5"). Solo en ese formulario: las fichas
  // MINSA conservan la numeración que ya tenían.
  function renumerarSeccionesSinVigilancia() {
    if (!contenedorClinico || !contenedorClinico.closest('form[data-prefijos-grupos]')) return;
    var numero = null;
    Array.prototype.forEach.call(contenedorClinico.querySelectorAll('.section'), function (seccion) {
      var num = seccion.querySelector('.section-num');
      if (!num) return;
      if (!num.hasAttribute('data-num-original')) num.setAttribute('data-num-original', num.textContent);
      if (numero === null) numero = parseInt(num.getAttribute('data-num-original'), 10);
      if (seccion.hidden || seccion.closest('[hidden]')) return;
      num.textContent = numero++;
    });
  }
  if (contenedorClinico && contenedorClinico.closest('form[data-prefijos-grupos]')) {
    renumerarSeccionesSinVigilancia();
    document.addEventListener('change', function () { setTimeout(renumerarSeccionesSinVigilancia, 0); });
  }

  // ---------- Motor de dependencias condicionales entre campos ----------
  // (AUDITORIA_FICHA_DIFTERIA.md, punto 4): un .dep-wrap con
  // data-depende-de="campo_ID" se oculta mientras ese campo padre no tenga
  // el valor de data-valor-activador. Al ocultarse, limpia su valor.
  function leerValorCampoPorNombre(nombre) {
    var allRadios = document.querySelectorAll('input[name="' + nombre + '"][type="radio"]');
    if (allRadios.length) {
      var checkedRadio = document.querySelector('input[name="' + nombre + '"][type="radio"]:checked');
      return checkedRadio ? checkedRadio.value : '';
    }

    var grupoArray = document.querySelectorAll('input[name="' + nombre + '[]"]:checked');
    if (grupoArray.length) return Array.prototype.map.call(grupoArray, function (el) { return el.value; });

    var subKeys = document.querySelectorAll('input[name^="' + nombre + '[' + '"]:checked');
    if (subKeys.length) {
      return Array.prototype.map.call(subKeys, function (el) { return el.value; });
    }

    var checkbox = document.querySelector('input[name="' + nombre + '"][type="checkbox"]');
    if (checkbox) return checkbox.checked ? (checkbox.value || '1') : '0';

    var el = document.querySelector('[name="' + nombre + '"]');
    return el ? el.value : null;
  }

  function evaluarDependencias() {
    var cambio = false;
    var pasadas = 0;
    do {
      cambio = false;
      pasadas++;
      document.querySelectorAll('.dep-wrap[data-depende-de]').forEach(function (wrap) {
        var nombrePadre = wrap.getAttribute('data-depende-de');
        var activador = wrap.getAttribute('data-valor-activador');
        
        // Si la sección o grupo dependiente ancestro está oculto, este subcampo debe ocultarse obligatoriamente
        var padreOculto = wrap.parentElement && wrap.parentElement.closest('.dep-wrap[hidden], .section.dep-wrap[hidden]');
        var visible = false;

        if (!padreOculto) {
          var valorActual = leerValorCampoPorNombre(nombrePadre);
          var activadores = (activador || '').split(',').map(function(s) { return s.trim(); });
          if (Array.isArray(valorActual)) {
            visible = valorActual.some(function(v) { return activadores.indexOf(v) !== -1; });
          } else {
            visible = activadores.indexOf(valorActual) !== -1;
          }
        }

        if (visible === !wrap.hidden) return;
        wrap.hidden = !visible;
        cambio = true;

        if (!visible) {
          wrap.querySelectorAll('input, select, textarea').forEach(function (el) {
            if (el.type === 'checkbox' || el.type === 'radio') {
              el.checked = false;
            } else {
              el.value = '';
            }
            if (window.SelectorBusqueda) window.SelectorBusqueda.actualizar(el);
          });
        }
      });
    } while (cambio && pasadas < 10);
  }
  // ---------- Servicio y N.° de cama (2026-12-16) ----------
  // hospitalizacion-servicio.php se pinta antes de "Observaciones adicionales
  // (PNP)"; acá se mueve debajo de la pregunta de hospitalización de la ficha
  // (data-hosp-ancla), después de sus campos hijos y fuera de su grilla, para
  // que quede como una fila propia. Sin la pregunta en la página, se queda
  // donde está (y oculto: su valor no activa nada).
  document.querySelectorAll('[data-hosp-ancla]').forEach(function (bloque) {
    var nombre = bloque.getAttribute('data-hosp-ancla');
    // Un SI_NO se llama campo_N[marcado] (leerValorCampoPorNombre lo lee igual).
    var campo = document.querySelector('[name="' + nombre + '"]') || document.querySelector('[name^="' + nombre + '["]');
    if (!campo) return;
    var seccion = campo.closest('.section') || campo.closest('.card') || campo.parentElement;
    // data-hosp-detalle: los hijos de un partial a medida que no usa dep-wrap (B26).
    var hijos = Array.prototype.filter.call(seccion.querySelectorAll('[data-depende-de="' + nombre + '"], [data-hosp-detalle]'), function (el) {
      return el !== bloque && !bloque.contains(el);
    });
    var ancla = hijos.length ? hijos[hijos.length - 1] : (campo.closest('.field') || campo);
    while (ancla.parentElement && ancla.parentElement !== seccion && ancla.parentElement.closest('.fields')) {
      ancla = ancla.parentElement;
    }
    ancla.parentNode.insertBefore(bloque, ancla.nextSibling);
  });

  evaluarDependencias();
  document.addEventListener('input', evaluarDependencias);
  document.addEventListener('change', evaluarDependencias);

  // ---------- reglas_campos (Z21, 2026-09-13, "Culminación del embarazo") ----------
  // Reglas entre campos que depende_de no expresa, declaradas en el manifiesto
  // y validadas por cargar_fichas.php. secciones-clinicas.php deja el JSON en
  // #reglasCampos y envuelve los campos de "mostrar" en
  // .dep-wrap[data-regla-mostrar]. Orden: primero "fijar" (con aborto, 0
  // nacidos vivos), después "mostrar" (que ya ve esos ceros) y al final
  // "suma_maxima". El servidor aplica lo mismo en
  // CasosController::aplicarReglasCampos(); acá solo se adelanta la vista.
  var nodoReglasCampos = document.getElementById('reglasCampos');
  var reglasCampos = nodoReglasCampos ? JSON.parse(nodoReglasCampos.textContent) : [];

  function valorReglaPorClave(clave) {
    var valor = leerValorCampoPorNombre(campoPorClave(clave));
    if (Array.isArray(valor)) valor = valor[0] || '';
    return valor === null || valor === undefined ? '' : String(valor).trim();
  }

  // Misma lógica que condicionReglaCampos() de app/Core/ayudantes.php. Un
  // MULTISELECT (A50, 2026-09-14) cumple si alguna opción marcada está en
  // "valores".
  function condicionReglaCumplida(si) {
    // "nucleo:sexo" (B24, 2026-09-14): un dato del núcleo por su name.
    if (si.clave && si.clave.indexOf('nucleo:') === 0) {
      var valorNucleo = leerValorCampoPorNombre(si.clave.slice(7));
      return (si.valores || []).indexOf(valorNucleo === null || valorNucleo === undefined ? '' : String(valorNucleo)) !== -1;
    }
    if (si.clave) {
      var crudo = leerValorCampoPorNombre(campoPorClave(si.clave));
      if (Array.isArray(crudo)) {
        return crudo.some(function (valor) { return (si.valores || []).indexOf(String(valor)) !== -1; });
      }
      return (si.valores || []).indexOf(valorReglaPorClave(si.clave)) !== -1;
    }
    return (si.claves || []).some(function (clave) {
      var valor = valorReglaPorClave(clave);
      return valor !== '' && !isNaN(valor) && Number(valor) > Number(si.alguno_mayor_que);
    });
  }

  function inputReglaPorClave(clave) {
    var nombre = campoPorClave(clave);
    return nombre ? document.querySelector('input[name="' + nombre + '"]') : null;
  }

  function aplicarReglasCampos() {
    if (!reglasCampos.length) return;

    reglasCampos.forEach(function (regla) {
      if (!regla.fijar) return;
      var cumple = condicionReglaCumplida(regla.si);
      Object.keys(regla.fijar).forEach(function (clave) {
        var input = inputReglaPorClave(clave);
        if (!input) return;
        if (cumple) {
          input.value = regla.fijar[clave];
          input.readOnly = true;
          input.setAttribute('data-regla-fijado', '1');
        } else if (input.getAttribute('data-regla-fijado') === '1') {
          input.readOnly = false;
          input.removeAttribute('data-regla-fijado');
        }
      });
    });

    // "opciones" (P96, 2026-09-13): mientras se cumple la condición, el SELECT
    // solo ofrece esos códigos y, si queda uno solo, lo deja elegido (muerte
    // neonatal -> Post-parto). Sin condición cumplida vuelven todas. El
    // servidor exige lo mismo en CasosController::aplicarReglasCampos().
    var permitidasPorNombre = {};
    var nombresConOpciones = [];
    reglasCampos.forEach(function (regla) {
      Object.keys(regla.opciones || {}).forEach(function (clave) {
        var nombre = campoPorClave(clave);
        if (!nombre) return;
        if (nombresConOpciones.indexOf(nombre) === -1) nombresConOpciones.push(nombre);
        if (!condicionReglaCumplida(regla.si)) return;
        var lista = regla.opciones[clave];
        permitidasPorNombre[nombre] = permitidasPorNombre[nombre]
          ? permitidasPorNombre[nombre].filter(function (codigo) { return lista.indexOf(codigo) !== -1; })
          : lista.slice();
      });
    });
    var desmarcoOpcion = false;
    nombresConOpciones.forEach(function (nombre) {
      var select = document.querySelector('select[name="' + nombre + '"]');
      // MULTISELECT (B24, 2026-09-14): el chip no admitido se oculta y, si
      // estaba marcado, se desmarca (lo que dependía de él se oculta después).
      if (!select) {
        var permitidasChips = permitidasPorNombre[nombre] || null;
        document.querySelectorAll('input[type="checkbox"][name="' + nombre + '[]"]').forEach(function (chk) {
          var admitido = !permitidasChips || permitidasChips.indexOf(chk.value) !== -1;
          chk.disabled = !admitido;
          var chip = chk.closest('.chip-option');
          if (chip) chip.style.display = admitido ? '' : 'none';
          if (!admitido && chk.checked) {
            chk.checked = false;
            desmarcoOpcion = true;
          }
        });
        return;
      }
      var permitidas = permitidasPorNombre[nombre] || null;
      Array.prototype.forEach.call(select.options, function (opcion) {
        if (opcion.value === '') return;
        var admitida = !permitidas || permitidas.indexOf(opcion.value) !== -1;
        opcion.disabled = !admitida;
        opcion.hidden = !admitida;
      });
      if (permitidas && permitidas.length === 1) {
        select.value = permitidas[0];
        select.setAttribute('data-regla-opcion-fijada', '1');
      } else {
        var fijadaAntes = select.getAttribute('data-regla-opcion-fijada') === '1';
        select.removeAttribute('data-regla-opcion-fijada');
        if (fijadaAntes || (permitidas && select.value !== '' && permitidas.indexOf(select.value) === -1)) {
          select.value = '';
        }
      }
      if (window.SelectorBusqueda) window.SelectorBusqueda.actualizar(select);
    });
    if (desmarcoOpcion) evaluarDependencias();

    var cambioVisibilidad = false;
    document.querySelectorAll('.dep-wrap[data-regla-mostrar]').forEach(function (wrap) {
      var clave = wrap.getAttribute('data-regla-mostrar');
      var regla = reglasCampos.filter(function (r) { return (r.mostrar || []).indexOf(clave) !== -1; })[0];
      var visible = regla ? condicionReglaCumplida(regla.si) : true;
      if (visible === !wrap.hidden) return;
      wrap.hidden = !visible;
      cambioVisibilidad = true;
      if (!visible) {
        wrap.querySelectorAll('input, select, textarea').forEach(function (el) {
          if (el.type === 'checkbox' || el.type === 'radio') {
            el.checked = false;
          } else {
            el.value = '';
          }
          if (window.SelectorBusqueda) window.SelectorBusqueda.actualizar(el);
        });
      }
    });
    // Un campo recién oculto puede ser padre de un depende_de.
    if (cambioVisibilidad) evaluarDependencias();

    // suma_maxima: tope por campo (max=) y mensaje del manifiesto si la suma lo
    // supera. Se junta por input por si dos reglas tocan el mismo campo.
    var topes = [];
    reglasCampos.forEach(function (regla) {
      if (!regla.suma_maxima) return;
      var cumple = condicionReglaCumplida(regla.si);
      var inputs = regla.suma_maxima.claves.map(inputReglaPorClave).filter(Boolean);
      var suma = inputs.reduce(function (total, input) {
        return total + (input.value !== '' && !isNaN(input.value) ? Number(input.value) : 0);
      }, 0);
      inputs.forEach(function (input) {
        var tope = topes.filter(function (t) { return t.input === input; })[0];
        if (!tope) { tope = { input: input, max: null, mensaje: '' }; topes.push(tope); }
        if (!cumple) return;
        tope.max = tope.max === null ? regla.suma_maxima.valor : Math.min(tope.max, regla.suma_maxima.valor);
        if (suma > regla.suma_maxima.valor && !tope.mensaje) tope.mensaje = regla.mensaje;
      });
    });
    topes.forEach(function (tope) {
      if (tope.max === null) {
        tope.input.removeAttribute('max');
        tope.input.removeAttribute('data-regla-tope');
      } else {
        tope.input.max = tope.max;
        tope.input.setAttribute('data-regla-tope', '1');
      }
      tope.input.setCustomValidity(tope.mensaje);
    });
  }
  aplicarReglasCampos();
  document.addEventListener('input', aplicarReglasCampos);
  document.addEventListener('change', aplicarReglasCampos);
  // Al salir de un campo que quedó fuera de tope, el navegador muestra el
  // mensaje ahí mismo en vez de esperar al "Registrar ficha".
  document.addEventListener('change', function (e) {
    var input = e.target;
    if (input && input.validationMessage && input.hasAttribute('data-regla-tope')) input.reportValidity();
  });

  // ---------- nucleo_condicional 'persona': tarjeta "Datos de la persona" ----------
  // (pedido del usuario, 2026-09-12) En las fichas que lo declaran (Z21), la
  // tarjeta de identidad solo se muestra cuando ya se eligió de quién son los
  // datos, con el título de esa rama; mientras tanto la reemplaza un aviso.
  // NO pasa por evaluarDependencias() a propósito: ese motor borra los valores
  // de lo que oculta, y al abrir la ficha sin rama dejaría en blanco el tipo
  // de documento y la condición del paciente. Acá solo se muestra u oculta.
  function actualizarTarjetaPersona() {
    document.querySelectorAll('[data-tarjeta-persona]').forEach(function (tarjeta) {
      var valor = leerValorCampoPorNombre(tarjeta.getAttribute('data-tarjeta-persona'));
      var valores = (tarjeta.getAttribute('data-valores') || '').split(',');
      var visible = valores.indexOf(valor) !== -1;
      tarjeta.hidden = !visible;
      var hayTitulo = false;
      tarjeta.querySelectorAll('[data-titulo-para]').forEach(function (titulo) {
        var para = titulo.getAttribute('data-titulo-para');
        if (para === '') return;
        titulo.hidden = !(visible && para === valor);
        if (!titulo.hidden) hayTitulo = true;
      });
      var generico = tarjeta.querySelector('[data-titulo-para=""]');
      if (generico) generico.hidden = hayTitulo;
      document.querySelectorAll('[data-tarjeta-persona-aviso]').forEach(function (aviso) {
        aviso.hidden = visible;
      });
    });
  }
  actualizarTarjetaPersona();
  document.addEventListener('change', actualizarTarjetaPersona);

  // ---------- Ajustes del núcleo por rama (A50, 2026-09-14) ----------
  // Trozos de la tarjeta de identidad marcados con data-rama-campo (ver
  // atributosRama() en ayudantes.php): la casilla "Sin documento", el
  // asterisco de Nombres, la etiqueta de la fecha de nacimiento y las
  // tarjetas de condición del paciente. Se ven cuando ese campo tiene uno de
  // data-rama-valores (o ninguno, con data-rama-excepto). Al ocultarse, una
  // casilla marcada se desmarca: "Sin documento" no puede quedar marcado en la
  // rama de la madre. Las tarjetas de condición las termina de ajustar
  // actualizarCondicionesPorRama(), más abajo.
  function actualizarPorRama() {
    document.querySelectorAll('[data-rama-campo]').forEach(function (el) {
      var valor = leerValorCampoPorNombre(el.getAttribute('data-rama-campo'));
      var valores = (el.getAttribute('data-rama-valores') || '').split(',');
      var coincide = valores.indexOf(valor === null || valor === undefined ? '' : String(valor)) !== -1;
      var visible = el.hasAttribute('data-rama-excepto') ? !coincide : coincide;
      if (visible === !el.hidden) return;
      el.hidden = !visible;
      if (visible) return;
      el.querySelectorAll('input[type="checkbox"]:checked').forEach(function (casilla) {
        casilla.checked = false;
        casilla.dispatchEvent(new Event('change', { bubbles: true }));
      });
    });
  }
  actualizarPorRama();
  document.addEventListener('change', actualizarPorRama);

  // ---------- "desconocido" en FECHA y NUMERO (A50, 2026-09-14) ----------
  // campos/fecha.php y campos/numero.php pintan la casilla "Desconocido" con
  // el mismo name que el input: marcada, el input queda vacío y deshabilitado
  // (no viaja en el POST y viaja la casilla); desmarcada, vuelve a editarse. Se
  // resincronizan todas en cada cambio porque evaluarDependencias() desmarca
  // las casillas que oculta sin avisar.
  function aplicarDesconocido(casilla) {
    var campo = casilla.closest('.field');
    var input = campo ? campo.querySelector('[data-con-desconocido]') : null;
    if (!input) return;
    input.disabled = casilla.checked;
    // Al vaciarlo se avisa el cambio: lo que depende del valor (la edad
    // calculada junto a la fecha de nacimiento, las reglas) se recalcula. Solo
    // si tenía valor, para no volver a entrar en bucle.
    if (casilla.checked && input.value !== '') {
      input.value = '';
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }
  function aplicarDesconocidos() {
    document.querySelectorAll('input[data-casilla-desconocido]').forEach(aplicarDesconocido);
  }
  aplicarDesconocidos();
  document.addEventListener('change', aplicarDesconocidos);

  // ---------- MATRIZ "columnas_condicionadas" (A50, 2026-09-14) ----------
  // Celda libre que solo se habilita cuando otra columna de su misma fila
  // tiene cierto valor (campos/matriz.php: data-condicion-columna con el
  // índice de esa columna y data-condicion-valor): "Otra prueba (cuál)" con
  // "Tipo de prueba" = Otra. Deshabilitada, se vacía; el servidor la descarta
  // igual.
  function aplicarColumnasCondicionadas() {
    document.querySelectorAll('[data-condicion-columna]').forEach(function (celda) {
      var nombreCondicion = celda.name.replace(/\[\d+\]$/, '[' + celda.getAttribute('data-condicion-columna') + ']');
      var marcada = document.querySelector('input[name="' + CSS.escape(nombreCondicion) + '"]:checked');
      var habilitada = !!marcada && marcada.value === celda.getAttribute('data-condicion-valor');
      celda.disabled = !habilitada;
      celda.style.opacity = habilitada ? '' : '.55';
      celda.style.cursor = habilitada ? '' : 'not-allowed';
      if (!habilitada) celda.value = '';
    });
  }
  aplicarColumnasCondicionadas();
  document.addEventListener('change', aplicarColumnasCondicionadas);

  // ---------- TEXTO "calculado": código del paciente (B24, 2026-09-14) ----------
  // campos/texto.php pinta el campo de solo lectura con
  // data-calculado="iniciales_fecha_nac". Misma cuenta que
  // codigoInicialesFechaNac() de app/Core/ayudantes.php: primera letra del
  // apellido paterno, del materno, del primer y del segundo nombre (guion si
  // falta) y la fecha de nacimiento ddmmaa (seis guiones sin fecha). Solo es la
  // vista previa: el servidor lo vuelve a calcular al guardar.
  function codigoInicialesFechaNac() {
    function valor(nombre) {
      var el = document.querySelector('[name="' + nombre + '"]');
      return el ? String(el.value || '').trim() : '';
    }
    function inicial(texto, palabra) {
      var palabras = texto.split(/\s+/).filter(Boolean);
      if (!palabras[palabra]) return '-';
      var letra = palabras[palabra].charAt(0).toUpperCase();
      return ({ 'Á': 'A', 'É': 'E', 'Í': 'I', 'Ó': 'O', 'Ú': 'U', 'Ü': 'U' })[letra] || letra;
    }
    var fecha = valor('fecha_nac').match(/^(\d{4})-(\d{2})-(\d{2})$/);
    return inicial(valor('apellido_paterno'), 0) + inicial(valor('apellido_materno'), 0)
      + inicial(valor('nombres'), 0) + inicial(valor('nombres'), 1)
      + (fecha ? fecha[3] + fecha[2] + fecha[1].slice(2) : '------');
  }
  // IMC y su clasificación (diagnósticos no sujetos a vigilancia,
  // 2026-12-10): misma cuenta que imcDesdePesoTalla() y clasificacionImc() de
  // app/Core/ayudantes.php (peso en kg, talla en cm, un decimal).
  function imcCalculado() {
    function numero(clave) {
      var nombre = campoPorClave(clave);
      var el = nombre ? document.querySelector('[name="' + nombre + '"]') : null;
      var v = el ? parseFloat(String(el.value || '').replace(',', '.')) : NaN;
      return isNaN(v) || v <= 0 ? null : v;
    }
    var peso = numero('nov_peso');
    var talla = numero('nov_talla');
    if (peso === null || talla === null) return null;
    return Math.round(peso / Math.pow(talla / 100, 2) * 10) / 10;
  }
  function edadEnAnios() {
    var nac = (document.querySelector('[name="fecha_nac"]') || {}).value || '';
    var ref = (document.querySelector('[name="fecha_notif"]') || {}).value || '';
    var m = nac.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (m) {
      var r = ref.match(/^(\d{4})-(\d{2})-(\d{2})$/) || [null, String(new Date().getFullYear()), '12', '31'];
      var anios = parseInt(r[1], 10) - parseInt(m[1], 10);
      if (r[2] + r[3] < m[2] + m[3]) anios--;
      return anios;
    }
    var valor = (document.querySelector('[name="edad_valor"]') || {}).value || '';
    var unidad = (document.querySelector('[name="edad_unidad"]') || {}).value || '';
    if (!/^\d+$/.test(valor)) return null;
    return unidad === 'ANIOS' ? parseInt(valor, 10) : 0;
  }
  function clasificacionImc(imc) {
    if (imc === null) return '';
    var edad = edadEnAnios();
    if (edad !== null && edad < 18) return 'Menor de 18 años: usar tablas por edad';
    if (imc < 18.5) return 'Bajo peso';
    if (imc < 25) return 'Normal';
    if (imc < 30) return 'Sobrepeso';
    if (imc < 35) return 'Obesidad I';
    if (imc < 40) return 'Obesidad II';
    return 'Obesidad III';
  }
  function aplicarCamposCalculados() {
    document.querySelectorAll('input[data-calculado="iniciales_fecha_nac"]').forEach(function (input) {
      input.value = codigoInicialesFechaNac();
    });
    var imcInputs = document.querySelectorAll('input[data-calculado="imc"], input[data-calculado="clasificacion_imc"]');
    if (imcInputs.length) {
      var imc = imcCalculado();
      imcInputs.forEach(function (input) {
        input.value = input.getAttribute('data-calculado') === 'imc'
          ? (imc === null ? '' : imc.toFixed(1))
          : clasificacionImc(imc);
      });
    }
  }
  if (document.querySelector('input[data-calculado]')) {
    aplicarCamposCalculados();
    document.addEventListener('input', aplicarCamposCalculados);
    document.addEventListener('change', aplicarCamposCalculados);
  }

  // ---------- vinculo_caso: datos de la ficha vinculada ----------
  // (motor de la ficha Z21, cotejo 2026-09-11) Al elegir la ficha vinculada
  // en select[data-vinculo-caso] (partials/vinculo-caso.php), los datos que
  // el manifiesto declara en "copiar" se adelantan a sus campos destino y
  // quedan de solo lectura; al desvincular vuelven a ser editables, sin
  // borrar lo que el usuario haya escrito a mano. Es solo la vista previa:
  // CasosController vuelve a copiarlos del caso vinculado al guardar.
  // Corre DESPUÉS de evaluarDependencias() (se registró antes) para que, si
  // la sección se ocultó y el motor limpió el select, los destinos vuelvan a
  // quedar editables en vez de congelados de solo lectura.
  function jsonDeAtributo(el, atributo) {
    try { return JSON.parse((el && el.getAttribute(atributo)) || 'null') || null; } catch (err) { return null; }
  }
  function aplicarCopiaVinculo(copiar, destinos) {
    destinos.forEach(function (nombre) {
      var destino = document.querySelector('[name="' + nombre + '"]');
      if (!destino) return;
      if (Object.prototype.hasOwnProperty.call(copiar, nombre)) {
        destino.value = copiar[nombre];
        destino.readOnly = true;
      } else {
        destino.readOnly = false;
      }
    });
  }
  function aplicarVinculoCaso(sel) {
    var opcion = sel.options[sel.selectedIndex];
    aplicarCopiaVinculo(
      jsonDeAtributo(opcion, 'data-copiar') || {},
      jsonDeAtributo(sel, 'data-destinos') || []
    );
  }
  function aplicarVinculosCaso() {
    document.querySelectorAll('select[data-vinculo-caso]').forEach(aplicarVinculoCaso);
    document.querySelectorAll('[data-vinculo-buscador]').forEach(pintarVinculoBuscador);
  }

  // ---------- vinculo_caso con "fijar_por_procedencia" ----------
  // (pedido del usuario, 2026-09-11) Sin lista de candidatos: la ficha
  // vinculada llega fijada desde la ficha de la madre o se identifica por
  // código/documento EXACTO contra /casos/nuevo/vinculo. El id viaja en un
  // <input type="hidden">, y el servidor lo revalida igual que antes -- esto
  // es solo la vista previa.
  function pintarVinculoBuscador(caja) {
    var oculto = caja.querySelector('[data-vinculo-id]');
    if (!oculto) return;
    var vinculado = oculto.value !== '';
    var fijado = caja.querySelector('[data-vinculo-fijado]');
    var busqueda = caja.querySelector('[data-vinculo-busqueda]');
    var btnBuscar = caja.querySelector('[data-vinculo-accion="buscar"]');
    var btnQuitar = caja.querySelector('[data-vinculo-accion="quitar"]');
    if (fijado) fijado.style.display = vinculado ? '' : 'none';
    if (busqueda) busqueda.style.display = vinculado ? 'none' : '';
    if (btnBuscar) btnBuscar.style.display = vinculado ? 'none' : '';
    if (btnQuitar) btnQuitar.style.display = vinculado ? '' : 'none';
    aplicarCopiaVinculo(
      vinculado ? (jsonDeAtributo(oculto, 'data-copiar') || {}) : {},
      jsonDeAtributo(caja, 'data-destinos') || []
    );
  }
  function buscarVinculoCaso(caja) {
    var entrada = caja.querySelector('[data-vinculo-consulta]');
    var oculto = caja.querySelector('[data-vinculo-id]');
    var hint = caja.querySelector('[data-vinculo-hint]');
    var texto = caja.querySelector('[data-vinculo-texto]');
    var consulta = entrada ? entrada.value.trim() : '';
    if (!consulta) { toast('Escribe el código de la ficha o el documento.'); return; }

    fetch('/casos/nuevo/vinculo?' + new URLSearchParams({
      enfermedad_id: caja.getAttribute('data-enfermedad-id') || '',
      caso_id: caja.getAttribute('data-caso-id') || '',
      q: consulta
    }).toString())
      .then(function (r) { return r.json(); })
      .then(function (datos) {
        if (!datos || !datos.encontrado) {
          // datos.mensaje (2026-10-16): la ficha existe pero no admite otra vinculada.
          if (hint) { hint.textContent = (datos && datos.mensaje) || caja.getAttribute('data-no-encontrada') || 'No se encontró la ficha.'; hint.classList.add('err'); }
          return;
        }
        oculto.value = datos.id;
        oculto.setAttribute('data-copiar', JSON.stringify(datos.copiar || {}));
        if (texto) texto.textContent = datos.texto || '';
        if (hint) { hint.textContent = 'Ficha vinculada.'; hint.classList.remove('err'); }
        if (entrada) entrada.value = '';
        pintarVinculoBuscador(caja);
      })
      .catch(function () {
        if (hint) { hint.textContent = 'No se pudo consultar la ficha. Intenta nuevamente.'; hint.classList.add('err'); }
      });
  }
  document.addEventListener('click', function (ev) {
    var boton = ev.target.closest ? ev.target.closest('[data-vinculo-accion]') : null;
    if (!boton) return;
    var caja = boton.closest('[data-vinculo-buscador]');
    if (!caja) return;
    ev.preventDefault();
    if (boton.getAttribute('data-vinculo-accion') === 'quitar') {
      var oculto = caja.querySelector('[data-vinculo-id]');
      var hint = caja.querySelector('[data-vinculo-hint]');
      if (oculto) { oculto.value = ''; oculto.setAttribute('data-copiar', '{}'); }
      if (hint) hint.classList.remove('err');
      pintarVinculoBuscador(caja);
      return;
    }
    buscarVinculoCaso(caja);
  });
  // Enter dentro del buscador busca, no envía el formulario.
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter' || !ev.target.hasAttribute || !ev.target.hasAttribute('data-vinculo-consulta')) return;
    ev.preventDefault();
    var caja = ev.target.closest('[data-vinculo-buscador]');
    if (caja) buscarVinculoCaso(caja);
  });

  aplicarVinculosCaso();
  document.addEventListener('change', aplicarVinculosCaso);

  // ---------- MULTISELECT: opción "Ninguno"/"No" mutuamente excluyente ----------
  // Mecanismo genérico (cotejo B04X, 2026-08-29 y 2026-09-02, pedido del
  // usuario): si un MULTISELECT trae una opción de valor "NINGUNO" o "NO"
  // (chip-select con data-excluyente="<ese valor>", ver
  // campos/multiselect.php), marcarla desmarca y deshabilita las demás;
  // marcar cualquier otra vuelve a habilitarlas todas. Se detecta por
  // CATÁLOGO (cualquier ficha que declare una de esas opciones lo hereda
  // solo), no por clave de campo -- sin config nueva en el manifiesto. Este
  // código ya era genérico respecto al VALOR del atributo -- no hubo que
  // tocarlo al sumar "NO", solo el detector en el PHP.
  function aplicarExcluyenteMultiselect(contenedor) {
    var valorExcluyente = contenedor.getAttribute('data-excluyente');
    var checks = Array.prototype.slice.call(contenedor.querySelectorAll('input[type="checkbox"]'));
    var chkExcluyente = checks.find(function (c) { return c.value === valorExcluyente; });
    if (!chkExcluyente) return;
    var otros = checks.filter(function (c) { return c !== chkExcluyente; });
    if (chkExcluyente.checked) {
      otros.forEach(function (c) { c.checked = false; c.disabled = true; });
    } else {
      otros.forEach(function (c) { c.disabled = false; });
    }
    // Bug real (hallado 2026-09-02 en b04x_comorbilidades, latente desde que
    // existe este mecanismo): desmarcar las "otras" opciones arriba no
    // dispara 'change', así que evaluarDependencias() nunca se enteraba --
    // un campo "Especificar..." que dependía de una opción recién
    // desmarcada por la exclusión se quedaba visible y con su valor viejo.
    // Se fuerza la re-evaluación acá mismo.
    evaluarDependencias();
  }
  document.querySelectorAll('.chip-select[data-excluyente]').forEach(aplicarExcluyenteMultiselect);
  document.addEventListener('change', function (e) {
    if (!e.target || e.target.type !== 'checkbox') return;
    var contenedor = e.target.closest('.chip-select[data-excluyente]');
    if (contenedor) aplicarExcluyenteMultiselect(contenedor);
  });

  // ---------- Tipo de exposición (caso_contacto): "6. Otro" -> Especificar ----------
  // Bloque específico, no genérico (B04X, cotejo 2026-08-29, ítem 33 del
  // PDF): el motor .dep-wrap genérico (evaluarDependencias arriba) lee un
  // solo campo por name= vía leerValorCampoPorNombre(); acá el disparador es
  // UN checkbox dentro de un grupo de 6 por FILA de una tabla dinámica
  // (contacto_tipo_exposicion[ID][]), con múltiples filas repetidas en la
  // misma página -- no encaja en ese contrato de "un campo, un valor".
  function actualizarTipoExposicionOtro(subrow) {
    var chkOtro = subrow.querySelector('input[data-tipo-exposicion-otro]');
    var wrap = subrow.querySelector('.tipo-exposicion-otro-wrap');
    if (!chkOtro || !wrap) return;
    wrap.hidden = !chkOtro.checked;
  }
  document.querySelectorAll('.subrow').forEach(actualizarTipoExposicionOtro);
  document.addEventListener('change', function (e) {
    if (!e.target || !e.target.hasAttribute || !e.target.hasAttribute('data-tipo-exposicion-otro')) return;
    var subrow = e.target.closest('.subrow');
    if (subrow) actualizarTipoExposicionOtro(subrow);
  });

  // ---------- PFA: Clasificación final -> Criterio de clasificación ----------
  function sincronizarDescartadoPfa() {
    var tagCie = document.getElementById('cieTag');
    var cieText = tagCie ? tagCie.textContent : '';
    if (cieText.indexOf('A80') === -1) return;

    var selectClasificacion = null;
    document.querySelectorAll('.field').forEach(function (f) {
      var fl = f.querySelector('.fl');
      if (fl && /Clasificación final/i.test(fl.textContent)) {
        var sel = f.querySelector('select');
        if (sel) selectClasificacion = sel;
      }
    });

    if (!selectClasificacion) return;

    var valRaw = selectClasificacion.value || '';
    if (!valRaw) return;

    var valSel = valRaw.toUpperCase();
    var esDescartado = valSel.indexOf('DESCARTADO') !== -1;

    // 1. Sincronizar Criterio de clasificación (casillas)
    document.querySelectorAll('.field').forEach(function (f) {
      var fl = f.querySelector('.fl');
      if (fl && /Criterio de clasificación/i.test(fl.textContent)) {
        var chks = f.querySelectorAll('input[type="checkbox"]');
        chks.forEach(function (chk) {
          var label = chk.closest('label');
          var labelText = label ? label.textContent.trim().toUpperCase() : chk.value.toUpperCase();
          var isDescartadoOption = labelText.indexOf('DESCARTADO') !== -1 || (chk.value || '').toUpperCase().indexOf('DESCARTADO') !== -1;

          if (isDescartadoOption) {
            if (esDescartado) {
              chk.checked = true;
              chk.style.pointerEvents = 'none';
              if (label) label.style.opacity = '1';
            } else {
              chk.checked = false;
              chk.style.pointerEvents = 'none';
              if (label) label.style.opacity = '0.5';
            }
          } else {
            if (esDescartado) {
              chk.checked = false;
              chk.style.pointerEvents = 'none';
              if (label) label.style.opacity = '0.5';
            } else {
              chk.style.pointerEvents = '';
              if (label) label.style.opacity = '1';
            }
          }
        });
      }
    });

    // A80 (2026-10-16): la clasificación del caso ya no se copia a un chip
    // genérico: el chip no se pinta (nucleo_omitidos) y el servidor la calcula
    // con reglas_campos "clasificar".
  }

  sincronizarDescartadoPfa();
  document.addEventListener('change', sincronizarDescartadoPfa);

  // P35.0 (2026-10-16): su "Clasificación del caso" propia ya no se copia a
  // un chip genérico: el chip no se pinta (nucleo_omitidos) y el servidor
  // calcula caso.clasificacion con reglas_campos "clasificar".

  // A35 (2026-10-16): su clasificación propia ya no se copia a un chip
  // genérico: el chip no se pinta (nucleo_omitidos) y el servidor calcula
  // caso.clasificacion con reglas_campos "clasificar".

  // B57 (2026-10-16): su clasificación propia ya no se copia a un chip
  // genérico: el chip no se pinta (nucleo_omitidos) y el servidor calcula
  // caso.clasificacion con reglas_campos "clasificar".

  // A33 (2026-10-16): su clasificación propia ya no se copia a un chip
  // genérico: el chip no se pinta (nucleo_omitidos) y el servidor calcula
  // caso.clasificacion con reglas_campos "clasificar".

  // A97 (2026-10-16): su clasificación propia ya no se copia a un chip
  // genérico: el chip no se pinta (nucleo_omitidos) y el servidor calcula
  // caso.clasificacion con reglas_campos "clasificar".

  // ---------- A97: fechas de toma de muestra encadenadas a Fecha de inicio de síntomas ----------
  // Dependencias del usuario (2026-08-14): "Fecha de toma primera muestra"
  // no puede ser anterior a "Fecha de inicio de síntomas", y "Fecha de toma
  // segunda muestra" no puede ser anterior a la primera. Mismo mecanismo que
  // actualizarCuadroClinicoB26() (min dinámico en cascada) -- único
  // precedente de validación cruzada de fechas en el sistema, siempre solo
  // del lado del cliente (atributo min); no hay ningún ejemplo de
  // validación cruzada de fechas del lado del servidor en CasosController.
  function sincronizarFechasMuestraA97() {
    var tagCie = document.getElementById('cieTag');
    var cieText = tagCie ? tagCie.textContent : '';
    if (cieText.indexOf('A97') === -1) return;

    var inpInicio = document.querySelector('input[name="' + campoPorClave('a97_fecha_de_inicio_de_sintomas') + '"]');
    var inp1ra = document.querySelector('input[name="' + campoPorClave('a97_fecha_de_toma_primera_muestra') + '"]');
    var inp2da = document.querySelector('input[name="' + campoPorClave('a97_fecha_de_toma_segunda_muestra') + '"]');
    if (!inp1ra && !inp2da) return;

    var valInicio = inpInicio ? inpInicio.value : '';
    if (inp1ra) inp1ra.min = valInicio || '1900-01-01';

    var val1ra = inp1ra ? inp1ra.value : '';
    if (inp2da) inp2da.min = val1ra || valInicio || '1900-01-01';
  }
  sincronizarFechasMuestraA97();
  document.addEventListener('input', sincronizarFechasMuestraA97);
  document.addEventListener('change', sincronizarFechasMuestraA97);

  // ---------- B01: "Resultado" de Laboratorio (por fila) -> "clasificacion" genérico ----------
  // A diferencia de P35.0/A35/A33 arriba, B01 no tiene un campo de
  // clasificación propio en el PDF -- el diagnóstico es clínico y el
  // Laboratorio "SOLO se indica en casos complicados que no se tenga certeza
  // del diagnóstico clínico" (ítem VI). Cuando sí se carga un resultado, debe
  // reflejarse en el chip genérico: cualquier fila en Positivo confirma el
  // caso (máxima prioridad); si ninguna está en Positivo pero alguna está
  // Indeterminada o Pendiente (select en blanco), el caso queda Probable --
  // hay indicio de laboratorio pero sin resultado concluyente, no alcanza
  // para Confirmar ni para Descartar; recién si TODAS las filas cargadas son
  // Negativas (sin ninguna Indeterminada/Pendiente de por medio) se marca
  // Descartado. Fuente son varias filas (tabla de muestras), no un solo
  // select como en O95/P35.0/A35/A33/B05. El chip sigue editable a mano en
  // cualquier momento -- por eso NO se restringe
  // enfermedad.opciones_clasificacion para B01 como sí se hizo para A35/A33
  // (acá las 4 opciones genéricas siguen siendo válidas).
  function sincronizarClasificacionB01() {
    var tagCie = document.getElementById('cieTag');
    var cieText = tagCie ? tagCie.textContent : '';
    if (cieText.indexOf('B01') === -1) return;

    var selectsResultado = Array.from(document.querySelectorAll('select[name="muestra_resultado[]"]'));
    if (!selectsResultado.length) return;

    var valores = selectsResultado.map(function (s) { return s.value; });
    var valorGenerico = null;
    if (valores.indexOf('POS') !== -1) {
      valorGenerico = 'CONFIRMADO';
    } else if (valores.indexOf('IND') !== -1 || valores.indexOf('') !== -1) {
      valorGenerico = 'PROBABLE';
    } else if (valores.indexOf('NEG') !== -1) {
      valorGenerico = 'DESCARTADO';
    }
    if (!valorGenerico) return;

    var radioGenerico = document.querySelector('input[name="clasificacion"][value="' + valorGenerico + '"]');
    if (radioGenerico && !radioGenerico.checked) {
      radioGenerico.checked = true;
      evaluarDependencias();
    }
  }

  sincronizarClasificacionB01();
  document.addEventListener('change', function (e) {
    if (e.target && e.target.name === 'muestra_resultado[]') {
      sincronizarClasificacionB01();
    }
  });

  // A95 (2026-10-16): su clasificación propia ya no se copia a un chip
  // genérico: el chip no se pinta (nucleo_omitidos) y el servidor calcula
  // caso.clasificacion con reglas_campos "clasificar".

  // B04X (2026-10-16): su clasificación propia ya no se copia a un chip
  // genérico: el chip no se pinta (nucleo_omitidos) y el servidor calcula
  // caso.clasificacion con reglas_campos "clasificar".

  // A00 (2026-10-16): su clasificación propia ya no se copia a un chip
  // genérico: el chip no se pinta (nucleo_omitidos) y el servidor calcula
  // caso.clasificacion con reglas_campos "clasificar".

  // ---------- A00: ítem 3.7 "Para los menores de 2 años" ----------
  // El propio encabezado del PDF (pág. 50) acota la pregunta a menores de 2
  // años. El motor de depende_de sólo sabe mirar otros campo_def, nunca la
  // edad del núcleo, así que el gate se hace acá -- mismo patrón que
  // #wrapTdapMadreA370 (A37.0) y #campoFurB55, con dos diferencias:
  //   1. A00 declara unidades_edad, así que la edad puede venir de la fecha
  //      de nacimiento O de los controles manuales edad_valor/edad_unidad;
  //      se leen los dos, con la fecha de nacimiento con prioridad (es lo
  //      mismo que hace el servidor al guardar, ver edadConUnidadDesdeFecha()).
  //   2. El wrap arranca VISIBLE en el HTML: mientras no haya ni fecha ni
  //      edad manual la edad es desconocida, y ocultar entonces escondería
  //      una pregunta que el encuestador quizá sí deba llenar.
  function edadEnAniosA00() {
    var inpFechaNac = document.getElementById('fechaNac');
    var partes = inpFechaNac && inpFechaNac.value ? inpFechaNac.value.match(/^(\d{4})-(\d{2})-(\d{2})$/) : null;
    if (partes) {
      var nacimiento = new Date(+partes[1], partes[2] - 1, +partes[3]);
      var hoy = new Date();
      var anios = hoy.getFullYear() - nacimiento.getFullYear();
      var aunNoCumple = (hoy.getMonth() < nacimiento.getMonth()) ||
        (hoy.getMonth() === nacimiento.getMonth() && hoy.getDate() < nacimiento.getDate());
      if (aunNoCumple) anios--;
      return anios >= 0 ? anios : null;
    }

    var inpValor = document.getElementById('edadValorInput');
    var selUnidad = document.getElementById('edadUnidadSelect');
    if (!inpValor || !selUnidad || inpValor.value === '' || !selUnidad.value) return null;
    var valor = parseFloat(inpValor.value);
    if (isNaN(valor) || valor < 0) return null;
    if (selUnidad.value === 'ANIOS') return valor;
    if (selUnidad.value === 'MESES') return valor / 12;
    if (selUnidad.value === 'SEMANAS') return valor * 7 / 365.25;
    if (selUnidad.value === 'DIAS') return valor / 365.25;
    return null;
  }

  function actualizarBloqueMenores2A00() {
    var wrap = document.getElementById('wrapMenores2A00');
    if (!wrap) return;   // no-op en las otras 23 fichas

    var anios = edadEnAniosA00();
    var ocultar = (anios !== null && anios >= 2);
    if (wrap.hidden === ocultar) return;

    wrap.hidden = ocultar;
    // .hidden solo no basta: evaluarDependencias() y varios wraps de esta app
    // pintan display inline, así que se alterna explícitamente (mismo motivo
    // que #wrapTdapMadreA370).
    wrap.style.display = ocultar ? 'none' : '';
    if (ocultar) {
      wrap.querySelectorAll('input, select, textarea').forEach(function (el) {
        if (el.type === 'checkbox' || el.type === 'radio') { el.checked = false; } else { el.value = ''; }
      });
    }
  }

  ['fechaNac', 'edadValorInput', 'edadUnidadSelect'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) {
      el.addEventListener('change', actualizarBloqueMenores2A00);
      el.addEventListener('input', actualizarBloqueMenores2A00);
    }
  });
  actualizarBloqueMenores2A00();

  // ---------- A35: "No recuerda día" cambia Fecha de inicio de lesión a mm/aaaa ----------
  // Ítem 1 del PDF de A35 (pág. 23): "NO RECUERDA DIA ( )" junto a "FECHA DE
  // INICIO DE LESION" -- el día exacto no siempre se recuerda, así que el
  // control cambia de <input type="date"> a <input type="month"> mientras el
  // checkbox esté marcado. campo_def sigue siendo FECHA (fechaIsoValida()
  // exige aaaa-mm-dd estricto, no se toca): al enviar el formulario con el
  // checkbox marcado, se completa el día como "01" un instante antes del
  // submit (type se pasa a "text" para poder escribir un valor que un
  // <input type="month"> nunca aceptaría). Parche puntual de A35, no un
  // tipo de campo nuevo ni una capacidad genérica -- decisión explícita del
  // usuario (PENDIENTES.md ítem A35.7): otras fichas con "no recuerda día"
  // (ej. A36) se resuelven aparte si hace falta, no heredan esto gratis.
  function sincronizarNoRecuerdaDiaA35() {
    var tagCie = document.getElementById('cieTag');
    var cieText = tagCie ? tagCie.textContent : '';
    if (cieText.indexOf('A35') === -1) return;

    var chkNoRecuerda = document.querySelector('[name="' + campoPorClave('a35_no_recuerda_dia') + '"]');
    var inputFechaLesion = document.querySelector('[name="' + campoPorClave('a35_fecha_de_inicio_de_lesion') + '"]');
    if (!chkNoRecuerda || !inputFechaLesion) return;

    function aplicarModo() {
      if (chkNoRecuerda.checked) {
        var soloMes = inputFechaLesion.value ? inputFechaLesion.value.slice(0, 7) : '';
        inputFechaLesion.type = 'month';
        inputFechaLesion.value = soloMes;
      } else {
        var valorMes = inputFechaLesion.value;
        inputFechaLesion.type = 'date';
        inputFechaLesion.value = valorMes ? valorMes + '-01' : '';
      }
    }

    chkNoRecuerda.addEventListener('change', aplicarModo);
    aplicarModo();

    var formulario = inputFechaLesion.closest('form');
    if (formulario) {
      formulario.addEventListener('submit', function () {
        if (inputFechaLesion.type === 'month' && inputFechaLesion.value) {
          var valorCompletar = inputFechaLesion.value;
          inputFechaLesion.type = 'text';
          inputFechaLesion.value = valorCompletar + '-01';
        }
      });
    }
  }
  sincronizarNoRecuerdaDiaA35();

  // ---------- Núcleo: gestante solo si sexo=F, semanas solo si gestante=Sí ----------
  var sexoSel = document.querySelector('[name="sexo"]');
  var gestanteSel = document.getElementById('gestanteSel');
  var campoGestante = document.getElementById('campoGestante');

  function actualizarEtniaOtra(focusInp) {
    var sel = document.querySelector('[name="etnia"], #etniaSel');
    var wrap = document.getElementById('campoEtniaOtraWrap');
    var inp = document.getElementById('etniaOtraInput');
    if (!sel || !wrap) return;
    var esOtro = (sel.value === 'OTRO');
    wrap.hidden = !esOtro;
    wrap.style.display = esOtro ? '' : 'none';
    if (inp) {
      inp.disabled = !esOtro;
      if (!esOtro) {
        inp.value = '';
      } else if (focusInp === true) {
        inp.focus();
      }
    }
  }
  actualizarEtniaOtra(false);

  function actualizarGestante() {
    var campoGestante = document.getElementById('campoGestante');
    if (!campoGestante) return;

    var sexoSel = document.querySelector('[name="sexo"], #sexo');
    var gestanteSel = document.getElementById('gestanteSel');

    var enfermedadSel = document.getElementById('diseaseSel');
    var opcionEnfermedad = enfermedadSel && enfermedadSel.selectedOptions[0];
    var textoEnfermedad = opcionEnfermedad ? (opcionEnfermedad.text || '') : '';
    var tagCie = document.getElementById('cieTag');
    var textoCie = tagCie ? (tagCie.textContent || '') : '';
    
    var campoSemanas = document.getElementById('campoSemanasGestacion');
    var campoTrimestre = document.getElementById('campoTrimestreGestacion');
    var campoFurA44 = document.getElementById('campoFurA44');

    if (textoEnfermedad.indexOf('A80') !== -1 || textoCie.indexOf('A80') !== -1 || textoEnfermedad.indexOf('O95') !== -1 || textoCie.indexOf('O95') !== -1) {
      campoGestante.hidden = true;
      campoGestante.style.display = 'none';
      if (campoSemanas) { campoSemanas.hidden = true; campoSemanas.style.display = 'none'; }
      if (campoTrimestre) { campoTrimestre.hidden = true; campoTrimestre.style.display = 'none'; }
      if (campoFurA44) { campoFurA44.hidden = true; campoFurA44.style.display = 'none'; }
      if (gestanteSel) gestanteSel.value = '';
      return;
    }

    var valSexo = sexoSel ? (sexoSel.value || '') : '';
    var esFemenino = (valSexo === 'F' || valSexo === 'FEMENINO');

    campoGestante.hidden = !esFemenino;
    campoGestante.style.display = esFemenino ? '' : 'none';

    // B55 (cotejo 2026-08-25): "Fecha de última regla" solo si Sexo=Femenino
    // -- independiente de Gestante (a diferencia de Semanas/Trimestre/FUR-A44
    // de más abajo, que además exigen gestante=Sí). No existe fuera de B55,
    // el guard hace que sea un no-op en cualquier otra ficha.
    var campoFurB55 = document.getElementById('campoFurB55');
    if (campoFurB55) {
      campoFurB55.hidden = !esFemenino;
      campoFurB55.style.display = esFemenino ? '' : 'none';
      if (!esFemenino) {
        var furB55Inp = campoFurB55.querySelector('input');
        if (furB55Inp) furB55Inp.value = '';
      }
    }

    if (!esFemenino && gestanteSel) gestanteSel.value = '';

    var esGestante = esFemenino && gestanteSel && gestanteSel.value === '1';
    // Fichas cuyo PDF pide "Trimestre de gestación" (I/II/III) en vez de
    // "Semanas de gestación" para la gestante propia del caso (B26: cotejo
    // 2026-07-30; B01: cotejo 2026-08-08, ítem 20 del PDF).
    var esTrimestreGestacion = (textoEnfermedad.indexOf('B26') !== -1 || textoCie.indexOf('B26') !== -1 ||
      textoEnfermedad.indexOf('B01') !== -1 || textoCie.indexOf('B01') !== -1);

    if (campoSemanas) {
      campoSemanas.hidden = !esGestante || esTrimestreGestacion;
      campoSemanas.style.display = (!esGestante || esTrimestreGestacion) ? 'none' : '';
    }
    if (campoTrimestre) {
      campoTrimestre.hidden = !esGestante || !esTrimestreGestacion;
      campoTrimestre.style.display = (!esGestante || !esTrimestreGestacion) ? 'none' : '';
    }
    // A44 (cotejo 2026-08-18, ítem 4 del PDF): "FUR" solo si gestante=Sí,
    // igual que Semanas/Trimestre -- adicional a Semanas de gestación, no
    // la reemplaza.
    var esFurA44 = (textoEnfermedad.indexOf('A44') !== -1 || textoCie.indexOf('A44') !== -1);
    if (campoFurA44) {
      campoFurA44.hidden = !esGestante || !esFurA44;
      campoFurA44.style.display = (!esGestante || !esFurA44) ? 'none' : '';
      if (!esGestante) {
        var furInp = document.getElementById('furA44');
        if (furInp) furInp.value = '';
      }
    }

    var wrapPartoB05 = document.getElementById('wrapLugarPartoB05');
    if (wrapPartoB05) {
      wrapPartoB05.hidden = !esGestante;
      wrapPartoB05.style.display = esGestante ? '' : 'none';
    }

    // A37.0: "¿La gestante recibió Tdap?" solo aplica si persona.gestante=1
    // (ver secciones-clinicas.php, #wrapTdapGestanteA370 -- arranca oculto,
    // este es el único lugar que lo des-oculta). Mismo mecanismo que
    // wrapLugarPartoB05 arriba, reusado; no existe en otras fichas, el
    // guard hace que sea un no-op en cualquier otra.
    var wrapTdapGestante = document.getElementById('wrapTdapGestanteA370');
    if (wrapTdapGestante) {
      wrapTdapGestante.hidden = !esGestante;
      wrapTdapGestante.style.display = esGestante ? '' : 'none';
      if (!esGestante) {
        wrapTdapGestante.querySelectorAll('input, select, textarea').forEach(function (el) {
          if (el.type === 'checkbox' || el.type === 'radio') { el.checked = false; } else { el.value = ''; }
        });
      }
      evaluarDependencias();
    }

    if (!esGestante) {
      var semanas = document.getElementById('semanasGestacion');
      if (semanas) semanas.value = '';
      var trimestreSel = document.getElementById('trimestreGestacionSel');
      if (trimestreSel) trimestreSel.value = '';
    }
  }
  if (sexoSel) sexoSel.addEventListener('change', actualizarGestante);
  if (gestanteSel) gestanteSel.addEventListener('change', actualizarGestante);
  actualizarGestante();

  function actualizarTutorB05() {
    var chk = document.getElementById('chkEsMenorEdadB05');
    var wrap = document.getElementById('wrapTutorB05');
    if (wrap) {
      var mostrar = !!(chk && chk.checked);
      wrap.hidden = !mostrar;
      wrap.style.display = mostrar ? '' : 'none';
    }
  }
  var chkEsMenorB05 = document.getElementById('chkEsMenorEdadB05');
  if (chkEsMenorB05) {
    chkEsMenorB05.addEventListener('change', actualizarTutorB05);
  }

  // ---------- Migración (cotejo B57): "Domicilio anterior" solo si reside
  // menos de 6 meses en el domicilio actual (años×12+meses < 6) ----------
  function actualizarDomicilioAnterior() {
    var wrap = document.getElementById('wrapDomicilioAnterior');
    if (!wrap) return;
    var inpAnios = document.getElementById('tiempoResideAnios');
    var inpMeses = document.getElementById('tiempoResideMeses');
    var hayAnios = !!(inpAnios && inpAnios.value !== '');
    var hayMeses = !!(inpMeses && inpMeses.value !== '');
    var anios = hayAnios ? parseInt(inpAnios.value, 10) : 0;
    var meses = hayMeses ? parseInt(inpMeses.value, 10) : 0;
    var resideMenosDe6Meses = (hayAnios || hayMeses) && ((anios * 12) + meses) < 6;
    wrap.hidden = !resideMenosDe6Meses;
    wrap.style.display = resideMenosDe6Meses ? '' : 'none';
  }
  var tiempoResideAnios = document.getElementById('tiempoResideAnios');
  var tiempoResideMeses = document.getElementById('tiempoResideMeses');
  if (tiempoResideAnios) tiempoResideAnios.addEventListener('input', actualizarDomicilioAnterior);
  if (tiempoResideMeses) tiempoResideMeses.addEventListener('input', actualizarDomicilioAnterior);
  actualizarDomicilioAnterior();

  function actualizarLugarInfeccionB26(forcedCie10) {
    var card = document.getElementById('cardLugarProbableInfeccionB26');
    if (!card) return;

    var esB26 = false;
    if (typeof forcedCie10 === 'string' && forcedCie10 !== '') {
      esB26 = (forcedCie10 === 'B26' || forcedCie10.indexOf('B26') !== -1);
    } else {
      var enfermedadSel = document.getElementById('diseaseSel');
      var opcionEnfermedad = enfermedadSel && enfermedadSel.selectedOptions && enfermedadSel.selectedOptions[0];
      var valEnf = enfermedadSel ? (enfermedadSel.value || '') : '';
      var cieOpt = opcionEnfermedad ? (opcionEnfermedad.dataset.cie10 || '') : '';
      var textoEnfermedad = opcionEnfermedad ? (opcionEnfermedad.text || '') : '';
      var tagCie = document.getElementById('cieTag');
      var textoCie = tagCie ? (tagCie.textContent || '') : '';

      esB26 = (cieOpt === 'B26' || textoEnfermedad.indexOf('B26') !== -1 || textoCie.indexOf('B26') !== -1 || valEnf === '9');
    }

    card.hidden = !esB26;
    card.style.display = esB26 ? '' : 'none';

    if (!esB26) return;

    var radContacto = document.querySelector('input[name="' + campoPorClave('b26_en_las_ultimas_2_a_4_semanas_estuvo_en_contacto_con') + '"]:checked');
    var valContacto = radContacto ? radContacto.value : '';
    var wrapDetalle = document.getElementById('wrapDetalleContactosB26');
    var esSiContacto = (valContacto === 'SI');

    if (wrapDetalle) {
      wrapDetalle.hidden = !esSiContacto;
      wrapDetalle.style.display = esSiContacto ? '' : 'none';
    }

    var radGestante = document.querySelector('input[name="' + campoPorClave('b26_tuvo_contacto_con_gestante') + '"]:checked');
    var valGestante = radGestante ? radGestante.value : '';
    var wrapGestanteDetalle = document.getElementById('wrapGestanteDetalleB26');
    var esSiGestante = esSiContacto && (valGestante === 'SI');

    if (wrapGestanteDetalle) {
      wrapGestanteDetalle.hidden = !esSiGestante;
      wrapGestanteDetalle.style.display = esSiGestante ? '' : 'none';
    }
  }
  actualizarLugarInfeccionB26();

  function actualizarLugarInfeccionB01(forcedCie10) {
    var card = document.getElementById('cardLugarProbableInfeccionB01');
    if (!card) return;

    var esB01 = false;
    if (typeof forcedCie10 === 'string' && forcedCie10 !== '') {
      esB01 = (forcedCie10 === 'B01' || forcedCie10.indexOf('B01') !== -1);
    } else {
      var enfermedadSelB01 = document.getElementById('diseaseSel');
      var opcionEnfermedadB01 = enfermedadSelB01 && enfermedadSelB01.selectedOptions && enfermedadSelB01.selectedOptions[0];
      var valEnfB01 = enfermedadSelB01 ? (enfermedadSelB01.value || '') : '';
      var cieOptB01 = opcionEnfermedadB01 ? (opcionEnfermedadB01.dataset.cie10 || '') : '';
      var textoEnfermedadB01 = opcionEnfermedadB01 ? (opcionEnfermedadB01.text || '') : '';
      var tagCieB01 = document.getElementById('cieTag');
      var textoCieB01 = tagCieB01 ? (tagCieB01.textContent || '') : '';

      esB01 = (cieOptB01 === 'B01' || textoEnfermedadB01.indexOf('B01') !== -1 || textoCieB01.indexOf('B01') !== -1 || valEnfB01 === '8');
    }

    card.hidden = !esB01;
    card.style.display = esB01 ? '' : 'none';

    if (!esB01) return;

    var radContactoB01 = document.querySelector('input[name="' + campoPorClave('b01_en_las_ultimas_2_a_3_semanas_estuvo_en_contacto_con') + '"]:checked');
    var valContactoB01 = radContactoB01 ? radContactoB01.value : '';
    var wrapDetalleB01 = document.getElementById('wrapDetalleContactosB01');
    var esSiContactoB01 = (valContactoB01 === 'SI');

    if (wrapDetalleB01) {
      wrapDetalleB01.hidden = !esSiContactoB01;
      wrapDetalleB01.style.display = esSiContactoB01 ? '' : 'none';
    }

    var radGestanteB01 = document.querySelector('input[name="' + campoPorClave('b01_tuvo_contacto_con_gestante') + '"]:checked');
    var valGestanteB01 = radGestanteB01 ? radGestanteB01.value : '';
    var wrapGestanteDetalleB01 = document.getElementById('wrapGestanteDetalleB01');
    var esSiGestanteB01 = esSiContactoB01 && (valGestanteB01 === 'SI');

    if (wrapGestanteDetalleB01) {
      wrapGestanteDetalleB01.hidden = !esSiGestanteB01;
      wrapGestanteDetalleB01.style.display = esSiGestanteB01 ? '' : 'none';
    }
  }
  actualizarLugarInfeccionB01();

  function actualizarCuadroClinicoB26(forcedCie10) {
    var card = document.getElementById('cardCuadroClinicoB26');
    if (!card) return;

    var esB26 = false;
    if (typeof forcedCie10 === 'string' && forcedCie10 !== '') {
      esB26 = (forcedCie10 === 'B26' || forcedCie10.indexOf('B26') !== -1);
    } else {
      var enfermedadSel = document.getElementById('diseaseSel');
      var opcionEnfermedad = enfermedadSel && enfermedadSel.selectedOptions && enfermedadSel.selectedOptions[0];
      var valEnf = enfermedadSel ? (enfermedadSel.value || '') : '';
      var cieOpt = opcionEnfermedad ? (opcionEnfermedad.dataset.cie10 || '') : '';
      var textoEnfermedad = opcionEnfermedad ? (opcionEnfermedad.text || '') : '';
      var tagCie = document.getElementById('cieTag');
      var textoCie = tagCie ? (tagCie.textContent || '') : '';

      esB26 = (cieOpt === 'B26' || textoEnfermedad.indexOf('B26') !== -1 || textoCie.indexOf('B26') !== -1 || valEnf === '9');
    }

    card.hidden = !esB26;
    card.style.display = esB26 ? '' : 'none';

    if (!esB26) return;

    // 1. Inflamación de glándulas parótidas
    var radParotidas = document.querySelector('input[name="' + campoPorClave('b26_presento_inflamacion_de_glandulas_parotidas') + '"]:checked');
    var valParotidas = radParotidas ? radParotidas.value : '';
    var wrapParotidasDetalle = document.getElementById('wrapParotidasDetalleB26');
    var esSiParotidas = (valParotidas === 'SI');

    if (wrapParotidasDetalle) {
      wrapParotidasDetalle.hidden = !esSiParotidas;
      wrapParotidasDetalle.style.display = esSiParotidas ? '' : 'none';
    }

    // 2. Complicaciones
    document.querySelectorAll('.box-complicacion-b26').forEach(function(box) {
      var chk = box.querySelector('.chk-complicacion-b26');
      var wrap = box.querySelector('.wrap-fecha-complicacion');
      var inps = box.querySelectorAll('.inp-fecha-complicacion-b26');
      var activo = !!(chk && chk.checked);
      if (wrap) wrap.style.display = activo ? '' : 'none';
      inps.forEach(function(inp) {
        inp.disabled = !activo;
      });
    });

    // 3. Hospitalización
    var radHosp = document.querySelector('input[name="' + campoPorClave('b26_hospitalizacion') + '"]:checked');
    var valHosp = radHosp ? radHosp.value : '';
    var wrapHospDetalle = document.getElementById('wrapHospitalizacionDetalleB26');
    var esSiHosp = (valHosp === 'SI');

    if (wrapHospDetalle) {
      wrapHospDetalle.hidden = !esSiHosp;
      wrapHospDetalle.style.display = esSiHosp ? '' : 'none';
    }

    // 4. Condición de egreso
    var radEgreso = document.querySelector('input[name="' + campoPorClave('b26_condicion_de_egreso') + '"]:checked');
    var valEgreso = radEgreso ? radEgreso.value : '';
    var wrapEgresoRef = document.getElementById('wrapEgresoReferidoB26');
    var wrapEgresoFall = document.getElementById('wrapEgresoFallecidoB26');

    if (wrapEgresoRef) {
      var esRef = (valEgreso === 'REFERIDO');
      wrapEgresoRef.hidden = !esRef;
      wrapEgresoRef.style.display = esRef ? '' : 'none';
    }

    if (wrapEgresoFall) {
      var esFall = (valEgreso === 'FALLECIDO');
      wrapEgresoFall.hidden = !esFall;
      wrapEgresoFall.style.display = esFall ? '' : 'none';
    }

    // 5. Sincronizar restricciones min de fechas
    var inpInicioSintomas = document.getElementById('fechaInicioSintomasB26');
    var fSintomasVal = inpInicioSintomas ? inpInicioSintomas.value : '';

    if (fSintomasVal) {
      var fParotiditis = document.getElementById('fechaInicioParotiditisB26');
      if (fParotiditis) fParotiditis.min = fSintomasVal;

      document.querySelectorAll('.box-complicacion-b26 input[type="date"]').forEach(function(inpDate) {
        inpDate.min = fSintomasVal;
      });

      var fHosp = document.getElementById('fechaHospitalizacionB26');
      if (fHosp) fHosp.min = fSintomasVal;
    }

    var fHospVal = document.getElementById('fechaHospitalizacionB26') ? document.getElementById('fechaHospitalizacionB26').value : '';
    var fEgreso = document.getElementById('fechaEgresoB26');
    if (fEgreso) {
      if (fHospVal) fEgreso.min = fHospVal;
      else if (fSintomasVal) fEgreso.min = fSintomasVal;
    }
  }
  actualizarCuadroClinicoB26();

  function actualizarVacunacionB26(forcedCie10) {
    var card = document.getElementById('cardVacunacionB26');
    if (!card) return;

    var esB26 = false;
    if (typeof forcedCie10 === 'string' && forcedCie10 !== '') {
      esB26 = (forcedCie10 === 'B26' || forcedCie10.indexOf('B26') !== -1);
    } else {
      var enfermedadSel = document.getElementById('diseaseSel');
      var opcionEnfermedad = enfermedadSel && enfermedadSel.selectedOptions && enfermedadSel.selectedOptions[0];
      var valEnf = enfermedadSel ? (enfermedadSel.value || '') : '';
      var cieOpt = opcionEnfermedad ? (opcionEnfermedad.dataset.cie10 || '') : '';
      var textoEnfermedad = opcionEnfermedad ? (opcionEnfermedad.text || '') : '';
      var tagCie = document.getElementById('cieTag');
      var textoCie = tagCie ? (tagCie.textContent || '') : '';

      esB26 = (cieOpt === 'B26' || textoEnfermedad.indexOf('B26') !== -1 || textoCie.indexOf('B26') !== -1 || valEnf === '9');
    }

    card.hidden = !esB26;
    card.style.display = esB26 ? '' : 'none';

    var antecedentesCard = document.getElementById('cardAntecedentesEpidemiologicos');
    if (antecedentesCard && esB26) {
      antecedentesCard.hidden = true;
      antecedentesCard.style.display = 'none';
    }

    var clasifCard = document.getElementById('cardClasificacionCaso');
    if (clasifCard && esB26) {
      clasifCard.hidden = true;
      clasifCard.style.display = 'none';
    }

    if (!esB26) return;

    var radVac = document.querySelector('input[name="' + campoPorClave('b26_vacunacion_spr') + '"]:checked');
    var valVac = radVac ? radVac.value : '';
    var wrapDetalle = document.getElementById('wrapVacunaSprDetalleB26');
    var esSiVac = (valVac === 'SI');

    if (wrapDetalle) {
      wrapDetalle.hidden = !esSiVac;
      wrapDetalle.style.display = esSiVac ? '' : 'none';
    }
  }
  actualizarVacunacionB26();
  actualizarTutorB05();

  // ---------- Censo de contactos: fecha de vacunación solo si vacunado = Sí ----------
  // (comparacion_ficha_ficha, hallazgo difteria #6): "vacunado" y "fecha_vacunacion"
  // son columnas fijas de caso_contacto, no pasan por el motor .dep-wrap de arriba
  // (ese motor no está escopado por fila repetible). Caso puntual, mismo estilo ad-hoc
  // que el bloque de gestante.
  function actualizarFechaVacunacionContacto(fila) {
    var selectVacunado = fila.querySelector('select[name="contacto_vacunado[]"]');
    var campoFecha = fila.querySelector('input[name="contacto_fecha_vacunacion[]"]');
    if (!selectVacunado || !campoFecha) return;
    var contenedorFecha = campoFecha.closest('.field');
    var visible = selectVacunado.value === 'SI';
    if (contenedorFecha) contenedorFecha.hidden = !visible;
    if (!visible) campoFecha.value = '';
  }

  var listaContactos = document.querySelector('[data-lista="contactos"]');
  if (listaContactos) {
    listaContactos.querySelectorAll('.subrow').forEach(actualizarFechaVacunacionContacto);

    listaContactos.addEventListener('change', function (evento) {
      if (!evento.target.matches('select[name="contacto_vacunado[]"]')) return;
      var fila = evento.target.closest('.subrow');
      if (fila) actualizarFechaVacunacionContacto(fila);
    });

    // Filas agregadas dinámicamente (filas-dinamicas.js clona un <template>,
    // que no ejecuta <script> ni dispara 'change' por sí solo).
    new MutationObserver(function (mutaciones) {
      mutaciones.forEach(function (mutacion) {
        mutacion.addedNodes.forEach(function (nodo) {
          if (nodo.nodeType === 1 && nodo.classList && nodo.classList.contains('subrow')) {
            actualizarFechaVacunacionContacto(nodo);
          }
        });
      });
    }).observe(listaContactos, { childList: true });
  }

  if (selectorEnfermedad && contenedorClinico) {
    // Cambiar de enfermedad en "Nueva ficha" navega de verdad a
    // /casos/nuevo?enfermedad_id=X (recarga completa), en vez de parchar el
    // DOM por AJAX seccion por seccion. Antes había ~220 líneas acá
    // reproduciendo a mano, campo por campo, la misma condición que ya
    // calcula el render inicial del servidor (mostrarContactos, tieneAntecedentesEpi,
    // nucleo_omitidos/incluidos, unidades_edad, detalle_domicilio, los
    // wraps .b05-elem/.o95-elem/.b26-hide, etc.) -- cada ficha nueva con un
    // caso especial exigía tocar dos lugares a la vez y era fácil que uno
    // quedara desactualizado (2 bugs reales de esta sesión: P35.0 y B26
    // mostraban "Antecedentes epidemiológicos" de la ficha anterior al
    // cambiar sin recargar). La recarga completa reusa el único render que
    // sí está siempre correcto -- el del servidor -- y de paso elimina
    // cualquier valor tecleado en una sección de la ficha anterior (ej.
    // "Gestante: Sí") que antes quedaba pegado visualmente aunque ya no
    // aplicara. El selector de enfermedad es el primer campo del
    // formulario (antes de Documento/Datos del paciente), así que no hay
    // nada más que perder en la práctica.
    selectorEnfermedad.addEventListener('change', function () {
      var enfermedadId = selectorEnfermedad.value;
      if (!enfermedadId) return;
      window.location.href = '/casos/nuevo?enfermedad_id=' + encodeURIComponent(enfermedadId);
    });
  }

  // Los nombres de establecimiento vienen en mayúsculas sostenidas del
  // padrón RENIPRESS (ver capitalizarNombre() en ayudantes.php, su
  // equivalente en servidor para el render inicial).
  function capitalizarNombre(texto) {
    return texto.toLowerCase().replace(/(^|[\s\-])\p{L}/gu, function (c) { return c.toUpperCase(); });
  }

  var selectEstablecimiento = document.querySelector('select[name="establecimiento_id"]');
  var resumenEstablecimiento = document.getElementById('resumenEstablecimiento');
  if (selectEstablecimiento && resumenEstablecimiento) {
    selectEstablecimiento.addEventListener('change', function () {
      var opcion = selectEstablecimiento.selectedOptions[0];
      resumenEstablecimiento.textContent = (opcion && opcion.value) ? capitalizarNombre(opcion.text) : '—';
    });
  }

  // Panel "Avance de la ficha": una entrada por cada .card.section real del
  // formulario (su número varía según la enfermedad), marcada "done" cuando
  // todos sus campos obligatorios (marcados con .req) tienen algún control
  // con valor, y "cur" cuando contiene el campo con foco.
  // El formulario de la ficha, no el primero de la página: el de "Cerrar
  // sesión" del menú lateral va antes en el HTML, y con
  // document.querySelector('form') el panel buscaba secciones ahí y quedaba
  // vacío (2026-10-16).
  var seccionDeLaFicha = document.querySelector('form .card.section');
  var formProgreso = seccionDeLaFicha ? seccionDeLaFicha.closest('form') : null;
  var progresoFicha = document.getElementById('progresoFicha');

  // ---------- Formulario devuelto con errores (2026-12-26) ----------
  // Cuando el servidor rechaza la ficha, devuelve el mismo formulario con
  // los campos en rojo, pero arriba y sin aviso: el usuario creía que se
  // había guardado (caso real: una posta intentó dos veces una ficha de
  // dengue). Ahora: aviso arriba, la pantalla va al primer error y el panel
  // de avance marca en rojo esas secciones. Al corregir un campo, su marca
  // se quita y el aviso se actualiza.
  var SELECTOR_ERROR = '.hint.err, .control.err, .input-main.err, .textarea-control.err';

  function marcasDeError(contenedor) {
    return Array.prototype.filter.call(contenedor.querySelectorAll(SELECTOR_ERROR), function (el) {
      if (el.offsetParent === null) return false;
      return !el.classList.contains('hint') || el.textContent.trim() !== '';
    });
  }

  // Un error por campo (.field), no por cada marca dentro de él.
  function camposConError(contenedor) {
    var campos = [];
    marcasDeError(contenedor).forEach(function (el) {
      var campo = el.closest('.field') || el;
      if (campos.indexOf(campo) === -1) campos.push(campo);
    });
    return campos;
  }

  var avisoErrores = null;
  var textoBotonGuardar = 'Registrar ficha';

  function actualizarAvisoErrores() {
    if (!avisoErrores) return;
    var n = camposConError(formProgreso).length;
    var texto = avisoErrores.querySelector('[data-aviso-texto]');
    var boton = avisoErrores.querySelector('button');
    if (n > 0) {
      avisoErrores.classList.remove('corregido');
      texto.innerHTML = '<b>La ficha todavía no se guardó.</b> Corrija ' + (n === 1 ? 'el campo marcado' : 'los ' + n + ' campos marcados')
        + ' en rojo y vuelva a pulsar «' + textoBotonGuardar + '».';
      boton.hidden = false;
    } else {
      avisoErrores.classList.add('corregido');
      texto.innerHTML = 'Ya corrigió los campos marcados. Pulse «' + textoBotonGuardar + '» para guardar la ficha.';
      boton.hidden = true;
    }
  }

  function irAlPrimerError() {
    var campos = camposConError(formProgreso);
    if (!campos.length) return;
    // Sin animación: recién cargada la página, el salto directo es más seguro.
    campos[0].scrollIntoView({ block: 'center' });
    var control = campos[0].querySelector('input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
    if (control) {
      try { control.focus({ preventScroll: true }); } catch (e) { /* navegadores antiguos */ }
    }
  }

  if (formProgreso && (formProgreso.getAttribute('method') || '').toLowerCase() === 'post' && camposConError(formProgreso).length) {
    var botonGuardar = formProgreso.querySelector('button[type=submit]:not([formaction])')
      || document.querySelector('button[type=submit][form]');
    if (botonGuardar && botonGuardar.textContent.trim() !== '') textoBotonGuardar = botonGuardar.textContent.trim();
    avisoErrores = document.createElement('div');
    avisoErrores.className = 'aviso-errores-ficha';
    avisoErrores.setAttribute('role', 'alert');
    avisoErrores.innerHTML = '<span data-aviso-texto></span> <button type="button" class="btn btn-ghost btn-sm">Ir al campo</button>';
    avisoErrores.querySelector('button').addEventListener('click', irAlPrimerError);
    var primeraSeccion = formProgreso.querySelector('.card.section');
    primeraSeccion.parentNode.insertBefore(avisoErrores, primeraSeccion);
    actualizarAvisoErrores();
    // Al corregir un campo, deja de contar como error.
    ['input', 'change'].forEach(function (evento) {
      formProgreso.addEventListener(evento, function (e) {
        var campo = e.target.closest && e.target.closest('.field');
        if (!campo) return;
        campo.querySelectorAll('.control.err, .input-main.err, .textarea-control.err').forEach(function (el) { el.classList.remove('err'); });
        campo.querySelectorAll('.hint.err').forEach(function (el) { el.hidden = true; el.classList.remove('err'); });
        setTimeout(actualizarAvisoErrores, 0);
      });
    });
    // Después de que el resto de la página termine de acomodarse.
    setTimeout(irAlPrimerError, 300);
  }

  function campoTieneValor(campo) {
    // GRUPO_SI_NO / SI_NO_FECHA / CRONOLOGIA marcan cada fila como
    // "respondido" o "pendiente"; el campo solo cuenta como lleno cuando
    // todas sus filas están respondidas, no con que una lo esté.
    // Las filas de una MATRIZ llevan la misma clase pero nunca se marcan
    // pendiente/respondido: esas se miran por sus controles, como el resto.
    var filas = campo.querySelectorAll('.grupo-si-no-row.pendiente, .grupo-si-no-row.respondido, .grupo-si-no-row.is-si');
    if (filas.length > 0) {
      return campo.querySelectorAll('.grupo-si-no-row.pendiente').length === 0;
    }

    var controles = campo.querySelectorAll('input, select, textarea');
    for (var i = 0; i < controles.length; i++) {
      var el = controles[i];
      // El buscador de un selector (selector-busqueda.js) muestra
      // "Seleccionar…" como valor: no es un dato. Lo deshabilitado tampoco
      // viaja en el POST.
      if (el.classList.contains('sel-input') || el.disabled) continue;
      if (el.type === 'checkbox' || el.type === 'radio') {
        if (el.checked) return true;
      } else if (el.value && el.value.trim() !== '') {
        return true;
      }
    }
    return false;
  }

  // Solo cuenta lo que se ve: las secciones y campos de otra rama o con una
  // dependencia que no aplica están en el HTML pero ocultos (2026-10-16:
  // antes aparecían repetidos en el panel y cumplían sin llenarse).
  function visible(el) {
    return el.offsetParent !== null;
  }

  // Estado de una sección: 'done' cuando todos sus obligatorios visibles
  // tienen dato (una sin obligatorios, cuando tiene alguno; antes salía
  // marcada desde el inicio), 'part' si se empezó y falta algo, '' si no.
  function estadoSeccion(seccion) {
    var campos = Array.prototype.filter.call(seccion.querySelectorAll('.field'), visible);
    var conDato = campos.filter(campoTieneValor);
    var obligatorios = campos.filter(function (campo) { return campo.querySelector('.req'); });
    if (obligatorios.length) {
      if (obligatorios.every(campoTieneValor)) return 'done';
      return conDato.length ? 'part' : '';
    }
    return conDato.length ? 'done' : '';
  }

  var seccionesDelPanel = [];

  // La sección que se está viendo: la que cruza una línea un poco por debajo
  // de la barra superior (2026-10-16; antes, la que tenía el foco).
  function seccionEnPantalla() {
    var linea = 140;
    for (var i = 0; i < seccionesDelPanel.length; i++) {
      var r = seccionesDelPanel[i].getBoundingClientRect();
      if (r.top <= linea && r.bottom > linea) return i;
    }
    return -1;
  }

  function marcarSeccionEnPantalla() {
    var actual = seccionEnPantalla();
    progresoFicha.querySelectorAll('.pstep').forEach(function (paso, i) {
      paso.classList.toggle('on', i === actual);
    });
  }

  // Panel "Avance de la ficha" (rehecho 2026-10-16, revisión de UI): estado
  // por sección, "N de M" con barra (también en la barra compacta superior),
  // clic para ir a la sección y resaltado de la que está en pantalla.
  function actualizarProgreso() {
    if (!progresoFicha || !formProgreso) return;
    seccionesDelPanel = Array.prototype.filter.call(formProgreso.querySelectorAll('.card.section'), function (seccion) {
      return visible(seccion) && seccion.querySelector('h3');
    });

    var completas = 0;
    var html = '';
    seccionesDelPanel.forEach(function (seccion, i) {
      var estado = estadoSeccion(seccion);
      if (estado === 'done') completas++;
      // Con un error del servidor sin corregir, la sección va en rojo.
      if (avisoErrores && camposConError(seccion).length) estado = (estado ? estado + ' ' : '') + 'err';
      var marca = estado === 'done'
        ? '<svg width="9" height="9" viewBox="0 0 9 9"><path d="M1.5 4.5 4 7l3.5-4.5" stroke="#fff" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>'
        : '';
      var titulo = seccion.querySelector('h3').innerText.trim().replace(/[<>&]/g, '');
      html += '<div class="pstep' + (estado ? ' ' + estado : '') + '" data-indice="' + i + '" role="button" tabindex="0">'
        + '<span class="pd">' + marca + '</span> ' + titulo + '</div>';
    });
    progresoFicha.innerHTML = html;

    var total = seccionesDelPanel.length;
    document.querySelectorAll('[data-avance-texto]').forEach(function (el) { el.textContent = completas + ' de ' + total; });
    document.querySelectorAll('[data-avance-barra]').forEach(function (el) { el.style.width = (total ? completas / total * 100 : 0) + '%'; });
    marcarSeccionEnPantalla();
  }

  if (progresoFicha && formProgreso) {
    // Diferido: el mismo "change" que elige una rama muestra sus secciones
    // en otros listeners (de document, que corren después de este); contado
    // en el acto, el panel no las veía hasta el siguiente evento.
    var progresoPendiente = null;
    var programarProgreso = function () {
      clearTimeout(progresoPendiente);
      progresoPendiente = setTimeout(actualizarProgreso, 0);
    };
    actualizarProgreso();
    ['input', 'change'].forEach(function (evento) {
      formProgreso.addEventListener(evento, programarProgreso);
    });

    var irASeccion = function (paso) {
      var seccion = paso ? seccionesDelPanel[parseInt(paso.getAttribute('data-indice'), 10)] : null;
      if (seccion) seccion.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    progresoFicha.addEventListener('click', function (e) { irASeccion(e.target.closest('.pstep')); });
    progresoFicha.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); irASeccion(e.target.closest('.pstep')); }
    });
    var marcaPendiente = false;
    window.addEventListener('scroll', function () {
      if (marcaPendiente) return;
      marcaPendiente = true;
      requestAnimationFrame(function () { marcaPendiente = false; marcarSeccionEnPantalla(); });
    }, { passive: true });
  }

  var fechaNac = document.getElementById('fechaNac');
  var edadCalculada = document.getElementById('edadCalculada');
  function calcularEdad() {
    if (!fechaNac || !edadCalculada) return;
    // fechaNac es <input type="date">: su .value siempre llega en aaaa-mm-dd,
    // sin importar el formato con que el navegador lo muestre al usuario.
    var partes = fechaNac.value.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!partes) { edadCalculada.textContent = '—'; return; }

    var nacimiento = new Date(partes[1], partes[2] - 1, partes[3]);
    var hoy = new Date();
    var edad = hoy.getFullYear() - nacimiento.getFullYear();
    var aunNoCumple = (hoy.getMonth() < nacimiento.getMonth()) ||
      (hoy.getMonth() === nacimiento.getMonth() && hoy.getDate() < nacimiento.getDate());
    if (aunNoCumple) edad--;

    edadCalculada.textContent = edad >= 0 ? edadLegible(nacimiento) : '—';

    if (edad >= 0) {
      document.querySelectorAll('label.sym').forEach(function(lbl) {
        if (lbl.textContent.toLowerCase().indexOf('menor de edad') !== -1) {
          var chk = lbl.querySelector('input[type="checkbox"]');
          if (chk && chk.checked !== (edad < 18)) {
            chk.checked = (edad < 18);
            evaluarDependencias();
          }
        }
      });

      // A37.0: "¿La madre fue vacunada con Tdap durante la gestación?"
      // solo aplica si el paciente es <1 año (ver secciones-clinicas.php,
      // #wrapTdapMadreA370 -- arranca oculto, este es el único lugar que
      // lo des-oculta). No existe en otras fichas: el guard de abajo hace
      // que esto sea un no-op en cualquier otra.
      var wrapTdapMadre = document.getElementById('wrapTdapMadreA370');
      if (wrapTdapMadre) {
        var ocultarTdapMadre = !(edad < 1);
        if (wrapTdapMadre.hidden !== ocultarTdapMadre) {
          wrapTdapMadre.hidden = ocultarTdapMadre;
          wrapTdapMadre.style.display = ocultarTdapMadre ? 'none' : '';
          if (ocultarTdapMadre) {
            wrapTdapMadre.querySelectorAll('input, select, textarea').forEach(function (el) {
              if (el.type === 'checkbox' || el.type === 'radio') { el.checked = false; } else { el.value = ''; }
            });
          }
          evaluarDependencias();
        }
      }
    }
  }
  // Texto de la edad (2026-10-16, como edadLegible() de ayudantes.php):
  // meses o días bajo el año, antes "0 años". Con data-edad-a-la-fecha (P96)
  // se cuenta hasta esa fecha de la ficha, si ya está escrita.
  function edadLegible(nacimiento) {
    var referencia = new Date();
    referencia.setHours(0, 0, 0, 0);
    var nombreHasta = edadCalculada.getAttribute('data-edad-a-la-fecha');
    var campoHasta = nombreHasta ? document.querySelector('[name="' + nombreHasta + '"]') : null;
    var partesHasta = campoHasta ? (campoHasta.value || '').match(/^(\d{4})-(\d{2})-(\d{2})/) : null;
    if (partesHasta) referencia = new Date(partesHasta[1], partesHasta[2] - 1, partesHasta[3]);
    if (referencia < nacimiento) return '—';
    var meses = (referencia.getFullYear() - nacimiento.getFullYear()) * 12 + referencia.getMonth() - nacimiento.getMonth();
    if (referencia.getDate() < nacimiento.getDate()) meses--;
    if (meses >= 12) { var anios = Math.floor(meses / 12); return anios + (anios === 1 ? ' año' : ' años'); }
    if (meses >= 1) return meses + (meses === 1 ? ' mes' : ' meses');
    var dias = Math.round((referencia - nacimiento) / 86400000);
    return dias === 0 ? 'menos de 1 día' : dias + (dias === 1 ? ' día' : ' días');
  }
  if (fechaNac) fechaNac.addEventListener('change', calcularEdad);
  if (edadCalculada && edadCalculada.getAttribute('data-edad-a-la-fecha')) {
    document.addEventListener('change', function (e) {
      if (e.target && e.target.name === edadCalculada.getAttribute('data-edad-a-la-fecha')) calcularEdad();
    });
  }
  calcularEdad();

  // ---------- Condición del paciente: EFECTIVO / EN_FORMACION / DERECHOHABIENTE / PARTICULAR ----------
  var radiosCondicion = document.querySelectorAll('input[name="condicion"]');
  var gradoId = document.getElementById('gradoId');
  var cCategoria = document.getElementById('campoCategoria');
  var cCip = document.getElementById('campoCip');

  var panelesCondicion = {
    EFECTIVO: document.getElementById('p-efectivo'),
    EN_FORMACION: document.getElementById('p-formacion'),
    DERECHOHABIENTE: document.getElementById('p-derecho'),
    PARTICULAR: document.getElementById('p-particular'),
  };
  var etiquetasCondicion = {
    EFECTIVO: 'efectivo', EN_FORMACION: 'personal en formación', DERECHOHABIENTE: 'derechohabiente', PARTICULAR: 'particular',
  };

  function limpiarPanel(panel) {
    if (!panel) return false;
    var huboDatos = false;
    panel.querySelectorAll('input, select').forEach(function (el) {
      if (el.type === 'radio' || el.type === 'hidden') return;
      if (el.value !== '') {
        huboDatos = true;
        el.value = '';
        el.dispatchEvent(new Event('change', { bubbles: true }));
        if (window.SelectorBusqueda) window.SelectorBusqueda.actualizar(el);
      }
    });
    var titularId = document.getElementById('titularId');
    if (titularId && titularId.value !== '') { huboDatos = true; titularId.value = ''; }
    var titularHint = document.getElementById('titularEncontrado');
    if (titularHint) titularHint.textContent = 'Vincular al titular permite detectar conglomerados familiares. Es opcional: si no se conoce, puede dejarse vacío.';
    return huboDatos;
  }

  function actualizarCategoriaCip() {
    if (!gradoId || !cCategoria || !cCip) return;
    var selectedOption = gradoId.options[gradoId.selectedIndex];
    var nivel = selectedOption && selectedOption.value ? selectedOption.getAttribute('data-nivel') : '';

    if (nivel === 'EMPLEADO_CIVIL') {
      cCategoria.hidden = true;
      cCip.hidden = true;
    } else {
      cCategoria.hidden = false;
      cCip.hidden = false;
    }
  }

  // La condición se elige antes de grabar (2026-11-27): ya no viene marcada
  // Particular. El servidor también lo exige.
  var avisoCondicion = null;
  function limpiarAvisoCondicion() {
    if (avisoCondicion) { avisoCondicion.remove(); avisoCondicion = null; }
    var selector = document.querySelector('.cond-pick');
    if (selector) selector.classList.remove('has-error');
  }
  if (radiosCondicion.length && radiosCondicion[0].form) {
    radiosCondicion[0].form.addEventListener('submit', function (e) {
      if (document.querySelector('input[name="condicion"]:checked')) return;
      e.preventDefault();
      var selector = document.querySelector('.cond-pick');
      if (!selector) return;
      selector.classList.add('has-error');
      if (!avisoCondicion) {
        avisoCondicion = document.createElement('span');
        avisoCondicion.className = 'hint err';
        avisoCondicion.textContent = 'Selecciona la condición del paciente.';
        selector.insertAdjacentElement('afterend', avisoCondicion);
      }
      selector.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  }

  var condicionAnterior = null;
  function actCondicion(esCambioDeUsuario) {
    // Sin condición marcada (ficha nueva, 2026-11-27) no se abre ningún panel.
    var seleccionado = document.querySelector('input[name="condicion"]:checked');
    var valor = seleccionado ? seleccionado.value : '';
    if (valor) limpiarAvisoCondicion();

    if (esCambioDeUsuario && condicionAnterior && condicionAnterior !== valor) {
      var huboDatos = limpiarPanel(panelesCondicion[condicionAnterior]);
      if (huboDatos) toast('Se descartaron los datos de ' + etiquetasCondicion[condicionAnterior] + '.');
    }
    condicionAnterior = valor;

    Object.keys(panelesCondicion).forEach(function (key) {
      if (panelesCondicion[key]) panelesCondicion[key].hidden = (key !== valor);
    });

    if (valor === 'EFECTIVO') actualizarCategoriaCip();
  }

  if (radiosCondicion.length) {
    radiosCondicion.forEach(function (r) {
      r.addEventListener('change', function () { actCondicion(true); });
    });
    if (gradoId) gradoId.addEventListener('change', actualizarCategoriaCip);
    actCondicion(false);
  }

  // Ajustes por rama (A50, 2026-09-14): actualizarPorRama() puede ocultar la
  // tarjeta de una condición (el producto de la gestación no es efectivo PNP).
  // Las visibles ocupan todo el ancho y, si la marcada quedó oculta, se pasa a
  // Particular (o a la primera visible) descartando los datos de la anterior.
  // Solo en las fichas con tarjetas marcadas por rama.
  function actualizarCondicionesPorRama() {
    var opciones = Array.prototype.slice.call(document.querySelectorAll('.cond-opt'));
    if (!opciones.some(function (opcion) { return opcion.hasAttribute('data-rama-campo'); })) return;
    var visibles = opciones.filter(function (opcion) { return !opcion.hidden; });
    var selector = document.querySelector('.cond-pick');
    if (selector) {
      if (visibles.length < opciones.length) selector.style.setProperty('--cond-opciones', String(visibles.length));
      else selector.style.removeProperty('--cond-opciones');
    }
    var marcada = document.querySelector('input[name="condicion"]:checked');
    if (!marcada || !marcada.closest('.cond-opt').hidden) return;
    var destino = document.getElementById('c-particular');
    if (!destino || destino.closest('.cond-opt').hidden) {
      destino = visibles.length ? visibles[0].querySelector('input[name="condicion"]') : null;
    }
    if (destino) {
      destino.checked = true;
      actCondicion(true);
    }
  }
  actualizarCondicionesPorRama();
  document.addEventListener('change', actualizarCondicionesPorRama);

  // ---------- Buscar titular (derechohabiente) ----------
  var btnBuscarTitular = document.getElementById('btnBuscarTitular');
  if (btnBuscarTitular) {
    btnBuscarTitular.addEventListener('click', function () {
      var doc = document.getElementById('docTitular').value.trim();
      var hint = document.getElementById('titularEncontrado');
      var titularId = document.getElementById('titularId');
      if (!doc) { toast('Ingresa el documento del titular primero.'); return; }

      btnBuscarTitular.disabled = true;
      fetch('/casos/nuevo/titular?' + new URLSearchParams({ tipo_doc: 'DNI', num_doc: doc }).toString())
        .then(function (resp) { return resp.json(); })
        .then(function (datos) {
          if (datos.encontrado) {
            titularId.value = datos.titular_id;
            if (hint) { hint.textContent = 'Vinculado a: ' + datos.nombre; hint.style.color = 'var(--accent, #0E7A6E)'; }
          } else {
            titularId.value = '';
            if (hint) { hint.textContent = 'No se encontró un efectivo PNP con ese documento. Puedes dejarlo vacío.'; hint.style.color = 'var(--s-confirmado, #B23B3B)'; }
          }
        })
        .catch(function () {
          if (hint) { hint.textContent = 'No se pudo consultar el titular. Puedes dejarlo vacío.'; hint.style.color = 'var(--s-confirmado, #B23B3B)'; }
        })
        .then(function () { btnBuscarTitular.disabled = false; });
    });
  }

  // ---------- Buscar en padrón + RENIEC + duplicados ----------
  // Orden de búsqueda (lo resuelve el servidor): 1) padrón local, 2) si es
  // DNI de 8 dígitos y no está en el padrón, RENIEC. Nunca bloquea: si nada
  // responde, los campos quedan editables y sin error.
  var btnBuscar = document.getElementById('btnBuscarPaciente');
  var numDocInput = document.getElementById('numDoc');
  var buscandoHint = document.getElementById('buscandoPacienteHint');
  var ultimoDocBuscado = null;

  function buscarPaciente(manual) {
    var tipoDoc = document.getElementById('tipoDoc').value;
    var numDoc = numDocInput.value.trim();
    if (!numDoc) { toast('Ingresa el número de documento primero.'); return; }

    ultimoDocBuscado = tipoDoc + ':' + numDoc;
    if (buscandoHint) {
      buscandoHint.textContent = 'Consultando padrón y RENIEC…';
      buscandoHint.style.color = '';
      buscandoHint.dataset.estado = 'buscando';
      buscandoHint.hidden = false;
    }
    if (btnBuscar) btnBuscar.disabled = true;

    var parametros = new URLSearchParams({
      tipo_doc: tipoDoc,
      num_doc: numDoc,
      enfermedad_id: document.getElementById('diseaseSel') ? document.getElementById('diseaseSel').value : '',
      fecha_notif: document.getElementById('fechaNotif') ? document.getElementById('fechaNotif').value : '',
    });

    fetch('/casos/nuevo/paciente?' + parametros.toString())
      .then(function (resp) {
        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        return resp.json();
      })
      .then(function (datos) { pintarBusquedaPaciente(datos, manual); })
      .catch(function () {
        // Si la consulta falla, los nombres no pueden quedar bloqueados (antes
        // seguían de solo lectura con DNI y, en la búsqueda automática, sin
        // aviso: no había cómo registrar a quien RENIEC no devuelve, p. ej. un
        // menor de edad; 2026-11-16).
        liberarNombresPaciente('No se pudo consultar el padrón ni RENIEC: escriba los datos a mano.', 'error');
        if (manual) toast('No se pudo consultar el padrón ni RENIEC. Completa los datos manualmente.');
      })
      .then(function () {
        if (btnBuscar) btnBuscar.disabled = false;
      });
  }

  if (btnBuscar) {
    btnBuscar.addEventListener('click', function () { buscarPaciente(true); });
  }

  // Automático: al completar los 8 dígitos de un DNI, sin esperar al botón.
  // Si no encuentra nada no bloquea ni interrumpe: libera los nombres para
  // escribirlos a mano y lo dice en el aviso bajo el documento
  // (#buscandoPacienteHint; hasta el 2026-09-14 la vista le ponía otro id y
  // ese aviso nunca se veía).
  if (numDocInput) {
    var tipoDocSelect = document.getElementById('tipoDoc');
    
    function aplicarMascaraDoc() {
      var tipo = tipoDocSelect.value;
      if (tipo === 'DNI' || tipo === 'PTP' || tipo === 'CPT') {
        numDocInput.value = numDocInput.value.replace(/\D/g, '').substring(0, 8);
      } else if (tipo === 'CE') {
        numDocInput.value = numDocInput.value.replace(/\D/g, '').substring(0, 9);
      }

      var ayudaDocumento = document.getElementById('ayudaDocumento');
      if (ayudaDocumento) ayudaDocumento.hidden = (tipo !== 'DNI');

      var apPaterno = document.getElementById('apellidoPaterno');
      var apMaterno = document.getElementById('apellidoMaterno');
      var nom = document.getElementById('nombres');
      if (apPaterno && apMaterno && nom) {
        var esDni = (tipo === 'DNI');
        [apPaterno, apMaterno, nom].forEach(function (el) {
          el.readOnly = esDni;
          // Con DNI se completan solos: lo dice el placeholder (2026-11-16).
          el.placeholder = esDni ? 'Se completa con el DNI' : '';
          el.closest('.control').classList.remove('autocompletado');
        });
      }
    }

    tipoDocSelect.addEventListener('change', aplicarMascaraDoc);
    aplicarMascaraDoc();

    numDocInput.addEventListener('input', function () {
      aplicarMascaraDoc();
      var tipoDoc = tipoDocSelect.value;
      var numDoc = numDocInput.value.trim();
      if (tipoDoc !== 'DNI' || !/^\d{8}$/.test(numDoc)) return;
      if (ultimoDocBuscado === tipoDoc + ':' + numDoc) return; // ya buscado
      buscarPaciente(false);
    });

    ['apellidoPaterno', 'apellidoMaterno', 'nombres'].forEach(function(id) {
      var el = document.getElementById(id);
      if (el) {
        el.addEventListener('input', function() {
          if (!this.readOnly) {
            this.value = this.value.replace(/[^a-zA-ZñÑáéíóúÁÉÍÓÚ\s]/g, '');
          }
        });
      }
    });

    // ---------- nucleo_ajustes.sin_documento (P96, 2026-09-13) ----------
    // Casilla "Sin documento de identidad" (partials/sin-documento.php): el
    // tipo y el número quedan deshabilitados -- no viajan en el POST, y
    // CasosController::crear() guarda SIN_DOCUMENTO -- y los nombres se
    // escriben a mano (no hay padrón ni RENIEC que consultar).
    var casillaSinDocumento = document.getElementById('sinDocumento');
    if (casillaSinDocumento) {
      var aplicarSinDocumento = function () {
        var sinDocumento = casillaSinDocumento.checked;
        numDocInput.disabled = sinDocumento;
        tipoDocSelect.disabled = sinDocumento;
        // Atenuado: deshabilitado, el tipo y el placeholder se veían igual que activos.
        numDocInput.closest('.field').style.opacity = sinDocumento ? '0.45' : '';
        if (window.SelectorBusqueda) window.SelectorBusqueda.actualizar(tipoDocSelect);
        if (btnBuscar) btnBuscar.disabled = sinDocumento;
        if (!sinDocumento) {
          aplicarMascaraDoc();
          return;
        }
        numDocInput.value = '';
        ultimoDocBuscado = null;
        ['apellidoPaterno', 'apellidoMaterno', 'nombres'].forEach(function (id) {
          var el = document.getElementById(id);
          if (el) el.readOnly = false;
        });
        var dupeSlotSinDocumento = document.getElementById('dupeSlot');
        if (dupeSlotSinDocumento) dupeSlotSinDocumento.innerHTML = '';
        if (buscandoHint) buscandoHint.hidden = true;
      };
      casillaSinDocumento.addEventListener('change', aplicarSinDocumento);
      aplicarSinDocumento();
    }
  }

  function iniciales(nombreCompleto) {
    var palabras = nombreCompleto.trim().split(/\s+/).filter(Boolean);
    if (!palabras.length) return '';
    if (palabras.length === 1) return palabras[0].substring(0, 2).toUpperCase();
    return (palabras[0].charAt(0) + palabras[palabras.length - 1].charAt(0)).toUpperCase();
  }

  // Apellidos y nombres editables, con el aviso en rojo bajo el documento.
  function liberarNombresPaciente(mensaje, estado) {
    ['apellidoPaterno', 'apellidoMaterno', 'nombres'].forEach(function (id) {
      var el = document.getElementById(id);
      if (!el) return;
      el.readOnly = false;
      el.placeholder = '';
      el.closest('.control').classList.remove('autocompletado');
    });
    if (buscandoHint) {
      buscandoHint.textContent = mensaje;
      buscandoHint.style.color = '';
      buscandoHint.dataset.estado = estado || 'falta';
      buscandoHint.hidden = false;
    }
  }

  // Posible duplicado (2026-12-23): en las fichas MINSA hay que elegir qué
  // hacer -- actualizar la ficha existente, registrar ahí la hospitalización
  // (dengue de otro establecimiento) o marcar «Es un caso nuevo» con el
  // motivo. CasosController::crear() lo exige igual; esto solo lo adelanta.
  function pintarDuplicado(d) {
    var dupeSlot = document.getElementById('dupeSlot');
    if (!dupeSlot) return;
    dupeSlot.innerHTML = '';
    if (!d) return;

    var dupe = document.createElement('div');
    dupe.className = 'dupe';
    dupe.id = 'dupe';
    if (d.exige_decision) dupe.dataset.exigeDecision = '1';

    var icono = document.createElement('span');
    icono.className = 'di';
    icono.innerHTML = '<svg width="17" height="17" viewBox="0 0 17 17"><path d="M8.5 1.5 16 15H1L8.5 1.5Z" stroke="currentColor" stroke-width="1.3" fill="none" stroke-linejoin="round"/><path d="M8.5 6.5v3.5M8.5 12.3v.1" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>';

    var cuerpo = document.createElement('div');
    cuerpo.className = 'body';
    var negrita1 = document.createElement('b');
    negrita1.textContent = 'Posible duplicado.';
    cuerpo.appendChild(negrita1);
    cuerpo.appendChild(document.createTextNode(
      ' Ya existe la ficha ' + d.codigo + ' de esta enfermedad para este documento, notificada el ' + d.fecha_notif +
      ' (SE ' + d.semana_epi + ' · ' + d.anio_epi + ') desde ' + d.establecimiento_nombre + '. '
    ));
    if (d.url) {
      var enlace = document.createElement('a');
      enlace.href = d.url;
      enlace.textContent = 'Ver ficha ' + d.codigo;
      cuerpo.appendChild(enlace);
    }

    if (d.exige_decision) {
      var pregunta = document.createElement('div');
      pregunta.style.margin = '8px 0 6px';
      pregunta.textContent = 'Si es el mismo episodio, no registre otra ficha:';
      cuerpo.appendChild(pregunta);
      var acciones = document.createElement('div');
      acciones.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;align-items:center';
      var boton = function (url, texto) {
        var a = document.createElement('a');
        a.className = 'btn btn-primary btn-sm';
        a.href = url;
        a.textContent = texto;
        acciones.appendChild(a);
      };
      if (d.url_editar) boton(d.url_editar, 'Actualizar la ficha existente');
      if (d.url_hospitalizacion) boton(d.url_hospitalizacion, 'Registrar la hospitalización en esa ficha');
      if (!d.url_editar && !d.url_hospitalizacion) {
        var coordinar = document.createElement('span');
        coordinar.textContent = 'coordine con ' + d.establecimiento_nombre + ' para que la actualice.';
        acciones.appendChild(coordinar);
      }
      cuerpo.appendChild(acciones);

      var nuevo = document.createElement('label');
      nuevo.style.cssText = 'display:flex;gap:6px;align-items:center;margin-top:10px;font-weight:600';
      var casilla = document.createElement('input');
      casilla.type = 'checkbox';
      casilla.name = 'duplicado_nuevo';
      casilla.value = '1';
      casilla.id = 'duplicadoNuevo';
      casilla.checked = !!d.nuevo;
      nuevo.appendChild(casilla);
      nuevo.appendChild(document.createTextNode('Es un caso nuevo (otro episodio): registrar esta ficha'));
      cuerpo.appendChild(nuevo);

      var oculto = document.createElement('input');
      oculto.type = 'hidden';
      oculto.name = 'duplicado_caso_id';
      oculto.value = d.id;
      cuerpo.appendChild(oculto);

      // El envoltorio se oculta (un .control con display propio ignoraría hidden).
      var caja = document.createElement('div');
      caja.style.marginTop = '6px';
      var marco = document.createElement('div');
      marco.className = 'control';
      caja.appendChild(marco);
      var motivo = document.createElement('textarea');
      motivo.name = 'duplicado_motivo';
      motivo.id = 'duplicadoMotivo';
      motivo.rows = 2;
      motivo.maxLength = 200;
      motivo.placeholder = 'Motivo (obligatorio): p. ej., reinfección, nuevo episodio después del alta…';
      motivo.value = d.motivo || '';
      marco.appendChild(motivo);
      caja.hidden = !casilla.checked;
      cuerpo.appendChild(caja);
      casilla.addEventListener('change', function () {
        caja.hidden = !casilla.checked;
        if (casilla.checked) motivo.focus();
      });

      if (d.error) {
        var error = document.createElement('span');
        error.className = 'hint err';
        error.id = 'duplicadoError';
        error.style.display = 'block';
        error.style.marginTop = '6px';
        error.textContent = d.error;
        cuerpo.appendChild(error);
      }
    }

    dupe.appendChild(icono);
    dupe.appendChild(cuerpo);
    dupeSlot.appendChild(dupe);
    if (d.error || d.exige_decision) dupe.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  (function () {
    var inicial = document.getElementById('dupeInicial');
    if (inicial) {
      try { pintarDuplicado(JSON.parse(inicial.textContent)); } catch (e) { /* sin aviso */ }
    }
    var slot = document.getElementById('dupeSlot');
    var formulario = slot ? slot.closest('form') : null;
    if (!formulario) return;
    formulario.addEventListener('submit', function (e) {
      var dupe = document.getElementById('dupe');
      if (!dupe || dupe.dataset.exigeDecision !== '1') return;
      var casilla = document.getElementById('duplicadoNuevo');
      var motivo = document.getElementById('duplicadoMotivo');
      var mensaje = !casilla || !casilla.checked
        ? 'Hay una ficha de esta enfermedad para este documento: actualícela o marque «Es un caso nuevo».'
        : (motivo && motivo.value.trim().length < 10 ? 'Escriba el motivo por el que es un caso nuevo (al menos 10 caracteres).' : '');
      if (!mensaje) return;
      e.preventDefault();
      var error = document.getElementById('duplicadoError');
      if (!error) {
        error = document.createElement('span');
        error.className = 'hint err';
        error.id = 'duplicadoError';
        error.style.display = 'block';
        error.style.marginTop = '6px';
        dupe.querySelector('.body').appendChild(error);
      }
      error.textContent = mensaje;
      dupe.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  })();

  function pintarBusquedaPaciente(datos, manual) {
    pintarDuplicado(datos.duplicado || null);

    var found = document.getElementById('found');
    if (!datos.paciente || datos.error) {
      if (found) found.style.display = 'none';
      liberarNombresPaciente('No figura en el padrón ni en RENIEC (los menores de edad no aparecen): escriba los datos a mano.', 'falta');
      return;
    }

    var p = datos.paciente;
    var foundFuente = document.getElementById('foundFuente');
    if (foundFuente) {
      foundFuente.textContent = p.fuente === 'RENIEC' ? 'Autocompletado desde RENIEC' : 'Autocompletado del padrón';
    }
    document.getElementById('apellidoPaterno').value = p.apellido_paterno || '';
    document.getElementById('apellidoMaterno').value = p.apellido_materno || '';
    document.getElementById('nombres').value = p.nombres || '';
    var selectSexo = document.getElementById('sexo');
    selectSexo.value = p.sexo || '';
    // El selector visible no se entera solo del cambio (2026-11-16: el sexo del
    // padrón quedaba en el select oculto y en pantalla seguía "Seleccionar…").
    if (window.SelectorBusqueda) window.SelectorBusqueda.actualizar(selectSexo);
    if (fechaNac) {
      // fecha_nac_desconocida (A50): si el padrón trae la fecha, deja de ser
      // desconocida (el change rehabilita el input, ver aplicarDesconocidos()).
      var casillaFechaNacDesconocida = document.querySelector('input[name="fecha_nac_desconocida"]');
      if (p.fecha_nac && casillaFechaNacDesconocida && casillaFechaNacDesconocida.checked) {
        casillaFechaNacDesconocida.checked = false;
        casillaFechaNacDesconocida.dispatchEvent(new Event('change', { bubbles: true }));
      }
      fechaNac.value = p.fecha_nac || ''; calcularEdad();
    }
    // Lo de arriba no dispara eventos: las reglas con "nucleo:sexo" y el código
    // del paciente calculado (B24, 2026-09-14) se recalculan acá.
    aplicarReglasCampos();
    aplicarCamposCalculados();

    var condicion = p.condicion || 'PARTICULAR';
    var radioCondicion = document.querySelector('input[name="condicion"][value="' + condicion + '"]');
    // Ajustes por rama (A50): una tarjeta oculta por la rama cuenta como no admitida.
    if (radioCondicion && radioCondicion.closest('.cond-opt[hidden]')) radioCondicion = null;
    // Particular es lo que se guarda a quien nadie le eligió condición (RENIEC
    // o digitado a mano): no se marca sola, la confirma quien registra
    // (2026-11-27). Efectivo, en formación y derechohabiente sí se marcan.
    if (radioCondicion && condicion !== 'PARTICULAR') { radioCondicion.checked = true; actCondicion(false); }
    // nucleo_ajustes.condiciones_paciente (P96, 2026-09-14): la ficha puede no
    // ofrecer la condición con la que la persona ya está registrada (un
    // fallecido fetal o neonatal no es efectivo PNP), y entonces tampoco pinta
    // su panel. El servidor rechaza guardar; acá solo se avisa, en rojo bajo el
    // documento en vez de "Datos obtenidos correctamente".
    var etiquetaCondicionNoAdmitida = (!radioCondicion && radiosCondicion.length > 0)
      ? (condicion === 'EFECTIVO' ? 'Efectivo PNP' : etiquetasCondicion[condicion])
      : null;

    var cipInput = document.getElementById('cip');
    var situacionPnp = document.getElementById('situacionPnp');
    var categoriaPnp = document.getElementById('categoriaPnp');
    var gradoId = document.getElementById('gradoId');
    if (cipInput) cipInput.value = condicion === 'EN_FORMACION' ? '' : (p.cip || '');
    if (situacionPnp) situacionPnp.value = p.situacion_pnp || '';
    if (categoriaPnp) categoriaPnp.value = p.categoria_pnp || '';
    if (gradoId) gradoId.value = p.grado_id || '';
    // Cadete o alumno: su tipo está en grado_id, pero con panel y CIP propios.
    var gradoFormacion = document.getElementById('gradoFormacion');
    var cipFormacion = document.getElementById('cipFormacion');
    if (gradoFormacion) gradoFormacion.value = p.grado_id || '';
    if (cipFormacion) cipFormacion.value = condicion === 'EN_FORMACION' ? (p.cip || '') : '';
    var vinculoTitular = document.getElementById('vinculoTitular');
    if (vinculoTitular) vinculoTitular.value = p.vinculo_titular || '';
    var titularId = document.getElementById('titularId');
    if (titularId) titularId.value = p.titular_id || '';
    if (window.SelectorBusqueda) {
      if (gradoId) window.SelectorBusqueda.actualizar(gradoId);
      if (gradoFormacion) window.SelectorBusqueda.actualizar(gradoFormacion);
      if (categoriaPnp) window.SelectorBusqueda.actualizar(categoriaPnp);
      if (situacionPnp) window.SelectorBusqueda.actualizar(situacionPnp);
      if (vinculoTitular) window.SelectorBusqueda.actualizar(vinculoTitular);
    }
    actualizarCategoriaCip();

    if (p.departamento_id && typeof establecerUbigeo === 'function') {
      establecerUbigeo('pac-ubigeo', p.departamento_id, p.provincia_id, p.distrito_id);
    }

    if (found) {
      found.style.display = 'none';
    }

    if (buscandoHint) {
      buscandoHint.textContent = etiquetaCondicionNoAdmitida
        ? 'Este documento ya está registrado con la condición «' + etiquetaCondicionNoAdmitida + '», que esta ficha no admite. Revisa el número: con él la ficha no se podrá registrar.'
        : 'Datos obtenidos del padrón o de RENIEC.';
      buscandoHint.style.color = '';
      buscandoHint.dataset.estado = etiquetaCondicionNoAdmitida ? 'error' : 'ok';
      buscandoHint.hidden = false;
    }

    var apPaterno2 = document.getElementById('apellidoPaterno');
    var apMaterno2 = document.getElementById('apellidoMaterno');
    var nom2 = document.getElementById('nombres');
    if (apPaterno2 && apMaterno2 && nom2 && document.getElementById('tipoDoc').value === 'DNI') {
      // Solo se bloquea lo que llegó con valor: si RENIEC devolvió datos
      // parciales (menores de edad), lo vacío se escribe a mano (2026-11-16).
      [apPaterno2, apMaterno2, nom2].forEach(function (el) {
        el.readOnly = !!el.value;
        el.placeholder = '';
        // Tinte de "autocompletado" en lo que trajo el padrón o RENIEC (2026-11-16).
        el.closest('.control').classList.toggle('autocompletado', !!el.value);
      });
      if ((!apPaterno2.value || !nom2.value) && buscandoHint && !etiquetaCondicionNoAdmitida) {
        buscandoHint.textContent = 'Datos incompletos: complete a mano los que faltan.';
        buscandoHint.dataset.estado = 'falta';
      }
    }
  }

  // ---------- Lógica de GRUPO_SI_NO y SI_NO_FECHA ----------
  // Bandera de una sola vez para los listeners de nivel `document` que viven
  // dentro del bucle por grupo (ver el comentario largo más abajo). Va acá
  // afuera para que sobreviva a una segunda llamada a inicializarGruposSiNo()
  // -- está expuesta en window justamente para poder re-inicializar tras una
  // recarga parcial, y sin esto cada re-inicialización volvería a duplicarlos.
  var listenersDocumentoGruposSiNo = false;
  window.inicializarGruposSiNo = function() {
    var grupos = document.querySelectorAll('.grupo-si-no-field');
    grupos.forEach(function(grupo) {
      if (grupo.dataset.inicializado) return;
      grupo.dataset.inicializado = '1';

      var esSiNoFecha = grupo.classList.contains('si-no-fecha-field');
      
      function actualizarEstadoFila(fila, inputSeleccionado) {
        // Se limpia el 'on' solo de los radios que comparten el MISMO name
        // que el que cambió -- no de toda la fila. En A80 (radio 100%, un
        // .seg por columna) todas las columnas de una fila comparten un
        // único name, así que esto sigue limpiando las 4-5 igual que
        // siempre. Pero una fila de MATRIZ con "grupos_columnas" (A44
        // "Ganglios linfáticos": Móviles y Dolorosos, 2026-08-19) trae 2
        // preguntas Sí/No INDEPENDIENTES con names distintos
        // (_radio_moviles/_radio_dolorosos) en la misma fila -- limpiar por
        // fila entera borraba la selección de la otra pregunta sin que el
        // usuario la tocara (bug real, hallado con Playwright: clic en
        // Dolorosos apagaba visualmente la marca ya puesta en Móviles).
        var nombreCambiado = inputSeleccionado ? inputSeleccionado.name : null;
        var labels = nombreCambiado
          ? fila.querySelectorAll('input[type="radio"][name="' + CSS.escape(nombreCambiado) + '"]')
          : fila.querySelectorAll('.seg-label input[type="radio"]');
        labels.forEach(function(input) {
          var lbl = input.closest('.seg-label');
          if (lbl) lbl.classList.remove('on');
        });
        if (inputSeleccionado) {
          inputSeleccionado.closest('.seg-label').classList.add('on');
          fila.classList.remove('pendiente');
          fila.classList.add('respondido');
          fila.classList.remove('has-error');
          var depOtros = fila.querySelector('.otros-especificar-dep');
          var depFecha = fila.querySelector('.fecha-dep');
          // Celdas libres de una fila de MATRIZ (p.ej. "Fecha de
          // manifestación" en P35.0) marcadas por matriz.php con
          // data-gated-por-si: solo se habilitan cuando esta fila quedó
          // en SI, igual que .fecha-dep/.otros-especificar-dep arriba.
          var celdasGateadas = fila.querySelectorAll('[data-gated-por-si]');
          // A97 "Pruebas de laboratorio": filas sin columna "SI"/"SÍ" pero
          // con una columna "negativa" explícita (No realizado) habilitan
          // sus celdas gateadas con cualquier opción SALVO esa; sin ninguna
          // de las dos, cualquier selección habilita (fallback anterior).
          // Mismo criterio que campos/matriz.php (PHP), acá del lado del
          // cliente para que el toggle sea instantáneo sin recargar.
          var tieneOpcionSi = !!fila.querySelector('input[type="radio"][value="SI"], input[type="radio"][value="SÍ"]');
          var inputNegativo = !tieneOpcionSi
            ? fila.querySelector('input[type="radio"][value="NO REALIZADO"], input[type="radio"][value="NO_REALIZADO"]')
            : null;
          var esActivador;
          if (tieneOpcionSi) {
            esActivador = (inputSeleccionado.value === 'SI' || inputSeleccionado.value === 'SÍ');
          } else if (inputNegativo) {
            // «Pendiente» (A97, 2026-12-28): sin resultado todavía, sin fecha.
            esActivador = (inputSeleccionado.value !== 'NO REALIZADO' && inputSeleccionado.value !== 'NO_REALIZADO' && inputSeleccionado.value !== 'PENDIENTE');
          } else {
            esActivador = true;
          }
          if (esActivador) {
            fila.classList.add('is-si');
            var labelText = fila.querySelector('.row-label');
            if (labelText) {
              labelText.style.color = 'var(--ink)';
              labelText.style.fontWeight = '500';
            }
            if (depOtros) depOtros.style.display = 'block';
            if (depFecha) depFecha.style.display = 'block';
            celdasGateadas.forEach(function(c) {
              c.disabled = false;
              c.style.opacity = '';
              c.style.cursor = '';
            });
          } else {
            celdasGateadas.forEach(function(c) {
              c.disabled = true;
              c.value = '';
              c.style.opacity = '.55';
              c.style.cursor = 'not-allowed';
            });
            fila.classList.remove('is-si');
            var labelText = fila.querySelector('.row-label');
            if (labelText) {
              labelText.style.color = 'var(--ink-2)';
              labelText.style.fontWeight = 'normal';
            }
            if (depOtros) {
              depOtros.style.display = 'none';
              var inputOtros = depOtros.querySelector('input');
              if (inputOtros) inputOtros.value = '';
            }
            if (depFecha) {
              depFecha.style.display = 'none';
              var inputFecha = depFecha.querySelector('input');
              if (inputFecha) inputFecha.value = '';
              var tablaCron = fila.querySelector('.tabla-cronologia-wrap');
              if (tablaCron) tablaCron.style.display = 'none';
            }
          }
        }
      }

      function actualizarCronologiaDiaCero(inputCero) {
        if (!inputCero) return;
        var cronWrap = inputCero.closest('.cronologia-field');
        if (!cronWrap) return;

        var tablaWrap = cronWrap.querySelector('.tabla-cronologia-wrap');
        if (!tablaWrap) return;

        var valCero = inputCero.value;
        if (!valCero) {
          tablaWrap.style.display = 'none';
          return;
        }

        var partes = valCero.split('-');
        if (partes.length !== 3) {
          tablaWrap.style.display = 'none';
          return;
        }

        var y = parseInt(partes[0], 10);
        var m = parseInt(partes[1], 10) - 1;
        var d = parseInt(partes[2], 10);
        var f0 = new Date(y, m, d);

        if (isNaN(f0.getTime())) {
          tablaWrap.style.display = 'none';
          return;
        }

        var fMin = new Date(y, m, d - 10);
        var fMax10 = new Date(y, m, d + 10);

        var hoy = new Date();
        hoy.setHours(0, 0, 0, 0);

        var fMax = fMax10 < hoy ? fMax10 : hoy;

        function pad(n) { return String(n).padStart(2, '0'); }
        var strMin = fMin.getFullYear() + '-' + pad(fMin.getMonth() + 1) + '-' + pad(fMin.getDate());
        var strMax = fMax.getFullYear() + '-' + pad(fMax.getMonth() + 1) + '-' + pad(fMax.getDate());

        var inputsFechas = tablaWrap.querySelectorAll('input[type="date"]');
        inputsFechas.forEach(function(inp) {
          inp.min = strMin;
          inp.max = strMax;

          if (inp.value) {
            if (inp.value < strMin || inp.value > strMax) {
              inp.value = '';
            }
          }
        });

        tablaWrap.style.display = 'block';
        actualizarGraficoCronologia(cronWrap);
      }

      function actualizarGraficoCronologia(cronWrap) {
        if (!cronWrap) return;
        var chartWrap = cronWrap.querySelector('.cronologia-grafico-wrap');
        if (!chartWrap) return;

        var inputCero = cronWrap.querySelector('.input-fecha-dia-cero');
        var valCero = inputCero ? inputCero.value : '';
        if (!valCero) {
          chartWrap.style.display = 'none';
          return;
        }

        var p0 = valCero.split('-');
        if (p0.length !== 3) { chartWrap.style.display = 'none'; return; }
        var f0 = new Date(parseInt(p0[0], 10), parseInt(p0[1], 10) - 1, parseInt(p0[2], 10));
        if (isNaN(f0.getTime())) { chartWrap.style.display = 'none'; return; }

        chartWrap.style.display = 'block';

        var rows = cronWrap.querySelectorAll('.tabla-cronologia tbody tr[data-signo-key]');
        rows.forEach(function(row) {
          var key = row.getAttribute('data-signo-key');
          var inpInicio = row.querySelector('.cron-fecha-inicio');
          var inpFin = row.querySelector('.cron-fecha-fin');
          
          var valIni = inpInicio ? inpInicio.value : '';
          var valFin = inpFin ? inpFin.value : '';

          var dayIni = null;
          var dayFin = null;

          if (valIni) {
            var pi = valIni.split('-');
            if (pi.length === 3) {
              var fi = new Date(parseInt(pi[0], 10), parseInt(pi[1], 10) - 1, parseInt(pi[2], 10));
              if (!isNaN(fi.getTime())) {
                dayIni = Math.round((fi - f0) / (1000 * 60 * 60 * 24));
              }
            }
          }

          if (valFin) {
            var pf = valFin.split('-');
            if (pf.length === 3) {
              var ff = new Date(parseInt(pf[0], 10), parseInt(pf[1], 10) - 1, parseInt(pf[2], 10));
              if (!isNaN(ff.getTime())) {
                dayFin = Math.round((ff - f0) / (1000 * 60 * 60 * 24));
              }
            }
          }

          if (dayIni !== null && dayFin === null) dayFin = dayIni;
          if (dayFin !== null && dayIni === null) dayIni = dayIni;

          var chartRow = chartWrap.querySelector('.chart-row[data-signo-key="' + key + '"]');
          if (!chartRow) return;

          var cells = chartRow.querySelectorAll('.chart-cell[data-day]');
          cells.forEach(function(cell) {
            var day = parseInt(cell.getAttribute('data-day'), 10);
            if (dayIni !== null && dayFin !== null && day >= dayIni && day <= dayFin) {
              cell.classList.add('in-range');
              cell.classList.toggle('range-start', day === dayIni);
              cell.classList.toggle('range-end', day === dayFin);
            } else {
              cell.classList.remove('in-range', 'range-start', 'range-end');
            }
          });
        });
      }

      // Estos 4 listeners son de nivel `document`, no del grupo: registrarlos
      // dentro de este forEach los duplicaba una vez POR CADA .grupo-si-no-field
      // de la pagina. El del mapa de exantema hace `chk.checked = !chk.checked`,
      // asi que con un numero PAR de grupos cada clic se anulaba a si mismo y la
      // silueta parecia muerta (B05 tiene 14 grupos: 14 alternancias por clic).
      // Bug real hallado 2026-09-02 al cotejar la Seccion VI de B04X; se corrige
      // registrandolos una sola vez. Las 2 funciones que usan
      // (actualizarCronologiaDiaCero/actualizarGraficoCronologia) trabajan solo
      // sobre el elemento que reciben por argumento, no sobre el `grupo` de la
      // iteracion, asi que quedarse con la primera copia no cambia nada.
      if (!listenersDocumentoGruposSiNo) {
        listenersDocumentoGruposSiNo = true;

        document.addEventListener('input', function(e) {
          if (e.target) {
            if (e.target.classList.contains('input-fecha-dia-cero')) {
              actualizarCronologiaDiaCero(e.target);
            } else if (e.target.classList.contains('cron-fecha-inicio') || e.target.classList.contains('cron-fecha-fin')) {
              var cw = e.target.closest('.cronologia-field');
              if (cw) actualizarGraficoCronologia(cw);
            }
          }
        });
        document.addEventListener('change', function(e) {
          if (e.target) {
            if (e.target.classList.contains('input-fecha-dia-cero')) {
              actualizarCronologiaDiaCero(e.target);
            } else if (e.target.classList.contains('cron-fecha-inicio') || e.target.classList.contains('cron-fecha-fin')) {
              var cw = e.target.closest('.cronologia-field');
              if (cw) actualizarGraficoCronologia(cw);
            }
          }
        });

        // ---------- Exantema Body Map Interaction ----------
        document.addEventListener('click', function(e) {
          var bodyPart = e.target.closest('.exantema-body-map-section .body-part');
          if (!bodyPart) return;

          var region = bodyPart.getAttribute('data-region');
          var cardDia = bodyPart.closest('.card-dia-exantema');
          if (!region || !cardDia) return;

          var chk = cardDia.querySelector('.chk-zona-input[data-region="' + region + '"]');
          if (!chk) return;

          chk.checked = !chk.checked;
          chk.dispatchEvent(new Event('change', { bubbles: true }));
        });

        document.addEventListener('change', function(e) {
          if (e.target && e.target.classList.contains('chk-zona-input')) {
            var chk = e.target;
            var region = chk.getAttribute('data-region');
            var cardDia = chk.closest('.card-dia-exantema');
            if (!cardDia || !region) return;

            var bodyPart = cardDia.querySelector('.body-part[data-region="' + region + '"]');
            if (bodyPart) {
              bodyPart.classList.toggle('sombreado', chk.checked);
            }

            var itemLabel = chk.closest('.chk-zona-item');
            if (itemLabel) {
              itemLabel.classList.toggle('active', chk.checked);
            }
          }
        });
      }


      function actualizarContador() {
        if (esSiNoFecha) return;
        var totalInput = grupo.querySelectorAll('.grupo-si-no-row').length;
        if (totalInput === 0) return;
        var respondidas = grupo.querySelectorAll('.grupo-si-no-row.respondido').length;
        var contador = grupo.querySelector('.contador-grupo');
        var btnMarcarNo = grupo.querySelector('.btn-marcar-no');
        
        if (contador) {
          contador.querySelector('.respondidas').textContent = respondidas;
          if (respondidas === totalInput) {
            contador.style.color = 'var(--accent)';
          } else {
            contador.style.color = '';
          }
        }
        if (btnMarcarNo) {
          btnMarcarNo.style.display = respondidas === totalInput ? 'none' : '';
        }
      }

      var radios = grupo.querySelectorAll('input[type="radio"]');
      radios.forEach(function(radio) {
        radio.addEventListener('change', function() {
          var fila = this.closest('.grupo-si-no-row');
          actualizarEstadoFila(fila, this);
          actualizarContador();
        });
      });

      var btnMarcarNo = grupo.querySelector('.btn-marcar-no');
      if (btnMarcarNo) {
        btnMarcarNo.addEventListener('click', function() {
          var pendientes = grupo.querySelectorAll('.grupo-si-no-row.pendiente');
          if (pendientes.length === 0) return;
          
          var cambiados = [];
          pendientes.forEach(function(fila) {
            var radioNo = fila.querySelector('input[type="radio"][value="NO"]');
            if (radioNo) {
              radioNo.checked = true;
              actualizarEstadoFila(fila, radioNo);
              cambiados.push(radioNo);
            }
          });
          actualizarContador();

          // Simple undo toast
          var undoToast = document.createElement('div');
          undoToast.style.position = 'fixed';
          undoToast.style.bottom = '24px';
          undoToast.style.left = '50%';
          undoToast.style.transform = 'translateX(-50%)';
          undoToast.style.background = 'var(--ink)';
          undoToast.style.color = 'white';
          undoToast.style.padding = '12px 16px';
          undoToast.style.borderRadius = '8px';
          undoToast.style.zIndex = '9999';
          undoToast.style.display = 'flex';
          undoToast.style.alignItems = 'center';
          undoToast.style.gap = '16px';
          undoToast.innerHTML = '<span>Se marcaron ' + cambiados.length + ' ítems como No.</span> <button type="button" style="background:none; border:none; color:var(--accent); font-weight:600; cursor:pointer; padding:0;">Deshacer</button>';
          
          var deshacerBtn = undoToast.querySelector('button');
          var timer = setTimeout(function() { if (undoToast.parentNode) undoToast.remove(); }, 5000);
          
          deshacerBtn.addEventListener('click', function() {
            clearTimeout(timer);
            cambiados.forEach(function(radio) {
              radio.checked = false;
              var fila = radio.closest('.grupo-si-no-row');
              fila.classList.remove('respondido');
              fila.classList.add('pendiente');
              fila.classList.remove('is-si');
              var labels = fila.querySelectorAll('.seg-label');
              labels.forEach(function(l) { l.classList.remove('on'); });
              var labelText = fila.querySelector('.row-label');
              if (labelText) {
                labelText.style.color = 'var(--ink)';
                labelText.style.fontWeight = 'normal';
              }
            });
            actualizarContador();
            undoToast.remove();
          });
          
          document.body.appendChild(undoToast);
        });
      }

      // Navegación por teclado
      var filas = grupo.querySelectorAll('.grupo-si-no-row');
      filas.forEach(function(fila, index) {
        fila.addEventListener('keydown', function(e) {
          var key = e.key.toLowerCase();
          var targetVal = null;
          if (key === 's') targetVal = 'SI';
          if (key === 'n') targetVal = 'NO';
          if (key === 'i') targetVal = 'IGNORADO';
          
          if (targetVal) {
            var radio = fila.querySelector('input[type="radio"][value="' + targetVal + '"]');
            if (radio) {
              radio.checked = true;
              radio.dispatchEvent(new Event('change'));
              
              // Avanzar a la siguiente fila
              if (index + 1 < filas.length) {
                filas[index + 1].focus();
              } else {
                // Si es el último, avanzar al siguiente grupo si existe
                var nextRow = null;
                var currentGrupoIdx = Array.from(grupos).indexOf(grupo);
                if (currentGrupoIdx >= 0 && currentGrupoIdx + 1 < grupos.length) {
                  var nextGrupoRows = grupos[currentGrupoIdx + 1].querySelectorAll('.grupo-si-no-row');
                  if (nextGrupoRows.length > 0) nextRow = nextGrupoRows[0];
                }
                if (nextRow) nextRow.focus();
              }
              e.preventDefault();
            }
          }
          
          if (key === 'arrowright' || key === 'arrowleft') {
            var checked = fila.querySelector('input[type="radio"]:checked');
            var vals = ['SI', 'NO', 'IGNORADO'];
            var currentIdx = checked ? vals.indexOf(checked.value) : -1;
            var nextIdx = currentIdx;
            if (key === 'arrowright') nextIdx = currentIdx < 2 ? currentIdx + 1 : 0;
            if (key === 'arrowleft') nextIdx = currentIdx > 0 ? currentIdx - 1 : 2;
            
            var targetRadio = fila.querySelector('input[type="radio"][value="' + vals[nextIdx] + '"]');
            if (targetRadio) {
              targetRadio.checked = true;
              targetRadio.dispatchEvent(new Event('change'));
            }
            e.preventDefault();
          }
        });
      });
    });
  };

  inicializarGruposSiNo();

  // El formulario de la ficha (formProgreso), no el primero de la página: con
  // document.querySelector('form') este aviso se enganchaba al de "Cerrar
  // sesión" y nunca corría al registrar (2026-10-16).
  var form = formProgreso;
  if (form) {
    form.addEventListener('submit', function(e) {
      var grupos = document.querySelectorAll('.grupo-si-no-field');
      var firstPending = null;
      var hasError = false;
      
      grupos.forEach(function(grupo) {
        var req = grupo.querySelector('.req');
        // Oculto (rama o dependencia que no aplica): el servidor no lo exige.
        if (req && grupo.offsetParent !== null) {
          // El campo es obligatorio
          var pendientes = grupo.querySelectorAll('.grupo-si-no-row.pendiente');
          if (pendientes.length > 0) {
            hasError = true;
            pendientes.forEach(function(p) {
              p.classList.add('has-error');
              if (!firstPending) firstPending = p;
            });
            var errHint = grupo.querySelector('.hint.err');
            if (!errHint) {
              errHint = document.createElement('span');
              errHint.className = 'hint err';
              errHint.style.marginTop = '8px';
              errHint.style.display = 'block';
              grupo.appendChild(errHint);
            }
            errHint.textContent = 'Faltan ' + pendientes.length + ' signos por responder.';
          }
        }
      });
      
      if (hasError && firstPending) {
        e.preventDefault();
        firstPending.scrollIntoView({ behavior: 'smooth', block: 'center' });
        firstPending.focus();
      }
    });
  }

  // Tabla hija muestras: alterna visibilidad de una columna según el valor
  // de OTRA columna de la misma fila (data-depende-columna/
  // data-valores-activadores, PETICION_HC_Y_LABORATORIO.md Parte 2,
  // capacidad 5). Reemplaza al toggle hardcodeado de B05
  // (actualizarCamposMuestraB05/.b05-select-tipo-muestra/.b05-pcr-group/
  // .b05-serologia-group) por uno genérico: cualquier ficha que declare
  // columnas_tablas_hija.caso_muestra.depende_de_columna en el manifiesto
  // queda cubierta sin tocar este archivo. Mismo idioma que
  // evaluarDependencias() (depende_de/valor_activador de campo_def), pero
  // resuelto DENTRO de una fila de tabla hija en vez de contra el documento
  // entero. data-prefijo-lista (2026-08-19, A44 "Evolución clínica"):
  // opcional, default "muestra" -- permite reusar el mismo mecanismo con
  // otro prefijo de nombre de campo (evolucion_<columna>[]) sin chocar con
  // el de caso_muestra.
  function evaluarDependenciasMuestra() {
    document.querySelectorAll('[data-depende-columna]').forEach(function(campo) {
      var subrow = campo.closest('.subrow');
      if (!subrow) return;
      var columna = campo.getAttribute('data-depende-columna');
      var prefijo = campo.getAttribute('data-prefijo-lista') || 'muestra';
      var activadores = (campo.getAttribute('data-valores-activadores') || '').split(',').map(function(s) { return s.trim(); });
      var disparador = subrow.querySelector('[name="' + prefijo + '_' + columna + '[]"]');
      var valorActual = disparador ? disparador.value : '';
      campo.style.display = activadores.indexOf(valorActual) !== -1 ? '' : 'none';
    });
  }

  document.addEventListener('change', evaluarDependenciasMuestra);
  document.addEventListener('input', evaluarDependenciasMuestra);
  evaluarDependenciasMuestra();

  // B05 Antecedentes vacunales: Mostrar/ocultar y desplegar vacunas según Estado vacunal
  function actualizarBloqueVacunasB05() {
    var wrapperVacunas = document.getElementById('b05-wrapper-vacunas-registradas');
    if (!wrapperVacunas) return;

    var val = leerValorCampoPorNombre(campoPorClave('b05_estado_vacunal'));
    var esVacunado = (val === 'VACUNADO' || val === 'VACUNADO_INCOMPLETO');

    if (esVacunado) {
      wrapperVacunas.hidden = false;
      wrapperVacunas.style.display = '';

      var subrows = wrapperVacunas.querySelector('.subrows');
      if (subrows && subrows.children.length === 0) {
        var btnAgregar = wrapperVacunas.querySelector('.agregar-fila[data-lista="vacunas"]');
        if (btnAgregar) {
          btnAgregar.click();
        }
      }
    } else {
      wrapperVacunas.hidden = true;
      wrapperVacunas.style.display = 'none';
    }
  }

  document.addEventListener('change', function(e) {
    if (e.target && e.target.name === campoPorClave('b05_estado_vacunal')) {
      actualizarBloqueVacunasB05();
    }
  });

  actualizarBloqueVacunasB05();

  // B05 Lugar probable de infección: Mostrar/ocultar y desplegar viajes según Paciente viajó
  //
  // Ítem Z.2 (PENDIENTES.md): la clave 'paciente_viajo_7_30_dias' quedó
  // obsoleta -- mapaCampos usa la clave real
  // "b05_paciente_viajo_entre_los_7_a_30_dias_antes_del_inic" (prefijo b05_
  // de "clave ahora autoritativa"), así que campoPorClave() siempre
  // devolvía '' y este bloque nunca corría de verdad: el .hidden lo
  // limpiaba el evaluarDependencias() genérico (por data-depende-de del
  // propio campo), pero el style.display:none inline con el que el
  // servidor renderiza la tarjeta al inicio quedaba pegado para siempre
  // -- la tabla de viajes de B05 nunca llegaba a verse aunque el atributo
  // "hidden" ya estuviera en false. Corregido a la clave real.
  function actualizarBloqueViajesB05() {
    var wrapperViajes = document.getElementById('b05-wrapper-viajes-registrados');
    if (!wrapperViajes) return;

    var val = leerValorCampoPorNombre(campoPorClave('b05_paciente_viajo_entre_los_7_a_30_dias_antes_del_inic'));
    var esViajo = (val === 'SI');

    if (esViajo) {
      wrapperViajes.hidden = false;
      wrapperViajes.style.display = '';

      var subrows = wrapperViajes.querySelector('.subrows');
      if (subrows && subrows.children.length === 0) {
        var btnAgregar = wrapperViajes.querySelector('.agregar-fila[data-lista="viajes"]');
        if (btnAgregar) {
          btnAgregar.click();
        }
      }
    } else {
      wrapperViajes.hidden = true;
      wrapperViajes.style.display = 'none';
    }
  }

  document.addEventListener('change', function(e) {
    if (e.target && e.target.name === campoPorClave('b05_paciente_viajo_entre_los_7_a_30_dias_antes_del_inic')) {
      actualizarBloqueViajesB05();
    }
  });

  // P35.0 Antecedentes de la madre: mismo mecanismo que B05, pero el
  // campo es BOOLEANO (valor '1'/'0', no catálogo SI/NO/DESCONOCIDO).
  function actualizarBloqueViajesP350() {
    var wrapperViajes = document.getElementById('p350-wrapper-viajes-registrados');
    if (!wrapperViajes) return;

    var val = leerValorCampoPorNombre(campoPorClave('p35_0_durante_el_embarazo_viajo_fuera_del_pais'));
    var esViajo = (val === '1');

    if (esViajo) {
      wrapperViajes.hidden = false;
      wrapperViajes.style.display = '';

      var subrows = wrapperViajes.querySelector('.subrows');
      if (subrows && subrows.children.length === 0) {
        var btnAgregar = wrapperViajes.querySelector('.agregar-fila[data-lista="viajes"]');
        if (btnAgregar) {
          btnAgregar.click();
        }
      }
    } else {
      wrapperViajes.hidden = true;
      wrapperViajes.style.display = 'none';
    }
  }

  document.addEventListener('change', function(e) {
    if (e.target && e.target.name === campoPorClave('p35_0_durante_el_embarazo_viajo_fuera_del_pais')) {
      actualizarBloqueViajesP350();
    }
  });

  // A37.0 Lugar probable de infección: mismo mecanismo que B05/P35.0 arriba
  // -- evaluarDependencias() (el motor genérico .dep-wrap) solo alterna el
  // atributo "hidden", nunca el style="display:none" inline con el que el
  // servidor renderiza el wrap oculto al inicio, así que sin esta función
  // dedicada la tabla nunca llega a verse aunque "hidden" ya esté en false
  // (mismo bug histórico documentado arriba para B05).
  function actualizarBloqueViajesA370() {
    var wrapperViajes = document.getElementById('a370-wrapper-viajes-registrados');
    if (!wrapperViajes) return;

    var val = leerValorCampoPorNombre(campoPorClave('a37_0_viajo_en_los_ultimos_21_dias'));
    var esViajo = (val === '1');

    if (esViajo) {
      wrapperViajes.hidden = false;
      wrapperViajes.style.display = '';

      var subrows = wrapperViajes.querySelector('.subrows');
      if (subrows && subrows.children.length === 0) {
        var btnAgregar = wrapperViajes.querySelector('.agregar-fila[data-lista="viajes"]');
        if (btnAgregar) {
          btnAgregar.click();
        }
      }
    } else {
      wrapperViajes.hidden = true;
      wrapperViajes.style.display = 'none';
    }
  }

  function actualizarBloqueContactosA370() {
    var wrapperContactos = document.getElementById('a370-wrapper-contactos-registrados');
    if (!wrapperContactos) return;

    var val = leerValorCampoPorNombre(campoPorClave('a37_0_algun_miembro_de_la_familia_o_persona_cercana_ha_'));
    var esFamiliarConTos = (val === '1');

    if (esFamiliarConTos) {
      wrapperContactos.hidden = false;
      wrapperContactos.style.display = '';

      var subrows = wrapperContactos.querySelector('.subrows');
      if (subrows && subrows.children.length === 0) {
        var btnAgregar = wrapperContactos.querySelector('.agregar-fila[data-lista="contactos"]');
        if (btnAgregar) {
          btnAgregar.click();
        }
      }
    } else {
      wrapperContactos.hidden = true;
      wrapperContactos.style.display = 'none';
    }
  }

  // A95 (Fiebre amarilla, cotejo 2026-08-22): "¿Viajó en los últimos 6
  // meses?" gatea la tabla caso_viaje -- mismo mecanismo que A37.0 arriba
  // (BOOLEANO, activador '1').
  function actualizarBloqueViajesA95() {
    var wrapperViajes = document.getElementById('a95-wrapper-viajes-registrados');
    if (!wrapperViajes) return;

    var val = leerValorCampoPorNombre(campoPorClave('a95_viajo_en_los_ultimos_6_meses'));
    var esViajo = (val === '1');

    if (esViajo) {
      wrapperViajes.hidden = false;
      wrapperViajes.style.display = '';

      var subrows = wrapperViajes.querySelector('.subrows');
      if (subrows && subrows.children.length === 0) {
        var btnAgregar = wrapperViajes.querySelector('.agregar-fila[data-lista="viajes"]');
        if (btnAgregar) {
          btnAgregar.click();
        }
      }
    } else {
      wrapperViajes.hidden = true;
      wrapperViajes.style.display = 'none';
    }
  }

  // B04X (cotejo 2026-08-29, corregido 2026-09-01): mismo mecanismo que
  // A370/A95 arriba -- "¿Viajó...?" es SELECT Sí/No segmentado (activador
  // 'SI'), "¿Exposición con caso probable o confirmado?" ya era SELECT
  // Sí/No/Desc.
  function actualizarBloqueViajesB04X() {
    var wrapperViajes = document.getElementById('b04x-wrapper-viajes-registrados');
    if (!wrapperViajes) return;

    var val = leerValorCampoPorNombre(campoPorClave('b04x_viajo_en_los_ultimos_21_dias'));
    var esViajo = (val === 'SI');

    if (esViajo) {
      wrapperViajes.hidden = false;
      wrapperViajes.style.display = '';

      var subrows = wrapperViajes.querySelector('.subrows');
      if (subrows && subrows.children.length === 0) {
        var btnAgregar = wrapperViajes.querySelector('.agregar-fila[data-lista="viajes"]');
        if (btnAgregar) {
          btnAgregar.click();
        }
      }
    } else {
      wrapperViajes.hidden = true;
      wrapperViajes.style.display = 'none';
    }
  }

  function actualizarBloqueContactosB04X() {
    var wrapperContactos = document.getElementById('b04x-wrapper-contactos-registrados');
    if (!wrapperContactos) return;

    var val = leerValorCampoPorNombre(campoPorClave('b04x_exposicion_con_caso_probable_o_confirmado'));
    var esContacto = (val === 'SI');

    if (esContacto) {
      wrapperContactos.hidden = false;
      wrapperContactos.style.display = '';

      var subrows = wrapperContactos.querySelector('.subrows');
      if (subrows && subrows.children.length === 0) {
        var btnAgregar = wrapperContactos.querySelector('.agregar-fila[data-lista="contactos"]');
        if (btnAgregar) {
          btnAgregar.click();
        }
      }
    } else {
      wrapperContactos.hidden = true;
      wrapperContactos.style.display = 'none';
    }
  }

  // B04X "Contactos directos" (cotejo 2026-09-01, ítem 35): a diferencia de
  // los demás actualizarBloque*B04X() de arriba, el gate no es UN campo --
  // son 3 conteos (parejas sexuales/domiciliarios/extradomiciliarios) y la
  // tabla se revela si la SUMA es > 0. leerValorCampoPorNombre() solo sabe
  // leer un nombre a la vez, así que se leen los 3 por separado acá.
  var CLAVES_CONTACTOS_DIRECTOS_B04X = [
    'b04x_contactos_directos_parejas_sexuales',
    'b04x_contactos_directos_domiciliarios',
    'b04x_contactos_directos_extradomiciliarios',
  ];
  function actualizarBloqueContactosDirectosB04X() {
    var wrapper = document.getElementById('b04x-wrapper-contactos-directos-registrados');
    if (!wrapper) return;

    var suma = CLAVES_CONTACTOS_DIRECTOS_B04X.reduce(function (acumulado, clave) {
      var valor = parseInt(leerValorCampoPorNombre(campoPorClave(clave)), 10);
      return acumulado + (isNaN(valor) ? 0 : valor);
    }, 0);

    if (suma > 0) {
      wrapper.hidden = false;
      wrapper.style.display = '';

      var subrows = wrapper.querySelector('.subrows');
      if (subrows && subrows.children.length === 0) {
        var btnAgregar = wrapper.querySelector('.agregar-fila[data-lista="contactos-directos"]');
        if (btnAgregar) {
          btnAgregar.click();
        }
      }
    } else {
      wrapper.hidden = true;
      wrapper.style.display = 'none';
    }
  }

  document.addEventListener('input', function(e) {
    if (e.target && e.target.name && CLAVES_CONTACTOS_DIRECTOS_B04X.some(function (clave) { return e.target.name === campoPorClave(clave); })) {
      actualizarBloqueContactosDirectosB04X();
    }
  });

  document.addEventListener('change', function(e) {
    if (e.target && e.target.name === campoPorClave('a37_0_viajo_en_los_ultimos_21_dias')) {
      actualizarBloqueViajesA370();
    }
    if (e.target && e.target.name === campoPorClave('a37_0_algun_miembro_de_la_familia_o_persona_cercana_ha_')) {
      actualizarBloqueContactosA370();
    }
    if (e.target && e.target.name === campoPorClave('a95_viajo_en_los_ultimos_6_meses')) {
      actualizarBloqueViajesA95();
    }
    if (e.target && e.target.name === campoPorClave('b04x_viajo_en_los_ultimos_21_dias')) {
      actualizarBloqueViajesB04X();
    }
    if (e.target && e.target.name === campoPorClave('b04x_exposicion_con_caso_probable_o_confirmado')) {
      actualizarBloqueContactosB04X();
    }
  });

  document.addEventListener('click', function(e) {
    if (e.target && e.target.closest('.quitar-fila')) {
      setTimeout(function() {
        actualizarBloqueVacunasB05();
        actualizarBloqueViajesB05();
        actualizarBloqueViajesP350();
        actualizarBloqueViajesA370();
        actualizarBloqueContactosA370();
        actualizarBloqueViajesA95();
        actualizarBloqueViajesB04X();
        actualizarBloqueContactosB04X();
        actualizarBloqueContactosDirectosB04X();
      }, 50);
    }
  });

  actualizarBloqueViajesB05();
  actualizarBloqueViajesP350();
  actualizarBloqueViajesA370();
  actualizarBloqueContactosA370();
  actualizarBloqueViajesA95();
  actualizarBloqueViajesB04X();
  actualizarBloqueContactosB04X();
  actualizarBloqueContactosDirectosB04X();

  function obtenerCie10Actual() {
    var enfermedadSel = document.getElementById('diseaseSel');
    if (enfermedadSel && enfermedadSel.selectedOptions[0]) {
      var opt = enfermedadSel.selectedOptions[0];
      var cie = opt.getAttribute('data-cie10');
      if (cie) return cie.trim().toUpperCase();
      var txt = opt.text || '';
      var m = txt.match(/\(([A-Z0-9\.]+)\)/);
      if (m && m[1]) return m[1].trim().toUpperCase();
    }
    var tagCie = document.getElementById('cieTag');
    if (tagCie) {
      var text = tagCie.textContent || '';
      var m = text.match(/CIE-10\s*·\s*([A-Z0-9\.]+)/i);
      if (m && m[1]) return m[1].trim().toUpperCase();
    }
    return '';
  }

  // Dependencia de Grupo étnico -> Etnia / Pueblo étnico. Declarado ANTES de
  // actualizarEtapaFichaO95() (bug preexistente, no introducido por la
  // Petición 2: la llamada incondicional de abajo, actualizarEtapaFichaO95(),
  // ya se ejecutaba antes de que este `var` se asignara, así que
  // MAPA_GRUPO_ETNICO era undefined y actualizarPuebloEtnicoO95() tiraba
  // TypeError cada vez que O95 era la enfermedad activa al cargar la
  // página -- lo que además abortaba en silencio el resto de
  // actualizarEtapaFichaO95() (fallecimiento, referencia, antecedentes,
  // etc. nunca se inicializaban). Se movió acá arriba, sin cambiar su
  // contenido, al descubrirlo verificando la Fase 7 en el navegador.
  //
  // Renombrado de O95_MAPA_ETNIAS: reutilizado por B05 (cascada Etnia/raza
  // del núcleo -> Pueblo étnico o etnia), no es exclusivo de O95. Las claves
  // AFRODESCENDIENTE/ASIÁTICO DESCENDIENTE ya estaban acá desde antes --
  // son los valores que usa #etniaSel del núcleo, distintos a los de
  // #o95GrupoEtnicoSel (AFROPERUANO/ASIATICO_DESCENDIENTE) -- así que esta
  // misma tabla ya servía para las dos convenciones sin tocarla.
  var MAPA_GRUPO_ETNICO = {
    'ANDINO': ['Quechua', 'Aymara', 'Jaqaru', 'Uro', 'Otro'],
    'INDIGENA_AMAZONICO': ['Asháninka', 'Awajún', 'Shipibo-Konibo', 'Yánesha', 'Kukama Kukamiria', 'Achuar', 'Bora', 'Matsés', 'Ese Eja', 'Harakbut', 'Otro'],
    'INDÍGENA AMAZÓNICO': ['Asháninka', 'Awajún', 'Shipibo-Konibo', 'Yánesha', 'Kukama Kukamiria', 'Achuar', 'Bora', 'Matsés', 'Ese Eja', 'Harakbut', 'Otro'],
    'AFROPERUANO': ['Afroperuano'],
    'AFRODESCENDIENTE': ['Afroperuano'],
    'MESTIZO': ['No aplica'],
    'ASIATICO_DESCENDIENTE': ['Chino-peruano', 'Japonés-peruano', 'Otro'],
    'ASIÁTICO DESCENDIENTE': ['Chino-peruano', 'Japonés-peruano', 'Otro'],
    'OTRO': ['Otro']
  };

  // O95 Conmutación de etapas: Anexo 1 (Notificación inmediata) vs Anexo 2 (Investigación epidemiológica)
  function actualizarEtapaFichaO95() {
    var cie10 = obtenerCie10Actual();
    var esO95 = (cie10 === 'O95');

    var o95FechasWrap = document.getElementById('notificacionFechasO95Wrap');
    if (o95FechasWrap) {
      o95FechasWrap.hidden = !esO95;
      o95FechasWrap.style.display = esO95 ? '' : 'none';
    }

    // Ocultar Sexo cuando es O95 (Celular/Nacionalidad/Localidad/Etnia/
    // Gestante/Tutor ya se manejan por nucleo_omitidos, ver mas arriba)
    document.querySelectorAll('.o95-hide').forEach(function(el) {
      el.hidden = esO95;
      el.style.display = esO95 ? 'none' : '';
    });
    actualizarEtniaOtra(false);

    // "N.° de historia clínica" ya no es .o95-elem: se muestra/oculta con
    // nucleo_incluidos (ver más arriba), no con un toggle hardcodeado a O95.

    if (!esO95) {
      // Para enfermedades generales: mostrar etnia general, ocultar grupo/pueblo O95
      document.querySelectorAll('.o95-anexo-2-section, .o95-anexo-2-elem').forEach(function(sec) {
        sec.hidden = true;
        sec.style.display = 'none';
      });
      return;
    }

    // Para O95:
    var radioAnexo2 = document.querySelector('input.o95-tipo-ficha-radio[value="ANEXO_2"]');
    var esAnexo2 = radioAnexo2 && radioAnexo2.checked;

    document.querySelectorAll('.o95-anexo-2-section, .o95-anexo-2-elem').forEach(function(sec) {
      if (sec.id !== 'campoIdiomaOtraO95' && sec.id !== 'campoSeguroOtroO95' && sec.id !== 'campoCategoriaEessO95' && sec.id !== 'campoFechaHoraIngresoO95') {
        sec.hidden = !esAnexo2;
        sec.style.display = esAnexo2 ? '' : 'none';
      }
    });

    actualizarPuebloEtnicoO95();
    actualizarOtrosCamposO95();
    actualizarDatosFallecimientoO95();
    actualizarReferenciaO95();
    actualizarAntecedentesPatologicosObstetricosO95();
    actualizarAtencionPrenatalO95();
    actualizarComplicacionesO95();
    actualizarHospitalizacionesO95();
    actualizarPartoAbortoO95();
    actualizarEntornoSocialO95();
    actualizarDatosComunitariosO95();

    if (typeof renumerarSeccionesSiguientes === 'function') {
      renumerarSeccionesSiguientes();
    }
  }

  document.addEventListener('change', function(e) {
    if (e.target && e.target.classList && e.target.classList.contains('o95-tipo-ficha-radio')) {
      actualizarEtapaFichaO95();
    }
  });

  actualizarEtapaFichaO95();

  function normalizarClaveGrupo(val) {
    if (!val) return '';
    return val.toString().trim().toUpperCase()
      .replace(/Á/g, 'A').replace(/É/g, 'E').replace(/Í/g, 'I').replace(/Ó/g, 'O').replace(/Ú/g, 'U')
      .replace(/\s+/g, '_');
  }

  // Compartida por O95 (#o95GrupoEtnicoSel -> #o95PuebloEtnicoSel) y B05
  // (#etniaSel del núcleo -> #b05PuebloEtnicoSel). Mismo contrato: arranca
  // el <select> destino vacío, lo repuebla según MAPA_GRUPO_ETNICO, e
  // intenta preseleccionar el valor ya guardado (vía data-valor-actual en
  // la primera pasada, o el .value actual en cambios posteriores).
  function actualizarCascadaEtnica(grupoSelId, puebloSelId) {
    var grupoSel = document.getElementById(grupoSelId);
    var puebloSel = document.getElementById(puebloSelId);
    if (!grupoSel || !puebloSel) return;

    var grupoRaw = grupoSel.value || '';
    var grupoNorm = normalizarClaveGrupo(grupoRaw);
    var valorPrevio = puebloSel.getAttribute('data-valor-actual') || puebloSel.value || '';

    puebloSel.innerHTML = '<option value="">Seleccionar…</option>';

    var opciones = MAPA_GRUPO_ETNICO[grupoRaw] || MAPA_GRUPO_ETNICO[grupoNorm] || null;

    if (opciones && opciones.length > 0) {
      // 2026-07-30: la condición original de autoselección de opción
      // única era "!valorPrevio" -- si el grupo anterior también tenía
      // una sola opción distinta (ej. Mestizo="No aplica" ->
      // Afrodescendiente="Afroperuano"), valorPrevio quedaba con el
      // valor del grupo VIEJO (no vacío) y bloqueaba la autoselección
      // del nuevo, aunque ese valor viejo no exista en la lista nueva.
      // Ahora depende de si valorPrevio de verdad coincidió con alguna
      // opción real de ESTE grupo, no de si había cualquier valor previo.
      var seleccionoAlgo = false;
      opciones.forEach(function(opt) {
        var el = document.createElement('option');
        el.value = opt;
        el.textContent = opt;
        if (opt === valorPrevio) {
          el.selected = true;
          seleccionoAlgo = true;
        }
        puebloSel.appendChild(el);
      });
      if (opciones.length === 1 && !seleccionoAlgo) {
        puebloSel.value = opciones[0];
      }
    }

    if (window.SelectorBusqueda) {
      window.SelectorBusqueda.actualizar(puebloSel);
    }
  }

  function actualizarPuebloEtnicoO95() {
    actualizarCascadaEtnica('o95GrupoEtnicoSel', 'o95PuebloEtnicoSel');
  }

  function actualizarPuebloEtnicoB05() {
    actualizarCascadaEtnica('etniaSel', 'b05PuebloEtnicoSel');
  }

  document.addEventListener('change', function(e) {
    if (e.target && (e.target.id === 'o95GrupoEtnicoSel' || e.target.name === campoPorClave('o95_grupo_etnico'))) {
      puebloSelAttrReset('o95PuebloEtnicoSel');
      actualizarPuebloEtnicoO95();
    }
    if (e.target && (e.target.id === 'etniaSel' || e.target.name === 'etnia')) {
      puebloSelAttrReset('b05PuebloEtnicoSel');
      actualizarPuebloEtnicoB05();
    }
  });

  function puebloSelAttrReset(puebloSelId) {
    var puebloSel = document.getElementById(puebloSelId);
    if (puebloSel) puebloSel.removeAttribute('data-valor-actual');
  }

  function actualizarOtrosCamposO95() {
    var radioAnexo2 = document.querySelector('input.o95-tipo-ficha-radio[value="ANEXO_2"]');
    var esAnexo2 = radioAnexo2 && radioAnexo2.checked;

    var selIdioma = document.getElementById('o95IdiomaSel');
    var wrapIdiomaOtra = document.getElementById('campoIdiomaOtraO95');
    if (wrapIdiomaOtra) {
      var valInd = selIdioma ? selIdioma.value : '';
      var esOtra = esAnexo2 && (valInd === 'OTRA' || valInd === 'Otra');
      wrapIdiomaOtra.hidden = !esOtra;
      wrapIdiomaOtra.style.display = esOtra ? '' : 'none';
    }

    var selSeguro = document.getElementById('o95TipoSeguroSel');
    var wrapSeguroOtro = document.getElementById('campoSeguroOtroO95');
    if (wrapSeguroOtro) {
      var valSeg = selSeguro ? selSeguro.value : '';
      var esOtroS = esAnexo2 && (valSeg === 'OTROS' || valSeg === 'Otros');
      wrapSeguroOtro.hidden = !esOtroS;
      wrapSeguroOtro.style.display = esOtroS ? '' : 'none';
    }
  }

  function calcularFechaHoraIngresoO95() {
    var fechaFall = document.querySelector('input[name="' + campoPorClave('o95_fecha_de_fallecimiento') + '"]');
    var horaFall = document.querySelector('input[name="' + campoPorClave('o95_hora_de_fallecimiento') + '"]');
    var diasInput = document.querySelector('input[name="' + campoPorClave('o95_permanencia_dias') + '"]');
    var horasInput = document.querySelector('input[name="' + campoPorClave('o95_permanencia_horas') + '"]');
    var minsInput = document.querySelector('input[name="' + campoPorClave('o95_permanencia_minutos') + '"]');
    var inputIngreso = document.getElementById('o95FechaHoraIngresoInput');

    if (!fechaFall || !fechaFall.value || !inputIngreso) return;

    var strFecha = fechaFall.value;
    var strHora = (horaFall && horaFall.value) ? horaFall.value : '00:00';

    var dtFall = new Date(strFecha + 'T' + strHora + ':00');
    if (isNaN(dtFall.getTime())) return;

    var dias = parseInt(diasInput ? diasInput.value : '0', 10) || 0;
    var horas = parseInt(horasInput ? horasInput.value : '0', 10) || 0;
    var mins = parseInt(minsInput ? minsInput.value : '0', 10) || 0;

    var totalMins = (dias * 24 * 60) + (horas * 60) + mins;
    if (totalMins <= 0) return;

    var dtIngreso = new Date(dtFall.getTime() - (totalMins * 60 * 1000));

    var yyyy = dtIngreso.getFullYear();
    var mm = String(dtIngreso.getMonth() + 1).padStart(2, '0');
    var dd = String(dtIngreso.getDate()).padStart(2, '0');
    var hh = String(dtIngreso.getHours()).padStart(2, '0');
    var mi = String(dtIngreso.getMinutes()).padStart(2, '0');

    inputIngreso.value = yyyy + '-' + mm + '-' + dd + 'T' + hh + ':' + mi;
  }

  function actualizarDatosFallecimientoO95() {
    var radioAnexo2 = document.querySelector('input.o95-tipo-ficha-radio[value="ANEXO_2"]');
    var esAnexo2 = radioAnexo2 && radioAnexo2.checked;

    var selMomento = document.getElementById('o95MomentoFallecimientoSel');
    var wrapPuerperio = document.getElementById('campoFasePuerperioO95');
    if (selMomento && wrapPuerperio) {
      var esPuerperio = (selMomento.value === 'Puerperio' || selMomento.value === 'PUERPERIO');
      wrapPuerperio.hidden = !esPuerperio;
      wrapPuerperio.style.display = esPuerperio ? '' : 'none';
    }

    var chkEG = document.getElementById('o95EdadGestacionalDesconocidaChk');
    var inputEG = document.getElementById('o95EdadGestacionalInput');
    if (chkEG && inputEG) {
      inputEG.disabled = chkEG.checked;
      if (chkEG.checked) inputEG.value = '';
    }

    var radioLugar = document.querySelector('input[name="' + campoPorClave('o95_lugar_del_fallecimiento') + '"]:checked');
    var valLugar = radioLugar ? radioLugar.value : 'Establecimiento de salud';

    var wrapEess = document.getElementById('bloqueEessFallecimientoO95');
    var wrapOtro = document.getElementById('bloqueEspecificarOtroLugar');
    var wrapTrayecto = document.getElementById('bloqueTrayectoFallecimiento');
    var wrapUbigeoFall = document.getElementById('bloqueUbigeoFallecimientoO95');

    if (wrapEess) {
      var esEess = (valLugar === 'Establecimiento de salud');
      wrapEess.hidden = !esEess;
      wrapEess.style.display = esEess ? '' : 'none';
    }
    // "Especificar lugar" (Otro) y "Especificar trayecto" son el mismo campo:
    // solo el input del bloque visible queda habilitado y viaja en el POST.
    if (wrapOtro) {
      var esOtro = (valLugar === 'Otro');
      wrapOtro.hidden = !esOtro;
      wrapOtro.style.display = esOtro ? '' : 'none';
      wrapOtro.querySelectorAll('input').forEach(function (el) { el.disabled = !esOtro; });
    }
    if (wrapTrayecto) {
      var esTrayecto = (valLugar === 'Trayecto');
      wrapTrayecto.hidden = !esTrayecto;
      wrapTrayecto.style.display = esTrayecto ? '' : 'none';
      wrapTrayecto.querySelectorAll('input').forEach(function (el) { el.disabled = !esTrayecto; });
    }

    var selTipoEess = document.getElementById('o95TipoEessSel');
    var valTipoEess = selTipoEess ? selTipoEess.value : 'EESS Sanidad FFAA/PNP';

    var subSanidad = document.getElementById('subBloqueSanidadPnp');
    var subOtroEess = document.getElementById('subBloqueOtroEess');
    if (selTipoEess) {
      var esSanidad = (valTipoEess === 'EESS Sanidad FFAA/PNP' || valTipoEess === 'SANIDAD_PNP');
      if (subSanidad) {
        subSanidad.hidden = !esSanidad;
        subSanidad.style.display = esSanidad ? '' : 'none';
      }
      if (subOtroEess) {
        subOtroEess.hidden = esSanidad;
        subOtroEess.style.display = !esSanidad ? '' : 'none';
      }
    }

    // Ubigeo del fallecimiento sólo aparecerá cuando se seleccione MINSA, EsSalud, Privado u Otro.
    if (wrapUbigeoFall) {
      var mostrarUbigeo = (valLugar === 'Otro') || (valLugar === 'Establecimiento de salud' && (valTipoEess !== 'EESS Sanidad FFAA/PNP' && valTipoEess !== 'SANIDAD_PNP'));
      wrapUbigeoFall.hidden = !mostrarUbigeo;
      wrapUbigeoFall.style.display = mostrarUbigeo ? '' : 'none';
      if (mostrarUbigeo) {
        if (typeof inicializarUbigeo === 'function') {
          inicializarUbigeo('o95-fallecimiento-ubigeo');
        }
        if (window.SelectorBusqueda) {
          var sDep = document.getElementById('o95-fallecimiento-ubigeo-departamento');
          var sProv = document.getElementById('o95-fallecimiento-ubigeo-provincia');
          var sDist = document.getElementById('o95-fallecimiento-ubigeo-distrito');
          if (sDep) window.SelectorBusqueda.actualizar(sDep);
          if (sProv) window.SelectorBusqueda.actualizar(sProv);
          if (sDist) window.SelectorBusqueda.actualizar(sDist);
        }
      }
    }

    // Anexo 2 especificos de Fallecimiento
    var wrapCategoria = document.getElementById('campoCategoriaEessO95');
    var wrapIngreso = document.getElementById('campoFechaHoraIngresoO95');
    var wrapResponsable = document.getElementById('campoResponsableAtencionO95');

    if (wrapCategoria) {
      var esCat = esAnexo2 && (valLugar === 'Establecimiento de salud') && (valTipoEess !== 'EESS Sanidad FFAA/PNP' && valTipoEess !== 'SANIDAD_PNP');
      wrapCategoria.hidden = !esCat;
      wrapCategoria.style.display = esCat ? '' : 'none';
    }

    if (wrapIngreso) {
      var esIng = esAnexo2 && (valLugar === 'Establecimiento de salud');
      wrapIngreso.hidden = !esIng;
      wrapIngreso.style.display = esIng ? '' : 'none';
    }

    if (wrapResponsable) {
      wrapResponsable.hidden = !esAnexo2;
      wrapResponsable.style.display = esAnexo2 ? '' : 'none';
    }

    sincronizarIpessPnpUbigeoO95();
    calcularFechaHoraIngresoO95();
  }

  function sincronizarIpessPnpUbigeoO95() {
    var selIpress = document.getElementById('o95IpressPnpSel');
    var inputHiddenDep = document.getElementById('o95-fallecimiento-ubigeo-dep-hidden');
    var inputHiddenProv = document.getElementById('o95-fallecimiento-ubigeo-prov-hidden');
    var selDist = document.getElementById('o95-fallecimiento-ubigeo-distrito');

    if (!selIpress) return;

    var opt = selIpress.options[selIpress.selectedIndex];
    var depId = opt ? opt.getAttribute('data-dep-id') : '';
    var provId = opt ? opt.getAttribute('data-prov-id') : '';
    var distId = opt ? opt.getAttribute('data-dist-id') : '';

    var selTipoEess = document.getElementById('o95TipoEessSel');
    var radioLugar = document.querySelector('input[name="' + campoPorClave('o95_lugar_del_fallecimiento') + '"]:checked');
    var valLugar = radioLugar ? radioLugar.value : '';
    var esSanidadPnp = (valLugar === 'Establecimiento de salud' && selTipoEess && (selTipoEess.value === 'EESS Sanidad FFAA/PNP' || selTipoEess.value === 'SANIDAD_PNP') && selIpress.value !== '');

    if (esSanidadPnp && depId) {
      if (inputHiddenDep) inputHiddenDep.value = depId;
      if (inputHiddenProv) inputHiddenProv.value = provId;
      if (selDist && distId) {
        if (!Array.from(selDist.options).some(function(o) { return o.value == distId; })) {
          var el = document.createElement('option');
          el.value = distId;
          el.textContent = distId;
          selDist.appendChild(el);
        }
        selDist.value = distId;
      }
    }
  }

  document.addEventListener('change', function(e) {
    if (!e.target) return;
    if (e.target.id === 'o95IdiomaSel' || e.target.name === campoPorClave('o95_idioma') || e.target.id === 'o95TipoSeguroSel' || e.target.name === campoPorClave('o95_tipo_de_seguro')) {
      actualizarOtrosCamposO95();
    }
    if (e.target.id === 'o95MomentoFallecimientoSel' ||
        e.target.id === 'o95EdadGestacionalDesconocidaChk' ||
        e.target.name === campoPorClave('o95_lugar_del_fallecimiento') ||
        e.target.id === 'o95TipoEessSel' ||
        e.target.id === 'o95IpressPnpSel' ||
        e.target.name === campoPorClave('o95_fecha_de_fallecimiento') ||
        e.target.name === campoPorClave('o95_hora_de_fallecimiento')) {
      actualizarDatosFallecimientoO95();
    }
    if (e.target.id === 'o95ReferidaSel' || e.target.name === campoPorClave('o95_referida')) {
      actualizarReferenciaO95();
    }
    if (e.target.id === 'o95-fallecimiento-ubigeo-departamento') {
      var hiddenDep = document.getElementById('o95-fallecimiento-ubigeo-dep-hidden');
      if (hiddenDep) hiddenDep.value = e.target.value;
    }
    if (e.target.id === 'o95-fallecimiento-ubigeo-provincia') {
      var hiddenProv = document.getElementById('o95-fallecimiento-ubigeo-prov-hidden');
      if (hiddenProv) hiddenProv.value = e.target.value;
    }
    if (e.target.id === 'o95-referencia-ubigeo-departamento') {
      var hiddenDepR = document.getElementById('o95-referencia-ubigeo-dep-hidden');
      if (hiddenDepR) hiddenDepR.value = e.target.value;
    }
    if (e.target.id === 'o95-referencia-ubigeo-provincia') {
      var hiddenProvR = document.getElementById('o95-referencia-ubigeo-prov-hidden');
      if (hiddenProvR) hiddenProvR.value = e.target.value;
    }
  });

  document.addEventListener('input', function(e) {
    if (!e.target) return;
    if (e.target.name === campoPorClave('o95_permanencia_dias') || e.target.name === campoPorClave('o95_permanencia_horas') || e.target.name === campoPorClave('o95_permanencia_minutos')) {
      calcularFechaHoraIngresoO95();
    }
  });

  function actualizarReferenciaO95() {
    var selReferida = document.getElementById('o95ReferidaSel');
    var wrapAnexo1 = document.getElementById('bloqueReferenciaAnexo1O95');
    var wrapAnexo2 = document.getElementById('bloqueReferenciaAnexo2O95');

    if (!selReferida) return;

    var valRef = (selReferida.value || '').toUpperCase().trim();
    var esSi = (valRef === 'SI' || valRef === '1');

    var radioAnexo2 = document.querySelector('input.o95-tipo-ficha-radio[value="ANEXO_2"]');
    var esAnexo2 = radioAnexo2 && radioAnexo2.checked;

    if (wrapAnexo1) {
      wrapAnexo1.hidden = !esSi;
      wrapAnexo1.style.display = esSi ? '' : 'none';
      if (esSi) {
        if (typeof inicializarUbigeo === 'function') {
          inicializarUbigeo('o95-referencia-ubigeo');
        }
        if (window.SelectorBusqueda) {
          var sDep = document.getElementById('o95-referencia-ubigeo-departamento');
          var sProv = document.getElementById('o95-referencia-ubigeo-provincia');
          var sDist = document.getElementById('o95-referencia-ubigeo-distrito');
          if (sDep) window.SelectorBusqueda.actualizar(sDep);
          if (sProv) window.SelectorBusqueda.actualizar(sProv);
          if (sDist) window.SelectorBusqueda.actualizar(sDist);
        }
      }
    }

    if (wrapAnexo2) {
      var mostrarAnexo2Ref = (esSi && esAnexo2);
      wrapAnexo2.hidden = !mostrarAnexo2Ref;
      wrapAnexo2.style.display = mostrarAnexo2Ref ? '' : 'none';
    }

    var selRespOrig = document.getElementById('o95RespOrigenSel');
    var wrapRespOrigOtro = document.getElementById('bloqueRespOrigenOtroO95');
    if (wrapRespOrigOtro && selRespOrig) {
      var valRO = (selRespOrig.value || '').toUpperCase().trim();
      var esRespOtro = (valRO === 'OTRO');
      wrapRespOrigOtro.hidden = !esRespOtro;
      wrapRespOrigOtro.style.display = esRespOtro ? '' : 'none';
    }

    calcularTiempoDemoraO95();
  }

  function calcularTiempoDemoraO95() {
    var inFechaIng = document.getElementById('o95FechaIngOrigenInput');
    var inHoraIng  = document.getElementById('o95HoraIngOrigenInput');
    var inFechaEgr = document.getElementById('o95FechaEgrOrigenInput');
    var inHoraEgr  = document.getElementById('o95HoraEgrOrigenInput');

    var inDemoraDias  = document.getElementById('o95DemoraDiasInput');
    var inDemoraHoras = document.getElementById('o95DemoraHorasInput');

    if (!inFechaIng || !inFechaEgr) return;

    var vIng = inFechaIng.value;
    var vEgr = inFechaEgr.value;

    // 1. Establecer límites min/max recíprocos entre fecha de ingreso y egreso
    if (vIng) {
      inFechaEgr.min = vIng;
    } else {
      inFechaEgr.removeAttribute('min');
    }

    if (vEgr) {
      inFechaIng.max = vEgr;
    }

    // 2. Validar inconsistencia donde egreso < ingreso
    if (vIng && vEgr) {
      var hIng = (inHoraIng && inHoraIng.value) ? inHoraIng.value : '00:00';
      var hEgr = (inHoraEgr && inHoraEgr.value) ? inHoraEgr.value : '00:00';

      var dtIng = new Date(vIng + 'T' + hIng);
      var dtEgr = new Date(vEgr + 'T' + hEgr);

      if (dtEgr < dtIng) {
        // Si el egreso es menor que el ingreso, se resetea la fecha de egreso para mantener consistencia
        inFechaEgr.value = '';
        if (inDemoraDias) inDemoraDias.value = 0;
        if (inDemoraHoras) inDemoraHoras.value = 0;
        return;
      }

      // 3. Calcular diferencia en milisegundos y desglosar días y horas transcurridas
      var diffMs = dtEgr.getTime() - dtIng.getTime();
      if (!isNaN(diffMs) && diffMs >= 0) {
        var totalMinutos = Math.floor(diffMs / (1000 * 60));
        var totalHoras   = Math.floor(totalMinutos / 60);
        var dias  = Math.floor(totalHoras / 24);
        var horas = totalHoras % 24;

        if (inDemoraDias) inDemoraDias.value = dias;
        if (inDemoraHoras) inDemoraHoras.value = horas;
      }
    }
  }

  // O95 (2026-10-16): su clasificación propia ya no se copia a un chip
  // genérico: el chip no se pinta (nucleo_omitidos) y el servidor calcula
  // caso.clasificacion con reglas_campos "clasificar".

  function actualizarCausasDefuncionO95() {
    var selGen = document.getElementById('o95CausaGenericaSel');
    var wrapOtra = document.getElementById('bloqueCausaGenericaOtraO95');
    if (selGen && wrapOtra) {
      var valGen = (selGen.value || '').toUpperCase().trim();
      var esOtra = (valGen === 'OTRA' || valGen === 'OTRA CAUSA');

      wrapOtra.hidden = !esOtra;
      wrapOtra.style.display = esOtra ? '' : 'none';
    }
  }

  function actualizarAntecedentesPatologicosObstetricosO95() {
    var container = document.getElementById('bloqueAntecedentesPatologicosObstetricosO95');
    if (!container) return;

    // --- A. ANTECEDENTES PATOLÓGICOS (Reglas 1, 2, 3) ---
    var patChks = Array.from(container.querySelectorAll('.o95PatologiaChk'));
    var chkNinguno = patChks.find(function(c) { return c.value === 'NINGUNO' || c.getAttribute('data-codigo') === 'NINGUNO'; });
    var chkDesconocido = patChks.find(function(c) { return c.value === 'DESCONOCIDO' || c.getAttribute('data-codigo') === 'DESCONOCIDO'; });
    var chkPatOtra = patChks.find(function(c) { return c.value === 'OTRA' || c.getAttribute('data-codigo') === 'OTRA'; });
    var wrapPatOtra = document.getElementById('bloquePatologiaOtraO95');

    if (chkNinguno && chkNinguno.checked) {
      patChks.forEach(function(c) {
        if (c !== chkNinguno) {
          c.checked = false;
          c.disabled = true;
        }
      });
    } else if (chkDesconocido && chkDesconocido.checked) {
      patChks.forEach(function(c) {
        if (c !== chkDesconocido) {
          c.checked = false;
          c.disabled = true;
        }
      });
    } else {
      patChks.forEach(function(c) {
        c.disabled = false;
      });
    }

    if (wrapPatOtra && chkPatOtra) {
      wrapPatOtra.hidden = !chkPatOtra.checked;
      wrapPatOtra.style.display = chkPatOtra.checked ? '' : 'none';
    }

    // --- B & C. ANTECEDENTES GINECO OBSTÉTRICOS (Reglas 4, 5, 6, 7, 8) ---
    var inpGest = document.getElementById('o95GestacionesInput');
    var inpPartos = document.getElementById('o95PartosInput');
    var inpCesareas = document.getElementById('o95CesareasInput');
    var inpAbortos = document.getElementById('o95AbortosInput');
    var inpNacVivos = document.getElementById('o95NacVivosInput');
    var inpNacMuertos = document.getElementById('o95NacMuertosInput');
    var inpHijosViven = document.getElementById('o95HijosVivenInput');
    var inpInterAnios = document.getElementById('o95IntergenesicoAniosInput');
    var inpInterMeses = document.getElementById('o95IntergenesicoMesesInput');
    var blockIntergenesico = document.getElementById('o95IntergenesicoBlock');
    var alertGineco = document.getElementById('o95GinecoValidacionAlerta');

    if (inpGest) {
      var nGest = parseInt(inpGest.value, 10);
      if (isNaN(nGest) || nGest < 0) nGest = 0;

      if (nGest === 0) {
        // Regla 4: Gestaciones = 0 -> todos 0 y bloqueados
        [inpPartos, inpCesareas, inpAbortos, inpNacVivos, inpNacMuertos, inpHijosViven].forEach(function(inp) {
          if (inp) {
            inp.value = 0;
            inp.disabled = true;
          }
        });
        if (inpInterAnios) inpInterAnios.value = 0;
        if (inpInterMeses) inpInterMeses.value = 0;
        if (blockIntergenesico) {
          blockIntergenesico.hidden = true;
          blockIntergenesico.style.display = 'none';
        }
      } else if (nGest === 1) {
        // Regla 5: Gestaciones = 1 -> Habilitar partos, cesareas, etc., Periodo intergenesico oculto
        [inpPartos, inpCesareas, inpAbortos, inpNacVivos, inpNacMuertos, inpHijosViven].forEach(function(inp) {
          if (inp) inp.disabled = false;
        });
        if (inpInterAnios) inpInterAnios.value = 0;
        if (inpInterMeses) inpInterMeses.value = 0;
        if (blockIntergenesico) {
          blockIntergenesico.hidden = true;
          blockIntergenesico.style.display = 'none';
        }
      } else {
        // Regla 6: Gestaciones >= 2 -> Habilitar todos y mostrar Periodo intergenesico
        [inpPartos, inpCesareas, inpAbortos, inpNacVivos, inpNacMuertos, inpHijosViven].forEach(function(inp) {
          if (inp) inp.disabled = false;
        });
        if (blockIntergenesico) {
          blockIntergenesico.hidden = false;
          blockIntergenesico.style.display = 'flex';
        }
      }

      // Validaciones C: 4 Condiciones Duras
      var nPartos = parseInt(inpPartos ? inpPartos.value : 0, 10) || 0;
      var nCesareas = parseInt(inpCesareas ? inpCesareas.value : 0, 10) || 0;
      var nAbortos = parseInt(inpAbortos ? inpAbortos.value : 0, 10) || 0;
      var nNacVivos = parseInt(inpNacVivos ? inpNacVivos.value : 0, 10) || 0;
      var nNacMuertos = parseInt(inpNacMuertos ? inpNacMuertos.value : 0, 10) || 0;
      var nHijosViven = parseInt(inpHijosViven ? inpHijosViven.value : 0, 10) || 0;

      var msgs = [];
      if (nPartos > nGest) {
        msgs.push('⚠ El N.° de partos (' + nPartos + ') no puede superar el N.° de gestaciones previas (' + nGest + ').');
      }
      if (nAbortos > nGest) {
        msgs.push('⚠ El N.° de abortos (' + nAbortos + ') no puede superar el N.° de gestaciones previas (' + nGest + ').');
      }
      if (nCesareas > nPartos) {
        msgs.push('⚠ El N.° de cesáreas (' + nCesareas + ') no puede ser mayor que el N.° de partos (' + nPartos + ').');
      }
      if (nHijosViven > nNacVivos) {
        msgs.push('⚠ El N.° de hijos que viven (' + nHijosViven + ') no puede superar el N.° de nacidos vivos (' + nNacVivos + ').');
      }

      if (alertGineco) {
        if (msgs.length > 0) {
          alertGineco.innerHTML = msgs.join('<br>');
          alertGineco.style.display = 'block';
        } else {
          alertGineco.style.display = 'none';
          alertGineco.innerHTML = '';
        }
      }
    }

    // --- D. USO DE MÉTODO ANTICONCEPTIVO (Reglas 10, 11, 12) ---
    var metChks = Array.from(container.querySelectorAll('.o95MetodoChk'));
    var chkNoUso = metChks.find(function(c) { return c.value === 'NO_USO' || c.getAttribute('data-codigo') === 'NO_USO'; });
    var chkMetDesconocido = metChks.find(function(c) { return c.value === 'DESCONOCIDO' || c.getAttribute('data-codigo') === 'DESCONOCIDO'; });
    var chkMetOtro = metChks.find(function(c) { return c.value === 'OTRO' || c.getAttribute('data-codigo') === 'OTRO'; });
    var wrapMetOtro = document.getElementById('bloqueMetodoAnticonceptivoOtroO95');

    if (chkNoUso && chkNoUso.checked) {
      metChks.forEach(function(c) {
        if (c !== chkNoUso) {
          c.checked = false;
          c.disabled = true;
        }
      });
    } else if (chkMetDesconocido && chkMetDesconocido.checked) {
      metChks.forEach(function(c) {
        if (c !== chkMetDesconocido) {
          c.checked = false;
          c.disabled = true;
        }
      });
    } else {
      metChks.forEach(function(c) {
        c.disabled = false;
      });
    }

    if (wrapMetOtro && chkMetOtro) {
      wrapMetOtro.hidden = !chkMetOtro.checked;
      wrapMetOtro.style.display = chkMetOtro.checked ? '' : 'none';
    }
  }

  document.addEventListener('change', function(e) {
    if (!e.target) return;
    if (e.target.id === 'o95CausaGenericaSel' || e.target.name === campoPorClave('o95_causa_generica')) {
      actualizarCausasDefuncionO95();
    }
    if (e.target.classList.contains('o95PatologiaChk') ||
        e.target.classList.contains('o95MetodoChk') ||
        e.target.id === 'o95GestacionesInput' ||
        e.target.id === 'o95PartosInput' ||
        e.target.id === 'o95CesareasInput' ||
        e.target.id === 'o95AbortosInput' ||
        e.target.id === 'o95NacVivosInput' ||
        e.target.id === 'o95NacMuertosInput' ||
        e.target.id === 'o95HijosVivenInput') {
      actualizarAntecedentesPatologicosObstetricosO95();
    }
  });

  document.addEventListener('input', function(e) {
    if (!e.target) return;
    if (e.target.id === 'o95GestacionesInput' ||
        e.target.id === 'o95PartosInput' ||
        e.target.id === 'o95CesareasInput' ||
        e.target.id === 'o95AbortosInput' ||
        e.target.id === 'o95NacVivosInput' ||
        e.target.id === 'o95NacMuertosInput' ||
        e.target.id === 'o95HijosVivenInput') {
      actualizarAntecedentesPatologicosObstetricosO95();
    }
  });

  // Sanitización de entradas numéricas: bloqueo de 'e'/'E' (notación
  // científica) siempre, y además '.'/','/'+'/'-' para los que son
  // enteros. `.permite-decimales` (ítem Z.3, PENDIENTES.md) antes se
  // saltaba el bloqueo entero -- nunca se había ejercitado porque
  // ningún campo usaba esa clase todavía: un <input type="number"> deja
  // pasar 'e' de por sí (el navegador ya rechaza '+'/','/'-' mal puestos
  // solo, pero no la notación científica), así que un campo "decimal"
  // sin este bloqueo seguía aceptando algo como "38e52" para una
  // temperatura.
  document.addEventListener('keydown', function(e) {
    if (!e.target) return;
    var isNumInput = (e.target.type === 'number' || e.target.getAttribute('inputmode') === 'numeric' || e.target.classList.contains('solo-enteros'));
    var isDecimalAllowed = e.target.classList.contains('permite-decimales');
    var prohibidos = isDecimalAllowed ? ['e', 'E'] : ['e', 'E', '.', ',', '+', '-'];

    if (isNumInput && prohibidos.includes(e.key)) {
      e.preventDefault();
    }
  });

  document.addEventListener('input', function(e) {
    if (!e.target) return;
    var isNumInput = (e.target.type === 'number' || e.target.getAttribute('inputmode') === 'numeric' || e.target.classList.contains('solo-enteros'));
    var isDecimalAllowed = e.target.classList.contains('permite-decimales');

    if (!isNumInput) return;
    if (isDecimalAllowed) {
      if (/[eE]/.test(e.target.value)) {
        e.target.value = e.target.value.replace(/[eE]/g, '');
      }
    } else if (/[eE\.\,\+\-]/.test(e.target.value)) {
      e.target.value = e.target.value.replace(/[^0-9]/g, '');
    }
  });

  function actualizarAtencionPrenatalO95() {
    var container = document.getElementById('bloqueAtencionPrenatalO95');
    if (!container) return;

    // 1. ¿Recibió APN?
    var rApnSi = document.getElementById('o95RecibioApnSi');
    var wrapApnDetalles = document.getElementById('bloqueApnDetallesO95');
    if (wrapApnDetalles) {
      var esApnSi = (rApnSi && rApnSi.checked);
      wrapApnDetalles.hidden = !esApnSi;
      wrapApnDetalles.style.display = esApnSi ? '' : 'none';
    }

    // Responsable = Otro
    var selResp = document.getElementById('o95ResponsableApnSel');
    var wrapRespOtro = document.getElementById('bloqueResponsableApnOtroO95');
    if (wrapRespOtro && selResp) {
      var valR = (selResp.value || '').toUpperCase().trim();
      var esRespOtro = (valR === 'OTRO');
      wrapRespOtro.hidden = !esRespOtro;
      wrapRespOtro.style.display = esRespOtro ? '' : 'none';
    }

    // 2. ¿Visitas domiciliarias?
    var rVisitasSi = document.getElementById('o95VisitasDomSi');
    var wrapVisitasDetalles = document.getElementById('bloqueVisitasDomDetallesO95');
    if (wrapVisitasDetalles) {
      var esVisitasSi = (rVisitasSi && rVisitasSi.checked);
      wrapVisitasDetalles.hidden = !esVisitasSi;
      wrapVisitasDetalles.style.display = esVisitasSi ? '' : 'none';
    }
  }

  function actualizarComplicacionesO95() {
    var container = document.getElementById('bloqueComplicacionesO95');
    if (!container) return;

    // 1. ¿Tuvo complicaciones? (Reglas 1, 2, 3)
    var rTuvoSi = document.getElementById('o95TuvoCompSi');
    var wrapGrupos = document.getElementById('bloqueGruposComplicacionesO95');
    if (wrapGrupos) {
      var esTuvoSi = (rTuvoSi && rTuvoSi.checked);
      wrapGrupos.hidden = !esTuvoSi;
      wrapGrupos.style.display = esTuvoSi ? '' : 'none';
    }

    // 2. Grupo 1: Complicaciones del embarazo
    var chksEmb = Array.from(container.querySelectorAll('.o95CompEmbChk'));
    var chkNingunaEmb = chksEmb.find(function(c) { return c.value === 'NINGUNA' || c.getAttribute('data-codigo') === 'NINGUNA'; });
    var chkOtroEmb = chksEmb.find(function(c) { return c.value === 'OTRO' || c.getAttribute('data-codigo') === 'OTRO'; });
    var wrapOtroEmb = document.getElementById('bloqueCompEmbOtroO95');

    if (chkNingunaEmb && chkNingunaEmb.checked) {
      chksEmb.forEach(function(c) {
        if (c !== chkNingunaEmb) {
          c.checked = false;
          c.disabled = true;
        }
      });
    } else {
      chksEmb.forEach(function(c) { c.disabled = false; });
    }
    if (wrapOtroEmb && chkOtroEmb) {
      wrapOtroEmb.hidden = !chkOtroEmb.checked;
      wrapOtroEmb.style.display = chkOtroEmb.checked ? '' : 'none';
    }

    // 3. Grupo 2: Complicaciones del parto
    var chksPart = Array.from(container.querySelectorAll('.o95CompPartChk'));
    var chkNingunaPart = chksPart.find(function(c) { return c.value === 'NINGUNA' || c.getAttribute('data-codigo') === 'NINGUNA'; });
    var chkOtroPart = chksPart.find(function(c) { return c.value === 'OTRO' || c.getAttribute('data-codigo') === 'OTRO'; });
    var wrapOtroPart = document.getElementById('bloqueCompPartOtroO95');

    if (chkNingunaPart && chkNingunaPart.checked) {
      chksPart.forEach(function(c) {
        if (c !== chkNingunaPart) {
          c.checked = false;
          c.disabled = true;
        }
      });
    } else {
      chksPart.forEach(function(c) { c.disabled = false; });
    }
    if (wrapOtroPart && chkOtroPart) {
      wrapOtroPart.hidden = !chkOtroPart.checked;
      wrapOtroPart.style.display = chkOtroPart.checked ? '' : 'none';
    }

    // 4. Grupo 3: Complicaciones del puerperio
    var chksPuer = Array.from(container.querySelectorAll('.o95CompPuerChk'));
    var chkNingunaPuer = chksPuer.find(function(c) { return c.value === 'NINGUNA' || c.getAttribute('data-codigo') === 'NINGUNA'; });
    var chkOtroPuer = chksPuer.find(function(c) { return c.value === 'OTRO' || c.getAttribute('data-codigo') === 'OTRO'; });
    var wrapOtroPuer = document.getElementById('bloqueCompPuerOtroO95');

    if (chkNingunaPuer && chkNingunaPuer.checked) {
      chksPuer.forEach(function(c) {
        if (c !== chkNingunaPuer) {
          c.checked = false;
          c.disabled = true;
        }
      });
    } else {
      chksPuer.forEach(function(c) { c.disabled = false; });
    }
    if (wrapOtroPuer && chkOtroPuer) {
      wrapOtroPuer.hidden = !chkOtroPuer.checked;
      wrapOtroPuer.style.display = chkOtroPuer.checked ? '' : 'none';
    }
  }

  function actualizarHospitalizacionesO95() {
    var container = document.getElementById('bloqueHospitalizacionesO95');
    if (!container) return;

    var rHospSi = document.getElementById('o95HospGestSi');
    var wrapCuantasHosp = document.getElementById('bloqueCuantasHospO95');
    if (wrapCuantasHosp) {
      var esHospSi = (rHospSi && rHospSi.checked);
      wrapCuantasHosp.hidden = !esHospSi;
      wrapCuantasHosp.style.display = esHospSi ? '' : 'none';
    }
  }

  function actualizarPartoAbortoO95() {
    var container = document.getElementById('bloquePartoAbortoO95');
    if (!container) return;

    // 6. Mejora del sistema: Si Momento del fallecimiento = EMBARAZO -> Establecer Tipo de parto = NO_APLICA, Fecha = No aplica
    var selMomento = document.getElementById('o95MomentoFallecimientoSel') || document.querySelector('[name="' + campoPorClave('o95_momento_del_fallecimiento') + '"]');
    var valMomento = selMomento ? (selMomento.value || '').toUpperCase().trim() : '';

    var chkDescon = document.getElementById('o95FechaPartoDesconChk');
    var chkNA = document.getElementById('o95FechaPartoNoAplicaChk');
    var inFecha = document.getElementById('o95FechaPartoInput');

    var selLugar = document.getElementById('o95LugarPartoSel');
    var wrapEess = document.getElementById('bloqueLugarPartoEessO95');
    var wrapLugarOtro = document.getElementById('bloqueLugarPartoOtroO95');

    var selTipo = document.getElementById('o95TipoPartoSel');
    var selResp = document.getElementById('o95RespPartoSel');
    var wrapRespOtro = document.getElementById('bloqueRespPartoOtroO95');

    var rNecroSi = document.getElementById('o95NecropsiaSi');
    var wrapCausaNecro = document.getElementById('bloqueNecropsiaCausaO95');

    if (valMomento === 'EMBARAZO' || valMomento === 'DURANTE EL EMBARAZO') {
      if (chkNA && !chkNA.disabled && !chkNA.checked && (!inFecha || !inFecha.value)) {
        chkNA.checked = true;
        if (chkDescon) chkDescon.checked = false;
      }
      if (selTipo && (!selTipo.value || selTipo.value === 'VAGINAL' || selTipo.value === 'CESAREA')) {
        selTipo.value = 'NO_APLICA';
      }
      if (selLugar && (!selLugar.value || selLugar.value === 'DOMICILIO' || selLugar.value === 'EESS')) {
        selLugar.value = 'NO_APLICA';
      }
    }

    // 1. Fecha de parto o aborto (Desconocida / No aplica)
    if (inFecha) {
      var deshabilitarFecha = (chkDescon && chkDescon.checked) || (chkNA && chkNA.checked);
      inFecha.disabled = deshabilitarFecha;
      if (deshabilitarFecha) {
        inFecha.value = '';
      }
    }

    // 2. Lugar del parto o aborto
    if (selLugar) {
      var vLugar = (selLugar.value || '').toUpperCase().trim();
      var esEess = (vLugar === 'EESS' || vLugar === 'EN EESS');
      var esLugarOtro = (vLugar === 'OTRO');

      if (wrapEess) {
        wrapEess.hidden = !esEess;
        wrapEess.style.display = esEess ? '' : 'none';
      }
      if (wrapLugarOtro) {
        wrapLugarOtro.hidden = !esLugarOtro;
        wrapLugarOtro.style.display = esLugarOtro ? '' : 'none';
      }
    }

    // 4. Responsable de la atención
    if (selResp) {
      var vResp = (selResp.value || '').toUpperCase().trim();
      var esRespOtro = (vResp === 'OTRO');
      if (wrapRespOtro) {
        wrapRespOtro.hidden = !esRespOtro;
        wrapRespOtro.style.display = esRespOtro ? '' : 'none';
      }
    }

    // 5. Necropsia
    if (wrapCausaNecro) {
      var esNecroSi = (rNecroSi && rNecroSi.checked);
      wrapCausaNecro.hidden = !esNecroSi;
      wrapCausaNecro.style.display = esNecroSi ? '' : 'none';
    }
  }

  function actualizarEntornoSocialO95() {
    var container = document.getElementById('bloqueEntornoSocialO95');
    if (!container) return;

    // 1. Identificaron signos de peligro
    var rIdentSi = document.getElementById('o95IdentSignosSi');
    var wrapIdent = document.getElementById('bloqueIdentificaronSignosO95');
    var selPersIdent = document.getElementById('o95PersonaIdentificoSel');
    var wrapPersIdentOtro = document.getElementById('bloquePersonaIdentificoOtroO95');

    var esIdentSi = (rIdentSi && rIdentSi.checked);
    if (wrapIdent) {
      wrapIdent.hidden = !esIdentSi;
      wrapIdent.style.display = esIdentSi ? '' : 'none';
    }
    if (wrapPersIdentOtro && selPersIdent) {
      var vPI = (selPersIdent.value || '').toUpperCase().trim();
      var esPIOtro = (vPI === 'OTRO');
      wrapPersIdentOtro.hidden = !esPIOtro;
      wrapPersIdentOtro.style.display = esPIOtro ? '' : 'none';
    }

    // 2. Buscaron ayuda
    var rAyudaSi = document.getElementById('o95BuscaronAyudaSi');
    var wrapAyuda = document.getElementById('bloqueBuscaronAyudaO95');
    var selDecis = document.getElementById('o95DecisionBuscarAyudaSel');
    var wrapDecisOtro = document.getElementById('bloqueDecisionBuscarAyudaOtroO95');

    var esAyudaSi = (rAyudaSi && rAyudaSi.checked);
    if (wrapAyuda) {
      wrapAyuda.hidden = !esAyudaSi;
      wrapAyuda.style.display = esAyudaSi ? '' : 'none';
    }
    if (wrapDecisOtro && selDecis) {
      var vDec = (selDecis.value || '').toUpperCase().trim();
      var esDecOtro = (vDec === 'OTRO');
      wrapDecisOtro.hidden = !esDecOtro;
      wrapDecisOtro.style.display = esDecOtro ? '' : 'none';
    }

    // 3. Dificultad con acceso
    var rAccesoSi = document.getElementById('o95DificultadAccesoSi');
    var wrapAcceso = document.getElementById('bloqueDificultadAccesoO95');
    var wrapAccesoOtro = document.getElementById('bloqueDificultadAccesoOtroO95');
    var chksAcceso = Array.from(container.querySelectorAll('.o95DifAccesoChk'));
    var chkAccesoOtro = chksAcceso.find(function(c) { return c.value === 'OTRO' || c.getAttribute('data-codigo') === 'OTRO'; });

    var esAccesoSi = (rAccesoSi && rAccesoSi.checked);
    if (wrapAcceso) {
      wrapAcceso.hidden = !esAccesoSi;
      wrapAcceso.style.display = esAccesoSi ? '' : 'none';
    }
    if (wrapAccesoOtro && chkAccesoOtro) {
      var esAccOtro = chkAccesoOtro.checked;
      wrapAccesoOtro.hidden = !esAccOtro;
      wrapAccesoOtro.style.display = esAccOtro ? '' : 'none';
    }

    // 4. Dificultad con atencion
    var rAtencSi = document.getElementById('o95DificultadAtencionSi');
    var wrapAtenc = document.getElementById('bloqueDificultadAtencionO95');
    var wrapAtencOtro = document.getElementById('bloqueDificultadAtencionOtroO95');
    var chksAtenc = Array.from(container.querySelectorAll('.o95DifAtencChk'));
    var chkAtencOtro = chksAtenc.find(function(c) { return c.value === 'OTRO' || c.getAttribute('data-codigo') === 'OTRO'; });

    var esAtencSi = (rAtencSi && rAtencSi.checked);
    if (wrapAtenc) {
      wrapAtenc.hidden = !esAtencSi;
      wrapAtenc.style.display = esAtencSi ? '' : 'none';
    }
    if (wrapAtencOtro && chkAtencOtro) {
      var esAtOtro = chkAtencOtro.checked;
      wrapAtencOtro.hidden = !esAtOtro;
      wrapAtencOtro.style.display = esAtOtro ? '' : 'none';
    }

    // 5. Persona que brindo informacion
    var selPersInfo = document.getElementById('o95PersonaBrindoInfoSel');
    var wrapPersInfoOtro = document.getElementById('bloquePersonaBrindoInfoOtroO95');
    if (wrapPersInfoOtro && selPersInfo) {
      var vInfo = (selPersInfo.value || '').toUpperCase().trim();
      var esInfoOtro = (vInfo === 'OTRO');
      wrapPersInfoOtro.hidden = !esInfoOtro;
      wrapPersInfoOtro.style.display = esInfoOtro ? '' : 'none';
    }

    // Validar limites de minutos (0-59)
    ['o95TiempoBuscarAyudaMinutosInput', 'o95TiempoLlegarEessMinutosInput', 'o95TiempoHastaAtendidaMinutosInput'].forEach(function(id) {
      var elem = document.getElementById(id);
      if (elem && elem.value !== '') {
        var v = parseInt(elem.value, 10);
        if (isNaN(v) || v < 0) elem.value = 0;
        else if (v > 59) elem.value = 59;
      }
    });
  }

  function actualizarDatosComunitariosO95() {
    var container = document.getElementById('bloqueDatosComunitariosO95');
    if (!container) return;

    var chkEnable = document.getElementById('o95HabilitarDatosComunitariosChk');
    var wrapContenido = document.getElementById('bloqueContenidoComunitarioO95');

    // 0. Autodetectar si Lugar de fallecimiento es extrainstitucional
    // Antes: 'campo_14300' es v99_aseguradora (otra ficha, ver MAPA_IDS_CAMPOS.md),
    // nunca calzaba con nada del DOM -- esta autodeteccion nunca se disparaba.
    // "Lugar del fallecimiento" son radios (o95-lugar-radio), no un <select>:
    // hace falta :checked para leer el que el usuario realmente marco, si no
    // siempre devuelve el primer radio del DOM sin importar cual esta activo.
    var selLugarDef = document.getElementById('o95LugarFallecimientoSel') || document.querySelector('[name="' + campoPorClave('o95_lugar_del_fallecimiento') + '"]:checked');
    if (selLugarDef) {
      var vLugarDef = (selLugarDef.value || '').toUpperCase().trim();
      if (vLugarDef === 'DOMICILIO' || vLugarDef === 'TRAYECTO' || vLugarDef === 'OTRO') {
        if (chkEnable && !chkEnable.checked && !chkEnable.dataset.userToggled) {
          chkEnable.checked = true;
        }
      }
    }

    var esHabilitado = (chkEnable && chkEnable.checked);
    if (wrapContenido) {
      wrapContenido.hidden = !esHabilitado;
      wrapContenido.style.display = esHabilitado ? '' : 'none';
    }

    // 1. Sintomatologia
    var chksSintom = Array.from(container.querySelectorAll('.o95SintomChk'));
    var chkSintomOtro = chksSintom.find(function(c) { return c.value === 'OTRO' || c.getAttribute('data-codigo') === 'OTRO'; });
    var wrapSintomOtro = document.getElementById('bloqueSintomatologiaOtroO95');
    if (wrapSintomOtro && chkSintomOtro) {
      var esSOtro = chkSintomOtro.checked;
      wrapSintomOtro.hidden = !esSOtro;
      wrapSintomOtro.style.display = esSOtro ? '' : 'none';
    }

    // 2. Maniobras durante el parto
    var chksManPart = Array.from(container.querySelectorAll('.o95ManPartChk'));
    var chkManPartNoUso = chksManPart.find(function(c) { return c.value === 'NO_SE_USO' || c.getAttribute('data-codigo') === 'NO_SE_USO'; });
    var chkManPartOtro  = chksManPart.find(function(c) { return c.value === 'OTRO' || c.getAttribute('data-codigo') === 'OTRO'; });
    var wrapManPartOtro = document.getElementById('bloqueManiobrasPartoOtroO95');

    if (chkManPartNoUso && chkManPartNoUso.checked) {
      chksManPart.forEach(function(c) {
        if (c !== chkManPartNoUso) {
          c.checked = false;
          c.disabled = true;
        }
      });
      if (wrapManPartOtro) {
        wrapManPartOtro.hidden = true;
        wrapManPartOtro.style.display = 'none';
      }
    } else {
      chksManPart.forEach(function(c) { c.disabled = false; });
      if (wrapManPartOtro && chkManPartOtro) {
        var esMPOtro = chkManPartOtro.checked;
        wrapManPartOtro.hidden = !esMPOtro;
        wrapManPartOtro.style.display = esMPOtro ? '' : 'none';
      }
    }

    // 3. Maniobras para retirar placenta
    var chksManPlac = Array.from(container.querySelectorAll('.o95ManPlacChk'));
    var chkManPlacNoUso = chksManPlac.find(function(c) { return c.value === 'NO_SE_USO' || c.getAttribute('data-codigo') === 'NO_SE_USO'; });
    var chkManPlacOtro  = chksManPlac.find(function(c) { return c.value === 'OTRO' || c.getAttribute('data-codigo') === 'OTRO'; });
    var wrapManPlacOtro = document.getElementById('bloqueManiobrasPlacentaOtroO95');

    if (chkManPlacNoUso && chkManPlacNoUso.checked) {
      chksManPlac.forEach(function(c) {
        if (c !== chkManPlacNoUso) {
          c.checked = false;
          c.disabled = true;
        }
      });
      if (wrapManPlacOtro) {
        wrapManPlacOtro.hidden = true;
        wrapManPlacOtro.style.display = 'none';
      }
    } else {
      chksManPlac.forEach(function(c) { c.disabled = false; });
      if (wrapManPlacOtro && chkManPlacOtro) {
        var esMPlOtro = chkManPlacOtro.checked;
        wrapManPlacOtro.hidden = !esMPlOtro;
        wrapManPlacOtro.style.display = esMPlOtro ? '' : 'none';
      }
    }

    // Validar limites de minutos (0-59)
    var inMinDom = document.getElementById('o95TiempoDomicilioEessMinutosInput');
    if (inMinDom && inMinDom.value !== '') {
      var vM = parseInt(inMinDom.value, 10);
      if (isNaN(vM) || vM < 0) inMinDom.value = 0;
      else if (vM > 59) inMinDom.value = 59;
    }
  }

  function actualizarInvestigadorProfesion() {
    var selProf = document.getElementById('investigadorProfesionSel');
    var wrapOtra = document.getElementById('bloqueInvestigadorProfesionOtra');
    if (!selProf || !wrapOtra) return;

    var valP = (selProf.value || '').trim();
    var esOtro = (valP === 'Otro');

    wrapOtra.hidden = !esOtro;
    wrapOtra.style.display = esOtro ? '' : 'none';
  }

  document.addEventListener('click', function(e) {
    var btn = e.target.closest('.demora-help-btn');
    document.querySelectorAll('.demora-row').forEach(function(r) { r.classList.remove('has-active-tooltip'); });
    if (btn) {
      var wasActive = btn.classList.contains('active');
      document.querySelectorAll('.demora-help-btn.active').forEach(function(b) { b.classList.remove('active'); });
      if (!wasActive) {
        btn.classList.add('active');
        var row = btn.closest('.demora-row');
        if (row) row.classList.add('has-active-tooltip');
      }
    } else {
      document.querySelectorAll('.demora-help-btn.active').forEach(function(b) { b.classList.remove('active'); });
    }
  });

  document.addEventListener('change', function(e) {
    if (!e.target) return;
    if (e.target.name === campoPorClave('b26_en_las_ultimas_2_a_4_semanas_estuvo_en_contacto_con') || e.target.name === campoPorClave('b26_tuvo_contacto_con_gestante') || e.target.classList.contains('radio-contacto-caso-b26') || e.target.classList.contains('radio-contacto-gestante-b26')) {
      actualizarLugarInfeccionB26();
    }
    if (e.target.name === campoPorClave('b01_en_las_ultimas_2_a_3_semanas_estuvo_en_contacto_con') || e.target.name === campoPorClave('b01_tuvo_contacto_con_gestante') || e.target.classList.contains('radio-contacto-caso-b01') || e.target.classList.contains('radio-contacto-gestante-b01')) {
      actualizarLugarInfeccionB01();
    }
    if (e.target.name === campoPorClave('b26_presento_inflamacion_de_glandulas_parotidas') || e.target.name === campoPorClave('b26_hospitalizacion') || e.target.name === campoPorClave('b26_condicion_de_egreso') ||
        e.target.classList.contains('chk-complicacion-b26') || e.target.classList.contains('radio-parotidas-b26') ||
        e.target.classList.contains('radio-hospitalizacion-b26') || e.target.classList.contains('radio-egreso-b26')) {
      actualizarCuadroClinicoB26();
    }
    if (e.target.name === campoPorClave('b26_vacunacion_spr') || e.target.classList.contains('radio-vacuna-spr-b26')) {
      actualizarVacunacionB26();
    }
    if (e.target.classList.contains('sel-lugar-tipo-b26')) {
      var row = e.target.closest('.row-lugar-b26');
      if (row) {
        var inpNombre = row.querySelector('.inp-lugar-nombre-b26');
        if (inpNombre) {
          var esCasa = (e.target.value === 'CASA');
          inpNombre.disabled = esCasa;
          inpNombre.placeholder = esCasa ? '— No aplica —' : 'Nombre del lugar…';
          if (esCasa) inpNombre.value = '';
        }
      }
    }
    // A37.0 "Contactos por lugar": a diferencia de B26, acá "Casa" deshabilita
    // TANTO Nombre del lugar COMO Dirección (esa dirección ya se captura en
    // "Datos personales"; una casa tampoco tiene "nombre propio") -- el resto
    // de opciones (incluida "Otro") habilita ambos, así "Otro" siempre deja
    // "Nombre del lugar" disponible para especificar el lugar nuevo.
    if (e.target.classList.contains('sel-lugar-tipo-a370')) {
      var rowA370 = e.target.closest('.row-lugar-a370');
      if (rowA370) {
        var esCasaA370 = (e.target.value === 'CASA');
        var inpNombreA370 = rowA370.querySelector('.inp-lugar-nombre-a370');
        var inpDireccionA370 = rowA370.querySelector('.inp-lugar-direccion-a370');
        if (inpNombreA370) {
          inpNombreA370.disabled = esCasaA370;
          inpNombreA370.placeholder = esCasaA370 ? '— No aplica —' : 'Nombre del lugar…';
          if (esCasaA370) inpNombreA370.value = '';
        }
        if (inpDireccionA370) {
          inpDireccionA370.disabled = esCasaA370;
          inpDireccionA370.placeholder = esCasaA370 ? '— No aplica —' : 'Dirección del lugar…';
          if (esCasaA370) inpDireccionA370.value = '';
        }
      }
    }
    // B01 "Contactos por lugar": mismo criterio que A37.0 (no el de B26) --
    // "Casa" deshabilita Nombre del lugar Y Dirección.
    if (e.target.classList.contains('sel-lugar-tipo-b01')) {
      var rowB01 = e.target.closest('.row-lugar-b01');
      if (rowB01) {
        var esCasaB01 = (e.target.value === 'CASA');
        var inpNombreB01 = rowB01.querySelector('.inp-lugar-nombre-b01');
        var inpDireccionB01 = rowB01.querySelector('.inp-lugar-direccion-b01');
        if (inpNombreB01) {
          inpNombreB01.disabled = esCasaB01;
          inpNombreB01.placeholder = esCasaB01 ? '— No aplica —' : 'Nombre del lugar…';
          if (esCasaB01) inpNombreB01.value = '';
        }
        if (inpDireccionB01) {
          inpDireccionB01.disabled = esCasaB01;
          inpDireccionB01.placeholder = esCasaB01 ? '— No aplica —' : 'Dirección del lugar…';
          if (esCasaB01) inpDireccionB01.value = '';
        }
      }
    }
    if (e.target.name === 'sexo' || e.target.id === 'sexo' || e.target.name === 'gestante' || e.target.id === 'gestanteSel') {
      actualizarGestante();
    }
    if (e.target.name === 'etnia' || e.target.id === 'etniaSel') {
      actualizarEtniaOtra(true);
    }
    if (e.target.id === 'investigadorProfesionSel') {
      actualizarInvestigadorProfesion();
    }
    if (e.target.id === 'o95HabilitarDatosComunitariosChk') {
      e.target.dataset.userToggled = 'true';
      actualizarDatosComunitariosO95();
    }
    if (e.target.classList.contains('o95SintomChk') ||
        e.target.classList.contains('o95ManPartChk') ||
        e.target.classList.contains('o95ManPlacChk') ||
        e.target.name === campoPorClave('o95_lugar_del_fallecimiento')) {
      actualizarDatosComunitariosO95();
    }
    if (e.target.name === campoPorClave('o95_identificaron_signos_de_peligro') ||
        e.target.id === 'o95PersonaIdentificoSel' ||
        e.target.name === campoPorClave('o95_buscaron_ayuda') ||
        e.target.id === 'o95DecisionBuscarAyudaSel' ||
        e.target.name === campoPorClave('o95_hubo_dificultad_con_el_acceso_a_servicios_de_salud') ||
        e.target.classList.contains('o95DifAccesoChk') ||
        e.target.name === campoPorClave('o95_tuvo_dificultades_para_ser_atendida_en_el_ee_ss') ||
        e.target.classList.contains('o95DifAtencChk') ||
        e.target.id === 'o95PersonaBrindoInfoSel') {
      actualizarEntornoSocialO95();
    }
    if (e.target.id === 'o95FechaPartoDesconChk') {
      var cNA = document.getElementById('o95FechaPartoNoAplicaChk');
      if (e.target.checked && cNA) cNA.checked = false;
      actualizarPartoAbortoO95();
    }
    if (e.target.id === 'o95FechaPartoNoAplicaChk') {
      var cD = document.getElementById('o95FechaPartoDesconChk');
      if (e.target.checked && cD) cD.checked = false;
      actualizarPartoAbortoO95();
    }
    if (e.target.id === 'o95LugarPartoSel' ||
        e.target.id === 'o95TipoPartoSel' ||
        e.target.id === 'o95RespPartoSel' ||
        e.target.name === campoPorClave('o95_necropsia') ||
        e.target.name === campoPorClave('o95_momento_del_fallecimiento')) {
      actualizarPartoAbortoO95();
    }
    if (e.target.id === 'o95ReferidaSel' ||
        e.target.name === campoPorClave('o95_referida') ||
        e.target.id === 'o95RespOrigenSel' ||
        e.target.name === campoPorClave('o95_responsable_atencion_eess_origen') ||
        e.target.id === 'o95FechaIngOrigenInput' ||
        e.target.id === 'o95HoraIngOrigenInput' ||
        e.target.id === 'o95FechaEgrOrigenInput' ||
        e.target.id === 'o95HoraEgrOrigenInput') {
      actualizarReferenciaO95();
    }
    if (e.target.name === campoPorClave('o95_hospitalizaciones_en_la_gestacion_puerperio')) {
      actualizarHospitalizacionesO95();
    }
    if (e.target.name === campoPorClave('o95_recibio_apn') ||
        e.target.name === campoPorClave('o95_se_realizaron_visitas_domiciliarias') ||
        e.target.id === 'o95ResponsableApnSel' ||
        e.target.name === campoPorClave('o95_responsable_de_la_apn')) {
      actualizarAtencionPrenatalO95();
    }
    if (e.target.name === campoPorClave('o95_tuvo_complicaciones') ||
        e.target.classList.contains('o95CompEmbChk') ||
        e.target.classList.contains('o95CompPartChk') ||
        e.target.classList.contains('o95CompPuerChk')) {
      actualizarComplicacionesO95();
    }
  });

  document.addEventListener('input', function(e) {
    if (!e.target) return;
    if (e.target.id === 'o95TiempoDomicilioEessMinutosInput') {
      actualizarDatosComunitariosO95();
    }
    if (e.target.id === 'o95TiempoBuscarAyudaMinutosInput' ||
        e.target.id === 'o95TiempoLlegarEessMinutosInput' ||
        e.target.id === 'o95TiempoHastaAtendidaMinutosInput') {
      actualizarEntornoSocialO95();
    }
    if (e.target.id === 'o95FechaIngOrigenInput' ||
        e.target.id === 'o95HoraIngOrigenInput' ||
        e.target.id === 'o95FechaEgrOrigenInput' ||
        e.target.id === 'o95HoraEgrOrigenInput') {
      actualizarReferenciaO95();
    }
  });

  actualizarPuebloEtnicoO95();
  actualizarPuebloEtnicoB05();
  actualizarOtrosCamposO95();
  actualizarDatosFallecimientoO95();
  actualizarReferenciaO95();
  actualizarCausasDefuncionO95();
  actualizarAntecedentesPatologicosObstetricosO95();
  actualizarAtencionPrenatalO95();
  actualizarComplicacionesO95();
  actualizarHospitalizacionesO95();
  actualizarPartoAbortoO95();
  actualizarEntornoSocialO95();
  actualizarDatosComunitariosO95();
  actualizarInvestigadorProfesion();

  // B05 (2026-10-16): su clasificación propia ya no se copia a un chip
  // genérico: el chip no se pinta (nucleo_omitidos) y el servidor calcula
  // caso.clasificacion con reglas_campos "clasificar".

  // B05 Cálculos automáticos para Sección VIII (Investigación epidemiológica)
  function calcularTotalesB05() {
    // 1. Total casas = Casas abiertas + Casas cerradas + Casas abandonadas
    var inputAbiertas = document.querySelector('[name="' + campoPorClave('b05_casas_abiertas') + '"]');
    var inputCerradas = document.querySelector('[name="' + campoPorClave('b05_casas_cerradas') + '"]');
    var inputAbandonadas = document.querySelector('[name="' + campoPorClave('b05_casas_abandonadas') + '"]');
    var inputTotalCasas = document.querySelector('[name="' + campoPorClave('b05_total_de_casas') + '"]');

    if (inputTotalCasas && (inputAbiertas || inputCerradas || inputAbandonadas)) {
      var abiertas = parseInt(inputAbiertas ? inputAbiertas.value : 0, 10) || 0;
      var cerradas = parseInt(inputCerradas ? inputCerradas.value : 0, 10) || 0;
      var abandonadas = parseInt(inputAbandonadas ? inputAbandonadas.value : 0, 10) || 0;

      var tieneCasas = (inputAbiertas && inputAbiertas.value !== '') || (inputCerradas && inputCerradas.value !== '') || (inputAbandonadas && inputAbandonadas.value !== '');
      if (tieneCasas) {
        inputTotalCasas.value = abiertas + cerradas + abandonadas;
        inputTotalCasas.readOnly = true;
      } else {
        inputTotalCasas.readOnly = false;
      }
    }

    // 2. Total VAC = (<1 año) + (1-4 años) + (5-14 años) + (>15 años)
    var inputVacMenor1 = document.querySelector('[name="' + campoPorClave('b05_numero_de_vacunados_en_bloqueo_1_ano') + '"]');
    var inputVac14 = document.querySelector('[name="' + campoPorClave('b05_numero_de_vacunados_en_bloqueo_1_4_anos') + '"]');
    var inputVac514 = document.querySelector('[name="' + campoPorClave('b05_numero_de_vacunados_en_bloqueo_5_14_anos') + '"]');
    var inputVacMayor15 = document.querySelector('[name="' + campoPorClave('b05_numero_de_vacunados_en_bloqueo_15_anos') + '"]');
    var inputTotalVac = document.querySelector('[name="' + campoPorClave('b05_numero_de_vacunados_en_el_bloqueo') + '"]');

    if (inputTotalVac && (inputVacMenor1 || inputVac14 || inputVac514 || inputVacMayor15)) {
      var vMenor1 = parseInt(inputVacMenor1 ? inputVacMenor1.value : 0, 10) || 0;
      var v14 = parseInt(inputVac14 ? inputVac14.value : 0, 10) || 0;
      var v514 = parseInt(inputVac514 ? inputVac514.value : 0, 10) || 0;
      var vMayor15 = parseInt(inputVacMayor15 ? inputVacMayor15.value : 0, 10) || 0;

      var tieneVac = (inputVacMenor1 && inputVacMenor1.value !== '') || (inputVac14 && inputVac14.value !== '') || (inputVac514 && inputVac514.value !== '') || (inputVacMayor15 && inputVacMayor15.value !== '');
      if (tieneVac) {
        inputTotalVac.value = vMenor1 + v14 + v514 + vMayor15;
        inputTotalVac.readOnly = true;
      } else {
        inputTotalVac.readOnly = false;
      }
    }
  }

  document.addEventListener('input', function(e) {
    if (e.target && (e.target.id === 'fechaInicioSintomasB26' || e.target.id === 'fechaHospitalizacionB26')) {
      actualizarCuadroClinicoB26();
    }
    if (e.target && e.target.type === 'number' && e.target.classList.contains('inp-dias-pos-b26')) {
      var valPos = parseInt(e.target.value, 10);
      if (isNaN(valPos) || valPos < 1) {
        e.target.value = (e.target.value === '' ? '' : '1');
      }
    }
    if (e.target && e.target.type === 'number' && (e.target.classList.contains('inp-lugar-sanos-b26') || e.target.classList.contains('inp-lugar-enfermos-b26'))) {
      var val = parseInt(e.target.value, 10);
      if (isNaN(val) || val < 0) {
        e.target.value = (e.target.value === '' ? '' : '0');
      }
    }
    if (e.target && e.target.name && (
      e.target.name === campoPorClave('b05_casas_abiertas') || e.target.name === campoPorClave('b05_casas_cerradas') || e.target.name === campoPorClave('b05_casas_abandonadas') ||
      e.target.name === campoPorClave('b05_numero_de_vacunados_en_bloqueo_1_ano') || e.target.name === campoPorClave('b05_numero_de_vacunados_en_bloqueo_1_4_anos') || e.target.name === campoPorClave('b05_numero_de_vacunados_en_bloqueo_5_14_anos') || e.target.name === campoPorClave('b05_numero_de_vacunados_en_bloqueo_15_anos')
    )) {
      calcularTotalesB05();
    }
  });

  document.addEventListener('change', function(e) {
    if (e.target && e.target.name && (
      e.target.name === campoPorClave('b05_casas_abiertas') || e.target.name === campoPorClave('b05_casas_cerradas') || e.target.name === campoPorClave('b05_casas_abandonadas') ||
      e.target.name === campoPorClave('b05_numero_de_vacunados_en_bloqueo_1_ano') || e.target.name === campoPorClave('b05_numero_de_vacunados_en_bloqueo_1_4_anos') || e.target.name === campoPorClave('b05_numero_de_vacunados_en_bloqueo_5_14_anos') || e.target.name === campoPorClave('b05_numero_de_vacunados_en_bloqueo_15_anos')
    )) {
      calcularTotalesB05();
    }
  });

  calcularTotalesB05();

  // Edad calculada (Entrada F, híbrido 2026-08-27): mismo criterio que
  // edadConUnidadDesdeFecha() en ayudantes.php -- unidad más gruesa entre
  // las que declaró la ficha (data-unidades-edad) con valor > 0; si todas
  // dan 0, la más gruesa disponible con su valor real. Es solo vista previa:
  // el servidor recalcula igual al guardar, así que un desfase aquí nunca
  // corrompe el dato guardado.
  function diferenciaCalendario(fechaNacIso, fechaRefIso) {
    var nac = new Date(fechaNacIso + 'T00:00:00');
    var ref = new Date(fechaRefIso + 'T00:00:00');
    if (isNaN(nac.getTime()) || isNaN(ref.getTime()) || ref < nac) return null;

    var anios = ref.getFullYear() - nac.getFullYear();
    var meses = ref.getMonth() - nac.getMonth();
    var dias = ref.getDate() - nac.getDate();
    if (dias < 0) {
      meses -= 1;
      var ultimoDiaMesAnterior = new Date(ref.getFullYear(), ref.getMonth(), 0).getDate();
      dias += ultimoDiaMesAnterior;
    }
    if (meses < 0) {
      anios -= 1;
      meses += 12;
    }
    var msPorDia = 24 * 60 * 60 * 1000;
    var diasTotales = Math.round((ref.getTime() - nac.getTime()) / msPorDia);
    return { anios: anios, mesesTotales: anios * 12 + meses, diasTotales: diasTotales };
  }

  function actualizarEdadCalculada() {
    var bloque = document.querySelector('[data-edad-unidad-bloque]');
    if (!bloque) return;
    var inputEdad = document.getElementById('edadValorInput');
    var selectUnidad = document.getElementById('edadUnidadSelect');
    var hint = document.getElementById('edadCalculadaHint');
    var inputFechaNac = document.querySelector('input[name="fecha_nac"]');
    var inputFechaNotif = document.querySelector('input[name="fecha_notif"]');
    if (!inputEdad || !selectUnidad || !inputFechaNac) return;

    var fechaNac = inputFechaNac.value;
    if (!fechaNac) {
      inputEdad.disabled = false;
      selectUnidad.disabled = false;
      if (window.SelectorBusqueda) window.SelectorBusqueda.actualizar(selectUnidad);
      if (hint) hint.textContent = 'Sin fecha de nacimiento, escríbala a mano (obligatoria).';
      return;
    }

    var unidadesPermitidas = [];
    try {
      unidadesPermitidas = JSON.parse(bloque.getAttribute('data-unidades-edad') || '[]');
    } catch (e) {
      unidadesPermitidas = [];
    }
    var fechaRef = (inputFechaNotif && inputFechaNotif.value) ? inputFechaNotif.value : new Date().toISOString().slice(0, 10);
    var diff = diferenciaCalendario(fechaNac, fechaRef);
    if (!diff) return;

    var valoresPorUnidad = { ANIOS: diff.anios, MESES: diff.mesesTotales, SEMANAS: Math.floor(diff.diasTotales / 7), DIAS: diff.diasTotales };
    var orden = ['ANIOS', 'MESES', 'SEMANAS', 'DIAS'];
    var disponibles = orden.filter(function(u) { return unidadesPermitidas.indexOf(u) !== -1; });
    if (!disponibles.length) return;

    var elegida = disponibles.find(function(u) { return valoresPorUnidad[u] > 0; }) || disponibles[0];
    inputEdad.value = valoresPorUnidad[elegida];
    selectUnidad.value = elegida;
    inputEdad.disabled = true;
    selectUnidad.disabled = true;
    if (window.SelectorBusqueda) window.SelectorBusqueda.actualizar(selectUnidad);
    if (hint) hint.textContent = 'Calculada desde la fecha de nacimiento.';
  }

  document.addEventListener('input', function(e) {
    if (e.target && (e.target.name === 'fecha_nac' || e.target.name === 'fecha_notif')) {
      actualizarEdadCalculada();
    }
  });
  actualizarEdadCalculada();

  // ---------- B04X ítem 50: secuencia de aparición del exantema ----------
  // El dibujo y la tabla numerada son dos vistas del MISMO dato: los inputs
  // name="campo_<id>[fila][0]" que ya emitía matriz.php (ver
  // partials/campos/secuencia-exantema-b04x.php). El SVG no guarda nada por
  // su cuenta -- escribe en esos inputs y vuelve a pintarse desde ellos, así
  // que el servidor sigue recibiendo exactamente el mismo POST que antes.
  function inputsSecuenciaB04x(bloque) {
    return Array.prototype.slice.call(bloque.querySelectorAll('.secuencia-b04x-input'));
  }

  function repintarSecuenciaB04x(bloque) {
    var inputs = inputsSecuenciaB04x(bloque);
    var porRegion = {};
    inputs.forEach(function (input) {
      var region = input.getAttribute('data-region');
      var valor = (input.value || '').trim();
      if (region) porRegion[region] = valor;
      var fila = input.closest('.secuencia-b04x-fila');
      if (fila) fila.classList.toggle('tiene-valor', valor !== '');
    });

    bloque.querySelectorAll('[data-badge-region]').forEach(function (badge) {
      var valor = porRegion[badge.getAttribute('data-badge-region')] || '';
      var texto = badge.querySelector('text');
      if (texto) texto.textContent = valor;
      badge.hidden = (valor === '');
    });
    bloque.querySelectorAll('.body-part[data-region]').forEach(function (parte) {
      var valor = porRegion[parte.getAttribute('data-region')] || '';
      parte.classList.toggle('marcada', valor !== '');
    });
  }

  function alternarZonaSecuenciaB04x(bloque, region) {
    var inputs = inputsSecuenciaB04x(bloque);
    var objetivo = inputs.find(function (i) { return i.getAttribute('data-region') === region; });
    if (!objetivo) return;

    if ((objetivo.value || '').trim() !== '') {
      // Segunda vez sobre una zona ya numerada: la borra. No se renumeran las
      // demás a propósito -- el PDF admite huecos en la secuencia y renumerar
      // solo movería números que el investigador ya escribió a mano.
      objetivo.value = '';
    } else {
      var maximo = 0;
      inputs.forEach(function (i) {
        var n = parseInt(i.value, 10);
        if (!isNaN(n) && n > maximo) maximo = n;
      });
      objetivo.value = maximo + 1;
    }
    repintarSecuenciaB04x(bloque);
  }

  document.querySelectorAll('.secuencia-exantema-b04x').forEach(repintarSecuenciaB04x);

  document.addEventListener('click', function (e) {
    if (!e.target || !e.target.closest) return;
    var parte = e.target.closest('.secuencia-exantema-b04x .body-part[data-region]');
    if (!parte) return;
    var bloque = parte.closest('.secuencia-exantema-b04x');
    if (bloque) alternarZonaSecuenciaB04x(bloque, parte.getAttribute('data-region'));
  });

  document.addEventListener('input', function (e) {
    if (!e.target || !e.target.classList || !e.target.classList.contains('secuencia-b04x-input')) return;
    var bloque = e.target.closest('.secuencia-exantema-b04x');
    if (bloque) repintarSecuenciaB04x(bloque);
  });

  // Vacunación: "Si es 'Otro', especificar" solo con la vacuna "Otro"
  // elegida en su misma fila (2026-10-12). Delegado, así también vale para
  // las filas que se agregan después; al ocultarse se limpia su texto.
  document.addEventListener('change', function (e) {
    var select = e.target;
    if (!select || select.name !== 'vacuna_nombre[]') return;
    var fila = select.closest('.subrow');
    var campoOtro = fila && fila.querySelector('[data-vacuna-otro]');
    if (!campoOtro) return;
    var esOtro = select.value !== '' && select.value === select.getAttribute('data-codigo-otro');
    campoOtro.hidden = !esOtro;
    if (!esOtro) {
      var input = campoOtro.querySelector('input');
      if (input) input.value = '';
    }
  });

  // nucleo_ajustes.copiar_a_sujeto (V99, 2026-10-09): cuando el campo
  // declarado toma uno de sus valores ("Ubicación del lesionado" =
  // Conductor), el bloque de identidad del sujeto secundario se llena con los
  // datos del paciente -- solo si está vacío, para no pisar lo ya escrito, y
  // queda editable (el conductor de la denuncia puede ser otra persona). La
  // ficha lo declara en data-copiar-de-paciente (tablas-hijas/residencia-madre.php);
  // acá no se decide nada por CIE-10.
  function valorDelPaciente(nombre) {
    var el = document.querySelector('[name="' + nombre + '"]');
    return el && el.value ? el.value.trim() : '';
  }

  function edadDelPacienteEnAnios() {
    var fechaNac = valorDelPaciente('fecha_nac');
    if (/^\d{4}-\d{2}-\d{2}$/.test(fechaNac)) {
      var nac = new Date(fechaNac + 'T00:00:00');
      var hoy = new Date();
      var anios = hoy.getFullYear() - nac.getFullYear();
      if (hoy.getMonth() < nac.getMonth() || (hoy.getMonth() === nac.getMonth() && hoy.getDate() < nac.getDate())) anios--;
      return anios >= 0 ? String(anios) : '';
    }
    var unidad = valorDelPaciente('edad_unidad');
    return (unidad === '' || unidad === 'ANIOS') ? valorDelPaciente('edad_valor') : '';
  }

  function datosDelPacienteParaSujeto() {
    return {
      tipo_doc: valorDelPaciente('tipo_doc'),
      doc: valorDelPaciente('num_doc'),
      apellidos: [valorDelPaciente('apellido_paterno'), valorDelPaciente('apellido_materno')].filter(Boolean).join(' '),
      nombres: valorDelPaciente('nombres'),
      sexo: valorDelPaciente('sexo'),
      edad: edadDelPacienteEnAnios(),
      fecha_nacimiento: valorDelPaciente('fecha_nac'),
      nacionalidad: valorDelPaciente('nacionalidad'),
      ocupacion: valorDelPaciente('ocupacion')
    };
  }

  document.addEventListener('change', function (e) {
    if (!e.target || !e.target.name) return;
    document.querySelectorAll('[data-copiar-de-paciente]').forEach(function (bloque) {
      if (bloque.getAttribute('data-copiar-de-paciente') !== e.target.name) return;
      var valores = JSON.parse(bloque.getAttribute('data-copiar-valores') || '[]');
      if (valores.indexOf(e.target.value) === -1) return;
      var prefijo = bloque.getAttribute('data-sujeto-prefijo');
      var datos = datosDelPacienteParaSujeto();
      var controles = Object.keys(datos).map(function (col) {
        return { col: col, el: bloque.querySelector('[name="' + prefijo + '_' + col + '"]') };
      }).filter(function (c) { return c.el; });
      if (controles.some(function (c) { return c.el.value.trim() !== ''; })) return;
      controles.forEach(function (c) {
        if (datos[c.col] === '') return;
        c.el.value = datos[c.col];
        if (c.el.tagName === 'SELECT' && window.SelectorBusqueda) window.SelectorBusqueda.actualizar(c.el);
        c.el.dispatchEvent(new Event('change', { bubbles: true }));
      });
    });
  });
});




// ---------- Campos CIE-10: buscador del catálogo MINSA (2026-10-16) ----------
// Los TEXTO con "formato": "cie10" (data-cie10, partials/campos/texto.php)
// sugieren códigos activos de GET /cie10/buscar mientras se escribe, por
// código o por parte del diagnóstico. Al elegir, el campo queda con el código
// y la descripción se muestra debajo. El servidor vuelve a validar contra el
// catálogo al guardar (codigoCie10DelCatalogo()), así que escribir un código
// a mano sigue funcionando. Usa los estilos de la lista de selector-busqueda
// (.sel-list/.sel-option).
// Cotejo por sexo (2026-10-16): la lista omite los códigos que el catálogo
// reserva al otro sexo que el del paciente, y un código escrito a mano (o ya
// elegido cuando cambia el sexo) se coteja con ?codigo=: el aviso sale debajo
// del campo con el mismo texto que dará el servidor al guardar.
document.addEventListener('DOMContentLoaded', function () {
  var lista = null;
  var campoActivo = null;
  var opciones = [];
  var indiceActivo = -1;
  var temporizador = null;
  var ultimaConsulta = '';

  function crearLista() {
    lista = document.createElement('div');
    lista.className = 'sel-list';
    lista.setAttribute('role', 'listbox');
    lista.hidden = true;
    document.body.appendChild(lista);
    lista.addEventListener('mousedown', function (e) {
      var opcion = e.target.closest('.sel-option');
      if (!opcion) return;
      e.preventDefault();
      elegir(parseInt(opcion.getAttribute('data-indice'), 10));
    });
  }

  function descripcionDe(input) {
    var campo = input.closest('.field');
    return campo ? campo.querySelector('[data-cie10-descripcion]') : null;
  }

  // El último name="sexo" es el que llega al servidor (O95 manda un hidden F).
  function sexoDelPaciente() {
    var campos = document.querySelectorAll('[name="sexo"]');
    var campo = campos.length ? campos[campos.length - 1] : null;
    var valor = campo ? (campo.value || '') : '';
    return (valor === 'M' || valor === 'F') ? valor : '';
  }

  function mostrarDescripcion(input, texto, esError) {
    var desc = descripcionDe(input);
    if (!desc) return;
    desc.textContent = texto;
    desc.classList.toggle('err', !!esError);
  }

  // Registros PNP (2026-10-21): en el registro de otras enfermedades un
  // diagnóstico con ficha MINSA no se guarda; el aviso lleva a esa ficha (por
  // la ventana "Cambiar enfermedad", que pide confirmar si ya hay datos). En
  // el de febriles solo avisa: al guardar se ofrece pasarlo a la ficha.
  // Un código que se parece a una ficha (diarrea aguda y "EDA grave /
  // cólera") muestra el criterio de esa ficha y el mismo botón (2026-10-21).
  function avisoFicha(input, ficha, par) {
    var formulario = input.closest('form[data-registro-pnp]');
    var campo = input.closest('.field');
    if (!formulario || !campo) return;
    var aviso = campo.querySelector('[data-cie10-ficha]');
    var esPar = !ficha && !!par && formulario.getAttribute('data-registro-pnp') === 'otras';
    if (!ficha && !esPar) { if (aviso) aviso.remove(); return; }
    if (esPar) ficha = par;
    if (!aviso) {
      aviso = document.createElement('div');
      aviso.className = 'hint cie10-ficha';
      aviso.setAttribute('data-cie10-ficha', '');
      campo.appendChild(aviso);
    }
    aviso.textContent = '';
    var texto = document.createElement('span');
    var otras = formulario.getAttribute('data-registro-pnp') === 'otras';
    texto.textContent = esPar
      ? '¿' + ficha.criterio + '? Entonces se notifica en la ficha MINSA ' + ficha.nombre + '. '
      : 'Este diagnóstico tiene ficha MINSA: ' + ficha.nombre + '. '
        + (otras ? 'Se notifica en esa ficha.' : 'Al guardar podrás pasarlo a esa ficha.');
    aviso.classList.toggle('cie10-par', esPar);
    aviso.appendChild(texto);
    var item = document.querySelector('#modalEnfermedad .modal-item[data-id="' + ficha.id + '"]:not([data-url])');
    if (otras && item) {
      var boton = document.createElement('button');
      boton.type = 'button';
      boton.className = 'btn-enlace';
      boton.textContent = 'Ir a la ficha ' + ficha.nombre;
      boton.addEventListener('click', function () {
        var abrir = document.querySelector('[data-abrir-enfermedad]');
        if (abrir) abrir.click();
        item.click();
      });
      aviso.appendChild(boton);
    }
  }

  // El registro de otras enfermedades se titula con su diagnóstico
  // (2026-10-21): encabezado, barra compacta y título de la pestaña.
  // "Neumonía grave o enfermedad muy grave" solo con un diagnóstico de
  // neumonía (J12-J18): es una columna del consolidado de IRA.
  function campoNeumoniaGrave(codigo) {
    var mapa = document.getElementById('mapaCampos');
    var nombre = mapa ? (JSON.parse(mapa.textContent || '{}').reg_neumonia_grave || '') : '';
    var control = nombre ? document.querySelector('[name="' + nombre + '"]') : null;
    var campo = control ? control.closest('.field') : null;
    if (campo) campo.hidden = !/^J1[2-8]/.test(codigo || '');
  }

  function tituloDiagnostico(input, codigo, nombre, notificacion) {
    var formulario = input.closest('form[data-registro-pnp="otras"]');
    if (!formulario) return;
    campoNeumoniaGrave(codigo);
    var valido = !!(codigo && nombre);
    document.querySelectorAll('[data-titulo-dx]').forEach(function (el) {
      var base = document.querySelector('[data-titulo-base]');
      el.textContent = valido ? nombre : (base ? base.getAttribute('data-titulo-base') : el.textContent);
    });
    document.querySelectorAll('[data-tag-dx]').forEach(function (el) {
      el.textContent = valido ? codigo : '';
      el.hidden = !valido;
    });
    document.querySelectorAll('[data-notif-dx]').forEach(function (el) {
      var tipo = (valido && notificacion) ? notificacion : el.getAttribute('data-notif-base');
      var etiqueta = { INMEDIATA: 'Inmediata', SEMANAL: 'Semanal', MENSUAL: 'Mensual' }[tipo] || tipo;
      el.classList.toggle('inmediata', tipo === 'INMEDIATA');
      el.lastChild.textContent = el.getAttribute('data-notif-dx') === 'largo' ? 'Notificación ' + etiqueta.toLowerCase() : etiqueta;
    });
    var base = document.querySelector('[data-titulo-base]');
    if (base) document.title = 'VIGÍA SPNP · Nuevo registro · ' + (valido ? nombre : base.getAttribute('data-titulo-base'));
  }

  function cotejar(input) {
    var escrito = input.value.trim();
    if (!escrito) { mostrarDescripcion(input, '', false); avisoFicha(input, null); tituloDiagnostico(input, '', ''); return; }
    fetch('/cie10/buscar?codigo=' + encodeURIComponent(escrito) + '&sexo=' + sexoDelPaciente(), { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (datos) {
        if (!datos || input.value.trim() !== escrito) return;
        if (datos.codigo && datos.codigo !== escrito) input.value = datos.codigo;
        mostrarDescripcion(input, datos.error || datos.descripcion || '', !!datos.error);
        avisoFicha(input, datos.ficha || null, datos.par || null);
        tituloDiagnostico(input, datos.error || datos.ficha ? '' : (datos.codigo || ''), datos.nombre_pnp || '', datos.notificacion || '');
      })
      .catch(function () {});
  }

  function cerrar() {
    if (lista) lista.hidden = true;
    opciones = [];
    indiceActivo = -1;
  }

  function posicionar() {
    var r = campoActivo.closest('.control').getBoundingClientRect();
    lista.style.left = r.left + 'px';
    lista.style.top = (r.bottom + 4) + 'px';
    lista.style.width = Math.max(r.width, 360) + 'px';
  }

  function pintar() {
    lista.textContent = '';
    if (!opciones.length) {
      var vacio = document.createElement('div');
      vacio.className = 'sel-empty';
      vacio.textContent = 'Ningún código activo del catálogo coincide.';
      lista.appendChild(vacio);
    }
    opciones.forEach(function (op, i) {
      var div = document.createElement('div');
      div.className = 'sel-option' + (i === indiceActivo ? ' active' : '');
      div.setAttribute('role', 'option');
      div.setAttribute('data-indice', String(i));
      var codigo = document.createElement('b');
      codigo.className = 'mono';
      codigo.textContent = op.codigo;
      div.appendChild(codigo);
      div.appendChild(document.createTextNode(' — ' + op.descripcion));
      lista.appendChild(div);
    });
    posicionar();
    lista.hidden = false;
  }

  function elegir(i) {
    var op = opciones[i];
    if (!op || !campoActivo) return;
    campoActivo.value = op.codigo;
    mostrarDescripcion(campoActivo, op.descripcion, false);
    campoActivo.dispatchEvent(new Event('change', { bubbles: true }));
    cerrar();
  }

  // EDA e IRA (2026-11-26): el registro abierto desde un grupo del listado
  // (data-prefijos-dx="J00,J01,...") lista sus códigos con el campo vacío.
  function prefijosDelGrupo(input) {
    var formulario = input.closest('form[data-prefijos-dx]');
    return formulario ? formulario.getAttribute('data-prefijos-dx') : '';
  }

  function consultar(input) {
    var texto = input.value.trim();
    var prefijos = prefijosDelGrupo(input);
    if (texto.length < 2 && !(texto === '' && prefijos)) { cerrar(); return; }
    ultimaConsulta = texto;
    var url = texto === ''
      ? '/cie10/buscar?prefijos=' + encodeURIComponent(prefijos) + '&sexo=' + sexoDelPaciente()
      : '/cie10/buscar?q=' + encodeURIComponent(texto) + '&sexo=' + sexoDelPaciente();
    fetch(url, { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : []; })
      .then(function (datos) {
        if (input !== campoActivo || texto !== ultimaConsulta) return;
        opciones = Array.isArray(datos) ? datos : [];
        indiceActivo = opciones.length ? 0 : -1;
        if (!lista) crearLista();
        pintar();
      })
      .catch(function () { cerrar(); });
  }

  document.addEventListener('input', function (e) {
    if (!e.target || !e.target.matches || !e.target.matches('input[data-cie10]')) return;
    campoActivo = e.target;
    mostrarDescripcion(e.target, '', false);
    clearTimeout(temporizador);
    temporizador = setTimeout(function () { consultar(e.target); }, 200);
  });

  document.addEventListener('keydown', function (e) {
    if (!lista || lista.hidden || e.target !== campoActivo) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (!opciones.length) return;
      indiceActivo = (indiceActivo + (e.key === 'ArrowDown' ? 1 : -1) + opciones.length) % opciones.length;
      pintar();
    } else if (e.key === 'Enter') {
      if (indiceActivo >= 0) { e.preventDefault(); elegir(indiceActivo); }
    } else if (e.key === 'Escape') {
      cerrar();
    }
  });

  document.addEventListener('focusout', function (e) {
    if (e.target === campoActivo) setTimeout(cerrar, 120);
  });

  // Al entrar al diagnóstico vacío de un registro de EDA o IRA, la lista de
  // códigos del grupo (2026-11-26).
  document.addEventListener('focusin', function (e) {
    if (!e.target || !e.target.matches || !e.target.matches('input[data-cie10]')) return;
    if (e.target.value.trim() !== '' || !prefijosDelGrupo(e.target)) return;
    campoActivo = e.target;
    consultar(e.target);
  });

  // Escrito a mano sin elegir de la lista: se coteja al salir del campo
  // (elegir() también dispara change, y el cotejo confirma lo elegido).
  document.addEventListener('change', function (e) {
    if (!e.target || !e.target.matches) return;
    if (e.target.matches('input[data-cie10]')) {
      cotejar(e.target);
    } else if (e.target.name === 'sexo') {
      document.querySelectorAll('input[data-cie10]').forEach(cotejar);
    }
  });
  window.addEventListener('scroll', function () { if (lista && !lista.hidden && campoActivo) posicionar(); }, true);
  window.addEventListener('resize', function () { if (lista && !lista.hidden && campoActivo) posicionar(); });

  // Diagnósticos no sujetos a vigilancia (2026-12-10): el diagnóstico
  // elegido (hipertensión, obesidad) acota la lista de códigos CIE-10; un
  // código de otro diagnóstico se borra.
  var formularioSinVigilancia = document.querySelector('form[data-prefijos-grupos]');
  if (formularioSinVigilancia) {
    var prefijosGrupos = {};
    try { prefijosGrupos = JSON.parse(formularioSinVigilancia.getAttribute('data-prefijos-grupos') || '{}'); } catch (err) { prefijosGrupos = {}; }
    var mapaNov = document.getElementById('mapaCampos');
    var nombreGrupo = '';
    try { nombreGrupo = mapaNov ? (JSON.parse(mapaNov.textContent || '{}').nov_diagnostico || '') : ''; } catch (err) { nombreGrupo = ''; }
    formularioSinVigilancia.addEventListener('change', function (e) {
      if (!nombreGrupo || !e.target || e.target.name !== nombreGrupo) return;
      var prefijos = prefijosGrupos[e.target.value] || '';
      formularioSinVigilancia.setAttribute('data-prefijos-dx', prefijos);
      formularioSinVigilancia.querySelectorAll('input[data-cie10]').forEach(function (input) {
        var codigo = input.value.trim().toUpperCase().replace('.', '');
        var cabe = !codigo || prefijos.split(',').some(function (p) { return p && codigo.indexOf(p) === 0; });
        if (!cabe) {
          input.value = '';
          mostrarDescripcion(input, '', false);
        }
      });
    });
  }

  // Registros PNP (2026-10-21): un código ya escrito al abrir (desde la
  // ventana "Cambiar enfermedad") se coteja; si es una categoría del listado
  // PNP (A15) se abren las sugerencias para elegir el subcódigo.
  var formularioRegistro = document.querySelector('form[data-registro-pnp]');
  if (formularioRegistro && formularioRegistro.getAttribute('data-registro-pnp') === 'otras') {
    var dxInicial = formularioRegistro.querySelector('input[data-cie10]');
    campoNeumoniaGrave(dxInicial ? dxInicial.value.trim().toUpperCase() : '');
  }
  if (formularioRegistro) {
    formularioRegistro.querySelectorAll('input[data-cie10]').forEach(function (input) {
      if (!input.value.trim()) return;
      if (formularioRegistro.hasAttribute('data-abrir-cie10')) {
        campoActivo = input;
        input.focus();
        consultar(input);
      } else {
        cotejar(input);
      }
    });
  }
});

// ---------- Observaciones adicionales (PNP), 2026-10-21 ----------
// El descanso médico es del efectivo PNP: se muestra solo con esa condición
// del paciente (partials/observaciones-pnp.php). El servidor tampoco lo
// guarda con otra condición.
document.addEventListener('DOMContentLoaded', function () {
  var bloque = document.querySelector('[data-solo-efectivo]');
  if (!bloque) return;
  var nota = document.querySelector('[data-solo-no-efectivo]');
  function actualizar() {
    var elegida = document.querySelector('input[name="condicion"]:checked');
    var efectivo = !!elegida && (elegida.value === 'EFECTIVO' || elegida.value === 'EN_FORMACION');
    bloque.hidden = !efectivo;
    if (nota) nota.hidden = efectivo;
  }
  document.addEventListener('change', function (e) {
    if (e.target && e.target.name === 'condicion') actualizar();
  });
  actualizar();
});

// ---------- Nueva ficha: encabezado de contexto (2026-10-16, revisión de UI) ----------
// Barra compacta: cuando el encabezado con la enfermedad sale de la vista, la
// barra superior muestra nombre, CIE-10, tipo de notificación y avance
// (layouts/shell.php, $topbarContexto). Ventana "Cambiar enfermedad": busca
// por nombre o CIE-10; si ya se escribió algo pide confirmar, porque cambiar
// recarga el formulario. El dato sigue en el select #diseaseSel (oculto): al
// elegir se cambia y su "change" hace la navegación de siempre.
document.addEventListener('DOMContentLoaded', function () {
  var encabezado = document.getElementById('ctxHead');
  var barraSuperior = document.querySelector('.topbar');
  if (encabezado && barraSuperior && document.getElementById('ctxBar') && 'IntersectionObserver' in window) {
    new IntersectionObserver(function (entradas) {
      var compacto = !entradas[0].isIntersecting;
      barraSuperior.classList.toggle('compacto', compacto);
      document.getElementById('ctxBar').setAttribute('aria-hidden', compacto ? 'false' : 'true');
    }, { rootMargin: '-60px 0px 0px 0px' }).observe(encabezado);
  }

  var botonAyuda = document.querySelector('[data-alternar-ayuda]');
  var textoAyuda = document.getElementById('ayudaValidacion');
  if (botonAyuda && textoAyuda) {
    botonAyuda.addEventListener('click', function () {
      textoAyuda.hidden = !textoAyuda.hidden;
      botonAyuda.setAttribute('aria-expanded', textoAyuda.hidden ? 'false' : 'true');
    });
  }

  var modal = document.getElementById('modalEnfermedad');
  var selectEnfermedad = document.getElementById('diseaseSel');
  if (!modal || !selectEnfermedad) return;
  var buscador = modal.querySelector('[data-buscar-enfermedad]');
  var pasoElegir = modal.querySelector('[data-paso="elegir"]');
  var pasoConfirmar = modal.querySelector('[data-paso="confirmar"]');
  var titulo = document.getElementById('modalEnfermedadTitulo');
  var subtitulo = titulo.nextElementSibling;
  var items = Array.prototype.slice.call(modal.querySelectorAll('.modal-item'));
  var vacio = modal.querySelector('.modal-vacio');
  var destino = null;
  var activo = -1;
  var hayDatos = false;
  var abridor = null;

  // Solo lo que escribe o elige la persona (isTrusted): los valores que el
  // propio formulario pone al cargar no cuentan como datos ingresados.
  var formulario = selectEnfermedad.closest('form');
  ['input', 'change'].forEach(function (evento) {
    formulario.addEventListener(evento, function (e) { if (e.isTrusted) hayDatos = true; });
  });

  function sinTildes(texto) {
    return texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  }

  function visibles() {
    return items.filter(function (item) { return !item.hidden && !item.disabled; });
  }

  function marcarActivo(indice) {
    var lista = visibles();
    items.forEach(function (item) { item.classList.remove('activo'); });
    activo = lista.length ? Math.max(0, Math.min(indice, lista.length - 1)) : -1;
    if (activo >= 0) {
      lista[activo].classList.add('activo');
      lista[activo].scrollIntoView({ block: 'nearest' });
    }
  }

  // Por inicio de palabra (2026-11-26): cada palabra escrita tiene que ser el
  // comienzo de alguna palabra del nombre, el CIE-10 o las palabras clave.
  // Antes era "contiene": "eda" encontraba "enfermedad" y "ira" encontraba
  // "respiratorio" o "viral", y la IRA quedaba debajo de otras.
  function palabras(texto) {
    return sinTildes(texto).split(/[\s(),;:\/·\-]+/).filter(Boolean);
  }

  function coincide(item, buscadas) {
    var propias = item._palabras || (item._palabras = palabras(item.getAttribute('data-busqueda') || ''));
    return buscadas.every(function (buscada) {
      return propias.some(function (propia) { return propia.indexOf(buscada) === 0; });
    });
  }

  function filtrar() {
    var buscadas = palabras(buscador.value.trim());
    // "Otra enfermedad (cualquier CIE-10)" (data-siempre, 2026-12-17) no se
    // filtra: es la salida cuando el diagnóstico no está en la lista.
    items.forEach(function (item) {
      item.hidden = buscadas.length > 0 && !coincide(item, buscadas) && !item.hasAttribute('data-siempre');
    });
    modal.querySelectorAll('.modal-grupo').forEach(function (grupo) {
      var siguiente = grupo.nextElementSibling;
      var alguno = false;
      while (siguiente && siguiente.classList.contains('modal-item')) {
        if (!siguiente.hidden) alguno = true;
        siguiente = siguiente.nextElementSibling;
      }
      grupo.hidden = !alguno;
    });
    vacio.hidden = items.some(function (item) { return !item.hidden && !item.hasAttribute('data-siempre'); });
    marcarActivo(0);
  }

  function mostrarPaso(confirmar) {
    pasoElegir.hidden = confirmar;
    pasoConfirmar.hidden = !confirmar;
    titulo.textContent = confirmar ? '¿Cambiar de ficha?' : 'Cambiar enfermedad';
    subtitulo.textContent = confirmar ? 'Revisa qué hacer con lo que ya ingresaste.' : 'Elige la enfermedad o evento bajo vigilancia.';
  }

  function abrir(e) {
    abridor = e && e.currentTarget;
    mostrarPaso(false);
    buscador.value = '';
    filtrar();
    modal.hidden = false;
    setTimeout(function () { buscador.focus(); }, 30);
  }

  function cerrar() {
    modal.hidden = true;
    if (abridor) abridor.focus();
  }

  // Registros PNP (2026-10-21): un código del listado de vigilancia sin
  // ficha MINSA trae su propia dirección (el registro con ?cie10=).
  function cambiar() {
    if (destino.getAttribute('data-url')) {
      window.location.href = destino.getAttribute('data-url');
      return;
    }
    selectEnfermedad.value = destino.getAttribute('data-id');
    selectEnfermedad.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function elegir(item) {
    if (!item || item.disabled) return;
    if (item.classList.contains('actual') && !item.getAttribute('data-url')) { cerrar(); return; }
    destino = item;
    if (!hayDatos) { cambiar(); return; }
    modal.querySelector('[data-destino-enfermedad]').textContent = item.getAttribute('data-nombre');
    mostrarPaso(true);
    modal.querySelector('[data-volver]').focus();
  }

  document.querySelectorAll('[data-abrir-enfermedad]').forEach(function (boton) {
    boton.addEventListener('click', abrir);
  });
  buscador.addEventListener('input', filtrar);
  modal.querySelector('[data-lista-enfermedades]').addEventListener('click', function (e) {
    elegir(e.target.closest('.modal-item'));
  });
  modal.querySelector('[data-volver]').addEventListener('click', function () {
    mostrarPaso(false);
    buscador.focus();
  });
  modal.querySelector('[data-cambiar-sin-guardar]').addEventListener('click', cambiar);
  modal.addEventListener('click', function (e) { if (e.target === modal) cerrar(); });
  document.addEventListener('keydown', function (e) {
    if (modal.hidden) return;
    if (e.key === 'Escape') { cerrar(); return; }
    if (pasoElegir.hidden) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      marcarActivo(activo + (e.key === 'ArrowDown' ? 1 : -1));
    } else if (e.key === 'Enter' && document.activeElement === buscador) {
      e.preventDefault();
      elegir(visibles()[activo]);
    }
  });
});
