<?php
/**
 * Servicio y N.° de cama de hospitalización (2026-12-16). Se pide en las
 * fichas que declaran nucleo_ajustes.hospitalizacion, solo cuando su campo de
 * hospitalización toma uno de los valores declarados (dep-wrap: lo alterna
 * evaluarDependencias() de ficha.js). El Registro PNP pide además la fecha de
 * ingreso, y las fichas que no traen la suya, la condición de egreso
 * (2026-12-17). Se pinta antes de "Observaciones adicionales (PNP)" y ficha.js lo
 * mueve debajo de la pregunta de hospitalización (data-hosp-ancla), que vive
 * en secciones distintas según la ficha. Lo guarda
 * CasosController::leerHospitalizacion() en caso.hosp_*.
 *
 * Variables: $enfermedad, $valoresFijos, $erroresFijos, $valoresCampos,
 * $mapaClaveNombreCampos.
 */
use App\Models\ServicioHospitalario;

$hospitalizacionFicha = hospitalizacionDeFicha($enfermedad);
$nombreCampoHosp = $hospitalizacionFicha ? ($mapaClaveNombreCampos[$hospitalizacionFicha['clave']] ?? null) : null;
if ($nombreCampoHosp):
    // Mismo criterio que los hijos de la pregunta (un SI_NO guarda ['marcado' => ...]).
    $hospVisible = campoVisiblePorDependencia(
        ['depende_de' => (int) substr($nombreCampoHosp, strlen('campo_')), 'valor_activador' => implode(',', $hospitalizacionFicha['valores'])],
        $valoresCampos ?? []
    );
    $servicioActual = (string) ($valoresFijos['hosp_servicio_id'] ?? '');
    $serviciosHosp = ServicioHospitalario::paraFormulario(ctype_digit($servicioActual) ? (int) $servicioActual : null);
    $errorHosp = fn(string $c) => $erroresFijos[$c] ?? null;
    // Un BOOLEANO ("1") que un partial a medida pinta como radios Sí/No (B26)
    // manda "SI"; el servidor lo guarda como "1".
    $activadoresHosp = $hospitalizacionFicha['valores'];
    if (in_array('1', $activadoresHosp, true)) {
        $activadoresHosp[] = 'SI';
    }
?>
      <div class="dep-wrap" data-hosp-ancla="<?= e($nombreCampoHosp) ?>" data-depende-de="<?= e($nombreCampoHosp) ?>" data-valor-activador="<?= e(implode(',', $activadoresHosp)) ?>" <?= $hospVisible ? '' : 'hidden' ?>>
        <div class="fields <?= ($hospitalizacionFicha['fecha_ingreso'] || $hospitalizacionFicha['egreso']) ? 'thirds' : 'halves' ?>" style="margin-top:14px">
          <?php if ($hospitalizacionFicha['fecha_ingreso']): ?>
          <div class="field">
            <label class="fl">Fecha de ingreso</label>
            <div class="control mono <?= $errorHosp('hosp_fecha_ingreso') ? 'err' : '' ?>">
              <input type="date" name="hosp_fecha_ingreso" value="<?= e($valoresFijos['hosp_fecha_ingreso'] ?? '') ?>" min="1900-01-01" max="<?= date('Y-m-d') ?>">
            </div>
            <?php if ($errorHosp('hosp_fecha_ingreso')): ?><span class="hint err"><?= e($errorHosp('hosp_fecha_ingreso')) ?></span><?php endif; ?>
          </div>
          <?php endif; ?>
          <div class="field">
            <label class="fl">Servicio</label>
            <div class="control <?= $errorHosp('hosp_servicio_id') ? 'err' : '' ?>">
              <select name="hosp_servicio_id">
                <option value="">Seleccione…</option>
                <?php foreach ($serviciosHosp as $servicioHosp): ?>
                  <option value="<?= (int) $servicioHosp['id'] ?>" <?= $servicioActual === (string) $servicioHosp['id'] ? 'selected' : '' ?>><?= e($servicioHosp['nombre']) ?></option>
                <?php endforeach; ?>
                <option value="<?= ServicioHospitalario::OTRO ?>" <?= $servicioActual === ServicioHospitalario::OTRO ? 'selected' : '' ?>>Otro (especificar)</option>
              </select>
            </div>
            <?php if ($errorHosp('hosp_servicio_id')): ?><span class="hint err"><?= e($errorHosp('hosp_servicio_id')) ?></span><?php endif; ?>
          </div>
          <div class="dep-wrap" data-depende-de="hosp_servicio_id" data-valor-activador="<?= ServicioHospitalario::OTRO ?>" <?= $servicioActual === ServicioHospitalario::OTRO ? '' : 'hidden' ?>>
            <div class="field">
              <label class="fl">Otro servicio</label>
              <div class="control <?= $errorHosp('hosp_servicio_otro') ? 'err' : '' ?>">
                <input type="text" name="hosp_servicio_otro" value="<?= e($valoresFijos['hosp_servicio_otro'] ?? '') ?>" maxlength="80">
              </div>
              <?php if ($errorHosp('hosp_servicio_otro')): ?><span class="hint err"><?= e($errorHosp('hosp_servicio_otro')) ?></span><?php endif; ?>
            </div>
          </div>
          <div class="field">
            <label class="fl">N.° de cama</label>
            <div class="control mono">
              <input type="text" name="hosp_cama" value="<?= e($valoresFijos['hosp_cama'] ?? '') ?>" maxlength="20">
            </div>
          </div>
          <?php if ($hospitalizacionFicha['egreso']): $egresoActual = (string) ($valoresFijos['hosp_condicion_egreso'] ?? ''); ?>
          <div class="field">
            <label class="fl">Condición de egreso</label>
            <div class="control <?= $errorHosp('hosp_condicion_egreso') ? 'err' : '' ?>">
              <select name="hosp_condicion_egreso">
                <option value="">Sigue hospitalizado</option>
                <?php foreach (CONDICIONES_EGRESO as $valorEgreso => $textoEgreso): ?>
                  <option value="<?= e($valorEgreso) ?>" <?= $egresoActual === $valorEgreso ? 'selected' : '' ?>><?= e($textoEgreso) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php if ($errorHosp('hosp_condicion_egreso')): ?><span class="hint err"><?= e($errorHosp('hosp_condicion_egreso')) ?></span>
            <?php elseif ($hospitalizacionFicha['fecha_egreso_desde'] === null && !nucleoOmitido($enfermedad, 'observaciones_pnp')): ?><span class="hint">La fecha de alta va en «Observaciones adicionales (PNP)».</span><?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
<?php endif; ?>
