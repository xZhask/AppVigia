<?php
/**
 * Condición del paciente (CAMBIOS_CONDICION_PACIENTE.md): tarjetas de radio
 * EFECTIVO / EN_FORMACION / DERECHOHABIENTE / PARTICULAR + campos propios de cada una.
 * Compartido por "Nueva ficha" y "Editar ficha" para que no diverjan.
 *
 * Variables esperadas:
 *   $condicionPaciente  'EFECTIVO'|'EN_FORMACION'|'DERECHOHABIENTE'|'PARTICULAR'
 *   $valoresPnp          ['cip','situacion_pnp','grado_id','categoria_pnp',
 *                         'vinculo_titular','doc_titular','titular_id','titular_nombre']
 *   $grados              filas de grado_pnp (GradoPnp::todos('jerarquia')). Cadete y
 *                        Alumno se ofrecen en el panel de personal en formación,
 *                        no en la lista de grados.
 *   $enfermedad          la ficha, por nucleo_ajustes.condiciones_paciente
 *   $erroresFijos        ['condicion' => mensaje], si la condición no se admite
 *
 * nucleo_ajustes.condiciones_paciente (P96, 2026-09-14): solo se pintan la
 * tarjeta y el panel de las condiciones que la ficha admite (un fallecido fetal
 * o neonatal no puede ser efectivo PNP). Los if van en la columna 0 para que
 * el HTML de las fichas que admiten todas quede idéntico.
 *
 * Los radios se marcan con marcado() ("checked"), no con seleccionado()
 * ("selected", que solo sirve en <option>): hasta el 2026-09-14 ningún radio
 * quedaba marcado, y al guardar una edición la condición pasaba a PARTICULAR y
 * se borraban grado, CIP, vínculo y titular.
 */
$condicionesPermitidas = condicionesPacientePermitidas($enfermedad ?? []);
$admiteCondicion = fn(string $condicion): bool => in_array($condicion, $condicionesPermitidas, true);
// Por rama (A50, 2026-09-14): nucleo_condicional.ajustes.condiciones_paciente.
// La tarjeta de una condición que alguna rama no admite se pinta igual, con
// los valores de esas ramas; ficha.js la oculta mientras una de ellas esté
// elegida. '' en las fichas sin ajuste por rama.
$reglasCondicionesRama = reglasAjusteNucleo($enfermedad ?? [], 'condiciones_paciente');
$ramaActualCondicion = $reglasCondicionesRama ? (string) (($valoresCampos ?? [])[$reglasCondicionesRama[0]['campo_id']] ?? '') : '';
$ramasQueExcluyen = function (string $condicion) use ($reglasCondicionesRama): array {
    $valores = [];
    foreach ($reglasCondicionesRama as $regla) {
        if (!in_array($condicion, (array) $regla['valor'], true)) {
            $valores = array_merge($valores, $regla['valores']);
        }
    }
    return $valores;
};
$atributosCondicionRama = function (string $condicion) use ($reglasCondicionesRama, $ramasQueExcluyen, $ramaActualCondicion): string {
    $excluyen = $ramasQueExcluyen($condicion);
    return $excluyen
        ? atributosRama($reglasCondicionesRama[0]['campo_id'], $excluyen, true, !in_array($ramaActualCondicion, $excluyen, true))
        : '';
};
$condicionesVisibles = count(array_filter(
    $condicionesPermitidas,
    fn(string $condicion): bool => !in_array($ramaActualCondicion, $ramasQueExcluyen($condicion), true)
));
$nombresNiveles = [
    'OFICIAL_GENERAL' => 'Oficiales generales',
    'OFICIAL_SUPERIOR' => 'Oficiales superiores',
    'OFICIAL_SUBALTERNO' => 'Oficiales subalternos',
    'SUBOFICIAL' => 'Suboficiales',
    'EMPLEADO_CIVIL' => 'Empleados civiles',
];
$tiposFormacion = array_filter($grados, [\App\Models\GradoPnp::class, 'esDeFormacion']);
// Un grado que ya no se ofrece sigue en la lista de quien ya lo tiene, para que
// editar su ficha no se lo borre.
$gradosEscalafon = array_filter($grados, fn(array $grado): bool => \App\Models\GradoPnp::esDelEscalafon($grado)
    || (!\App\Models\GradoPnp::esDeFormacion($grado) && (int) $grado['id'] === (int) $valoresPnp['grado_id']));
?>
<div class="eyebrow" style="margin-bottom:11px">Condición del paciente</div>

<div class="cond-pick"<?= $condicionesVisibles < count(CONDICIONES_PACIENTE) ? ' style="--cond-opciones:' . $condicionesVisibles . '"' : '' ?>>
<?php if ($admiteCondicion('EFECTIVO')): ?>
  <div class="cond-opt"<?= $atributosCondicionRama('EFECTIVO') ?>>
    <input type="radio" name="condicion" id="c-efectivo" value="EFECTIVO" <?= marcado($condicionPaciente === 'EFECTIVO') ?>>
    <label for="c-efectivo">
      <span class="cond-radio"></span>
      <span class="cond-txt">
        <span class="cond-name">Efectivo PNP</span>
        <span class="cond-desc">Titular de la Sanidad PNP</span>
      </span>
    </label>
  </div>
