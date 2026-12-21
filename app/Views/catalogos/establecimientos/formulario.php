<?php
use App\Core\Csrf;

$esEdicion = !empty($establecimiento['id']);
$accion = $esEdicion ? '/catalogos/establecimientos/' . (int) $establecimiento['id'] : '/catalogos/establecimientos';
$prefijoUbigeo = 'est-ubigeo';
?>
<div class="page-head">
  <div>
    <div class="page-title"><?= $esEdicion ? 'Editar establecimiento' : 'Nuevo establecimiento' ?></div>
    <div class="page-desc">Datos del establecimiento tal como aparecen en el padrón RENIPRESS</div>
  </div>
</div>

<div class="card section">
  <div class="section-body">
    <form method="post" action="<?= e($accion) ?>">
      <?= Csrf::campoOculto() ?>
      <div class="fields">
        <div class="field wide">
          <label class="fl">Nombre <span class="req">*</span></label>
          <div class="control <?= isset($errores['nombre']) ? 'err' : '' ?>">
            <input type="text" name="nombre" value="<?= e($establecimiento['nombre']) ?>" required>
          </div>
          <?php if (isset($errores['nombre'])): ?><span class="hint err"><?= e($errores['nombre']) ?></span><?php endif; ?>
        </div>
        <div class="field">
          <label class="fl">Nombre corto</label>
          <div class="control">
            <input type="text" name="nombre_corto" maxlength="80" value="<?= e($establecimiento['nombre_corto'] ?? '') ?>" placeholder="Ej.: Policlínico PNP Chiclayo">
          </div>
          <span class="hint">Así aparece en los listados del catálogo. Opcional.</span>
        </div>
        <div class="field">
          <label class="fl">Correo de la IPRESS</label>
          <div class="control mono <?= isset($errores['correo']) ? 'err' : '' ?>">
            <input type="email" name="correo" maxlength="150" value="<?= e($establecimiento['correo'] ?? '') ?>" placeholder="Ej.: epidemiologia@ejemplo.gob.pe">
          </div>
          <?php if (isset($errores['correo'])): ?><span class="hint err"><?= e($errores['correo']) ?></span>
          <?php else: ?><span class="hint">Opcional. Correo del área o del establecimiento, aunque lo usen varias personas: recibe los recordatorios de la notificación semanal. No sirve para recuperar contraseñas.</span><?php endif; ?>
        </div>
        <div class="field">
          <label class="fl">Código RENIPRESS</label>
          <div class="control mono">
            <input type="text" name="cod_renipress" value="<?= e($establecimiento['cod_renipress']) ?>">
          </div>
        </div>
        <div class="field">
          <label class="fl">Macrorregión / red</label>
          <div class="control">
            <select name="red_id">
              <option value="">Sin asignar</option>
              <?php foreach ($redes as $red): ?>
                <option value="<?= (int) $red['id'] ?>" <?= seleccionado($establecimiento['red_id'], $red['id']) ?>><?= e($red['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="field">
          <label class="fl">Institución <span class="req">*</span></label>
          <div class="control <?= isset($errores['institucion']) ? 'err' : '' ?>">
            <select name="institucion">
              <option value="FFAA_SANIDAD" <?= seleccionado($establecimiento['institucion'], 'FFAA_SANIDAD') ?>>Sanidad FFAA</option>
              <option value="MINSA" <?= seleccionado($establecimiento['institucion'], 'MINSA') ?>>MINSA</option>
              <option value="ESSALUD" <?= seleccionado($establecimiento['institucion'], 'ESSALUD') ?>>EsSalud</option>
              <option value="PRIVADO" <?= seleccionado($establecimiento['institucion'], 'PRIVADO') ?>>Privado</option>
            </select>
          </div>
        </div>
        <div class="field">
          <label class="fl">Categoría</label>
          <div class="control <?= isset($errores['categoria']) ? 'err' : '' ?>">
            <select name="categoria">
              <option value="">Sin categoría</option>
              <?php foreach (CATEGORIAS_ESTABLECIMIENTO as $categoria => $tipo): ?>
                <option value="<?= e($categoria) ?>" <?= seleccionado($establecimiento['categoria'] ?? '', $categoria) ?>><?= e($categoria) ?> · <?= e($tipo) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php if (isset($errores['categoria'])): ?><span class="hint err"><?= e($errores['categoria']) ?></span><?php else: ?><span class="hint">Las fichas toman de aquí el tipo de EE.SS.</span><?php endif; ?>
        </div>
      </div>

      <div class="eyebrow" style="margin:20px 0 12px">Formato NOTI de EDAs e IRAs</div>
      <label class="sym"><input type="checkbox" name="noti_ira_ampliada" <?= marcado($establecimiento['noti_ira_ampliada'] ?? 0) ?>> En su NOTI tiene IRAS de 5 años a más por grupo de edad</label>
      <span class="hint" style="display:block;margin-top:6px">Márcalo si en NOTI (CDC-MINSA) el establecimiento tiene casillas de IRAS en 05-09, 10-19, 20-59 y 60 años a más, y SOB/ASMA de 05 años a más. Su formato NOTI (Reportes) le mostrará esas casillas para copiarlas. Sin marcar, solo las de menores de 5 años, como la mayoría. El formulario de EDAs e IRAs es igual para todos: siempre pide IRAS de 5 años a más por grupo de edad.</span>

      <div class="eyebrow" style="margin:20px 0 12px">Ubicación</div>
      <?php $prefijo = $prefijoUbigeo; require __DIR__ . '/../../partials/selector-ubigeo.php'; ?>

      <div style="display:flex;gap:10px;margin-top:20px">
        <button class="btn btn-primary" type="submit">
          <svg width="14" height="14" viewBox="0 0 14 14"><path d="M2.5 7.5 6 11l5.5-6.5" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
          <?= $esEdicion ? 'Guardar cambios' : 'Registrar establecimiento' ?>
        </button>
        <a class="btn btn-ghost" href="/catalogos/establecimientos">Cancelar</a>
      </div>
    </form>
  </div>
</div>
