<?php
/**
 * Seguimiento de pacientes con dengue (2026-12-23, pedido de Epidemiología):
 * una fila por persona con su situación de hoy y, al abrirla, su línea de
 * tiempo. Más de una ficha de la misma persona se marca (posible duplicado).
 * Ver EstadisticaDengue::seguimiento().
 */
use App\Controllers\EstadisticaDengueController;

$hoy = date('Y-m-d');
$maximo = 300;
$total = count($pacientes);
$conVarias = count(array_filter($pacientes, fn($p) => count($p['fichas']) > 1));
$diasAlerta = \App\Models\EstadisticaDengue::DIAS_ALERTA_ALTA;
$conAlertaAlta = count(array_filter($pacientes, fn($p) => $p['actual']['alerta_alta']));
$diasAlertaProbable = \App\Models\EstadisticaDengue::DIAS_ALERTA_PROBABLE;
$conProbableVencido = count(array_filter($pacientes, fn($p) => $p['probables_vencidas']));
$clasesSituacion = [
    'Hospitalizado' => 'sg-hosp', 'Referido' => 'sg-hosp', 'En tratamiento ambulatorio' => 'sg-amb',
    'Sin dato de tratamiento' => 'sg-sindato', 'Fallecido' => 'sg-fall', 'Descartado' => 'sg-desc',
];
$fechaEvento = function (string $f): string {
    return strlen($f) > 10 ? fechaIsoADmy(substr($f, 0, 10)) . ' ' . substr($f, 11, 5) : fechaIsoADmy($f);
};
?>
<style>
  .sg-tabla{width:100%;border-collapse:collapse}
  .sg-tabla th,.sg-tabla td{border-bottom:1px solid var(--line);padding:7px 8px;font-size:12.5px;text-align:left;vertical-align:top}
  .sg-tabla th{font-size:11px;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.04em}
  .sg-sub{display:block;font-size:11px;color:var(--muted);margin-top:1px}
  .sg-chip{display:inline-block;padding:1px 8px;border-radius:999px;font-size:11px;font-weight:600;border:1px solid var(--line);white-space:nowrap}
  .sg-hosp{color:var(--s-confirmado);border-color:currentColor}
  .sg-amb{color:var(--s-probable, #b26a00);border-color:currentColor}
  .sg-sindato{color:var(--ns-warn, #b26a00);border-style:dashed}
  .sg-fall{color:var(--ink);background:var(--surface-2)}
  .sg-desc{color:var(--muted)}
  .sg-varias{color:var(--ns-warn, #b26a00);border-color:currentColor;margin-left:4px}
  .sg-alerta{color:var(--s-confirmado);border-color:currentColor;margin-left:4px;text-decoration:none}
  .sg-alerta-txt{display:block;font-size:11px;font-weight:600;color:var(--s-confirmado);margin-top:2px}
  .sg-fila{cursor:pointer}
  .sg-fila:hover td{background:var(--surface-2)}
  .sg-detalle td{background:var(--surface-2);padding:10px 14px 14px}
  .sg-linea{list-style:none;margin:0;padding:0 0 0 14px;border-left:2px solid var(--line)}
  .sg-linea li{position:relative;padding:3px 0 7px 10px;font-size:12.5px}
  .sg-linea li::before{content:"";position:absolute;left:-20px;top:8px;width:10px;height:10px;border-radius:50%;background:var(--surface);border:2px solid var(--muted)}
  .sg-linea li.t-hospital::before{border-color:var(--s-confirmado)}
  .sg-linea li.t-grave::before{border-color:var(--s-confirmado);background:var(--s-confirmado)}
  .sg-linea li.t-alta::before{border-color:var(--s-descartado, #2e7d32)}
  .sg-linea li.t-clasificacion::before{border-color:var(--accent, #3366cc)}
  .sg-linea time{display:inline-block;min-width:112px;font-family:var(--mono, monospace);font-size:11.5px;color:var(--ink-2)}
  .sg-linea .sg-sub{display:inline;margin-left:6px}
  .sg-hospital{color:var(--ink-2);font-weight:600}
  .sg-fichas{margin:10px 0 0;font-size:12px;color:var(--ink-2)}
  .sg-aviso{margin:10px 0 0;font-size:12px;color:var(--ns-warn, #b26a00)}
</style>

<div class="page-head">
  <div>
    <div class="page-title">Seguimiento de pacientes con dengue</div>
    <div class="page-desc">Situación de hoy y evolución de cada paciente · <a href="/estadistica-dengue">Volver a la estadística</a><?php if (!empty($alcance['fijo'])): ?> · <b><?= e($alcance['texto']) ?></b><?php endif; ?></div>
  </div>
</div>

<form class="card ed-filtros" method="get" action="/estadistica-dengue/seguimiento">
  <label class="ed-campo" style="flex:2 1 240px"><span>Buscar</span><input type="text" name="q" value="<?= e($filtros['q']) ?>" placeholder="Apellidos, nombres, DNI, CIP o código de ficha"></label>
  <label class="ed-campo"><span>Notificados desde</span><input type="date" name="desde" value="<?= e($filtros['desde']) ?>" max="<?= e($hoy) ?>"></label>
  <label class="ed-campo"><span>Hasta</span><input type="date" name="hasta" value="<?= e($filtros['hasta']) ?>" max="<?= e($hoy) ?>"></label>
  <?php if (empty($alcance['fijo'])): ?>
  <label class="ed-campo"><span>Macrorregión / red</span>
    <div class="filtro-caja"><select name="red">
      <option value="">Todas</option>
      <?php foreach ($redes as $red): ?><option value="<?= (int) $red['id'] ?>" <?= seleccionado((string) ($filtros['red_id'] ?? ''), $red['id']) ?>><?= e($red['nombre']) ?></option><?php endforeach; ?>
    </select></div></label>
  <?php endif; ?>
  <label class="ed-campo"><span>Situación hoy</span>
    <div class="filtro-caja"><select name="estado">
      <?php foreach (['' => 'Todas', 'HOSPITALIZADO' => 'Hospitalizados', 'SIN_ALTA' => 'Internados hace más de ' . $diasAlerta . ' días sin alta', 'PROBABLE_PLAZO' => 'Probables hace más de ' . $diasAlertaProbable . ' días', 'AMBULATORIO' => 'En tratamiento ambulatorio', 'SIN_DATO' => 'Sin dato de tratamiento', 'ALTA' => 'Sin seguimiento activo (de alta)', 'FALLECIDO' => 'Fallecidos'] as $valor => $texto): ?>
        <option value="<?= e($valor) ?>" <?= seleccionado($filtros['estado'], $valor) ?>><?= e($texto) ?></option>
      <?php endforeach; ?>
    </select></div></label>
  <label class="ed-campo"><span>Clasificación</span>
    <div class="filtro-caja"><select name="clasificacion">
      <?php foreach (['' => 'Probables y confirmados', 'PROBABLE' => 'Probables', 'CONFIRMADO' => 'Confirmados', 'DESCARTADO' => 'Descartados', 'TODAS' => 'Todas'] as $valor => $texto): ?>
        <option value="<?= e($valor) ?>" <?= seleccionado($filtros['clasificacion'], $valor) ?>><?= e($texto) ?></option>
      <?php endforeach; ?>
    </select></div></label>
  <label class="ed-campo" style="flex:0 0 auto;align-self:end;flex-direction:row;gap:6px;align-items:center"><input type="checkbox" name="varias" value="1" <?= $filtros['varias'] ? 'checked' : '' ?>><span style="text-transform:none;letter-spacing:0">Solo con más de una ficha</span></label>
  <button type="submit" class="btn btn-primary btn-sm">Buscar</button>
</form>

<div class="card" style="padding:0">
  <div style="padding:12px 14px;font-size:12.5px;color:var(--ink-2)">
    <b><?= $total ?></b> paciente<?= $total === 1 ? '' : 's' ?> con ficha de dengue notificada del <?= e(fechaIsoADmy($filtros['desde'])) ?> al <?= e(fechaIsoADmy($filtros['hasta'])) ?>.
    <?php if ($conVarias): ?><span class="sg-chip sg-varias"><?= $conVarias ?> con más de una ficha: revise si son duplicados</span><?php endif; ?>
    <?php if ($conAlertaAlta && $filtros['estado'] !== 'SIN_ALTA'): ?><a class="sg-chip sg-alerta" href="?<?= e(http_build_query(['q' => $filtros['q'], 'desde' => $filtros['desde'], 'hasta' => $filtros['hasta'], 'red' => $filtros['red_id'] ?? '', 'estado' => 'SIN_ALTA', 'clasificacion' => $filtros['clasificacion']])) ?>"><?= $conAlertaAlta ?> internado<?= $conAlertaAlta === 1 ? '' : 's' ?> hace más de <?= $diasAlerta ?> días sin alta</a><?php endif; ?>
    <?php if ($conProbableVencido && $filtros['estado'] !== 'PROBABLE_PLAZO'): ?><a class="sg-chip sg-alerta" href="?<?= e(http_build_query(['q' => $filtros['q'], 'desde' => $filtros['desde'], 'hasta' => $filtros['hasta'], 'red' => $filtros['red_id'] ?? '', 'estado' => 'PROBABLE_PLAZO', 'clasificacion' => $filtros['clasificacion']])) ?>"><?= $conProbableVencido ?> en probable hace más de <?= $diasAlertaProbable ?> días</a><?php endif; ?>
    <span class="sg-sub">La situación de hoy sigue la misma regla que el reporte diario. Haga clic en un paciente para ver su línea de tiempo.</span>
  </div>
  <div class="dd-desplaza" style="overflow-x:auto">
  <table class="sg-tabla">
    <thead><tr><th>Paciente</th><th>Condición · grado</th><th>IPRESS que notificó · hospitalización</th><th>Diagnóstico · clasificación</th><th>Situación hoy</th><th>Última actualización</th></tr></thead>
    <tbody>
      <?php if (!$pacientes): ?><tr><td colspan="6" class="dd-vacio" style="padding:16px">No hay pacientes con esos filtros.</td></tr><?php endif; ?>
      <?php foreach (array_slice($pacientes, 0, $maximo) as $i => $p): $a = $p['actual']; $n = count($p['fichas']); ?>
      <tr class="sg-fila" data-sg="<?= $i ?>" tabindex="0" aria-expanded="false">
        <td><b><?= e($p['nombre']) ?></b><span class="sg-sub"><?= e(implode(' · ', array_filter([$a['dni'] !== '' ? 'DNI ' . $a['dni'] : '', $a['cip'] !== '' ? 'CIP ' . $a['cip'] : '']))) ?></span></td>
        <td><?= e(EstadisticaDengueController::condicionDiario($a)) ?><?php if ($a['grado'] !== ''): ?><span class="sg-sub"><?= e($a['grado']) ?></span><?php endif; ?></td>
        <?php // Dónde estuvo hospitalizado (2026-12-23): el lugar de sus fichas con hospitalización, sin repetir.
        $hospitales = array_values(array_unique(array_filter(array_map(fn($f) => $f['es_hospitalizado'] ? trim((string) $f['lugar']) : '', $p['fichas'])))); ?>
        <td><?= e(nombreEnOracion($a['establecimiento'])) ?><span class="sg-sub"><?= e($a['red']) ?></span><?php if ($hospitales): ?><span class="sg-sub sg-hospital">Hospitalizado en: <?= e(implode(' · ', array_map('nombreEnOracion', $hospitales))) ?></span><?php endif; ?></td>
        <td><?= e($a['tipo']) ?><span class="sg-sub"><?= e($a['clasificacion_txt']) ?><?php if ($n > 1): ?> <span class="sg-chip sg-varias"><?= $n ?> fichas</span><?php endif; ?></span>
          <?php if ($p['probables_vencidas']): ?><span class="sg-alerta-txt">⚠ Probable, notificada hace <?= (int) $p['probables_vencidas'][0]['dias_probable'] ?> días: pedir que confirme o descarte</span><?php endif; ?></td>
        <td><span class="sg-chip <?= $clasesSituacion[$a['situacion_txt']] ?? '' ?>"><?= e($a['situacion_txt']) ?></span>
          <?php if ($a['dias'] !== null): ?><span class="sg-sub"><?= (int) $a['dias'] ?> día<?= $a['dias'] === 1 ? '' : 's' ?> <?= in_array($a['situacion_txt'], ['Hospitalizado', 'Referido'], true) ? 'internado' : 'desde el inicio' ?></span><?php endif; ?>
          <?php if ($a['alerta_alta']): ?><span class="sg-alerta-txt">⚠ Sin alta hace más de <?= $diasAlerta ?> días: confirmar con la IPRESS</span><?php endif; ?></td>
        <td class="mono"><?= $p['ultima'] !== '' ? e($fechaEvento(substr($p['ultima'], 0, 16))) : '—' ?></td>
      </tr>
      <tr class="sg-detalle" data-sg-detalle="<?= $i ?>" hidden>
        <td colspan="6">
          <ol class="sg-linea">
            <?php foreach ($p['eventos'] as $ev): ?>
            <li class="t-<?= e($ev['tipo'] ?: 'base') ?>"><time><?= e($fechaEvento($ev['fecha'])) ?></time><b><?= e($ev['texto']) ?></b><?php if ($ev['detalle'] !== ''): ?><span class="sg-sub"><?= e($ev['detalle']) ?></span><?php endif; ?><?php if ($n > 1 && $ev['tipo'] !== 'notificacion'): ?><span class="sg-sub">(<?= e($ev['codigo']) ?>)</span><?php endif; ?></li>
            <?php endforeach; ?>
          </ol>
          <p class="sg-fichas">Fichas:
            <?php foreach ($p['fichas'] as $j => $f): ?><?= $j ? ' · ' : '' ?><a href="/casos/<?= (int) $f['id'] ?>"><?= e($f['codigo']) ?></a> (<?= e(fechaIsoADmy($f['notificacion'])) ?>, <?= e(nombreEnOracion($f['establecimiento'])) ?>, <?= e($f['clasificacion_txt']) ?>)<?php endforeach; ?>
          </p>
          <?php if ($n > 1): ?><p class="sg-aviso">Este paciente tiene <?= $n ?> fichas de dengue en el periodo. Si son la misma enfermedad, coordine con las IPRESS para anular la que sobra; si es una reinfección, deben quedar las dos.</p><?php endif; ?>
          <?php if ($a['sin_dato']): ?><p class="sg-aviso">La ficha no responde «¿Recibe tratamiento ambulatorio?»: la IPRESS debe completarla.</p><?php endif; ?>
          <?php if ($a['alerta_alta']): ?><p class="sg-aviso">Lleva <?= (int) $a['dias'] ?> días internado sin fecha de alta. Confirme con <?= e(nombreEnOracion($a['establecimiento'])) ?> si ya salió y pida que anote el alta en la ficha.</p>
          <?php elseif ($a['alta_txt'] === \App\Models\EstadisticaDengue::SIN_FECHA_ALTA): ?><p class="sg-aviso">Sin fecha de alta registrada: si ya salió de alta, la IPRESS debe anotarla.</p><?php endif; ?>
          <?php foreach ($p['probables_vencidas'] as $pv): ?><p class="sg-aviso">La ficha <?= e($pv['codigo']) ?> sigue en «Probable» desde su notificación hace <?= (int) $pv['dias_probable'] ?> días. <?= $pv['pruebas_pendientes'] ? 'Prueba' . (count($pv['pruebas_pendientes']) === 1 ? '' : 's') . ' pendiente' . (count($pv['pruebas_pendientes']) === 1 ? '' : 's') . ': ' . e(implode(', ', $pv['pruebas_pendientes'])) . '. ' : 'La ficha no tiene ninguna prueba marcada como pendiente. ' ?>Pida a <?= e(nombreEnOracion($pv['establecimiento'])) ?> el resultado de laboratorio y que confirme o descarte el caso.</p><?php endforeach; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if ($total > $maximo): ?><div style="padding:10px 14px;font-size:12px;color:var(--muted)">Se muestran los primeros <?= $maximo ?> de <?= $total ?>. Use el buscador o los filtros para acotar.</div><?php endif; ?>
</div>

<script>
  document.querySelectorAll('.sg-fila').forEach(function (fila) {
    function alternar() {
      var detalle = document.querySelector('[data-sg-detalle="' + fila.dataset.sg + '"]');
      detalle.hidden = !detalle.hidden;
      fila.setAttribute('aria-expanded', detalle.hidden ? 'false' : 'true');
    }
    fila.addEventListener('click', function (e) { if (!e.target.closest('a')) alternar(); });
    fila.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); alternar(); } });
  });
</script>