<?php endif; ?>
<?php if ($admiteCondicion('EN_FORMACION')): ?>
  <div class="cond-opt"<?= $atributosCondicionRama('EN_FORMACION') ?>>
    <input type="radio" name="condicion" id="c-formacion" value="EN_FORMACION" <?= marcado($condicionPaciente === 'EN_FORMACION') ?>>
    <label for="c-formacion">
      <span class="cond-radio"></span>
      <span class="cond-txt">
        <span class="cond-name">Personal en formación</span>
        <span class="cond-desc">Cadete o alumno</span>
      </span>
    </label>
  </div>
<?php endif; ?>
<?php if ($admiteCondicion('DERECHOHABIENTE')): ?>
  <div class="cond-opt"<?= $atributosCondicionRama('DERECHOHABIENTE') ?>>
    <input type="radio" name="condicion" id="c-derecho" value="DERECHOHABIENTE" <?= marcado($condicionPaciente === 'DERECHOHABIENTE') ?>>
    <label for="c-derecho">
      <span class="cond-radio"></span>
      <span class="cond-txt">
        <span class="cond-name">Derechohabiente</span>
        <span class="cond-desc">Familiar de un efectivo</span>
      </span>
    </label>
  </div>
<?php endif; ?>
<?php if ($admiteCondicion('PARTICULAR')): ?>
  <div class="cond-opt"<?= $atributosCondicionRama('PARTICULAR') ?>>
    <input type="radio" name="condicion" id="c-particular" value="PARTICULAR" <?= marcado($condicionPaciente === 'PARTICULAR') ?>>
    <label for="c-particular">
      <span class="cond-radio"></span>
      <span class="cond-txt">
        <span class="cond-name">Particular</span>
        <span class="cond-desc">Sin vínculo con la PNP</span>
      </span>
    </label>
  </div>
<?php endif; ?>
</div>
<?php if (isset($erroresFijos['condicion'])): ?>
<span class="hint err"><?= e($erroresFijos['condicion']) ?></span>
<?php endif; ?>

<?php if ($admiteCondicion('EFECTIVO')): ?>
<!-- Panel: efectivo -->
<div class="cond-panel" id="p-efectivo" <?= $condicionPaciente === 'EFECTIVO' ? '' : 'hidden' ?>>
  <div class="cond-title"><span class="eyebrow">Datos del efectivo</span><span class="rule"></span></div>
  <div class="fields thirds">
    <div class="field half">
      <label class="fl">Grado</label>
      <div class="control">
        <select id="gradoId" name="grado_id">
          <option value="">Seleccionar…</option>
          <?php
          $grupoActual = '';
          foreach ($gradosEscalafon as $grado):
              $nombreGrupo = $nombresNiveles[$grado['nivel']] ?? $grado['nivel'];
              if ($nombreGrupo !== $grupoActual):
                  if ($grupoActual !== '') echo '</optgroup>';
                  $grupoActual = $nombreGrupo;
                  echo '<optgroup label="' . e($grupoActual) . '">';
              endif;
          ?>
            <option value="<?= (int) $grado['id'] ?>" data-nivel="<?= e($grado['nivel']) ?>" <?= seleccionado($valoresPnp['grado_id'], $grado['id']) ?>><?= e($grado['nombre']) ?></option>
          <?php endforeach;
          if ($grupoActual !== '') echo '</optgroup>';
          ?>
        </select>
      </div>
    </div>
    <div class="field" id="campoCategoria">
      <label class="fl">Categoría</label>
      <div class="control">
        <select id="categoriaPnp" name="categoria_pnp" data-nosearch="true">
          <option value="">Seleccionar…</option>
          <option value="ARMAS" <?= seleccionado($valoresPnp['categoria_pnp'], 'ARMAS') ?>>Armas</option>
          <option value="SERVICIOS" <?= seleccionado($valoresPnp['categoria_pnp'], 'SERVICIOS') ?>>Servicios</option>
          <option value="ASIMILADO" <?= seleccionado($valoresPnp['categoria_pnp'], 'ASIMILADO') ?>>Asimilado</option>
        </select>
      </div>
      <span class="hint">Solo para oficiales y suboficiales</span>
    </div>
    <div class="field">
      <label class="fl">Situación</label>
      <div class="control">
        <select id="situacionPnp" name="situacion_pnp" data-nosearch="true">
          <option value="">Seleccionar…</option>
          <option value="ACTIVIDAD" <?= seleccionado($valoresPnp['situacion_pnp'], 'ACTIVIDAD') ?>>Actividad</option>
          <option value="RETIRO" <?= seleccionado($valoresPnp['situacion_pnp'], 'RETIRO') ?>>Retiro</option>
          <option value="DISPONIBILIDAD" <?= seleccionado($valoresPnp['situacion_pnp'], 'DISPONIBILIDAD') ?>>Disponibilidad</option>
        </select>
      </div>
    </div>
    <div class="field half" id="campoCip">
      <label class="fl">CIP</label>
      <div class="control mono"><input type="text" id="cip" name="cip" value="<?= e($condicionPaciente === 'EN_FORMACION' ? '' : $valoresPnp['cip']) ?>" maxlength="12"></div>
      <span class="hint">Carné de Identidad Personal</span>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($admiteCondicion('EN_FORMACION')): ?>
