<?php
// Estadística de dengue (2026-12-19). Ver EstadisticaDengueController y EstadisticaDengue.
use App\Models\EstadisticaDengue;

$i = $indicadores;
$tipos = EstadisticaDengue::TIPOS;
$consulta = array_filter([
    'desde' => $filtros['desde'], 'hasta' => $filtros['hasta'], 'red' => $filtros['red_id'] ?? '',
    'establecimiento' => $filtros['establecimiento_id'] ?? '', 'agrupar' => $filtros['agrupar'],
], fn($v) => $v !== '' && $v !== null);
$url = fn(string $ruta, array $cambios = []): string => $ruta . (($q = http_build_query(array_filter(array_merge($consulta, $cambios), fn($v) => $v !== '' && $v !== null))) !== '' ? '?' . $q : '');
$rapidos = ['hoy' => 'Hoy', '7' => 'Últimos 7 días', '30' => 'Últimos 30 días', 'mes' => 'Mes actual', 'anio' => 'Año ' . date('Y')];
$numero = fn(int $n): string => number_format($n, 0, ',', ' ');
$colorTipo = ['A97.0' => 'var(--dg0)', 'A97.1' => 'var(--dg1)', 'A97.2' => 'var(--dg2)'];
$periodoTxt = $filtros['desde'] === $filtros['hasta'] ? fechaIsoADmy($filtros['desde']) : fechaIsoADmy($filtros['desde']) . ' al ' . fechaIsoADmy($filtros['hasta']);
$nombresDia = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
$hoy = date('Y-m-d');
?>
<div class="page-head">
  <div>
    <div class="page-title">Estadística de dengue</div>
    <div class="page-desc">Fichas de dengue que registran las IPRESS · por fecha de notificación · <?= e($periodoTxt) ?><?php if (!empty($alcance['fijo'])): ?> · <b><?= e($alcance['texto']) ?></b><?php endif; ?></div>
  </div>
  <div class="spacer"></div>
  <div class="ed-descargas">
    <a class="btn btn-ghost btn-sm" href="/estadistica-dengue/diario<?= !empty($filtros['red_id']) ? '?red=' . (int) $filtros['red_id'] : '' ?>" title="Hospitalizados y en tratamiento ambulatorio a una fecha de corte, con nombres, para la Comandancia General PNP.">Reporte diario</a>
    <a class="btn btn-ghost btn-sm" href="/estadistica-dengue/seguimiento<?= !empty($filtros['red_id']) ? '?red=' . (int) $filtros['red_id'] : '' ?>" title="Evolución de cada paciente con un buscador: situación de hoy y línea de tiempo.">Seguimiento de pacientes</a>
    <a class="btn btn-ghost btn-sm" href="/estadistica-dengue/confirmados<?= !empty($filtros['red_id']) ? '?red=' . (int) $filtros['red_id'] : '' ?>" title="Fichas que pasaron a Confirmado, con la fecha y quién las confirmó.">Confirmados recientes</a>
    <a class="btn btn-ghost btn-sm" data-descarga href="<?= e($url('/estadistica-dengue/exportar')) ?>" title="Indicadores, casos por IPRESS, IPRESS por día y tendencia. Sin datos de pacientes.">
      <svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><path d="M7 2.5v7M4 6.5l3 3 3-3M2 11.5h10" stroke="currentColor" stroke-width="1.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Excel de cifras</a>
    <a class="btn btn-primary btn-sm" data-descarga href="<?= e($url('/estadistica-dengue/exportar-casos')) ?>" title="Una fila por ficha, con los datos del paciente. La descarga queda registrada."
       onclick="return confirm('La base nominal contiene datos personales y de salud de los pacientes. La descarga queda registrada a su nombre. ¿Continuar?')">
      <svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><path d="M7 2.5v7M4 6.5l3 3 3-3M2 11.5h10" stroke="currentColor" stroke-width="1.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Base nominal (Excel)</a>
  </div>
</div>

