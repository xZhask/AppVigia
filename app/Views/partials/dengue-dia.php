<?php
// Recuadro «Dengue» del Panel del registrador (2026-12-19): hoy, ayer y, en
// nivel I, los días hasta el último con atención, con las fichas de dengue de
// cada día, el botón «sin casos» o «sin atención». Voluntario: no bloquea nada. Espera $recuadroDengue (DengueSinCasos::recuadro()).
use App\Core\Csrf;

$fichaDengue = \App\Models\Enfermedad::buscarPorCie10('A97');
$hoyDengue = date('Y-m-d');
$ayerDengue = date('Y-m-d', strtotime('-1 day'));
$nombresDiaDengue = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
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
    <?php foreach ($recuadroDengue as $dia):
        $nombreDia = $nombresDiaDengue[(int) date('w', strtotime($dia['fecha']))];
        $etiqueta = match ($dia['fecha']) { $hoyDengue => 'Hoy', $ayerDengue => 'Ayer', default => mb_strtoupper(mb_substr($nombreDia, 0, 1)) . mb_substr($nombreDia, 1) };
        $sujeto = in_array($etiqueta, ['Hoy', 'Ayer'], true) ? $etiqueta : 'El ' . $nombreDia; ?>
      <li>
        <span class="dengue-dia-fecha"><b><?= $etiqueta ?></b><small class="mono"><?= e(date('d/m', strtotime($dia['fecha']))) ?></small></span>
        <?php if ($dia['fichas'] > 0): ?>
          <span class="dengue-dia-estado con"><i aria-hidden="true"></i><?= $dia['fichas'] ?> ficha<?= $dia['fichas'] === 1 ? '' : 's' ?> de dengue registrada<?= $dia['fichas'] === 1 ? '' : 's' ?></span>
        <?php elseif ($dia['marca']): ?>
          <span class="dengue-dia-estado sin"><i aria-hidden="true"></i>Marcado sin casos · <?= e(date('d/m H:i', strtotime($dia['marca']['creado_en']))) ?></span>
          <form method="post" action="/dengue/sin-casos/anular"><?= $campoFecha($dia['fecha']) ?><button type="submit" class="btn btn-ghost btn-sm">Deshacer</button></form>
        <?php elseif ($dia['sin_atencion'] !== null): ?>
          <span class="dengue-dia-estado nr"><i aria-hidden="true"></i>Sin atención (<?= e($dia['sin_atencion']) ?>)</span>
        <?php else: ?>
          <span class="dengue-dia-estado nr"><i aria-hidden="true"></i>Sin reporte</span>
          <form method="post" action="/dengue/sin-casos" onsubmit="return confirm('¿Confirmar que <?= e(mb_strtolower($sujeto)) ?> (<?= e(fechaIsoADmy($dia['fecha'])) ?>) su establecimiento no tuvo casos de dengue?')"><?= $campoFecha($dia['fecha']) ?><button type="submit" class="btn btn-primary btn-sm"><?= e($sujeto) ?> no hubo casos de dengue</button></form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if (!empty($internadosSinAlta)): $diasAlertaAlta = \App\Models\EstadisticaDengue::DIAS_ALERTA_ALTA; ?>
    <div class="dengue-sin-alta" role="alert">
      <b><?= count($internadosSinAlta) ?> paciente<?= count($internadosSinAlta) === 1 ? '' : 's' ?> con dengue internado<?= count($internadosSinAlta) === 1 ? '' : 's' ?> hace más de <?= $diasAlertaAlta ?> días sin fecha de alta.</b>
      Si ya salió de alta, abra la ficha, pulse «Editar» y anote la fecha de alta en «Evolución»; si sigue internado, no haga nada.
      <ul>
        <?php foreach ($internadosSinAlta as $pac): ?>
          <li><a href="/casos/<?= (int) $pac['id'] ?>"><?= e($pac['codigo']) ?></a> · <?= e($pac['nombre']) ?> · <?= (int) $pac['dias'] ?> días<?= $pac['lugar'] !== '' ? ' en ' . e(nombreEnOracion($pac['lugar'])) : '' ?> (desde el <?= e(fechaIsoADmy($pac['ingreso'])) ?>)</li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
  <?php if (!empty($probablesSinCerrar)): $diasAlertaProbable = \App\Models\EstadisticaDengue::DIAS_ALERTA_PROBABLE; $nProb = count($probablesSinCerrar); $maxProb = 10; ?>
    <div class="dengue-sin-alta dengue-probables" role="alert">
      <b><?= $nProb ?> ficha<?= $nProb === 1 ? '' : 's' ?> de dengue en «Probable» hace más de <?= $diasAlertaProbable ?> días.</b>
      Con el resultado de laboratorio, abra la ficha, pulse «Editar» y cambie la clasificación a «Confirmado» o «Descartado». Si aún no hay resultado, no haga nada.
      <ul>
        <?php foreach (array_slice($probablesSinCerrar, 0, $maxProb) as $pac): ?>
          <li><a href="/casos/<?= (int) $pac['id'] ?>"><?= e($pac['codigo']) ?></a> · <?= e($pac['nombre']) ?> · notificada el <?= e(fechaIsoADmy($pac['notificacion'])) ?> (<?= (int) $pac['dias'] ?> días)<?= $pac['pendientes'] ? ' · <b>pendiente: ' . e(implode(', ', $pac['pendientes'])) . '</b>' : '' ?></li>
        <?php endforeach; ?>
        <?php if ($nProb > $maxProb): ?><li>y <?= $nProb - $maxProb ?> más.</li><?php endif; ?>
      </ul>
    </div>
  <?php endif; ?>
</div>
