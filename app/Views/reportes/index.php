<?php
// El jefe de red ve solo el consolidado de su red: los formatos traen datos individuales.
$esJefeRed = \App\Core\Auth::tieneRol('JEFE_RED');
$ambitoRed = $esJefeRed ? ' · ' . (\App\Core\Auth::usuario()['red_nombre'] ?? '') : '';
use App\Models\Consolidado;
use App\Models\ListadoMuerteFetalNeonatal;
use App\Models\RegistroBusquedaActivaVih;
use App\Models\FormatoPnp;

// Reportes (rediseño 2026-10-17): pestañas Consolidado | Formatos MINSA;
// tabla cruzada filas × columnas con totales y vista Tabla | Gráfico.
$f = $filtros;
$consulta = [
    'enfermedad_id' => $f['enfermedad_id'] ?? '',
    'dx'            => $f['diagnostico'] ?? '',
    'filas'         => $f['filas'],
    'columnas'      => $f['columnas'] ?? 'ninguna',
    'periodo'       => $f['periodo'] === 'anio' ? '' : $f['periodo'],
    'anio_desde'    => $f['periodo'] === 'rango' ? $f['desde'][0] : '',
    'se_desde'      => $f['periodo'] === 'rango' ? $f['desde'][1] : '',
    'anio_hasta'    => $f['periodo'] === 'rango' ? $f['hasta'][0] : '',
    'se_hasta'      => $f['periodo'] === 'rango' ? $f['hasta'][1] : '',
    'modo'          => $f['modo'] === 'tabla' ? '' : $f['modo'],
    'grafico'       => $f['grafico'],
    'cat'           => \App\Models\Caso::parametroCategorias($f['categorias']),
];
$url = fn(string $ruta, array $cambios = []) => $ruta . (($q = queryConPagina($consulta, $cambios)) !== '' ? '?' . $q : '');
$variosAnios = $f['desde'][0] !== $f['hasta'][0];
$c = $cruce;
$conColumnas = $f['columnas'] !== null;
$maxCelda = 1;
foreach ($c['filas'] as $fila) {
    $maxCelda = max($maxCelda, $conColumnas ? max(array_map(fn($k) => $c['celdas'][$fila][$k] ?? 0, $c['columnas'])) : ($c['totalFila'][$fila] ?? 0));
}
$sombra = fn(int $v) => $v ? 'background-color:color-mix(in srgb,var(--accent) ' . round(6 + 30 * $v / $maxCelda) . '%,transparent)' : '';
$colorColumna = function (string $k, int $i) use ($f): string {
    if ($k === Consolidado::SIN_CLASIFICACION) {
        return 'var(--faint)';
    }
    if ($f['columnas'] === 'clasificacion') {
        return datosClasificacion($k)['color'];
    }
    return $k === 'SIN_DATO' ? 'var(--faint)' : 'var(--cat' . ($i % 8 + 1) . ')';
};
$intercambiable = $conColumnas && $dimensiones[$f['filas']]['columna'];

// Tipo de gráfico (2026-10-31, pedido del usuario): solo los que tienen
// sentido para la agrupación. Líneas, por semana; dona, con pocas categorías
// y sin columnas (cada porción es una fila; con columnas no habría cómo
// mostrar la división). El primero de la lista es el de siempre.
$filasConCasos = count(array_filter($c['filas'], fn($fila) => ($c['totalFila'][$fila] ?? 0) > 0));
$tiposGrafico = $f['filas'] === 'se'
    ? ['barras' => 'Barras', 'lineas' => 'Líneas']
    : ($piramide ? ['piramide' => 'Pirámide'] : ['barras' => 'Barras']);