<form class="card ed-filtros" method="get" action="/estadistica-dengue">
  <nav class="seg-periodo" aria-label="Periodo rápido">
    <?php foreach ($rapidos as $clave => $etiqueta): $on = $filtros['rapido'] === (string) $clave; ?>
      <a href="<?= e('/estadistica-dengue?' . http_build_query(array_filter(['rapido' => $clave, 'red' => $filtros['red_id'] ?? '', 'establecimiento' => $filtros['establecimiento_id'] ?? ''], fn($v) => $v !== '' && $v !== null))) ?>" class="<?= $on ? 'on' : '' ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= e($etiqueta) ?></a>
    <?php endforeach; ?>
  </nav>
  <label class="ed-campo"><span>Desde</span><input type="date" name="desde" value="<?= e($filtros['desde']) ?>" max="<?= e($hoy) ?>"></label>
  <label class="ed-campo"><span>Hasta</span><input type="date" name="hasta" value="<?= e($filtros['hasta']) ?>" max="<?= e($hoy) ?>"></label>
  <?php if (empty($alcance['fijo'])): ?>
  <label class="ed-campo"><span>Macrorregión / red</span>
    <div class="filtro-caja"><select name="red" onchange="if(this.form.establecimiento)this.form.establecimiento.value='';this.form.submit()">
      <option value="">Todas</option>
      <?php foreach ($redes as $red): ?><option value="<?= (int) $red['id'] ?>" <?= seleccionado((string) ($filtros['red_id'] ?? ''), $red['id']) ?>><?= e($red['nombre']) ?></option><?php endforeach; ?>
    </select></div></label>
  <?php endif; ?>
  <?php if (($alcance['fijo'] ?? null) !== 'IPRESS'): ?>
  <label class="ed-campo ed-campo-ancho"><span>Establecimiento</span>
    <div class="filtro-caja"><select name="establecimiento" onchange="this.form.submit()">
      <option value="">Todos</option>
      <?php foreach ($establecimientos as $est): ?><option value="<?= (int) $est['id'] ?>" <?= seleccionado((string) ($filtros['establecimiento_id'] ?? ''), $est['id']) ?>><?= e(nombreEnOracion($est['nombre'])) ?></option><?php endforeach; ?>
    </select></div></label>
  <?php endif; ?>
  <?php if ($filtros['agrupar'] !== ''): ?><input type="hidden" name="agrupar" value="<?= e($filtros['agrupar']) ?>"><?php endif; ?>
  <button type="submit" class="btn btn-primary btn-sm">Aplicar</button>
</form>

<div class="ed-kpis">
  <div class="card metric">
    <div class="eyebrow">Casos</div>
    <div class="metric-val"><?= $numero($i['casos']) ?></div>
    <div class="metric-meta"><?= $i['hoy_en_rango'] && $filtros['desde'] !== $filtros['hasta'] ? 'Hoy: <b>' . $i['hoy'] . '</b> · ' : '' ?>sin descartados</div>
  </div>
  <div class="card metric">
    <div class="eyebrow">Personas</div>
    <div class="metric-val"><?= $numero($i['personas']) ?></div>
    <div class="metric-meta">pacientes distintos</div>
  </div>
  <div class="card metric">
    <div class="eyebrow">IPRESS con casos</div>
    <div class="metric-val"><?= $numero($i['ipress_con_casos']) ?></div>
    <div class="metric-meta">de <?= $totalEstablecimientos ?> establecimiento<?= $totalEstablecimientos === 1 ? '' : 's' ?></div>
  </div>
  <div class="card metric">
    <div class="eyebrow">Fallecidos</div>
    <div class="metric-val"><?= $numero($i['fallecidos']) ?></div>
    <div class="metric-meta">Letalidad <?= $i['letalidad'] === null ? '—' : number_format($i['letalidad'] * 100, 2, ',', ' ') . ' %' ?></div>
  </div>
</div>

