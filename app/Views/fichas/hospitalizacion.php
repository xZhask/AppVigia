<?php
/**
 * Registrar la hospitalización en una ficha de dengue de otro establecimiento
 * (2026-12-23): el hospital que recibe a un paciente ya notificado no crea
 * otra ficha. Muestra solo la identificación del caso y los datos de la
 * hospitalización. Ver CasosController::hospitalizacion().
 */
use App\Core\Csrf;
use App\Models\ServicioHospitalario;

$err = fn(string $c): ?string => $errores[$c] ?? null;
$hoy = date('Y-m-d');
$campoFecha = function (string $nombre, string $etiqueta, string $ayuda = '') use ($valores, $err, $hoy): string {
    $html = '<div class="field"><label class="fl" for="h-' . e($nombre) . '">' . e($etiqueta) . '</label>'
        . '<div class="control mono ' . ($err($nombre) ? 'err' : '') . '"><input type="date" id="h-' . e($nombre) . '" name="' . e($nombre) . '" value="' . e($valores[$nombre] ?? '') . '" min="1900-01-01" max="' . e($hoy) . '"></div>';
    if ($err($nombre)) {
        $html .= '<span class="hint err">' . e($err($nombre)) . '</span>';
    } elseif ($ayuda !== '') {
        $html .= '<span class="hint">' . e($ayuda) . '</span>';
    }
    return $html . '</div>';
};
$nombrePaciente = trim(implode(' ', array_filter([$caso['apellido_paterno'], $caso['apellido_materno']])) . ', ' . $caso['nombres'], ', ');
$ambulatorioAbierto = $valores['ambulatorio'] === 'SI' && $valores['alta_ambulatoria'] === '';
?>
<div class="page-head">
  <div>
    <div class="page-title">Registrar hospitalización · ficha <span class="mono"><?= e($caso['codigo']) ?></span></div>
    <div class="page-desc"><?= e($caso['enfermedad_nombre']) ?> · notificada el <?= e(fechaIsoADmy((string) $caso['fecha_notif'])) ?> por <?= e($caso['establecimiento_nombre']) ?></div>
  </div>
  <div class="spacer"></div>
  <a class="btn btn-ghost" href="/casos/nuevo">Cancelar</a>
</div>

<div class="dupe" style="margin-bottom:16px">
  <span class="di"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6M10 9h4M12 7v4"/></svg></span>
  <div class="body"><b><?= e($nombrePaciente) ?></b> (<?= e($caso['tipo_doc'] . ' ' . $caso['num_doc']) ?>) ya tiene esta ficha de dengue.
    No registre otra: anote aquí la hospitalización en su establecimiento. El resto de la ficha lo mantiene la IPRESS que la notificó; los cambios quedan registrados a su nombre.
    <?php if ($ambulatorioAbierto): ?><br>La ficha tiene un tratamiento ambulatorio abierto: al guardar se cierra con la fecha de hospitalización.<?php endif; ?></div>
</div>

