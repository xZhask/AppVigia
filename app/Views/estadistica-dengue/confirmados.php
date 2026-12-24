<?php
/**
 * Confirmados recientes de dengue (2026-12-24, pedido de la jefa de
 * Epidemiología): fichas que hoy están en «Confirmado», con la fecha en que
 * se confirmaron, la más reciente primero. Ver EstadisticaDengue::confirmados().
 */
use App\Controllers\EstadisticaDengueController;

$hoy = date('Y-m-d');
$verFicha = \App\Core\Auth::tieneRol('ADMIN');
$maximo = 300;
$total = count($filas);
$porCambio = count(array_filter($filas, fn($f) => $f['origen_confirmacion'] !== 'Registrada como confirmada'));
$parametros = array_filter(['desde' => $filtros['desde'], 'hasta' => $filtros['hasta'], 'red' => $filtros['red_id'] ?? '', 'q' => $filtros['q']], fn($v) => $v !== '' && $v !== null);
$clasesSituacion = [
    'Hospitalizado' => 'sg-hosp', 'Referido' => 'sg-hosp', 'En tratamiento ambulatorio' => 'sg-amb',
    'Sin dato de tratamiento' => 'sg-sindato', 'Fallecido' => 'sg-fall',
];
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
</style>

<div class="page-head">
  <div>
    <div class="page-title">Confirmados recientes de dengue</div>
    <div class="page-desc">Fichas que pasaron a «Confirmado», con la fecha y quién las confirmó · <a href="/estadistica-dengue">Volver a la estadística</a><?php if (!empty($alcance['fijo'])): ?> · <b><?= e($alcance['texto']) ?></b><?php endif; ?></div>
  </div>
  <div class="spacer"></div>
  <div class="ed-descargas">
    <a class="btn btn-primary btn-sm" data-descarga href="/estadistica-dengue/confirmados/exportar?<?= e(http_build_query($parametros)) ?>" title="La lista en Excel, con los datos del paciente. La descarga queda registrada."
       onclick="return confirm('La lista contiene datos personales y de salud de los pacientes. La descarga queda registrada a su nombre. ¿Continuar?')">
      <svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><path d="M7 2.5v7M4 6.5l3 3 3-3M2 11.5h10" stroke="currentColor" stroke-width="1.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Excel</a>
  </div>
</div>

<form class="card ed-filtros" method="get" action="/estadistica-dengue/confirmados">
  <label class="ed-campo" style="flex:2 1 240px"><span>Buscar</span><input type="text" name="q" value="<?= e($filtros['q']) ?>" placeholder="Apellidos, nombres, DNI, CIP o código de ficha"></label>
  <label class="ed-campo"><span>Confirmados desde</span><input type="date" name="desde" value="<?= e($filtros['desde']) ?>" max="<?= e($hoy) ?>"></label>
  <label class="ed-campo"><span>Hasta</span><input type="date" name="hasta" value="<?= e($filtros['hasta']) ?>" max="<?= e($hoy) ?>"></label>
  <?php if (empty($alcance['fijo'])): ?>
  <label class="ed-campo"><span>Macrorregión / red</span>
    <div class="filtro-caja"><select name="red">
      <option value="">Todas</option>
      <?php foreach ($redes as $red): ?><option value="<?= (int) $red['id'] ?>" <?= seleccionado((string) ($filtros['red_id'] ?? ''), $red['id']) ?>><?= e($red['nombre']) ?></option><?php endforeach; ?>
    </select></div></label>
  <?php endif; ?>
  <div class="ed-campo" style="justify-content:flex-end"><button type="submit" class="btn btn-primary btn-sm">Buscar</button></div>
</form>