<div class="card ed-tira" role="list" aria-label="Detalle de los casos del periodo">
  <?php foreach ($tipos as $codigo => $nombre): ?>
    <div role="listitem"><span class="ed-tira-lbl"><i style="background:<?= $colorTipo[$codigo] ?>" aria-hidden="true"></i><?= e($nombre) ?> <small class="mono"><?= $codigo ?></small></span><b class="mono"><?= $numero($i['por_tipo'][$codigo]) ?></b></div>
  <?php endforeach; ?>
  <div role="listitem"><span class="ed-tira-lbl">Probables</span><b class="mono"><?= $numero($i['probables']) ?></b></div>
  <div role="listitem"><span class="ed-tira-lbl">Confirmados</span><b class="mono"><?= $numero($i['confirmados']) ?></b></div>
  <div role="listitem"><span class="ed-tira-lbl">Hospitalizados</span><b class="mono"><?= $numero($i['hospitalizados']) ?></b></div>
  <div role="listitem"><span class="ed-tira-lbl">Referidos</span><b class="mono"><?= $numero($i['referidos']) ?></b></div>
  <div role="listitem" class="ed-aparte" title="Fichas descartadas: se muestran como dato, no suman en casos ni personas"><span class="ed-tira-lbl">Descartados <small>(aparte)</small></span><b class="mono"><?= $numero($i['descartados']) ?></b></div>
</div>

<?php if ($febrilesSinFicha): $totalFeb = array_sum(array_column($febrilesSinFicha, 'n')); ?>
  <div class="ed-alerta" role="note">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17h.01"/></svg>
    <div><b><?= $totalFeb ?> febril<?= $totalFeb === 1 ? '' : 'es' ?> con diagnóstico de dengue sin ficha</b> en el periodo, de
      <?= e(implode(', ', array_map(fn($f) => nombreEnOracion($f['nombre']) . ' (' . $f['n'] . ')', array_slice($febrilesSinFicha, 0, 6)))) ?><?= count($febrilesSinFicha) > 6 ? ' y ' . (count($febrilesSinFicha) - 6) . ' más' : '' ?>.
      No suman en los casos hasta que la IPRESS llene la ficha de dengue («Pasar a ficha MINSA»).</div>
  </div>
<?php endif; ?>

