<?php
/**
 * Formulario de EDAs e IRAs (2026-12-15, ver App\Models\EdaIraDiario), por
 * semana ($semanal) o por día, según EdaIraDiario::esSemanalPara():
 * una pestaña por tipo de beneficiario con las casillas de NOTI ("Notificación
 * EDAS" y "Notificación IRAS") más las del consolidado del Área (IRA, SOB y
 * asma de 5 años a más; SOB y asma por separado). Se guarda el día o la semana completa.
 */
use App\Core\Csrf;
use App\Models\ConsolidadoPnp;
use App\Models\EdaIraDiario;

$nombresDia = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
$estadosTexto = ['CON' => 'Reportado con casos', 'SIN' => 'Reportado sin casos', 'PEND' => 'Pendiente', 'FUT' => 'Aún no llega', 'ANTES' => 'Antes del formulario diario'];
$editable = $establecimientoId && $bloqueo === null;
$valor = function (string $beneficiario, string $formulario, string $fila, string $columna) use ($conteos): string {
    $n = (int) ($conteos[$beneficiario][$formulario][$fila][$columna] ?? 0);
    return $n > 0 ? (string) $n : '';
};
$casilla = function (string $beneficiario, string $formulario, string $fila, string $columna) use ($valor, $editable): string {
    $nombre = "n[$beneficiario][$formulario][$fila][$columna]";
    $v = $valor($beneficiario, $formulario, $fila, $columna);
    $esCasos = $formulario === 'EDA' ? str_ends_with($columna, '.casos') : in_array($columna, ['iras', 'neum_no_grave', 'neum_grave', 'sob', 'asma'], true);

    return '<input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="4" class="ei-n" name="' . e($nombre) . '" value="' . e($v) . '"'
        . ($esCasos ? ' data-casos' : '') . ($editable ? '' : ' readonly tabindex="-1"') . ' aria-label="' . e($columna) . '">';
};
$beneficiariosDelDia = EdaIraDiario::beneficiariosDelDia($conteos, $semanal);
$casosDe = function (string $beneficiario) use ($conteos): int {
    $total = 0;
    foreach ($conteos[$beneficiario] ?? [] as $formulario => $filas) {
        foreach ($filas as $columnas) {
            foreach ($columnas as $columna => $n) {
                if ($formulario === 'EDA' ? str_ends_with($columna, '.casos') : in_array($columna, ['iras', 'neum_no_grave', 'neum_grave', 'sob', 'asma'], true)) {
                    $total += $n;
                }
            }
        }
    }
    return $total;
};
$enlaceDia = fn(string $d): string => '/eda-ira?' . http_build_query(['establecimiento_id' => $establecimientoId ?? '', 'dia' => $d]);
?>
<style>
  .ei-dias{display:flex;flex-wrap:wrap;gap:6px;padding:0 18px 16px}
  .ei-dias a,.ei-dias span{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border:1px solid var(--line);border-radius:999px;font-size:12px;color:var(--ink-2);text-decoration:none}
  .ei-dias span{opacity:.5}
  .ei-dias a.on{background:var(--accent-soft);border-color:var(--accent);color:var(--accent-deep);font-weight:600}
  .ei-punto{width:8px;height:8px;border-radius:50%;flex-shrink:0;background:var(--line)}
  .ei-punto.CON{background:var(--accent)}
  .ei-punto.SIN{background:var(--muted)}
  .ei-punto.PEND{background:var(--ns-warn)}
  .ei-leyenda{display:flex;flex-wrap:wrap;gap:6px 16px;padding:0 18px 16px;font-size:11.5px;color:var(--muted)}
  .ei-leyenda span{display:inline-flex;align-items:center;gap:6px}
  .ei-aviso{margin:0 0 16px;padding:12px 16px;font-size:13px}
  .ei-aviso.warn{border-color:var(--ns-warn-line);background:var(--ns-warn-bg)}
  .ei-aviso ul{margin:6px 0 0;padding-left:18px}
  .ei-tabs{display:flex;flex-wrap:wrap;gap:6px;padding:14px 18px 0;border-bottom:1px solid var(--line)}
  .ei-tab{border:1px solid var(--line);border-bottom:0;border-radius:8px 8px 0 0;background:var(--surface-2);padding:8px 12px;font-size:12.5px;color:var(--ink-2);cursor:pointer;display:inline-flex;gap:8px;align-items:center}
  .ei-tab[aria-selected="true"]{background:var(--surface);color:var(--ink);font-weight:600;margin-bottom:-1px;border-bottom:1px solid var(--surface)}
  .ei-tab b{font-family:"IBM Plex Mono",monospace;font-size:11px;padding:1px 6px;border-radius:999px;background:var(--accent-soft);color:var(--accent-deep)}
  .ei-tab b.cero{background:transparent;color:var(--faint)}
  .ei-panel{padding:18px}
  .ei-edas{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:18px}
  .ei-tabla{width:100%;border-collapse:collapse;font-size:12.5px}
  .ei-tabla caption{text-align:left;font-weight:600;font-size:13px;padding:0 0 8px;color:var(--ink)}
  .ei-tabla th,.ei-tabla td{border:1px solid var(--line);padding:4px 6px;text-align:center}
  .ei-tabla thead th{background:var(--surface-2);font-size:10.5px;font-weight:600;color:var(--ink-2);text-transform:none;letter-spacing:0;white-space:normal}
  .ei-tabla tbody th{text-align:left;font-weight:600;white-space:nowrap;background:var(--surface-2)}
  .ei-tabla td.solo-area{background:var(--surface-2);box-shadow:inset 0 0 0 1px var(--line)}
  .ei-tabla td.solo-area .ei-n{border-style:dashed}
  .ei-tabla td.sin-casilla{background:repeating-linear-gradient(135deg,transparent 0 6px,var(--surface-2) 6px 7px)}
  .ei-n{width:100%;min-width:44px;max-width:80px;padding:5px 6px;border:1px solid var(--line);border-radius:6px;font-family:"IBM Plex Mono",monospace;font-size:13px;text-align:center;background:var(--surface)}
  .ei-n:focus{outline:2px solid var(--accent);outline-offset:-1px}
  .ei-n[readonly]{background:transparent;border-color:transparent}
  .ei-n.con{font-weight:700;color:var(--ink)}
  .ei-acciones{display:flex;flex-wrap:wrap;align-items:center;gap:12px;padding:0 18px 18px}
  .ei-nota{font-size:12px;color:var(--muted);line-height:1.55;margin:4px 0 0}
  @media (max-width:900px){.ei-edas{grid-template-columns:1fr}}
