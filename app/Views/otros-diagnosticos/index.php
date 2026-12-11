<?php
/**
 * Diagnósticos no sujetos a vigilancia (2026-12-10): lista de atenciones de
 * hipertensión y obesidad, resumen por mes, sexo y grupo de edad, e historial
 * de un paciente (?persona_id=). Ver OtrosDiagnosticosController.
 */
use App\Controllers\OtrosDiagnosticosController;
use App\Models\Cie10Vigilancia;
use App\Models\DiagnosticoSinVigilancia;

$grupos = DiagnosticoSinVigilancia::GRUPOS;
$consultaBase = array_filter([
    'establecimiento_id' => $puedeElegirEstablecimiento ? ($filtros['establecimiento_id'] ?? '') : '',
    'desde'      => $persona ? '' : $filtros['desde_form'],
    'hasta'      => $persona ? '' : $filtros['hasta_form'],
    'grupo'      => $filtros['grupo'],
    'persona_id' => $filtros['persona_id'] ?? '',
], fn($v) => $v !== '' && $v !== null);
$url = fn(array $extra = []): string => '/otros-diagnosticos?' . http_build_query(array_merge($consultaBase, $extra));
$dato = fn(mixed $valor): string => ($valor ?? '') !== '' ? e((string) $valor) : '';
$numero = fn(mixed $valor, int $decimales = 0): string => is_numeric($valor) ? e(number_format((float) $valor, $decimales, '.', '')) : '';
$nombre = fn(array $r): string => trim(trim($r['apellido_paterno'] . ' ' . $r['apellido_materno']) . ', ' . $r['nombres'], ' ,');
$sinEstablecimiento = !$filtros['establecimiento_id'];
// El jefe de red no abre registros (/casos no está en su lista de rutas).
$abreRegistros = !\App\Core\Auth::tieneRol('JEFE_RED');
// Historial: el nombre solo si el usuario ve algún registro de esa persona.
$personaVisible = $persona && $registros;
$gruposResumen = $filtros['grupo'] !== '' ? array_intersect_key($grupos, [$filtros['grupo'] => true]) : $grupos;
?>
<style>
  .od-tabla{width:100%;border-collapse:collapse}
  .listado-od .od-tabla thead th,.listado-od .od-tabla tbody td{border:1px solid var(--line);padding:5px 6px;font-size:11.5px;text-align:center;vertical-align:middle}
  .listado-od .od-tabla thead th{text-transform:none;letter-spacing:0;color:var(--ink-2);background:var(--surface-2);font-weight:600;font-size:10.5px}
  .listado-od .od-tabla tbody td.od-izq{text-align:left}
  .od-sub{display:block;font-size:10.5px;color:var(--muted);margin-top:2px}
  .od-alto{color:var(--s-confirmado);font-weight:700}
  .od-hoja{padding:18px 20px 22px}
  .od-titulo{text-align:center;font-weight:700;font-size:15px;letter-spacing:.02em;margin:0 0 6px}
  .od-periodo{text-align:center;font-size:12px;color:var(--ink-2);margin:0 0 14px}
  .od-resumen{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;padding:18px}
  .od-resumen h4{margin:0 0 4px;font-size:14px}
  .od-resumen .od-sub{margin:0 0 10px}
  @media print{
    @page{size:A4 landscape;margin:8mm}
    body{background:#fff !important}
    .sidebar,.topbar,.no-imprimir{display:none !important}
    .app{display:block !important}
    .view{padding:0 !important;margin:0 !important}
    .listado-od{border:0 !important;box-shadow:none !important}
    .od-hoja{padding:0}
    .listado-od a{color:inherit;text-decoration:none}
  }
</style>

<div class="page-head no-imprimir">
  <div>
    <div class="page-title"><?= $personaVisible ? 'Historial de ' . e(capitalizarNombre($nombre($registros[0]))) : e(OtrosDiagnosticosController::TITULO) ?></div>
    <div class="page-desc"><?= $personaVisible
        ? 'Todos sus registros de diagnósticos no sujetos a vigilancia, del más reciente al más antiguo'
        : 'Hipertensión arterial y obesidad, para el control del establecimiento. No se notifican: no entran en la notificación semanal ni en los reportes de vigilancia.' ?></div>
  </div>
  <div class="spacer"></div>
  <?php if ($persona): ?><a class="btn btn-ghost" href="/otros-diagnosticos">Volver a la lista</a><?php endif; ?>
  <?php if ($puedeRegistrar): ?><a class="btn btn-primary" href="/casos/nuevo?enfermedad_id=<?= (int) $enfermedadId ?>">Registrar</a><?php endif; ?>
</div>

<?php if (!$enfermedadId): ?>
  <div class="card" style="padding:18px;margin-bottom:16px">El registro de diagnósticos no sujetos a vigilancia no está activo. Un administrador lo activa en Catálogos › Enfermedades.</div>
<?php endif; ?>

<?php if (!$persona): ?>
<nav class="pestanas no-imprimir" aria-label="Vista">
  <a class="pestana<?= $pestana === 'lista' ? ' on' : '' ?>" href="<?= e($url()) ?>">Registros<span class="cnt mono"><?= count($registros) ?></span></a>
  <a class="pestana<?= $pestana === 'resumen' ? ' on' : '' ?>" href="<?= e($url(['vista' => 'resumen'])) ?>">Resumen</a>
</nav>

<div class="card no-imprimir" style="margin-bottom:16px">
  <form method="get" action="/otros-diagnosticos">
    <?php if ($pestana === 'resumen'): ?><input type="hidden" name="vista" value="resumen"><?php endif; ?>
    <div class="report-controls">
      <div class="rc" style="grid-column:span 2">
        <label>Establecimiento</label>
        <div class="control">
          <select name="establecimiento_id" <?= $puedeElegirEstablecimiento ? '' : 'disabled' ?>>
            <?php if ($puedeElegirEstablecimiento): ?><option value="">Todos</option><?php endif; ?>
            <?php foreach ($establecimientos as $establecimiento): ?>
              <option value="<?= (int) $establecimiento['id'] ?>" <?= seleccionado($filtros['establecimiento_id'] ?? '', $establecimiento['id']) ?>><?= e($establecimiento['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="rc">
        <label>Desde</label>
        <div class="control mono"><input type="date" name="desde" max="<?= e(date('Y-m-d')) ?>" value="<?= e($filtros['desde_form']) ?>"></div>
      </div>
      <div class="rc">
        <label>Hasta</label>
        <div class="control mono"><input type="date" name="hasta" max="<?= e(date('Y-m-d')) ?>" value="<?= e($filtros['hasta_form']) ?>"></div>
      </div>
      <div class="rc">
        <label>Diagnóstico</label>
        <div class="control">
          <select name="grupo">
            <option value="">Todos</option>
            <?php foreach ($grupos as $clave => $grupo): ?>
              <option value="<?= e($clave) ?>" <?= seleccionado($filtros['grupo'], $clave) ?>><?= e($grupo['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
    <div style="padding:0 18px 18px">
      <button type="submit" class="btn btn-primary">Aplicar filtros</button>
    </div>
  </form>
</div>
<?php endif; ?>

<?php if ($pestana === 'resumen'): ?>
<div class="card listado-od">
  <div class="card-head no-imprimir">
    <div><h3>Resumen</h3><div class="sub">Del <?= e(fechaIsoADmy($filtros['desde_form'])) ?> al <?= e(fechaIsoADmy($filtros['hasta_form'])) ?> · edad en años a la fecha de atención</div></div>
    <div class="spacer"></div>
    <div class="reporte-acciones">
      <a class="btn btn-ghost btn-sm" data-descarga href="<?= e('/otros-diagnosticos/exportar?' . http_build_query($consultaBase)) ?>">
        <svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><path d="M7 2.5v7M4 6.5l3 3 3-3M2 11.5h10" stroke="currentColor" stroke-width="1.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Excel</a>
      <button type="button" class="btn btn-ghost btn-sm" onclick="window.print()">Imprimir / PDF</button>
    </div>
  </div>
  <div class="od-resumen">
    <?php foreach ($gruposResumen as $clave => $grupo): ?>
      <div>
        <h4><?= e($grupo['nombre']) ?></h4>
        <p class="od-sub"><?= (int) ($resumen['total'][$clave] ?? 0) ?> atenciones · <?= (int) ($resumen['personas'][$clave] ?? 0) ?> personas</p>
        <table class="od-tabla">
          <thead><tr><th>Grupo de edad</th><th>Hombres</th><th>Mujeres</th><th>Total</th></tr></thead>
          <tbody>
            <?php foreach (OtrosDiagnosticosController::filasSexoEdad($resumen, $clave) as $fila): ?>
              <tr<?= $fila[0] === 'Total' ? ' style="font-weight:700"' : '' ?>><td class="od-izq"><?= e($fila[0]) ?></td><td class="mono"><?= (int) $fila[1] ?></td><td class="mono"><?= (int) $fila[2] ?></td><td class="mono"><?= (int) $fila[3] ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endforeach; ?>
    <div>
      <h4>Atenciones por mes</h4>
      <p class="od-sub">Cada control es una atención</p>
      <table class="od-tabla">
        <thead><tr><th>Mes</th><?php foreach ($gruposResumen as $grupo): ?><th><?= e($grupo['corto']) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
          <?php if (!$resumen['meses']): ?><tr><td colspan="<?= count($gruposResumen) + 1 ?>" style="color:var(--muted)">Sin registros</td></tr><?php endif; ?>
          <?php foreach ($resumen['meses'] as $mes => $porGrupo): ?>
            <tr><td class="mono"><?= e(substr($mes, 5, 2) . '/' . substr($mes, 0, 4)) ?></td><?php foreach (array_keys($gruposResumen) as $clave): ?><td class="mono"><?= (int) ($porGrupo[$clave] ?? 0) ?></td><?php endforeach; ?></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php else: ?>
<div class="card listado-od">
  <div class="card-head no-imprimir">
    <div><h3><?= $persona ? 'Historial' : 'Registros' ?></h3><div class="sub"><?= count($registros) ?> atención(es)<?= $persona ? '' : ' · del ' . e(fechaIsoADmy($filtros['desde_form'])) . ' al ' . e(fechaIsoADmy($filtros['hasta_form'])) ?></div></div>
    <div class="spacer"></div>
    <div class="reporte-acciones">
      <a class="btn btn-ghost btn-sm" data-descarga href="<?= e('/otros-diagnosticos/exportar?' . http_build_query($consultaBase)) ?>">
        <svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><path d="M7 2.5v7M4 6.5l3 3 3-3M2 11.5h10" stroke="currentColor" stroke-width="1.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Excel</a>
      <button type="button" class="btn btn-ghost btn-sm" onclick="window.print()">
        <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v7H6z"/></svg>Imprimir / PDF</button>
    </div>
  </div>

  <div class="od-hoja">
    <p class="od-titulo"><?= e(mb_strtoupper(OtrosDiagnosticosController::TITULO)) ?></p>
    <p class="od-periodo"><?= $personaVisible
        ? e($nombre($registros[0])) . ($registros[0]['num_doc'] ? ' · ' . e($registros[0]['tipo_doc'] . ' ' . $registros[0]['num_doc']) : '')
        : ($sinEstablecimiento ? 'Todos los establecimientos' : e($establecimientos ? (array_column($establecimientos, 'nombre', 'id')[$filtros['establecimiento_id']] ?? '') : '')) . ' · del ' . e(fechaIsoADmy($filtros['desde_form'])) . ' al ' . e(fechaIsoADmy($filtros['hasta_form'])) ?></p>
    <div style="overflow-x:auto">
      <table class="od-tabla">
        <thead>
          <tr>
            <th rowspan="2">N.°</th>
            <th rowspan="2">Fecha</th>
            <th rowspan="2">H. C.</th>
            <th rowspan="2" style="min-width:160px">Apellidos y nombres</th>
            <th rowspan="2">Documento</th>
            <th rowspan="2">Edad</th>
            <th rowspan="2">Sexo</th>
            <th rowspan="2">Condición</th>
            <th rowspan="2" style="min-width:140px">Dx CIE-10</th>
            <th colspan="3">Hipertensión arterial</th>
            <th colspan="4">Obesidad</th>
          </tr>
          <tr><th>PA (mmHg)</th><th>Tipo de caso</th><th>Tto.</th><th>Peso / talla</th><th>IMC</th><th>Clasificación</th><th>P. abd.</th></tr>
        </thead>
        <tbody>
          <?php if (!$registros): ?>
            <tr><td colspan="16" style="color:var(--muted);padding:18px">No hay registros para este filtro.</td></tr>
          <?php endif; ?>
          <?php foreach ($registros as $indice => $r): ?>
            <?php $v = $r['valores']; $hta = $r['grupo'] === 'HIPERTENSION_ARTERIAL'; $obe = $r['grupo'] === 'OBESIDAD'; ?>
            <tr>
              <td class="mono"><?php if ($abreRegistros): ?><a href="/casos/<?= (int) $r['id'] ?>" title="Abrir el registro <?= e($r['codigo']) ?>"><?= $indice + 1 ?></a><?php else: ?><?= $indice + 1 ?><?php endif; ?></td>
              <td class="mono"><?= e(fechaIsoADmy($r['fecha_notif'])) ?></td>
              <td class="mono"><?= $dato($r['n_historia_clinica']) ?></td>
              <td class="od-izq">
                <?php if (!$persona): ?><a href="<?= e('/otros-diagnosticos?' . http_build_query(['persona_id' => (int) $r['persona_id']])) ?>" title="Ver su historial"><?= e($nombre($r)) ?></a><?php else: ?><?= e($nombre($r)) ?><?php endif; ?>
                <?php if ($sinEstablecimiento || $persona): ?><span class="od-sub"><?= e(capitalizarNombre($r['establecimiento'])) ?></span><?php endif; ?>
              </td>
              <td class="mono"><?= $dato($r['num_doc']) ?></td>
              <td class="mono"><?= $r['edad_anios'] !== null ? (int) $r['edad_anios'] : '' ?></td>
              <td><?= $dato($r['sexo']) ?></td>
              <td><?= $dato($condiciones[$r['condicion']] ?? $r['condicion']) ?></td>
              <td class="od-izq"><b class="mono"><?= $dato($r['cie10_dx']) ?></b><span class="od-sub"><?= $dato(Cie10Vigilancia::nombreDiagnostico((string) $r['cie10_dx'])) ?></span></td>
              <?php if ($hta): ?>
                <?php $pas = $v['nov_pa_sistolica'] ?? null; $pad = $v['nov_pa_diastolica'] ?? null; ?>
                <td class="mono<?= (is_numeric($pas) && $pas >= 140) || (is_numeric($pad) && $pad >= 90) ? ' od-alto' : '' ?>"><?= $numero($pas) ?>/<?= $numero($pad) ?></td>
                <td><?= $dato($v['nov_hta_tipo_caso'] ?? '') ?></td>
                <td><?= $dato($v['nov_hta_tratamiento'] ?? '') ?></td>
              <?php else: ?>
                <td></td><td></td><td></td>
              <?php endif; ?>
              <?php if ($obe): ?>
                <td class="mono"><?= $numero($v['nov_peso'] ?? null, 1) ?> kg / <?= $numero($v['nov_talla'] ?? null, 1) ?> cm</td>
                <td class="mono"><?= $numero($v['nov_imc'] ?? null, 1) ?></td>
                <td><?= $dato($v['nov_imc_clasificacion'] ?? '') ?></td>
                <td class="mono"><?= is_numeric($v['nov_perimetro_abdominal'] ?? null) ? $numero($v['nov_perimetro_abdominal'], 1) . ' cm' : '' ?></td>
              <?php else: ?>
                <td></td><td></td><td></td><td></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>