if ($f['filas'] !== 'se' && !$conColumnas && $filasConCasos >= 2 && $filasConCasos <= 12) {
    $tiposGrafico['dona'] = 'Dona';
}
$tipoGrafico = isset($tiposGrafico[$f['grafico']]) ? $f['grafico'] : array_key_first($tiposGrafico);
$iconoGrafico = [
    'barras'   => '<path d="M5 20V10M11 20V4M17 20v-7"/>',
    'lineas'   => '<path d="M3 17l5-6 4 3 8-9"/><circle cx="8" cy="11" r="1"/><circle cx="12" cy="14" r="1"/>',
    'dona'     => '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3.5"/><path d="M12 4v4.5"/>',
    'piramide' => '<path d="M4 6h16M6 12h12M9 18h6"/>',
];
// Color propio de cada porción de la dona cuando la categoría lo tiene; el
// resto lo reparte grafico-reporte.js por orden de tamaño.
$colorFila = function (string $k) use ($f): ?string {
    if ($k === 'SIN_DATO' || $k === Consolidado::SIN_CLASIFICACION) {
        return 'var(--faint)';
    }
    if ($f['filas'] === 'clasificacion') {
        return datosClasificacion($k)['color'];
    }
    if ($f['filas'] === 'sexo') {
        return $k === 'F' ? 'var(--cat2)' : 'var(--cat1)';
    }
    return null;
};
?>
<div class="page-head no-imprimir">
  <div>
    <div class="page-title">Reportes</div>
    <div class="page-desc">Consolidados dinámicos para el área, sin redigitar Excel<?= $esRegistrador ? ' · tu establecimiento' : e($ambitoRed) ?></div>
  </div>
</div>

<nav class="pestanas reporte-pestanas" aria-label="Tipo de reporte">
  <a class="pestana<?= $pestana === 'consolidado' ? ' on' : '' ?>" href="<?= e($url('/reportes')) ?>">Consolidado</a>
  <?php if (!$esJefeRed): ?><a class="pestana<?= $pestana === 'formatos' ? ' on' : '' ?>" href="/reportes?vista=formatos">Formatos<span class="cnt mono"><?= \App\Core\Auth::tieneRol('ADMIN') ? 10 : 8 ?></span></a><?php endif; ?>
</nav>

