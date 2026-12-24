<?php
/**
 * Reporte diario de dengue para la Comandancia General PNP (2026-12-23):
 * hospitalizados, en tratamiento ambulatorio y, aparte, fallecidos del año, a
 * una fecha de corte. Se imprime o guarda en PDF desde el navegador
 * (?imprimir=1 abre el diálogo y queda registrado). Ver
 * EstadisticaDengue::diario() y EstadisticaDengueController::diario().
 */
use App\Controllers\EstadisticaDengueController;
use App\Models\EstadisticaDengue;

$consulta = array_filter(['corte' => $filtros['corte'], 'red' => $filtros['red_id'] ?? ''], fn($v) => $v !== '' && $v !== null);
$q = http_build_query($consulta);
$hoy = date('Y-m-d');
$anio = substr($filtros['corte'], 0, 4);
$dato = fn(?string $v): string => ($v ?? '') !== '' ? e($v) : '<span class="dd-vacio">—</span>';
$fecha = fn(?string $v): string => ($v ?? '') !== '' ? e(fechaIsoADmy($v)) : '<span class="dd-vacio">—</span>';
$porRed = EstadisticaDengueController::porRed($listas);
$bloques = [
    'hospitalizados' => ['Hospitalizados', 'Con ingreso y sin alta a la fecha de corte. Los referidos siguen en la lista hasta su alta.'],
    'ambulatorios'   => ['En tratamiento ambulatorio', 'La IPRESS marcó «¿Recibe tratamiento ambulatorio?» = Sí y no registró la fecha de alta de ese tratamiento. Con «sin dato»: no hospitalizados con inicio de síntomas en los últimos ' . EstadisticaDengue::DIAS_SIN_DATO . ' días cuya ficha no responde la pregunta; la IPRESS debe completarla.'],
    'fallecidos'     => ['Fallecidos en ' . $anio, 'Aparte: fallecidos con fecha de defunción en el año, hasta la fecha de corte.'],
];
$paciente = function (array $f): string {
    $doc = array_filter([$f['dni'] !== '' ? 'DNI ' . $f['dni'] : '', $f['cip'] !== '' ? 'CIP ' . $f['cip'] : '']);
    return '<b>' . e($f['nombre']) . '</b><span class="dd-sub">' . e(implode(' · ', $doc)) . '</span>';
};
?>
<style>
  .dd-hoja{padding:20px 22px 24px}
  .dd-titulo{text-align:center;font-weight:700;font-size:15px;letter-spacing:.02em;margin:0 0 4px}
  .dd-subtitulo{text-align:center;font-size:12px;color:var(--ink-2);margin:0 0 14px}
  .dd-resumen{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px}
  .dd-resumen > div{flex:1 1 160px;border:1px solid var(--line);border-radius:6px;padding:9px 12px}
  .dd-resumen b{display:block;font-size:22px;line-height:1.2;color:var(--ink)}
  .dd-resumen span{font-size:11px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;color:var(--muted)}
  .dd-bloque{margin-top:18px;break-inside:auto}
  .dd-bloque h3{font-size:13.5px;margin:0 0 2px}
  .dd-bloque .dd-nota{font-size:11.5px;color:var(--muted);margin:0 0 8px}
  .dd-tabla{width:100%;border-collapse:collapse}
  .dd-tabla th,.dd-tabla td{border:1px solid var(--line);padding:4px 6px;font-size:11px;text-align:left;vertical-align:top}
  .dd-marco .dd-tabla th{background:var(--surface-2);font-weight:600;font-size:10.5px;color:var(--ink-2);text-transform:none;letter-spacing:0;white-space:normal}
  .dd-desplaza{overflow-x:auto}
  .dd-tabla td.n,.dd-tabla th.n{text-align:right}
  .dd-tabla thead{display:table-header-group}
  .dd-tabla tr{break-inside:avoid}
  .dd-sub{display:block;font-size:10.5px;color:var(--muted);margin-top:1px}
  .dd-vacio{color:var(--muted)}
  .dd-recibido{color:var(--ink-2);font-weight:600}
  .dd-uci{font-weight:700;color:var(--s-confirmado)}
  .dd-falta{color:var(--muted);font-style:italic}
  .dd-sindato{color:var(--ns-warn, #b26a00);font-weight:600;font-style:normal}
  .dd-pie{margin-top:16px;font-size:10.5px;color:var(--muted)}
  .dd-firmas{display:flex;justify-content:flex-end;margin-top:40px;font-size:11px;color:var(--ink-2)}
  .dd-firmas span{border-top:1px solid var(--ink-2);padding-top:6px;min-width:240px;text-align:center}
  @media print{
    @page{size:A4 landscape;margin:8mm}
    body{background:#fff !important}
    .sidebar,.topbar,.no-imprimir{display:none !important}
    .app{display:block !important}
    .view{padding:0 !important;margin:0 !important}
    .dd-marco{border:0 !important;box-shadow:none !important}
    .dd-hoja{padding:0}
    .dd-desplaza{overflow:visible !important}
    .dd-tabla th,.dd-tabla td{font-size:9.5px !important;padding:3px 4px !important}
    .dd-tabla a{color:inherit;text-decoration:none}
  }
</style>

<div class="page-head no-imprimir">
  <div>
    <div class="page-title">Reporte diario de dengue</div>
    <div class="page-desc">Hospitalizados y en tratamiento ambulatorio, para la Comandancia General PNP · <a href="/estadistica-dengue">Volver a la estadística</a><?php if (!empty($alcance['fijo'])): ?> · <b><?= e($alcance['texto']) ?></b><?php endif; ?></div>
  </div>
  <div class="spacer"></div>
  <div class="ed-descargas">
    <a class="btn btn-ghost btn-sm" data-descarga href="/estadistica-dengue/diario/exportar?<?= e($q) ?>"
       onclick="return confirm('El reporte contiene datos personales y de salud de los pacientes. La descarga queda registrada a su nombre. ¿Continuar?')">
      <svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><path d="M7 2.5v7M4 6.5l3 3 3-3M2 11.5h10" stroke="currentColor" stroke-width="1.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Excel</a>
    <a class="btn btn-primary btn-sm" href="/estadistica-dengue/diario?<?= e(http_build_query($consulta + ['imprimir' => '1'])) ?>"
       onclick="return confirm('El reporte contiene datos personales y de salud de los pacientes. La impresión o el PDF quedan registrados a su nombre. ¿Continuar?')">
      <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v7H6z"/></svg>Imprimir / PDF</a>
  </div>
</div>

<form class="card ed-filtros no-imprimir" method="get" action="/estadistica-dengue/diario">
  <label class="ed-campo"><span>Fecha de corte</span><input type="date" name="corte" value="<?= e($filtros['corte']) ?>" max="<?= e($hoy) ?>"></label>
  <?php if (empty($alcance['fijo'])): ?>
  <label class="ed-campo"><span>Macrorregión / red</span>
    <div class="filtro-caja"><select name="red" onchange="this.form.submit()">
      <option value="">Todas</option>
      <?php foreach ($redes as $red): ?><option value="<?= (int) $red['id'] ?>" <?= seleccionado((string) ($filtros['red_id'] ?? ''), $red['id']) ?>><?= e($red['nombre']) ?></option><?php endforeach; ?>
    </select></div></label>
  <?php endif; ?>
  <button type="submit" class="btn btn-primary btn-sm">Aplicar</button>
</form>

<div class="card dd-marco">
  <div class="dd-hoja">
    <p class="dd-titulo">DIRECCIÓN DE SANIDAD POLICIAL · ÁREA DE EPIDEMIOLOGÍA</p>
    <p class="dd-subtitulo">Reporte diario de casos de dengue en efectivos y derechohabientes · hospitalizados y en tratamiento ambulatorio<br>
      Fecha de corte: <b><?= e(fechaIsoADmy($filtros['corte'])) ?></b> · Macrorregión / red: <b><?= e($encabezado['Macrorregión / red']) ?></b><?php if (isset($encabezado['Establecimiento'])): ?> · Establecimiento: <b><?= e($encabezado['Establecimiento']) ?></b><?php endif; ?> · Generado: <?= e($encabezado['Generado']) ?></p>

    <div class="dd-resumen">
      <div><span>Hospitalizados</span><b><?= count($listas['hospitalizados']) ?></b></div>
      <?php $sinDato = count(array_filter($listas['ambulatorios'], fn($f) => $f['sin_dato'])); ?>
      <div><span>En tratamiento ambulatorio</span><b><?= count($listas['ambulatorios']) ?></b><?php if ($sinDato): ?><em class="dd-sub dd-sindato"><?= $sinDato ?> sin dato de tratamiento</em><?php endif; ?></div>
      <div><span>Total en seguimiento</span><b><?= count($listas['hospitalizados']) + count($listas['ambulatorios']) ?></b></div>
      <div><span>Fallecidos en <?= e($anio) ?></span><b><?= count($listas['fallecidos']) ?></b></div>
    </div>

    <?php if ($porRed): ?>
    <table class="dd-tabla" style="max-width:620px">
      <thead><tr><th>Macrorregión / red</th><th class="n">Hospitalizados</th><th class="n">Ambulatorios</th><th class="n">Fallecidos</th></tr></thead>
      <tbody>
        <?php foreach ($porRed as $r): ?><tr><td><?= e($r['red']) ?></td><td class="n mono"><?= $r['hospitalizados'] ?></td><td class="n mono"><?= $r['ambulatorios'] ?></td><td class="n mono"><?= $r['fallecidos'] ?></td></tr><?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>

    <?php foreach ($bloques as $clave => [$titulo, $nota]): $lista = $listas[$clave]; ?>
    <section class="dd-bloque">
      <h3><?= e($titulo) ?> (<?= count($lista) ?>)</h3>
      <p class="dd-nota"><?= e($nota) ?></p>
      <div class="dd-desplaza">
      <table class="dd-tabla">
        <thead><tr>
          <th>N.°</th><th>Macrorregión / red · IPRESS</th><th>Apellidos y nombres</th><th>Grado</th><th>Condición</th><th>Edad · sexo</th>
          <th>Diagnóstico</th><th>Inicio de síntomas</th>
          <?php if ($clave === 'hospitalizados'): ?><th>Hospitalización</th><th>Lugar · servicio</th><th>UCI</th><th>Fecha de alta</th>
          <?php elseif ($clave === 'ambulatorios'): ?><th>Notificación</th><th class="n">Días desde el inicio</th><th>Fecha de alta del tratamiento</th>
          <?php else: ?><th>Defunción</th><th>Relacionado a la arbovirosis</th><?php endif; ?>
        </tr></thead>
        <tbody>
          <?php if (!$lista): ?><tr><td colspan="12" class="dd-vacio" style="padding:12px">Ninguno a la fecha de corte.</td></tr><?php endif; ?>
          <?php foreach ($lista as $i => $f): ?>
          <tr>
            <td class="mono"><?php if (empty($f['recibido'])): ?><a class="no-imprimir-enlace" href="/casos/<?= (int) $f['id'] ?>" title="Abrir la ficha <?= e($f['codigo']) ?>"><?= $i + 1 ?></a><?php else: ?><span title="Ficha <?= e($f['codigo']) ?> de otra IPRESS"><?= $i + 1 ?></span><?php endif; ?></td>
            <td><?= $dato($f['red']) ?><span class="dd-sub"><?= e(nombreEnOracion($f['establecimiento'])) ?></span><?php if (!empty($f['recibido'])): ?><span class="dd-sub dd-recibido">Referido a su IPRESS · ficha <?= e($f['codigo']) ?></span><?php endif; ?></td>
            <td><?= $paciente($f) ?></td>
            <td><?= $dato($f['grado']) ?><?php if ($f['unidad'] !== ''): ?><span class="dd-sub"><?= e($f['unidad']) ?></span><?php endif; ?></td>
            <td><?= e(EstadisticaDengueController::condicionDiario($f)) ?></td>
            <td><?= $dato($f['edad']) ?><span class="dd-sub"><?= e($f['sexo_texto']) ?></span></td>
            <td><b class="mono"><?= e($f['cie10']) ?></b> <?= e($f['tipo']) ?><span class="dd-sub"><?= e($f['clasificacion_txt']) ?></span></td>
            <td class="mono"><?= $fecha($f['inicio_sintomas']) ?></td>
            <?php if ($clave === 'hospitalizados'): ?>
              <td class="mono"><?= $fecha($f['fecha_hosp']) ?><?php if ($f['dias'] !== null): ?><span class="dd-sub"><?= $f['dias'] ?> día<?= $f['dias'] === 1 ? '' : 's' ?></span><?php endif; ?><?php if ($f['situacion_txt'] === 'Referido'): ?><span class="dd-sub">Referido</span><?php endif; ?></td>
              <td><?= $dato($f['lugar']) ?><?php if ($f['servicio'] !== '' || $f['cama'] !== ''): ?><span class="dd-sub"><?= e(implode(' · ', array_filter([$f['servicio'], $f['cama'] !== '' ? 'cama ' . $f['cama'] : '']))) ?></span><?php endif; ?></td>
              <td><?= $f['uci'] ? '<span class="dd-uci">Sí</span>' . ($f['fecha_uci'] ? '<span class="dd-sub mono">' . e(fechaIsoADmy($f['fecha_uci'])) . '</span>' : '') : 'No' ?></td>
              <td class="<?= $f['alta_txt'] === EstadisticaDengue::SIN_FECHA_ALTA ? 'dd-falta' : 'mono' ?>"><?= e($f['alta_txt']) ?></td>
            <?php elseif ($clave === 'ambulatorios'): ?>
              <td class="mono"><?= $fecha($f['notificacion']) ?></td>
              <td class="n mono"><?= $f['dias'] ?? '—' ?></td>
              <td class="<?= $f['sin_dato'] ? 'dd-sindato' : ($f['alta_txt'] === EstadisticaDengue::SIN_FECHA_ALTA ? 'dd-falta' : 'mono') ?>"><?= e($f['alta_txt']) ?></td>
            <?php else: ?>
              <td class="mono"><?= $fecha($f['fecha_defuncion']) ?></td>
              <td><?= $dato($f['fallecido_relacionado']) ?></td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </section>
    <?php endforeach; ?>

    <?php if (($alcance['fijo'] ?? null) === 'IPRESS'): ?>
    <p class="dd-pie">Incluye, en hospitalizados y fallecidos, a los pacientes que su IPRESS hospitalizó en fichas de otra («Referido a su IPRESS»): la ficha sigue siendo de quien notificó.</p>
    <?php endif; ?>
    <p class="dd-pie"><?= e(EstadisticaDengueController::NOTA_DIARIO) ?></p>
    <div class="dd-firmas"><span>Firma y sello</span></div>
  </div>
</div>

<?php if ($descargas): ?>
<div class="card ns-tabla-card no-imprimir" style="margin-top:16px">
  <div class="tarjeta-cab ns-pad"><div><h3>Descargas del reporte diario</h3><div class="sub">Quién imprimió o descargó el reporte (últimas 10)</div></div></div>
  <div class="ns-desplazable">
  <table class="ns-est">
    <thead><tr><th>Fecha y hora</th><th>Usuario</th><th>Detalle</th><th class="n">Personas</th></tr></thead>
    <tbody>
      <?php foreach ($descargas as $d): ?>
        <tr><td class="mono"><?= e(date('d/m/Y H:i', strtotime($d['creado_en']))) ?></td><td><?= e($d['usuario_nombre']) ?><div class="cell-sub"><?= e(['ADMIN' => 'Administrador', 'ESTADISTICA' => 'Estadística'][$d['rol']] ?? $d['rol']) ?></div></td><td><?= e($d['detalle'] ?? '') ?></td><td class="n mono"><?= (int) $d['filas'] ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php endif; ?>

<?php if ($imprimir): ?>
<script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>
