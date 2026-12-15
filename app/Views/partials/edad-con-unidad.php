<?php
/**
 * Edad con unidad en un solo control (número + unidad), en la fila de Sexo y
 * Fecha de nacimiento (2026-11-16, rediseño de "Datos de la persona"). En
 * las enfermedades que declaran unidades_edad: todas menos P96 desde el
 * 2026-12-14, cuando la fecha de nacimiento o la edad pasó a ser obligatoria
 * (CasosController::errorSinEdad()). Antes era una fila aparte "Edad | Unidad"
 * en datos-paciente-nucleo.php.
 *
 * Mismo comportamiento híbrido de siempre (decisión del 2026-08-27): con
 * fecha de nacimiento la edad se calcula a la fecha de notificación y los
 * controles quedan deshabilitados (ficha.js, actualizarEdadCalculada(); el
 * servidor recalcula al guardar); sin fecha se escribe a mano. Los id y los
 * name no cambian: los usan ficha.js y CasosController.
 *
 * Espera $unidadesEdadPersona (lista de unidades) y $valoresFijos.
 */
$etiquetasUnidadEdad = ['ANIOS' => 'Años', 'MESES' => 'Meses', 'SEMANAS' => 'Semanas', 'DIAS' => 'Días', 'HORAS' => 'Horas', 'MINUTOS' => 'Minutos'];
?>
<div class="field" data-edad-unidad-bloque data-unidades-edad="<?= e(json_encode($unidadesEdadPersona)) ?>">
  <label class="fl" for="edadValorInput">Edad</label>
  <div class="edad-combo">
    <div class="control mono<?= isset($erroresFijos['edad_valor']) ? ' err' : '' ?>"><input type="number" id="edadValorInput" name="edad_valor" min="0" step="1" placeholder="—" aria-label="Edad" value="<?= e($valoresFijos['edad_valor'] ?? '') ?>"></div>
    <div class="control">
      <select id="edadUnidadSelect" name="edad_unidad" data-nosearch="true" aria-label="Unidad de la edad">
        <option value="">Unidad…</option>
        <?php foreach ($unidadesEdadPersona as $unidad): ?>
          <option value="<?= e($unidad) ?>" <?= seleccionado($valoresFijos['edad_unidad'] ?? '', $unidad) ?>><?= e($etiquetasUnidadEdad[$unidad] ?? $unidad) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <span class="hint" id="edadCalculadaHint">Sin fecha de nacimiento, escríbala a mano (obligatoria).</span>
  <?php if (isset($erroresFijos['edad_valor'])): ?><span class="hint err"><?= e($erroresFijos['edad_valor']) ?></span><?php endif; ?>
</div>