<?php if ($pestana === 'formatos'): ?>
  <?php
  // Formatos por grupo (2026-12-17, pedido del usuario: "que no se confunda
  // entre enfermedades y consolidados o datas generales").
  $esAdmin = \App\Core\Auth::tieneRol('ADMIN');
  $gruposFormatos = [
      [
          'titulo' => 'De una enfermedad',
          'desc'   => 'Formatos que se arman con las fichas de una sola enfermedad o evento.',
          'tarjetas' => [
              ['Z21 · Planilla', RegistroBusquedaActivaVih::NOMBRE, 'Se arma con las fichas «Gestante con VIH y niño expuesto» del periodo.', '/reportes/busqueda-activa-vih', 'Abrir planilla'],
              ['PNP · VIH/SIDA', FormatoPnp::VIH, 'El registro semanal para VIH/SIDA y gestante con VIH / niño expuesto, con las iniciales del paciente.', '/reportes/registro-individual-vih', 'Abrir registro'],
              ['P96 · Listado semanal', ListadoMuerteFetalNeonatal::NOMBRE, 'Listado semanal de la ficha «Muerte fetal y neonatal», con la notificación de semana sin casos.', '/reportes/muerte-fetal-neonatal', 'Abrir listado'],
              ['PNP · Registro diario', FormatoPnp::FEBRILES, 'Pacientes febriles atendidos, por día o por semana.', '/reportes/febriles', 'Abrir registro'],
          ],
      ],
      [
          'titulo' => 'Notificación de la semana',
          'desc'   => 'Lo que se envía cada semana: todas las enfermedades notificadas y los conteos de EDAs e IRAs.',
          'tarjetas' => [
              ['PNP · Registro semanal', FormatoPnp::INDIVIDUAL, 'Fichas MINSA y registros de otras enfermedades de la semana, con el formato del Área de Epidemiología PNP.', '/reportes/registro-individual', 'Abrir registro'],
              ['PNP · Consolidado semanal', App\Models\ConsolidadoPnp::NOMBRE, 'EDA, cólera, IRA, neumonía, SOB y asma de la semana: desde la SE 49, del formulario diario de EDAs e IRAs.', '/reportes/consolidado-pnp', 'Abrir consolidado'],
              ['NOTI · EDAs e IRAs', App\Models\ConsolidadoPnp::NOTI, 'Las casillas de los formularios semanales de NOTI, sumadas de los días del formulario de EDAs e IRAs, para copiarlas.', '/reportes/noti', 'Abrir formato'],
          ],
      ],
      [
          'titulo' => 'Bases de datos',
          'desc'   => 'Datos generales en Excel, una fila por caso, muestra o conteo, para análisis.',
          'tarjetas' => array_merge(
              [['Laboratorio · Base', App\Models\BaseLaboratorio::NOMBRE, 'Una fila por muestra, con su resultado, la hospitalización y la entrega del resultado. Incluye los descartados.', '/reportes/base-laboratorio', 'Abrir base']],
              $esAdmin ? [
                  ['DIRSAPOL · Sábana', 'Sábana individual de notificación epidemiológica', 'Un caso por fila, de todas las IPRESS, por año o rango de semanas, para Epidemiología DIRSAPOL.', '/reportes/sabana-individual', 'Abrir sábana'],
                  ['DIRSAPOL · Sábana', 'Sábana consolidada de EDA e IRA', 'EDA, IRA, neumonía, SOB y asma de todas las IPRESS, contados por semana, establecimiento, condición, diagnóstico y edad.', '/reportes/sabana-consolidada', 'Abrir sábana'],
              ] : []
          ),
      ],
  ];
  ?>
  <?php foreach ($gruposFormatos as $grupo): ?>
    <section class="formatos-grupo">
      <div class="formatos-grupo-cab">
        <h2><?= e($grupo['titulo']) ?><span class="cnt mono"><?= count($grupo['tarjetas']) ?></span></h2>
        <p><?= e($grupo['desc']) ?></p>
      </div>
      <div class="formatos">
        <?php foreach ($grupo['tarjetas'] as [$codigo, $nombre, $texto, $enlace, $boton]): ?>
          <div class="card formato">
            <span class="codigo-formato mono"><?= e($codigo) ?></span>
            <h3><?= e($nombre) ?></h3>
            <p><?= e($texto) ?></p>
            <a class="btn btn-primary" href="<?= e($enlace) ?>"><?= e($boton) ?></a>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>
