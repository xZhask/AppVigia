<?php
// Badges de «Todas las enfermedades» (2026-12-17, Panel y Reportes): qué se
// cuenta (fichas, registro PNP, febriles), combinables, con su número.
// Reemplaza el aviso de los registros PNP que quedaban fuera, que muchos no
// leían. Espera $categoriasElegidas (Caso::leerCategorias), $conteoCategorias
// (Caso::conteoPorCategoria) y $urlCategorias: fn(string $cat): string, la
// URL con ?cat= cambiado ('' = todas).
use App\Models\Caso;

$titulosCategoria = [
    'FICHA'   => 'Fichas MINSA de las enfermedades en vigilancia',
    'REG-PNP' => 'Otras enfermedades sujetas a vigilancia (registro PNP)',
    'REG-FEB' => 'Registro diario de febriles',
];
?>
<div class="categorias-conteo" role="group" aria-label="Qué se cuenta">
  <span class="categorias-label">Incluye</span>
  <?php foreach (Caso::CATEGORIAS as $clave => $nombre):
      $activa = in_array($clave, $categoriasElegidas, true);
      $unica = $activa && count($categoriasElegidas) === 1;
      $nuevas = $activa ? array_diff($categoriasElegidas, [$clave]) : array_merge($categoriasElegidas, [$clave]);
      $titulo = $titulosCategoria[$clave] . ($unica ? ' · debe quedar al menos una' : ($activa ? ' · clic para quitarla' : ' · clic para sumarla'));
      ?>
    <a class="conteo categoria<?= $activa ? ' on' : '' ?><?= $unica ? ' fija' : '' ?>"<?= $unica ? ' aria-disabled="true"' : ' href="' . e($urlCategorias(Caso::parametroCategorias($nuevas))) . '"' ?>
       aria-pressed="<?= $activa ? 'true' : 'false' ?>" title="<?= e($titulo) ?>">
      <span class="caja" aria-hidden="true"><?php if ($activa): ?><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"/></svg><?php endif; ?></span>
      <?= e($nombre) ?> <b class="mono"><?= number_format($conteoCategorias[$clave] ?? 0, 0, ',', ' ') ?></b>
    </a>
  <?php endforeach; ?>
</div>