<form method="post" action="/casos/<?= (int) $caso['id'] ?>/hospitalizacion">
  <?= Csrf::campoOculto() ?>
  <div class="card section">
    <div class="section-head"><span class="section-num">1</span><h3>Hospitalización</h3></div>
    <div class="fields halves">
      <?= $campoFecha('ingreso', 'Fecha de hospitalización *') ?>
      <div class="field">
        <label class="fl" for="h-lugar">Lugar (establecimiento de salud u otros)</label>
        <div class="control"><input type="text" id="h-lugar" name="lugar" value="<?= e($valores['lugar']) ?>" maxlength="150" list="<?= \App\Models\Establecimiento::DATALIST_LUGAR ?>" autocomplete="off" placeholder="Escriba y elija de la lista, o escriba otro"></div><?= \App\Models\Establecimiento::datalistLugar() ?>
      </div>
      <div class="field">
        <label class="fl" for="h-servicio">Servicio</label>
        <div class="control <?= $err('hosp_servicio_id') ? 'err' : '' ?>">
          <select id="h-servicio" name="hosp_servicio_id" data-h-servicio>
            <option value="">Seleccione…</option>
            <?php foreach ($servicios as $servicio): ?>
              <option value="<?= (int) $servicio['id'] ?>" <?= $valores['hosp_servicio_id'] === (string) $servicio['id'] ? 'selected' : '' ?>><?= e($servicio['nombre']) ?></option>
            <?php endforeach; ?>
            <option value="<?= ServicioHospitalario::OTRO ?>" <?= $valores['hosp_servicio_id'] === ServicioHospitalario::OTRO ? 'selected' : '' ?>>Otro (especificar)</option>
          </select>
        </div>
        <?php if ($err('hosp_servicio_id')): ?><span class="hint err"><?= e($err('hosp_servicio_id')) ?></span><?php endif; ?>
      </div>
      <div data-h-otro <?= $valores['hosp_servicio_id'] === ServicioHospitalario::OTRO ? '' : 'hidden' ?>><div class="field">
        <label class="fl" for="h-otro">Otro servicio</label>
        <div class="control <?= $err('hosp_servicio_otro') ? 'err' : '' ?>"><input type="text" id="h-otro" name="hosp_servicio_otro" value="<?= e($valores['hosp_servicio_otro']) ?>" maxlength="80"></div>
        <?php if ($err('hosp_servicio_otro')): ?><span class="hint err"><?= e($err('hosp_servicio_otro')) ?></span><?php endif; ?>
      </div></div>
      <div class="field">
        <label class="fl" for="h-cama">N.° de cama</label>
        <div class="control mono"><input type="text" id="h-cama" name="hosp_cama" value="<?= e($valores['hosp_cama']) ?>" maxlength="20"></div>
      </div>
      <div class="field">
        <label class="fl" for="h-uci">Ingreso a UCI</label>
        <div class="control"><select id="h-uci" name="uci" data-h-uci>
          <option value="0" <?= $valores['uci'] !== '1' ? 'selected' : '' ?>>No</option>
          <option value="1" <?= $valores['uci'] === '1' ? 'selected' : '' ?>>Sí</option>
        </select></div>
      </div>
      <div data-h-fecha-uci <?= $valores['uci'] === '1' ? '' : 'hidden' ?>><?= $campoFecha('fecha_uci', 'Fecha de ingreso a UCI') ?></div>
    </div>
  </div>

  <div class="card section">
    <div class="section-head"><span class="section-num">2</span><h3>Egreso</h3></div>
    <div class="fields halves">
      <?= $campoFecha('alta', 'Fecha de alta', 'Déjela vacía mientras siga hospitalizado; vuelva a buscar al paciente en «Nueva ficha» para anotarla.') ?>
      <div class="field">
        <label class="fl" for="h-egreso">Condición de egreso</label>
        <div class="control <?= $err('hosp_condicion_egreso') ? 'err' : '' ?>"><select id="h-egreso" name="hosp_condicion_egreso">
          <option value="">Sigue hospitalizado</option>
          <?php foreach (CONDICIONES_EGRESO as $valor => $texto): ?>
            <option value="<?= e($valor) ?>" <?= $valores['hosp_condicion_egreso'] === $valor ? 'selected' : '' ?>><?= e($texto) ?></option>
          <?php endforeach; ?>
        </select></div>
        <?php if ($err('hosp_condicion_egreso')): ?><span class="hint err"><?= e($err('hosp_condicion_egreso')) ?></span><?php endif; ?>
      </div>
      <div class="field">
        <label class="fl" for="h-fallecio">Falleció</label>
        <div class="control"><select id="h-fallecio" name="fallecio" data-h-fallecio>
          <option value="0" <?= $valores['fallecio'] !== '1' ? 'selected' : '' ?>>No</option>
          <option value="1" <?= $valores['fallecio'] === '1' ? 'selected' : '' ?>>Sí</option>
        </select></div>
      </div>
      <div data-h-defuncion <?= $valores['fallecio'] === '1' ? '' : 'hidden' ?>><?= $campoFecha('defuncion', 'Fecha de defunción *', 'Si falleció, la IPRESS que notificó completa si se relaciona con el dengue.') ?></div>
    </div>
  </div>

  <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px">
    <a class="btn btn-ghost" href="/casos/nuevo">Cancelar</a>
    <button type="submit" class="btn btn-primary">Guardar hospitalización</button>
  </div>
</form>

<script>
  (function () {
    function enlazar(selector, destino, valor) {
      var control = document.querySelector(selector), bloque = document.querySelector(destino);
      if (!control || !bloque) return;
      var aplicar = function () { bloque.hidden = control.value !== valor; };
      control.addEventListener('change', aplicar);
      aplicar();
    }
    enlazar('[data-h-servicio]', '[data-h-otro]', '<?= ServicioHospitalario::OTRO ?>');
    enlazar('[data-h-uci]', '[data-h-fecha-uci]', '1');
    enlazar('[data-h-fallecio]', '[data-h-defuncion]', '1');
  })();
</script>
