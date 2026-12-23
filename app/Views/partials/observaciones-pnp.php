<?php
/**
 * "Observaciones adicionales (PNP)" (2026-10-21): columnas del registro
 * semanal individual del Área de Epidemiología PNP que no están en la ficha
 * MINSA. El descanso médico es del efectivo PNP y del personal en formación
 * (se muestra con esas condiciones; ficha.js lo alterna) y la fecha de alta, de
 * cualquier paciente, y la entrega del resultado de laboratorio
 * (2026-12-17, base de laboratorio). La omiten las fichas con nucleo_omitidos
 * "observaciones_pnp". Lo guarda CasosController::leerObservacionesPnp().
 *
 * Variables: $valoresFijos, $erroresFijos, $numeroSeccion, $condicionPaciente.
 */
$fechaPnp = function (string $nombre, string $etiqueta, bool $admiteFutura) use ($valoresFijos, $erroresFijos): void {
    $error = $erroresFijos[$nombre] ?? null; ?>
    <div class="field">
      <label class="fl"><?= e($etiqueta) ?></label>
      <div class="control mono <?= $error ? 'err' : '' ?>">
        <input type="date" name="<?= e($nombre) ?>" value="<?= e($valoresFijos[$nombre] ?? '') ?>" min="1900-01-01"<?= $admiteFutura ? '' : ' max="' . date('Y-m-d') . '"' ?>>
      </div>
      <?php if ($error): ?><span class="hint err"><?= e($error) ?></span><?php endif; ?>
    </div>
<?php };
$esEfectivo = in_array($condicionPaciente ?? '', ['EFECTIVO', 'EN_FORMACION'], true);
?>
      <div class="card section">
        <div class="section-head"><span class="section-num"><?= $numeroSeccion ?></span><h3>Observaciones adicionales (PNP)</h3></div>
        <div class="section-body">
          <div data-solo-efectivo <?= $esEfectivo ? '' : 'hidden' ?>>
            <div class="eyebrow" style="margin-bottom:10px">Descanso médico</div>
            <div class="fields halves" style="margin-bottom:16px">
              <?php $fechaPnp('descanso1_inicio', 'Descanso médico 1: desde', false); ?>
              <?php $fechaPnp('descanso1_fin', 'Descanso médico 1: hasta', true); ?>
              <?php $fechaPnp('descanso2_inicio', 'Descanso médico 2: desde', false); ?>
              <?php $fechaPnp('descanso2_fin', 'Descanso médico 2: hasta', true); ?>
            </div>
          </div>
          <?php $entregaActual = (string) ($valoresFijos['resultado_entrega'] ?? ''); $errorEntrega = $erroresFijos['resultado_entrega'] ?? null; ?>
          <div class="fields thirds">
            <?php if (!clavesFechaAlta($enfermedad ?? [])): // A97: la fecha de alta sale de la ficha (nucleo_ajustes.fecha_alta_desde). ?>
            <?php $fechaPnp('fecha_alta', 'Fecha de alta', false); ?>
            <?php endif; ?>
            <div class="field">
              <label class="fl">Entrega del resultado de laboratorio</label>
              <div class="control <?= $errorEntrega ? 'err' : '' ?>">
                <select name="resultado_entrega">
                  <option value="">Seleccione…</option>
                  <?php foreach (ENTREGAS_RESULTADO as $valorEntrega => $textoEntrega): ?>
                    <option value="<?= e($valorEntrega) ?>" <?= $entregaActual === $valorEntrega ? 'selected' : '' ?>><?= e($textoEntrega) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <?php if ($errorEntrega): ?><span class="hint err"><?= e($errorEntrega) ?></span><?php endif; ?>
            </div>
            <div class="dep-wrap" data-depende-de="resultado_entrega" data-valor-activador="ENTREGADO,ENVIADO" <?= in_array($entregaActual, ['ENTREGADO', 'ENVIADO'], true) ? '' : 'hidden' ?>>
              <?php $fechaPnp('resultado_entrega_fecha', 'Fecha de entrega o envío', false); ?>
            </div>
          </div>
          <span class="hint" data-solo-no-efectivo <?= $esEfectivo ? 'hidden' : '' ?>>El descanso médico se registra solo para efectivos PNP y personal en formación.</span>
        </div>
      </div>