<?php else: ?>
  <form method="get" action="/reportes" class="card reporte-filtros<?= $opcionesDiagnostico ? ' con-dx' : '' ?>" id="filtrosReporte">
    <?php if ($f['modo'] !== 'tabla'): ?><input type="hidden" name="modo" value="<?= e($f['modo']) ?>"><?php endif; ?>
    <?php if ($f['grafico'] !== ''): ?><input type="hidden" name="grafico" value="<?= e($f['grafico']) ?>"><?php endif; ?>
    <?php if ($consulta['cat'] !== ''): ?><input type="hidden" name="cat" value="<?= e($consulta['cat']) ?>"><?php endif; ?>
    <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">Aplicar</button>
    <div class="rf">
      <label for="rfEnf">Enfermedad</label>
      <div class="filtro-caja"><select id="rfEnf" name="enfermedad_id" data-auto>
        <option value="">Todas las enfermedades</option>
        <?php foreach ($enfermedades as $enf): ?>
          <option value="<?= (int) $enf['id'] ?>" <?= seleccionado((string) ($f['enfermedad_id'] ?? ''), $enf['id']) ?>><?= e($enf['nombre']) ?><?= ($enf['modalidad'] ?? 'FICHA') === 'FICHA' ? ' · ' . e($enf['cie10']) : '' ?></option>
        <?php endforeach; ?>
      </select></div>
    </div>
    <?php // Diagnóstico (2026-12-17): las formas que separa la ficha (dengue, zika…), para el mapa y el resto. ?>
    <?php if ($opcionesDiagnostico): ?>
    <div class="rf">
      <label for="rfDx">Diagnóstico</label>
      <div class="filtro-caja"><select id="rfDx" name="dx" data-auto>
        <option value="">Todos los diagnósticos</option>
        <?php foreach ($opcionesDiagnostico as $op): ?>
          <option value="<?= e($op['valor']) ?>" <?= seleccionado((string) ($f['diagnostico'] ?? ''), $op['valor']) ?>><?= $op['nivel'] ? '&nbsp;&nbsp;&nbsp;' : '' ?><?= e($op['etiqueta']) ?><?= count($op['codigos']) === 1 && !str_starts_with($op['valor'], 'FICHA:') ? ' · ' . e($op['valor']) : '' ?></option>
        <?php endforeach; ?>
      </select></div>
    </div>
    <?php endif; ?>
    <?php if ($f['modo'] === 'mapa'): ?>
    <div class="rf">
      <span class="rf-label">Agrupado por</span>
      <span class="periodo-txt">Departamento donde está la IPRESS</span>
    </div>
    <?php else: ?>
    <div class="rf rf-cruce">
      <div>
        <label for="rfFilas">Filas</label>
        <div class="filtro-caja"><select id="rfFilas" name="filas" data-auto>
          <?php foreach ($dimensiones as $clave => $dim): if ($clave === $f['columnas']) continue; ?>
            <option value="<?= $clave ?>" <?= seleccionado($f['filas'], $clave) ?>><?= e($dim['etiqueta']) ?></option>
          <?php endforeach; ?>
        </select></div>
      </div>
      <a class="intercambiar<?= $intercambiable ? '' : ' deshabilitado' ?>" <?= $intercambiable ? 'href="' . e($url('/reportes', ['filas' => $f['columnas'], 'columnas' => $f['filas']])) . '"' : 'aria-disabled="true"' ?>
         title="<?= $intercambiable ? 'Intercambiar filas y columnas' : e('«' . $dimensiones[$f['filas']]['etiqueta'] . '» tiene demasiados valores para usarse como columnas') ?>">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M7 4v16M3 16l4 4 4-4M17 20V4M13 8l4-4 4 4"/></svg>
        <span class="sr-only">Intercambiar filas y columnas</span>
      </a>
      <div>
        <label for="rfCols">Columnas</label>
        <div class="filtro-caja"><select id="rfCols" name="columnas" data-auto>
          <option value="ninguna" <?= $conColumnas ? '' : 'selected' ?>>Ninguna (solo total)</option>
          <?php foreach ($dimensiones as $clave => $dim): if (!$dim['columna'] || $clave === $f['filas']) continue; ?>
            <option value="<?= $clave ?>" <?= seleccionado((string) $f['columnas'], $clave) ?>><?= e($dim['etiqueta']) ?></option>
          <?php endforeach; ?>
        </select></div>
      </div>
    </div>
    <?php endif; ?>
    <div class="rf">
      <span class="rf-label">Periodo</span>
      <div class="rf-periodo">
        <?php if ($f['periodo'] !== 'anio'): ?><input type="hidden" name="periodo" value="<?= e($f['periodo']) ?>"><?php endif; ?>
        <div class="seg-periodo" role="group" aria-label="Periodo">
          <?php foreach (['4' => '4 SE', '12' => '12 SE', 'anio' => 'Año', 'rango' => 'Rango'] as $valor => $etiqueta): ?>
            <button type="submit" name="periodo" value="<?= $valor ?>"<?= $f['periodo'] === (string) $valor ? ' class="on" aria-pressed="true"' : ' aria-pressed="false"' ?>><?= $etiqueta ?></button>
          <?php endforeach; ?>
        </div>
        <?php if ($f['periodo'] === 'rango'): ?>
          <span class="rango-se">
            SE <input type="number" name="se_desde" min="1" max="53" value="<?= $f['desde'][1] ?>" aria-label="Desde la SE" data-auto>
            · <input type="number" name="anio_desde" min="2000" max="2100" value="<?= $f['desde'][0] ?>" class="rango-anio" aria-label="Año desde" data-auto>
            a SE <input type="number" name="se_hasta" min="1" max="53" value="<?= $f['hasta'][1] ?>" aria-label="Hasta la SE" data-auto>
            · <input type="number" name="anio_hasta" min="2000" max="2100" value="<?= $f['hasta'][0] ?>" class="rango-anio" aria-label="Año hasta" data-auto>
          </span>
        <?php else: ?>
          <span class="periodo-txt mono"><?= e($f['etiquetaPeriodo']) ?></span>
        <?php endif; ?>
      </div>
    </div>
  </form>

  <div class="card reporte-resultado">
    <div class="reporte-cab">
      <div>
        <h2><?= e($titulo) ?></h2>
        <?php
        // «Todas» cuenta fichas, registro PNP y febriles (2026-12-17); con una
        // enfermedad elegida, lo que ella sea.
        $unidad = $enfermedad && ($enfermedad['modalidad'] ?? 'FICHA') === 'FICHA' ? ['ficha', 'fichas'] : ['notificación', 'notificaciones'];
        ?>
        <p><?= number_format($c['total'], 0, ',', ' ') ?> <?= $c['total'] === 1 ? $unidad[0] : $unidad[1] ?> · excluye anuladas<?= $esRegistrador ? ' · solo tu establecimiento' : e($ambitoRed) ?></p>
        <?php if ($conteoCategorias !== null):
            $categoriasElegidas = $f['categorias'];
            $urlCategorias = fn(string $cat): string => $url('/reportes', ['cat' => $cat]);
            require __DIR__ . '/../partials/categorias-conteo.php';
        endif; ?>
      </div>
      <div class="spacer"></div>
      <div class="reporte-acciones">
        <nav class="seg-periodo vista-modo" aria-label="Vista">
          <a href="<?= e($url('/reportes', ['modo' => ''])) ?>" class="<?= $f['modo'] === 'tabla' ? 'on' : '' ?>">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/></svg>Tabla</a>
          <a href="<?= e($url('/reportes', ['modo' => 'grafico'])) ?>" class="<?= $f['modo'] === 'grafico' ? 'on' : '' ?>">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 20V10M11 20V4M17 20v-7"/></svg>Gráfico</a>
          <?php // Mapa (2026-12-15): por departamento de la IPRESS; las filas quedan fijas. ?>
          <a href="<?= e($url('/reportes', ['modo' => 'mapa', 'grafico' => ''])) ?>" class="<?= $f['modo'] === 'mapa' ? 'on' : '' ?>">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M9 4L3 6v14l6-2 6 2 6-2V4l-6 2-6-2zM9 4v14M15 6v14"/></svg>Mapa</a>
        </nav>
        <?php if ($f['modo'] === 'grafico' && $c['total'] > 0 && count($tiposGrafico) > 1): ?>
          <nav class="seg-periodo vista-modo" aria-label="Tipo de gráfico">
            <?php foreach ($tiposGrafico as $k => $etq): ?>
              <a href="<?= e($url('/reportes', ['grafico' => $k === array_key_first($tiposGrafico) ? '' : $k])) ?>" class="<?= $k === $tipoGrafico ? 'on' : '' ?>"<?= $k === $tipoGrafico ? ' aria-current="true"' : '' ?>>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $iconoGrafico[$k] ?></svg><?= e($etq) ?></a>
            <?php endforeach; ?>
          </nav>
        <?php endif; ?>
        <a class="btn btn-ghost btn-sm" data-descarga href="<?= e($url('/reportes/exportar', ['modo' => ''])) ?>">
          <svg width="14" height="14" viewBox="0 0 14 14" aria-hidden="true"><path d="M7 2.5v7M4 6.5l3 3 3-3M2 11.5h10" stroke="currentColor" stroke-width="1.4" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>Excel</a>
        <button type="button" class="btn btn-ghost btn-sm" onclick="window.print()">
          <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v7H6z"/></svg>PDF</button>
      </div>
    </div>

    <?php if ($c['total'] === 0): ?>
      <div class="reporte-vacio"><b>No hay <?= $unidad[1] ?> para estos filtros</b>Prueba con otra enfermedad o amplía el rango de semanas.</div>
    <?php elseif ($f['modo'] === 'mapa'): ?>
      <?php require __DIR__ . '/mapa.php'; ?>
    <?php elseif ($f['modo'] === 'grafico'): ?>
      <?php
      $datosGrafico = [
          'tipo'     => $tipoGrafico === 'barras' ? ($f['filas'] === 'se' ? 'semanas' : 'barras') : $tipoGrafico,
          'filas'    => array_map(fn($fila) => [
              'etiqueta' => Consolidado::etiqueta($f['filas'], $fila, $variosAnios),
              'color'    => $colorFila((string) $fila),
              'total'    => $c['totalFila'][$fila] ?? 0,
              'partes'   => $conColumnas ? array_map(fn($k) => $c['celdas'][$fila][$k] ?? 0, $c['columnas']) : [$c['totalFila'][$fila] ?? 0],
          ], $c['filas']),
          'series'   => $conColumnas
              ? array_map(fn($k, $i) => ['etiqueta' => Consolidado::etiqueta($f['columnas'], $k), 'color' => $colorColumna($k, $i)], $c['columnas'], array_keys($c['columnas']))
              : [['etiqueta' => 'Casos', 'color' => 'var(--accent)']],
          'piramide' => $piramide,
          'nombreFila' => $dimensiones[$f['filas']]['etiqueta'],
      ];
      ?>
      <div class="grafico-reporte" id="graficoReporte" role="img" aria-label="<?= e($titulo) ?>"></div>
      <script type="application/json" id="datosGrafico"><?= json_encode($datosGrafico, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
      <?php if ($tipoGrafico === 'piramide' && !$conColumnas): ?><p class="nota-grafico">Por etapa de vida, el gráfico se muestra como pirámide por sexo.</p><?php endif; ?>
      <script src="<?= e(asset('/js/grafico-reporte.js')) ?>"></script>
    <?php else: ?>
      <div class="tabla-cruzada-wrap">
        <table class="tabla-cruzada">
          <thead><tr>
            <th><?= e($dimensiones[$f['filas']]['etiqueta']) ?></th>
            <?php if ($conColumnas): foreach ($c['columnas'] as $i => $k): ?>
              <th class="n"><span class="col-cab"><i style="background:<?= $colorColumna($k, $i) ?>"></i><?= e(Consolidado::etiqueta($f['columnas'], $k)) ?></span></th>
            <?php endforeach; endif; ?>
            <th class="n">Total</th><th class="n">%</th>
          </tr></thead>
          <tbody>
            <?php foreach ($c['filas'] as $fila): $totalFila = $c['totalFila'][$fila] ?? 0; $etiquetaFila = Consolidado::etiqueta($f['filas'], $fila, $variosAnios); ?>
              <tr>
                <th title="<?= e($etiquetaFila) ?>"><?= e($etiquetaFila) ?></th>
                <?php if ($conColumnas): foreach ($c['columnas'] as $k): $v = $c['celdas'][$fila][$k] ?? 0; ?>
                  <td class="<?= $v ? '' : 'cero' ?>" style="<?= $sombra($v) ?>"><?= $v ?></td>
                <?php endforeach; endif; ?>
                <td class="total<?= $totalFila ? '' : ' cero' ?>" style="<?= $conColumnas ? '' : $sombra($totalFila) ?>"><?= $totalFila ?></td>
                <td class="<?= $totalFila ? '' : 'cero' ?>"><?= $c['total'] ? number_format($totalFila / $c['total'] * 100, 1, ',', '') : '0,0' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot><tr>
            <th>Total</th>
            <?php if ($conColumnas): foreach ($c['columnas'] as $k): ?><td><?= $c['totalColumna'][$k] ?? 0 ?></td><?php endforeach; endif; ?>
            <td><?= $c['total'] ?></td><td>100,0</td>
          </tr></tfoot>
        </table>
      </div>
    <?php endif; ?>
  </div>
  <script src="<?= e(asset('/js/reportes.js')) ?>"></script>
<?php endif; ?>
