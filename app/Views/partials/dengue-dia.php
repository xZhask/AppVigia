<?php
// Recuadro «Dengue» del Panel del registrador (2026-12-19): hoy y ayer, con
// las fichas de dengue de cada día o el botón «sin casos». Voluntario: no
// bloquea nada. Espera $recuadroDengue (DengueSinCasos::recuadro()).
use App\Core\Csrf;

$fichaDengue = \App\Models\Enfermedad::buscarPorCie10('A97');
$hoyDengue = date('Y-m-d');
$campoFecha = fn(string $fecha): string => Csrf::campoOculto() . '<input type="hidden" name="fecha" value="' . e($fecha) . '">';
?>
<div class="card dengue-dia" aria-labelledby="dengue-dia-titulo">
  <div class="dengue-dia-cab">
    <div>
      <h3 id="dengue-dia-titulo">Dengue · reporte del día</h3>
      <div class="sub">Si no tuvo casos de dengue, márquelo. Si los tuvo, registre la ficha de dengue: el botón desaparece solo.</div>
    </div>
    <?php if ($fichaDengue && $fichaDengue['activo']): ?>
      <a class="btn btn-ghost btn-sm" href="/casos/nuevo?enfermedad_id=<?= (int) $fichaDengue['id'] ?>">Registrar ficha de dengue</a>
    <?php endif; ?>
  </div>
  <ul class="dengue-dia-lista">
    <?php foreach ($recuadroDengue as $dia): $etiqueta = $dia['fecha'] === $hoyDengue ? 'Hoy' : 'Ayer'; ?>
      <li>
        <span class="dengue-dia-fecha"><b><?= $etiqueta ?></b><small class="mono"><?= e(date('d/m', strtotime($dia['fecha']))) ?></small></span>
        <?php if ($dia['fichas'] > 0): ?>
          <span class="dengue-dia-estado con"><i aria-hidden="true"></i><?= $dia['fichas'] ?> ficha<?= $dia['fichas'] === 1 ? '' : 's' ?> de dengue registrada<?= $dia['fichas'] === 1 ? '' : 's' ?></span>
        <?php elseif ($dia['marca']): ?>
          <span class="dengue-dia-estado sin"><i aria-hidden="true"></i>Marcado sin casos · <?= e(date('d/m H:i', strtotime($dia['marca']['creado_en']))) ?></span>
          <form method="post" action="/dengue/sin-casos/anular"><?= $campoFecha($dia['fecha']) ?><button type="submit" class="btn btn-ghost btn-sm">Deshacer</button></form>
        <?php else: ?>
          <span class="dengue-dia-estado nr"><i aria-hidden="true"></i>Sin reporte</span>
          <form method="post" action="/dengue/sin-casos" onsubmit="return confirm('¿Confirmar que <?= $etiqueta === 'Hoy' ? 'hoy' : 'ayer' ?> (<?= e(fechaIsoADmy($dia['fecha'])) ?>) su establecimiento no tuvo casos de dengue?')"><?= $campoFecha($dia['fecha']) ?><button type="submit" class="btn btn-primary btn-sm"><?= $etiqueta === 'Hoy' ? 'Hoy no hubo casos de dengue' : 'Ayer no hubo casos de dengue' ?></button></form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
</div>
