<?php
/**
 * Mapa de Reportes (2026-12-15): casos por departamento donde está la IPRESS
 * que notifica, sobre public/img/mapa_peru.svg (un <path> por departamento y
 * el Callao, con el nombre sin tildes en el id: "San_Martin", "Cuzco"...).
 * Escala secuencial de un solo tono (el acento) en hasta 5 clases; los
 * departamentos sin casos, en gris. Al costado, la misma cifra en tabla.
 *
 * Recibe $mapaIpress (Consolidado::cruzar departamento × establecimiento).
 */
use App\Models\Consolidado;

// "San_Martin" / "San Martín" -> "san martin"; el SVG dice Cuzco y el catálogo Cusco.
$normalizar = function (string $nombre): string {
    $t = strtr(mb_strtolower(str_replace('_', ' ', $nombre), 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    return $t === 'cuzco' ? 'cusco' : $t;
};

$m = $mapaIpress;
$porDepartamento = [];      // nombre normalizado => [nombre, casos, [[ipress, casos], ...]]
$sinDato = null;
foreach ($m['filas'] as $dep) {
    $ipress = [];
    foreach ($m['celdas'][$dep] ?? [] as $nombreIpress => $n) {
        $ipress[] = [Consolidado::etiqueta('establecimiento', (string) $nombreIpress), $n];
    }
    usort($ipress, fn($a, $b) => [$b[1], $a[0]] <=> [$a[1], $b[0]]);
    $fila = ['nombre' => $dep, 'casos' => $m['totalFila'][$dep] ?? 0, 'ipress' => $ipress];
    if ($dep === 'Sin dato') {
        $sinDato = $fila;
    } else {
        $porDepartamento[$normalizar($dep)] = $fila;
    }
}
$total = (int) $m['total'];
$maximo = max([0, ...array_column($porDepartamento, 'casos')]);

// Clases: con 5 casos o menos, una por valor; si no, 5 tramos iguales.
$clases = [];
if ($maximo > 0) {
    $n = min(5, $maximo);
    $desde = 1;
    for ($i = 1; $i <= $n; $i++) {
        $hasta = $maximo <= 5 ? $i : (int) ceil($maximo * $i / 5);
        $clases[] = [
            'desde' => $desde,
            'hasta' => $hasta,
            'pct'   => $n === 1 ? 70 : (int) round(28 + 72 * ($i - 1) / ($n - 1)),
        ];
        $desde = $hasta + 1;
    }
}
$sinCasos = 'var(--line)';
$relleno = function (int $casos) use ($clases, $sinCasos): string {
    if ($casos <= 0) {
        return $sinCasos;
    }
    foreach ($clases as $c) {
        if ($casos <= $c['hasta']) {
            return 'color-mix(in srgb,var(--accent) ' . $c['pct'] . '%,var(--surface))';
        }
    }
    return $sinCasos;
};
$rango = fn(array $c): string => $c['desde'] === $c['hasta'] ? (string) $c['desde'] : $c['desde'] . '–' . $c['hasta'];
$casosTxt = fn(int $n): string => number_format($n, 0, ',', ' ') . ($n === 1 ? ' caso' : ' casos');

// Los trazos del SVG: solo id y d; el color lo pone esta vista.
$svg = (string) @file_get_contents(dirname(__DIR__, 3) . '/public/img/mapa_peru.svg');
preg_match('/viewBox="([^"]+)"/', $svg, $vb);
preg_match_all('/<path\b[^>]*\bid="([^"]+)"[^>]*\bd="([^"]+)"/', $svg, $trazos, PREG_SET_ORDER);

$ordenados = array_values($porDepartamento);
usort($ordenados, fn($a, $b) => [$b['casos'], $a['nombre']] <=> [$a['casos'], $b['nombre']]);
$detalle = [];
foreach ($porDepartamento as $clave => $d) {
    $detalle[$clave] = ['nombre' => $d['nombre'], 'casos' => $d['casos'], 'ipress' => $d['ipress']];
}
?>
<div class="mapa-reporte" id="mapaReporte">
  <div class="mapa-lienzo">
    <?php if ($trazos): ?>
      <svg viewBox="<?= e($vb[1] ?? '0 0 474 696') ?>" role="img" aria-label="<?= e($titulo) ?>">
        <?php foreach ($trazos as [, $id, $d]):
            $clave = $normalizar($id);
            $dep = $porDepartamento[$clave] ?? null;
            $casos = $dep['casos'] ?? 0;
            $nombre = $dep['nombre'] ?? str_replace('_', ' ', $id); ?>
          <path d="<?= e($d) ?>" data-dep="<?= e($clave) ?>" data-nombre="<?= e($nombre) ?>" style="fill:<?= $relleno($casos) ?>"><title><?= e($nombre . ': ' . $casosTxt($casos)) ?></title></path>
        <?php endforeach; ?>
      </svg>
      <div class="mapa-tip" hidden></div>
    <?php else: ?>
      <p class="reporte-vacio">No se encontró el dibujo del mapa (public/img/mapa_peru.svg).</p>
    <?php endif; ?>
  </div>

  <div class="mapa-lateral">
    <div class="mapa-leyenda" aria-label="Leyenda">
      <span class="mapa-leyenda-tit">Casos</span>
      <span><i style="background:<?= $sinCasos ?>"></i>Sin casos</span>
      <?php foreach ($clases as $c): ?>
        <span><i style="background:color-mix(in srgb,var(--accent) <?= $c['pct'] ?>%,var(--surface))"></i><?= $rango($c) ?></span>
      <?php endforeach; ?>
    </div>

    <div class="tabla-cruzada-wrap mapa-tabla">
      <table class="tabla-cruzada">
        <thead><tr><th>Departamento de la IPRESS</th><th class="n">Casos</th><th class="n">%</th><th class="n">IPRESS</th></tr></thead>
        <tbody>
          <?php foreach ($ordenados as $d): ?>
            <tr data-dep="<?= e($normalizar($d['nombre'])) ?>">
              <th><span class="col-cab"><i style="background:<?= $relleno($d['casos']) ?>"></i><?= e($d['nombre']) ?></span></th>
              <td class="total"><?= $d['casos'] ?></td>
              <td><?= $total ? number_format($d['casos'] / $total * 100, 1, ',', '') : '0,0' ?></td>
              <td><?= count($d['ipress']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($sinDato): ?>
            <tr class="mapa-sin-dato" title="IPRESS sin distrito en Catálogos › Establecimientos: no se pueden ubicar en el mapa">
              <th>Sin dato de ubicación</th>
              <td class="total"><?= $sinDato['casos'] ?></td>
              <td><?= $total ? number_format($sinDato['casos'] / $total * 100, 1, ',', '') : '0,0' ?></td>
              <td><?= count($sinDato['ipress']) ?></td>
            </tr>
          <?php endif; ?>
        </tbody>
        <tfoot><tr><th>Total</th><td><?= $total ?></td><td>100,0</td><td></td></tr></tfoot>
      </table>
    </div>
    <p class="nota-grafico">Cada caso se ubica en el departamento donde está la IPRESS que lo notificó, no en el de su red.<?= $sinDato ? ' «Sin dato de ubicación»: IPRESS sin distrito en el catálogo de establecimientos.' : '' ?></p>
  </div>
</div>
<script type="application/json" id="datosMapa"><?= json_encode($detalle, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= e(asset('/js/mapa-reporte.js')) ?>"></script>