<?php
// ---------- Tendencia: barras apiladas por tipo ----------
$t = $tendencia;
$puntos = $t['puntos'];
$n = count($puntos);
$W = 900; $H = 250; $ml = 34; $mr = 10; $mt = 14; $mb = 28;
$iw = $W - $ml - $mr; $ih = $H - $mt - $mb;
$tope = max(3, max(array_column($puntos, 'total') ?: [0]));
$paso = $tope <= 6 ? 1 : ($tope <= 12 ? 2 : (int) ceil($tope / 5));
$tope = (int) (ceil($tope / $paso) * $paso);
$bw = $iw / max(1, $n);
$x = fn(int $k) => $ml + $k * $bw;
$y = fn(float $v) => $mt + $ih - $v / $tope * $ih;
$cadaEtiqueta = max(1, (int) ceil($n / 16));
$barra = min(36, $bw * 0.7);
?>
<div class="card tarjeta ed-tendencia">
  <div class="tarjeta-cab">
    <div><h3>Tendencia de casos</h3><div class="sub">Casos sin descartados, por <?= $t['agrupar'] === 'dia' ? 'día' : 'semana epidemiológica' ?> de notificación y tipo de dengue</div></div>
    <div class="spacer"></div>
    <nav class="seg-periodo vista-modo" aria-label="Agrupar la tendencia">
      <a class="<?= $t['agrupar'] === 'dia' ? 'on' : '' ?>" href="<?= e($url('/estadistica-dengue', ['agrupar' => 'dia'])) ?>">Por día</a>
      <a class="<?= $t['agrupar'] === 'se' ? 'on' : '' ?>" href="<?= e($url('/estadistica-dengue', ['agrupar' => 'se'])) ?>">Por SE</a>
    </nav>
  </div>
  <?php if ($i['casos'] === 0): ?>
    <p class="vacio-tarjeta">Sin casos de dengue en el periodo.</p>
  <?php else: ?>
  <svg class="curva ed-curva" viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="Casos de dengue por <?= $t['agrupar'] === 'dia' ? 'día' : 'semana' ?> y tipo; el detalle está en la tabla de abajo">
    <?php for ($v = 0; $v <= $tope; $v += $paso): ?>
      <line x1="<?= $ml ?>" x2="<?= $W - $mr ?>" y1="<?= $y($v) ?>" y2="<?= $y($v) ?>" stroke="var(--line-2)"/>
      <text x="<?= $ml - 6 ?>" y="<?= $y($v) + 3 ?>" text-anchor="end"><?= $v ?></text>
    <?php endfor; ?>
    <?php foreach ($puntos as $k => $p):
      $base = 0;
      $cx = $x($k) + ($bw - $barra) / 2;
      $detalle = implode(' · ', array_map(fn($c) => $tipos[$c] . ': ' . $p['por_tipo'][$c], array_keys($tipos)));
      $segmentos = array_values(array_filter(array_keys($tipos), fn($c) => $p['por_tipo'][$c] > 0));
      foreach ($segmentos as $s => $codigo):
        $valor = $p['por_tipo'][$codigo];
        $alto = $y($base) - $y($base + $valor);
        $ultimo = $s === count($segmentos) - 1;
        // 2px de separación entre segmentos; el de arriba, con la punta redondeada.
        $hueco = $s > 0 ? 2 : 0; ?>
        <?php if ($ultimo && $alto > 4): ?>
          <path d="M<?= $cx ?> <?= $y($base) - $hueco ?> V<?= $y($base + $valor) + 4 ?> Q<?= $cx ?> <?= $y($base + $valor) ?> <?= $cx + 4 ?> <?= $y($base + $valor) ?> H<?= $cx + $barra - 4 ?> Q<?= $cx + $barra ?> <?= $y($base + $valor) ?> <?= $cx + $barra ?> <?= $y($base + $valor) + 4 ?> V<?= $y($base) - $hueco ?> Z" fill="<?= $colorTipo[$codigo] ?>"/>
        <?php else: ?>
          <rect x="<?= $cx ?>" y="<?= $y($base + $valor) ?>" width="<?= $barra ?>" height="<?= max(0, $alto - $hueco) ?>" fill="<?= $colorTipo[$codigo] ?>"/>
        <?php endif; ?>
      <?php $base += $valor; endforeach; ?>
      <rect class="hit" x="<?= $x($k) ?>" y="<?= $mt ?>" width="<?= $bw ?>" height="<?= $ih ?>" fill="transparent"><title><?= e($p['etiqueta']) ?>: <?= $p['total'] ?> caso<?= $p['total'] === 1 ? '' : 's' ?> (<?= e($detalle) ?>)</title></rect>
      <?php if ($k % $cadaEtiqueta === 0 || $k === $n - 1): ?>
        <text x="<?= $x($k) + $bw / 2 ?>" y="<?= $H - 9 ?>" text-anchor="middle"><?= e($p['etiqueta']) ?></text>
      <?php endif; ?>
    <?php endforeach; ?>
    <line x1="<?= $ml ?>" x2="<?= $W - $mr ?>" y1="<?= $y(0) ?>" y2="<?= $y(0) ?>" stroke="var(--line)"/>
  </svg>
  <div class="leyenda">
    <?php foreach ($tipos as $codigo => $nombre): ?><span><i style="background:<?= $colorTipo[$codigo] ?>"></i><?= e($nombre) ?> (<?= $codigo ?>)</span><?php endforeach; ?>
  </div>
  <details class="ed-tabla-datos">
    <summary>Ver los datos como tabla</summary>
    <div class="ns-desplazable"><table class="ns-est">
      <thead><tr><th><?= $t['agrupar'] === 'dia' ? 'Día' : 'Semana' ?></th><?php foreach ($tipos as $codigo => $nombre): ?><th class="n"><?= e($nombre) ?></th><?php endforeach; ?><th class="n">Total</th></tr></thead>
      <tbody><?php foreach ($puntos as $p): if (!$p['total']) { continue; } ?><tr><td><?= e($p['etiqueta']) ?></td><?php foreach ($tipos as $codigo => $nombre): ?><td class="n mono"><?= $p['por_tipo'][$codigo] ?></td><?php endforeach; ?><td class="n mono"><b><?= $p['total'] ?></b></td></tr><?php endforeach; ?></tbody>
    </table></div>
  </details>
  <?php endif; ?>