</style>

<div class="page-head">
  <div>
    <div class="page-title">EDAs e IRAs</div>
    <div class="page-desc"><?= $semanal ? 'Reporte semanal: cuántos casos hubo en toda la semana, por tipo de beneficiario. Con esto se arman NOTI y el consolidado semanal del Área.' : 'Esta semana va por día: NOTI y el consolidado semanal del Área suman sus días.' ?></div>
  </div>
  <div class="spacer"></div>
  <a class="btn btn-ghost" href="/reportes/noti?<?= e(http_build_query(['establecimiento_id' => $establecimientoId ?? '', 'anio' => $semana['anio'], 'semana' => $semana['semana']])) ?>">Ver la semana para NOTI</a>
</div>

<div class="card" style="margin-bottom:16px">
  <form method="get" action="/eda-ira" data-eda-ira-filtro>
    <div class="report-controls">
      <div class="rc" style="grid-column:span 2">
        <label>Establecimiento</label>
        <div class="control">
          <select name="establecimiento_id" <?= $puedeElegirEstablecimiento ? 'required data-auto' : 'disabled' ?>>
            <?php if ($puedeElegirEstablecimiento): ?><option value="">Elegir…</option><?php endif; ?>
            <?php foreach ($establecimientos as $establecimiento): ?>
              <option value="<?= (int) $establecimiento['id'] ?>" <?= seleccionado($establecimientoId ?? '', $establecimiento['id']) ?>><?= e($establecimiento['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="rc">
        <label for="ei-semana">Semana epidemiológica</label>
        <div class="control">
          <select name="dia" id="ei-semana" data-auto>
            <?php foreach ($semanas as $domingo => $texto): ?>
              <option value="<?= e($domingo) ?>" <?= seleccionado($rangoSemana[0], $domingo) ?>><?= e($texto) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
    <div style="padding:0 18px 18px">
      <button type="submit" class="btn btn-primary">Abrir</button>
    </div>
  </form>
  <?php if (!$semanal): ?>
  <nav class="ei-dias" aria-label="Días de la SE <?= (int) $semana['semana'] ?>">
    <?php for ($d = new DateTimeImmutable($rangoSemana[0]); $d->format('Y-m-d') <= $rangoSemana[1]; $d = $d->modify('+1 day')): $f = $d->format('Y-m-d'); $info = $estadoDias[$f] ?? null; $estado = $info['estado'] ?? null; $texto = $nombresDia[(int) $d->format('w')] . ' ' . $d->format('d/m'); ?>
      <?php if ($f > date('Y-m-d') || $f < EdaIraDiario::primerDiaPosible() || $estado === 'ANTES'): ?>
        <span title="<?= e($estadosTexto[$estado ?? 'FUT']) ?>"><?= e($texto) ?></span>
      <?php else: ?>
        <a class="<?= $f === $dia ? 'on' : '' ?>" href="<?= e($enlaceDia($f)) ?>"<?= $info ? ' title="' . e($estadosTexto[$estado]) . '"' : '' ?>><?php if ($estado): ?><i class="ei-punto <?= e($estado) ?>" aria-hidden="true"></i><?php endif; ?><?= e($texto) ?></a>
      <?php endif; ?>
    <?php endfor; ?>
  </nav>
  <?php endif; ?>
  <?php if ($estadoDias): ?>
    <div class="ei-leyenda"><span><i class="ei-punto CON"></i>Con casos</span><span><i class="ei-punto SIN"></i>Sin casos</span><span><i class="ei-punto PEND"></i>Pendiente</span><span>SE <?= (int) $semana['semana'] ?> · <?= (int) $semana['anio'] ?> (del <?= e(fechaIsoADmy($rangoSemana[0])) ?> al <?= e(fechaIsoADmy($rangoSemana[1])) ?>)</span></div>
  <?php endif; ?>
</div>

<?php if (!$establecimientoId): ?>
  <div class="card ei-aviso">Elige un establecimiento para ver o registrar sus EDAs e IRAs.</div>
<?php else: ?>
  <?php if ($errores): ?>
    <div class="card ei-aviso warn"><b>No se guardó: corrige estas casillas.</b><ul><?php foreach ($errores as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <?php if ($bloqueo !== null): ?>
    <div class="card ei-aviso warn"><?= e($bloqueo) ?></div>
  <?php elseif ($semanal && $datosSemana['estado'] === 'PARCIAL'): ?>
    <div class="card ei-aviso warn"><b>Falta guardar la semana.</b> Ya se cargaron por día <?= e(implode(', ', array_map(fn($f) => $nombresDia[(int) date('w', strtotime($f))] . ' ' . date('d/m', strtotime($f)), $datosSemana['dias']))) ?>: aquí aparecen <b>sumados</b>. Agrega los casos del resto de la semana y guarda. Lo cargado en disponibilidad está en Titular · actividad.<?php if ($datosSemana['particulares']): ?> Los <?= (int) $datosSemana['particulares'] ?> caso(s) de Particular ya no se cuentan.<?php endif; ?></div>
  <?php elseif ($semanal && !$registro): ?>
    <div class="card ei-aviso warn"><b>La SE <?= (int) $semana['semana'] ?> aún no está reportada.</b> Llena en cada pestaña el total de casos de la semana (del <?= e(fechaIsoADmy($rangoSemana[0])) ?> al <?= e(fechaIsoADmy($rangoSemana[1])) ?>) y guarda; si no hubo casos, guarda en blanco y quedará como semana sin casos.</div>
  <?php elseif ($registro): ?>
    <div class="card ei-aviso"><?= $semanal ? 'Semana reportada' : 'Día reportado' ?> el <?= e(date('d/m/Y H:i', strtotime($registro['creado_en']))) ?> por <?= e($registro['usuario_nombre']) ?><?php if ($registro['actualizado_en']): ?>; <?= $semanal ? 'corregida' : 'corregido' ?> el <?= e(date('d/m/Y H:i', strtotime($registro['actualizado_en']))) ?> por <?= e($registro['actualizado_por_nombre']) ?><?php endif; ?>. Se puede corregir hasta que se cierre la semana.<?php if ($semanal && $rangoSemana[1] >= date('Y-m-d')): ?> La semana termina el sábado <?= e(date('d/m', strtotime($rangoSemana[1]))) ?>: si hay más casos, súmalos y vuelve a guardar.<?php endif; ?></div>
  <?php else: ?>
    <div class="card ei-aviso warn"><b><?= $dia === date('Y-m-d') ? 'Hoy' : 'El ' . e(fechaIsoADmy($dia)) ?> aún no está reportado.</b> Llena las casillas de cada tipo de beneficiario y guarda; si no hubo casos, guarda en blanco y quedará como día sin casos.</div>
  <?php endif; ?>
  <?php // 2026-12-26: al corregir la semana, algunas IPRESS escribían solo los casos nuevos y se perdían los ya guardados. ?>
  <?php if ($semanal && $registro && $bloqueo === null): ?>
    <div class="card ei-aviso warn"><b>Al guardar, estas cifras reemplazan a las anteriores: no se suman.</b> Escriba siempre el <b>total de la semana</b>. Por ejemplo, si ya guardó 1 caso y luego llegaron 2 más, escriba <b>3</b>, no 2.</div>
  <?php endif; ?>

  <form method="post" action="/eda-ira" class="card" data-eda-ira>
    <?= Csrf::campoOculto() ?>
    <input type="hidden" name="establecimiento_id" value="<?= (int) $establecimientoId ?>">
    <input type="hidden" name="dia" value="<?= e($dia) ?>">
    <input type="hidden" name="periodo" value="<?= $semanal ? 'SEMANA' : 'DIA' ?>">
    <div class="card-head">
      <div><h3><?= e(capitalizarNombre($encabezado['establecimiento'])) ?></h3>
        <div class="sub"><?= $semanal ? 'Total de la semana, del ' . e(fechaIsoADmy($rangoSemana[0])) . ' al ' . e(fechaIsoADmy($rangoSemana[1])) : e(fechaIsoADmy($dia)) ?> · SE <?= (int) $semana['semana'] ?> · <?= e($encabezado['red']) ?></div></div>
    </div>
    <div class="ei-tabs" role="tablist">
      <?php $primero = true; foreach (array_keys($beneficiariosDelDia) as $clave): $nombre = EdaIraDiario::BENEFICIARIOS_CORTO[$clave] ?? $clave; $n = $casosDe($clave); ?>
        <button type="button" class="ei-tab" role="tab" id="tab-<?= e($clave) ?>" aria-controls="panel-<?= e($clave) ?>" aria-selected="<?= $primero ? 'true' : 'false' ?>" data-tab="<?= e($clave) ?>"><?= e($nombre) ?> <b class="<?= $n ? '' : 'cero' ?>" data-total><?= $n ?></b></button>
      <?php $primero = false; endforeach; ?>
    </div>

    <?php $primero = true; foreach ($beneficiariosDelDia as $clave => $nombre): ?>
      <div class="ei-panel" role="tabpanel" id="panel-<?= e($clave) ?>" aria-labelledby="tab-<?= e($clave) ?>" data-panel="<?= e($clave) ?>"<?= $primero ? '' : ' hidden' ?>>
        <?php if (isset(EdaIraDiario::BENEFICIARIOS_ANTERIORES[$clave])): ?>
          <div class="card ei-aviso warn" style="margin:0 0 12px"><b>Alumno y cadete ahora van por separado.</b> Estos casos se guardaron juntos antes del cambio: pásalos a la pestaña <b>Alumno</b> o <b>Cadete</b> que corresponda y deja esta en blanco. Mientras tengan casos, se suman en los reportes como «Alumno o cadete».</div>
        <?php endif; ?>
        <p class="ei-nota" style="margin:0 0 12px"><b><?= e($nombre) ?></b>. Deja en blanco las casillas sin casos.<?php if ($edades = EdaIraDiario::edadesPosibles($clave)): ?> Solo los grupos de edad <?= e($edades) ?>: los demás casos van en <b>Familiar</b><?= $semanal ? '' : ' o <b>Particular</b>' ?>.<?php endif; ?><?php if ($semanal && $clave === 'TITULAR_ACT'): ?> El personal en <b>disponibilidad</b> se cuenta aquí.<?php endif; ?></p>
        <div class="ei-edas">
          <?php foreach (EdaIraDiario::EDA_TIPOS as $tipo => $titulo): ?>
            <table class="ei-tabla">
              <caption><?= e($titulo) ?></caption>
              <thead><tr><th>Edad</th><?php foreach (EdaIraDiario::EDA_MEDIDAS as $medida): ?><th><?= e($medida) ?></th><?php endforeach; ?></tr></thead>
              <tbody>
                <?php foreach (ConsolidadoPnp::NOTI_EDADES_EDA as $fila => $edad): if (!EdaIraDiario::filaAplica($clave, 'EDA', $fila)) continue; ?>
                  <tr><th><?= e($edad) ?></th>
                    <?php foreach (array_keys(EdaIraDiario::EDA_MEDIDAS) as $medida): ?><td><?= $casilla($clave, 'EDA', $fila, "$tipo.$medida") ?></td><?php endforeach; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endforeach; ?>
        </div>
        <div style="overflow-x:auto">
          <table class="ei-tabla">
            <caption>IRAs</caption>
            <thead>
              <tr><th rowspan="2">Edad</th><th rowspan="2">IRAS</th><th colspan="5">Neumonías</th><th rowspan="2">SOB</th><th rowspan="2">Asma</th></tr>
              <tr><th>Neum. no grave</th><th>Neum. grave</th><th>Hosp.</th><th>Def. intrahospitalarias</th><th>Def. extrahospitalarias</th></tr>
            </thead>
            <tbody>
              <?php foreach (EdaIraDiario::IRA_FILAS as $fila => [$edad, $columnas]): if (!EdaIraDiario::filaAplica($clave, 'IRA', $fila)) continue; ?>
                <tr><th><?= e($edad) ?></th>
                  <?php foreach (array_keys(EdaIraDiario::IRA_COLUMNAS) as $columna):
                    // IRAS sin desglose (antes del 15/12): solo si el día ya la tiene.
                    $anterior = [$fila, $columna] === EdaIraDiario::IRAS_5_MAS_ANTERIOR;
                    $hay = in_array($columna, $columnas, true) && (!$anterior || $valor($clave, 'IRA', $fila, $columna) !== '');
                    $soloArea = $hay && EdaIraDiario::casillaSoloArea($fila, $columna, $iraAmpliada); ?>
                    <?php if ($hay): ?><td<?= $soloArea ? ' class="solo-area" title="' . ($anterior ? 'Dato anterior sin grupo de edad: pásalo a su grupo (05-09, 10-19, 20-59 o 60 a más)' : 'No va al NOTI de este establecimiento: solo al consolidado del Área') . '"' : '' ?>><?= $casilla($clave, 'IRA', $fila, $columna) ?></td><?php else: ?><td class="sin-casilla"></td><?php endif; ?>
                  <?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php $primero = false; endforeach; ?>

    <div class="ei-acciones">
      <?php if ($editable): ?><button type="submit" class="btn btn-primary"><?= $semanal ? 'Guardar la semana' : 'Guardar el día' ?></button><?php endif; ?>
      <p class="ei-nota">
        <?php if ($semanal): ?><b>Cada casilla lleva el total de la semana: al volver a guardar, reemplaza lo anterior.</b> No se reportan pacientes particulares.<?php endif; ?>
        Las casillas son las de NOTI. En NOTI, SOB y asma van sumados; aquí se separan porque el consolidado del Área los pide aparte.
        IRAS de 5 años a más van por grupo de edad; el Área las recibe sumadas.
        <?php if ($iraAmpliada): ?>Este establecimiento tiene en NOTI esas casillas y SOB/ASMA de 05 años a más.
        <?php else: ?>Las casillas sombreadas (IRAS de 5 años a más y SOB y asma de 05 años a más) no están en el NOTI de la mayoría de IPRESS: van al consolidado del Área y, si tienen casos, también aparecen en «Ver la semana para NOTI». Si su NOTI sí las tiene, pida al administrador marcar el establecimiento.<?php endif; ?>
        Hosp. y defunciones son de las neumonías. En menores de 2 meses toda neumonía es grave. El cólera se notifica en su ficha.
      </p>
    </div>
  </form>
<?php endif; ?>

<script>
(function () {
  // Filtro: se abre solo al elegir el establecimiento o el día.
  var filtro = document.querySelector('[data-eda-ira-filtro]');
  if (filtro) {
    filtro.querySelectorAll('[data-auto]').forEach(function (campo) {
      campo.addEventListener('change', function () {
        if (campo.name === 'establecimiento_id' && !campo.value) return;
        if (filtro.requestSubmit) filtro.requestSubmit(); else filtro.submit();
      });
    });
  }
})();
(function () {
  var form = document.querySelector('[data-eda-ira]');
  if (!form) return;
  var tabs = form.querySelectorAll('[data-tab]');
  tabs.forEach(function (tab) {
    tab.addEventListener('click', function () {
      tabs.forEach(function (t) { t.setAttribute('aria-selected', t === tab ? 'true' : 'false'); });
      form.querySelectorAll('[data-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== tab.getAttribute('data-tab'); });
    });
  });
  function actualizar() {
    var total = 0;
    tabs.forEach(function (tab) {
      var panel = form.querySelector('[data-panel="' + tab.getAttribute('data-tab') + '"]');
      var n = 0;
      panel.querySelectorAll('input[data-casos]').forEach(function (i) { n += parseInt(i.value, 10) || 0; });
      var b = tab.querySelector('[data-total]');
      b.textContent = n;
      b.classList.toggle('cero', n === 0);
      total += n;
    });
    form.querySelectorAll('.ei-n').forEach(function (i) { i.classList.toggle('con', (parseInt(i.value, 10) || 0) > 0); });
    return total;
  }
  form.addEventListener('input', function (ev) {
    if (ev.target.classList.contains('ei-n')) {
      ev.target.value = ev.target.value.replace(/[^0-9]/g, '').slice(0, 4);
      actualizar();
    }
  });
  form.addEventListener('submit', function (ev) {
    if (actualizar() === 0 && !confirm('No hay ningún caso en ninguna pestaña. ¿Guardar <?= $semanal ? 'la semana' : 'el día' ?> como sin casos?')) {
      ev.preventDefault();
    }
  });
  actualizar();
})();
</script>
