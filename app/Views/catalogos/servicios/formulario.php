<?php
use App\Core\Csrf;

$esEdicion = !empty($servicio['id']);
$accion = $esEdicion ? '/catalogos/servicios/' . (int) $servicio['id'] : '/catalogos/servicios';
?>
<div class="page-head">
  <div>
    <div class="page-title"><?= $esEdicion ? 'Editar servicio de hospitalización' : 'Nuevo servicio de hospitalización' ?></div>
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
            <input type="text" name="nombre" value="<?= e($servicio['nombre']) ?>" maxlength="80" required placeholder="Medicina interna, UCI pediátrica…">
          </div>
          <?php if (isset($errores['nombre'])): ?><span class="hint err"><?= e($errores['nombre']) ?></span><?php endif; ?>
        </div>
      </div>

      <div style="margin-top:16px">
        <label class="sym"><input type="checkbox" name="activo" <?= marcado($servicio['activo']) ?>> Servicio activo (aparece en las fichas)</label>
      </div>

      <div style="display:flex;gap:10px;margin-top:20px">
        <button class="btn btn-primary" type="submit">
          <svg width="14" height="14" viewBox="0 0 14 14"><path d="M2.5 7.5 6 11l5.5-6.5" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
          <?= $esEdicion ? 'Guardar cambios' : 'Registrar servicio' ?>
        </button>
        <a class="btn btn-ghost" href="/catalogos/servicios">Cancelar</a>
      </div>
    </form>
  </div>
</div>