</div>

<div class="card ns-tabla-card">
  <div class="tarjeta-cab ns-pad">
    <div><h3>Casos por IPRESS</h3><div class="sub">IPRESS con fichas de dengue en el periodo · los descartados van aparte</div></div>
  </div>
  <div class="ns-desplazable">
  <table class="ns-est ed-ipress">
    <thead>
      <tr><th>Establecimiento</th><th class="n">Casos</th><th class="n">Personas</th>
        <?php foreach ($tipos as $codigo => $nombre): ?><th class="n" title="<?= e($nombre) ?>"><?= $codigo ?></th><?php endforeach; ?>
        <th class="n">Prob.</th><th class="n">Conf.</th><th class="n">Desc.</th><th class="n">Hosp.</th><th class="n">Ref.</th><th class="n">Fall.</th><th>Última ficha</th></tr>
    </thead>
    <tbody>
      <?php if (!$porIpress): ?>
        <tr><td colspan="<?= 11 + count($tipos) ?>" class="ns-vacio">Ninguna IPRESS registró fichas de dengue en el periodo.</td></tr>
      <?php endif; ?>
      <?php foreach ($porIpress as $f): ?>
        <tr>
          <td><div class="pt-name"><?= e(nombreEnOracion($f['nombre'])) ?></div><div class="cell-sub"><?= e($f['red_nombre'] ?? 'Sin macrorregión / red') ?></div></td>
          <td class="n mono"><b><?= $f['casos'] ?></b></td><td class="n mono"><?= $f['personas'] ?></td>
          <?php foreach ($tipos as $codigo => $nombre): ?><td class="n mono"><?= $f['por_tipo'][$codigo] ?: '—' ?></td><?php endforeach; ?>
          <td class="n mono"><?= $f['probables'] ?: '—' ?></td><td class="n mono"><?= $f['confirmados'] ?: '—' ?></td>
          <td class="n mono ed-tenue"><?= $f['descartados'] ?: '—' ?></td>
          <td class="n mono"><?= $f['hospitalizados'] ?: '—' ?></td><td class="n mono"><?= $f['referidos'] ?: '—' ?></td><td class="n mono"><?= $f['fallecidos'] ?: '—' ?></td>
          <td class="mono"><?= $f['ultima'] ? e(fechaIsoADmy($f['ultima'])) : '—' ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>