<!-- Panel: personal en formación -->
<div class="cond-panel" id="p-formacion" <?= $condicionPaciente === 'EN_FORMACION' ? '' : 'hidden' ?>>
  <div class="cond-title"><span class="eyebrow">Datos del personal en formación</span><span class="rule"></span></div>
  <div class="fields thirds">
    <div class="field">
      <label class="fl">Tipo <span class="req">*</span></label>
      <div class="control">
        <select id="gradoFormacion" name="grado_formacion_id" data-nosearch="true">
          <option value="">Seleccionar…</option>
          <?php foreach ($tiposFormacion as $tipoFormacion): ?>
            <option value="<?= (int) $tipoFormacion['id'] ?>" <?= seleccionado($valoresPnp['grado_id'], $tipoFormacion['id']) ?>><?= e($tipoFormacion['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="field half">
      <label class="fl">CIP</label>
      <div class="control mono"><input type="text" id="cipFormacion" name="cip_formacion" value="<?= e($condicionPaciente === 'EN_FORMACION' ? $valoresPnp['cip'] : '') ?>" maxlength="12"></div>
      <span class="hint">Carné de Identidad Personal</span>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($admiteCondicion('DERECHOHABIENTE')): ?>
<!-- Panel: derechohabiente -->
<div class="cond-panel" id="p-derecho" <?= $condicionPaciente === 'DERECHOHABIENTE' ? '' : 'hidden' ?>>
  <div class="cond-title"><span class="eyebrow">Titular del que depende</span><span class="rule"></span></div>
  <div class="fields thirds">
    <div class="field">
      <label class="fl">Vínculo con el titular</label>
      <div class="control">
        <select id="vinculoTitular" name="vinculo_titular" data-nosearch="true">
          <option value="">Seleccionar…</option>
          <option value="CONYUGE" <?= seleccionado($valoresPnp['vinculo_titular'], 'CONYUGE') ?>>Cónyuge</option>
          <option value="CONVIVIENTE" <?= seleccionado($valoresPnp['vinculo_titular'], 'CONVIVIENTE') ?>>Conviviente</option>
          <option value="HIJO" <?= seleccionado($valoresPnp['vinculo_titular'], 'HIJO') ?>>Hijo(a)</option>
          <option value="PADRE" <?= seleccionado($valoresPnp['vinculo_titular'], 'PADRE') ?>>Padre</option>
          <option value="MADRE" <?= seleccionado($valoresPnp['vinculo_titular'], 'MADRE') ?>>Madre</option>
          <option value="OTRO" <?= seleccionado($valoresPnp['vinculo_titular'], 'OTRO') ?>>Otro</option>
        </select>
      </div>
    </div>
    <div class="field">
      <label class="fl">Documento del titular</label>
      <div class="control mono"><input type="text" id="docTitular" placeholder="DNI del efectivo" value="<?= e($valoresPnp['doc_titular']) ?>" maxlength="15"></div>
    </div>
    <div class="field" style="justify-content:flex-end">
      <button type="button" class="control" id="btnBuscarTitular" style="justify-content:center;gap:7px;color:var(--ink-2);font-weight:500">
        <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><circle cx="6" cy="6" r="4" stroke="currentColor" stroke-width="1.3"/><path d="m9 9 3 3" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
        Buscar titular
      </button>
    </div>
    <input type="hidden" id="titularId" name="titular_id" value="<?= e($valoresPnp['titular_id']) ?>">
    <div class="field wide">
      <span class="hint" id="titularEncontrado"><?= $valoresPnp['titular_nombre'] !== '' ? 'Vinculado a: ' . e($valoresPnp['titular_nombre']) : 'Vincular al titular permite detectar conglomerados familiares. Es opcional: si no se conoce, puede dejarse vacío.' ?></span>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($admiteCondicion('PARTICULAR')): ?>
<!-- Panel: particular -->
<div class="cond-panel" id="p-particular" <?= $condicionPaciente === 'PARTICULAR' ? '' : 'hidden' ?>>
  <span class="hint">Sin datos institucionales adicionales. La ficha se registra igual y entra en los reportes.</span>
</div>
<?php endif; ?>