<div class="card" style="padding:0">
  <div style="padding:12px 14px;font-size:12.5px;color:var(--ink-2)">
    <b><?= $total ?></b> ficha<?= $total === 1 ? '' : 's' ?> de dengue confirmada<?= $total === 1 ? '' : 's' ?> del <?= e(fechaIsoADmy($filtros['desde'])) ?> al <?= e(fechaIsoADmy($filtros['hasta'])) ?><?php if ($total): $yaConfirmadas = $total - $porCambio; ?>: <?= $porCambio ?> <?= $porCambio === 1 ? 'pasó' : 'pasaron' ?> a confirmado y <?= $yaConfirmadas ?> se <?= $yaConfirmadas === 1 ? 'registró ya confirmada' : 'registraron ya confirmadas' ?><?php endif; ?>.
    <span class="sg-sub">Fecha de confirmación: la del último cambio de la ficha a «Confirmado» o, si se registró ya confirmada, la de su registro. Solo fichas que hoy siguen confirmadas.</span>
  </div>
  <div class="dd-desplaza" style="overflow-x:auto">
  <table class="sg-tabla">
    <thead><tr><th>Confirmado</th><th>Paciente</th><th>Condición · grado</th><th>IPRESS que notificó</th><th>Diagnóstico</th><th>Inicio de síntomas · notificación</th><th>Situación hoy</th></tr></thead>
    <tbody>
      <?php if (!$filas): ?><tr><td colspan="7" class="dd-vacio" style="padding:16px">No hay fichas confirmadas con esos filtros.</td></tr><?php endif; ?>
      <?php foreach (array_slice($filas, 0, $maximo) as $f): ?>
      <tr>
        <td><span class="mono"><?= e(fechaIsoADmy(substr($f['fecha_confirmacion'], 0, 10)) . ' ' . substr($f['fecha_confirmacion'], 11, 5)) ?></span>
          <span class="sg-sub"><?= e($f['origen_confirmacion']) ?><?= $f['confirmado_por'] !== '' ? ' · ' . e($f['confirmado_por']) : '' ?></span></td>
        <td><?php if ($verFicha): ?><a href="/casos/<?= (int) $f['id'] ?>"><b><?= e($f['nombre']) ?></b></a><?php else: ?><b><?= e($f['nombre']) ?></b><?php endif; ?><span class="sg-sub"><?= e(implode(' · ', array_filter([$f['codigo'], $f['dni'] !== '' ? 'DNI ' . $f['dni'] : '', $f['cip'] !== '' ? 'CIP ' . $f['cip'] : '']))) ?></span></td>
        <td><?= e(EstadisticaDengueController::condicionDiario($f)) ?><?php if ($f['grado'] !== ''): ?><span class="sg-sub"><?= e($f['grado']) ?></span><?php endif; ?></td>
        <td><?= e(nombreEnOracion($f['establecimiento'])) ?><span class="sg-sub"><?= e($f['red']) ?></span></td>
        <td><?= e($f['tipo']) ?><span class="sg-sub"><?= e(implode(' · ', array_filter([$f['cie10'], $f['autoctono']]))) ?></span></td>
        <td class="mono"><?= $f['inicio_sintomas'] ? e(fechaIsoADmy($f['inicio_sintomas'])) : '—' ?><span class="sg-sub"><?= e(fechaIsoADmy($f['notificacion'])) ?></span></td>
        <td><span class="sg-chip <?= $clasesSituacion[$f['situacion_txt']] ?? '' ?>"><?= e($f['situacion_txt']) ?></span></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if ($total > $maximo): ?><div style="padding:10px 14px;font-size:12px;color:var(--muted)">Se muestran los primeros <?= $maximo ?> de <?= $total ?>. Use el buscador o los filtros para acotar, o descargue el Excel.</div><?php endif; ?>
</div>

<?php if ($descargas): ?>
<div class="card ns-tabla-card" style="margin-top:16px">
  <div class="tarjeta-cab ns-pad"><div><h3>Descargas de esta lista</h3><div class="sub">Quién descargó el Excel (últimas 10)</div></div></div>
  <div class="ns-desplazable">
  <table class="ns-est">
    <thead><tr><th>Fecha y hora</th><th>Usuario</th><th>Detalle</th><th class="n">Fichas</th></tr></thead>
    <tbody>
      <?php foreach ($descargas as $d): ?>
        <tr><td class="mono"><?= e(date('d/m/Y H:i', strtotime($d['creado_en']))) ?></td><td><?= e($d['usuario_nombre']) ?><div class="cell-sub"><?= e(['ADMIN' => 'Administrador', 'ESTADISTICA' => 'Estadística'][$d['rol']] ?? $d['rol']) ?></div></td><td><?= e($d['detalle'] ?? '') ?></td><td class="n mono"><?= (int) $d['filas'] ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php endif; ?>