<?php $g = $grilla; ?>
<div class="card ns-tabla-card ed-grilla">
  <div class="tarjeta-cab ns-pad">
    <div><h3>Reporte diario por IPRESS</h3>
      <div class="sub">Fichas de dengue de cada día (cualquier clasificación) o la marca «sin casos» de la IPRESS<?= $g['recortada'] ? ' · últimos ' . EstadisticaDengue::DIAS_GRILLA . ' días del periodo' : '' ?></div></div>
    <div class="spacer"></div>
    <div class="ed-hoy" aria-label="Estado del <?= e(fechaIsoADmy($g['ultimoDia'])) ?>">
      <span class="ed-hoy-lbl"><?= $g['ultimoDia'] === $hoy ? 'Hoy' : e(fechaIsoADmy($g['ultimoDia'])) ?>:</span>
      <span><i class="fc CON">n</i><b class="mono"><?= $g['conteo']['CON'] ?></b> con casos</span>
      <span><i class="fc SIN">0</i><b class="mono"><?= $g['conteo']['SIN'] ?></b> sin casos</span>
      <?php if ($g['conteo']['ATN']): ?><span><i class="fc ATN">—</i><b class="mono"><?= $g['conteo']['ATN'] ?></b> sin atención</span><?php endif; ?>
      <span><i class="fc NR">·</i><b class="mono"><?= $g['conteo']['NR'] ?></b> sin reporte</span>
    </div>
  </div>
  <div class="fc-leyenda">
    <span><i class="fc CON">3</i>Fichas de dengue registradas (cantidad)</span><span><i class="fc SIN">0</i>Marcó sin casos</span>
    <span><i class="fc SIN tarde">0</i>Marcó fuera de plazo</span><span><i class="fc ATN">—</i>Sin atención (nivel I)</span><span><i class="fc NR">·</i>Sin reporte</span>
  </div>
  <div class="ns-desplazable ed-grilla-scroll">
  <table class="ns-est fc-tabla">
    <thead><tr><th>Establecimiento</th>
      <?php foreach ($g['dias'] as $d): ?><th class="fc-dia<?= $d === $hoy ? ' hoy' : '' ?>"><?= $nombresDia[(int) date('w', strtotime($d))] ?><small><?= date('d/m', strtotime($d)) ?></small></th><?php endforeach; ?>
      <th class="n">Días con casos</th><th class="n">Sin reporte</th></tr></thead>
    <tbody>
      <?php if (!$g['filas']): ?>
        <tr><td colspan="<?= count($g['dias']) + 3 ?>" class="ns-vacio">Sin establecimientos con este filtro.</td></tr>
      <?php endif; ?>
      <?php foreach ($g['filas'] as $fila): ?>
        <tr>
          <td><div class="pt-name"><?= e(nombreEnOracion($fila['nombre'])) ?></div><div class="cell-sub"><?= e($fila['red_nombre'] ?? 'Sin macrorregión / red') ?></div></td>
          <?php foreach ($fila['celdas'] as $d => $c):
            $texto = match ($c['estado']) {
                'CON' => $c['n'] . ' ficha' . ($c['n'] === 1 ? '' : 's') . ' de dengue',
                'SIN' => 'sin casos' . ($c['tardia'] ? ', marcado fuera de plazo' : ''),
                'ATN' => 'sin atención (' . $c['motivo'] . ')',
                'NR'  => 'sin reporte',
                default => 'aún no llega',
            };
            $etiqueta = $nombresDia[(int) date('w', strtotime($d))] . ' ' . date('d/m', strtotime($d)) . ': ' . $texto; ?>
            <td class="fc-dia<?= $d === $hoy ? ' hoy' : '' ?>">
              <?php if ($c['estado'] === 'FUT'): ?>
                <span class="sr-only"><?= e($etiqueta) ?></span>
              <?php else: ?>
                <span class="fc <?= $c['estado'] ?><?= $c['tardia'] ? ' tarde' : '' ?>" title="<?= e($etiqueta) ?>" role="img" aria-label="<?= e($etiqueta) ?>"><?= match ($c['estado']) { 'CON' => $c['n'], 'SIN' => '0', 'ATN' => '—', default => '·' } ?></span>
              <?php endif; ?>
            </td>
          <?php endforeach; ?>
          <td class="n mono"><?= $fila['resumen']['CON'] ?: '—' ?></td>
          <td class="n mono"><?= $fila['resumen']['NR'] ?: '—' ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<?php if (\App\Core\Auth::tieneRol('ADMIN')): ?>
<div class="card ns-tabla-card">
  <div class="tarjeta-cab ns-pad"><div><h3>Descargas de la base nominal</h3><div class="sub">Quién descargó los datos de pacientes de dengue (últimas 15)</div></div></div>
  <div class="ns-desplazable">
  <table class="ns-est">
    <thead><tr><th>Fecha y hora</th><th>Usuario</th><th>Filtros</th><th class="n">Filas</th></tr></thead>
    <tbody>
      <?php if (!$descargas): ?><tr><td colspan="4" class="ns-vacio">Nadie ha descargado la base nominal todavía.</td></tr><?php endif; ?>
      <?php foreach ($descargas as $d): ?>
        <tr><td class="mono"><?= e(date('d/m/Y H:i', strtotime($d['creado_en']))) ?></td><td><?= e($d['usuario_nombre']) ?><div class="cell-sub"><?= e(['ADMIN' => 'Administrador', 'ESTADISTICA' => 'Estadística'][$d['rol']] ?? $d['rol']) ?></div></td><td><?= e($d['detalle'] ?? '') ?></td><td class="n mono"><?= (int) $d['filas'] ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php endif; ?>
