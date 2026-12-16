<?php
/**
 * Base de laboratorio (2026-12-17): resumen y vista previa; la base
 * completa, con todas sus columnas, es el Excel. Ver BaseLaboratorio.
 */
use App\Models\BaseLaboratorio;

$limite = 300;
$casos = [];
foreach ($filas as $f) {
    $casos[$f['id']] = $f;
}
$porTipo = array_count_values(array_map(fn($c) => $c['tipo_dx'] ?: 'Sin dato', $casos));
arsort($porTipo);
$conMuestra = array_filter($filas, fn($f) => $f['numero'] !== null);
$sinResultado = array_filter($conMuestra, fn($f) => $f['resultado'] === '');
$porEntrega = array_count_values(array_map(fn($c) => $c['entrega'] ?: 'Sin registrar', $casos));
arsort($porEntrega);
?>
<div class="page-head">
  <div>
    <div class="page-title"><?= e(BaseLaboratorio::NOMBRE) ?></div>
    <div class="page-desc">Una fila por muestra, con su resultado, la hospitalización y la entrega del resultado. Incluye los descartados.</div>
  </div>
  <div class="spacer"></div>
  <a class="btn btn-ghost" href="/reportes?vista=formatos">Volver a Reportes</a>
</div>

<?php $accion = '/reportes/base-laboratorio'; $soloPeriodo = !$esAdmin; require __DIR__ . '/../partials/sabana-filtros.php'; ?>

<div class="ns-kpis">
  <div class="card ns-kpi"><div class="eyebrow">Casos</div><div class="ns-kpi-v mono"><?= count($casos) ?></div></div>
  <div class="card ns-kpi"><div class="eyebrow">Muestras o pruebas</div><div class="ns-kpi-v mono"><?= count($conMuestra) ?></div></div>
  <div class="card ns-kpi"><div class="eyebrow">Sin resultado</div><div class="ns-kpi-v mono"><?= count($sinResultado) ?></div></div>
  <div class="card ns-kpi"><div class="eyebrow">Hospitalizados</div><div class="ns-kpi-v mono"><?= count(array_filter($casos, fn($c) => $c['hospitalizado'] === 'SI')) ?></div></div>
</div>

<?php if ($casos): ?>
  <div class="sab-resumen">
    <div class="card"><div class="eyebrow">Tipo de diagnóstico</div><ul>
      <?php foreach ($porTipo as $tipo => $n): ?><li><span><?= e($tipo) ?></span><b class="mono"><?= $n ?></b></li><?php endforeach; ?>
    </ul></div>
    <div class="card"><div class="eyebrow">Entrega del resultado</div><ul>
      <?php foreach ($porEntrega as $entrega => $n): ?><li><span><?= e($entrega) ?></span><b class="mono"><?= $n ?></b></li><?php endforeach; ?>
    </ul></div>
    <div class="card"><div class="eyebrow">Casos sin muestras registradas</div><ul>
      <li><span>Sin muestra ni prueba</span><b class="mono"><?= count(array_filter($casos, fn($c) => $c['muestras_del_caso'] === 0)) ?></b></li>
      <li><span>Con una o más</span><b class="mono"><?= count(array_filter($casos, fn($c) => $c['muestras_del_caso'] > 0)) ?></b></li>
    </ul></div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <div><h3>Vista previa</h3><div class="sub"><?= count($filas) > $limite ? 'Primeras ' . $limite . ' de ' . count($filas) . ' filas' : count($filas) . ' fila(s)' ?> · algunas columnas; el Excel trae las 41</div></div>
    <div class="spacer"></div>
    <a class="btn btn-primary btn-sm" data-descarga href="/reportes/base-laboratorio/exportar?<?= e($queryFiltros) ?>">
      <svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><path d="M7 2.5v7M4 6.5l3 3 3-3M2 11.5h10" stroke="currentColor" stroke-width="1.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Descargar Excel</a>
  </div>
  <div style="overflow-x:auto">
    <table class="sab-tabla">
      <thead><tr>
        <th>N.°</th><th>SE</th><th>Paciente</th><th>Enfermedad</th><th>Tipo Dx</th><th>Hospitalización</th>
        <th>Muestra · prueba</th><th>Toma</th><th>Resultado</th><th>Entrega</th>
      </tr></thead>
      <tbody>
        <?php if (!$filas): ?>
          <tr><td colspan="10" style="text-align:center;color:var(--muted);padding:24px">No hay casos notificados en el periodo para este filtro.</td></tr>
        <?php endif; ?>
        <?php foreach (array_slice($filas, 0, $limite) as $i => $f): ?>
          <tr>
            <td class="mono"><a href="/casos/<?= (int) $f['id'] ?>" title="Abrir <?= e($f['codigo']) ?>"><?= $i + 1 ?></a></td>
            <td class="mono"><?= (int) $f['semana'] ?><span class="sab-sub"><?= e($f['mes']) ?></span></td>
            <td><?= e($f['nombre']) ?><span class="sab-sub"><?= e(trim($f['edad'] . ' · ' . $f['sexo'], ' ·')) ?><?= $f['telefono'] !== '' ? ' · ' . e($f['telefono']) : '' ?></span></td>
            <td><span class="mono"><?= e($f['cie10']) ?></span> <?= e(mb_strimwidth($f['diagnostico'], 0, 40, '…')) ?><?php if ($esAdmin): ?><span class="sab-sub"><?= e(capitalizarNombre($f['establecimiento'])) ?></span><?php endif; ?></td>
            <td><?= e($f['tipo_dx']) ?></td>
            <td>
              <?php if ($f['hospitalizado'] === 'SI'): ?>
                <?= e(trim($f['servicio'] . ($f['cama'] !== '' ? ' · cama ' . $f['cama'] : '')) ?: 'Hospitalizado') ?>
                <span class="sab-sub"><?= e(trim(($f['fecha_ingreso'] ? 'Ingreso ' . fechaIsoADmy($f['fecha_ingreso']) : '') . ($f['condicion_egreso'] ? ' · ' . $f['condicion_egreso'] : ''), ' ·')) ?></span>
              <?php else: ?>
                <span style="color:var(--muted)"><?= e($f['condicion_egreso'] ?: 'No') ?></span>
              <?php endif; ?>
            </td>
            <td><?= $f['numero'] !== null ? e(trim($f['tipo_muestra'] . ' · ' . $f['prueba'], ' ·')) : '<span style="color:var(--muted)">Sin muestras</span>' ?></td>
            <td class="mono"><?= e(fechaIsoADmy($f['fecha_toma'])) ?></td>
            <td><?= e($f['resultado']) ?><?php if ($f['fecha_resultado'] || $f['detalle']): ?><span class="sab-sub"><?= e(trim(fechaIsoADmy($f['fecha_resultado']) . ' · ' . $f['detalle'], ' ·')) ?></span><?php endif; ?></td>
            <td><?= e($f['entrega']) ?><?php if ($f['fecha_entrega']): ?><span class="sab-sub mono"><?= e(fechaIsoADmy($f['fecha_entrega'])) ?></span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="sab-nota">
    Fichas MINSA de enfermedades transmisibles y registros de otras enfermedades, no anulados, incluidos los descartados, por semana epidemiológica de notificación.
    EDA, IRA, neumonía, SOB y asma no van uno por uno. Del dengue se toman las pruebas marcadas del panel de laboratorio de la ficha.
    Ingreso y egreso: los de la ficha cuando los trae; si no, los del bloque de hospitalización y la fecha de alta de «Observaciones adicionales (PNP)».
  </p>
</div>
