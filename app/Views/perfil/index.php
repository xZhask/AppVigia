<?php
$documento = $persona && $persona['num_doc'] ? documentoParaMostrar($persona['tipo_doc'], $persona['num_doc']) : '—';
$nombreCompleto = $persona ? \App\Models\Persona::nombreCompleto($persona) : '';
$errorCelular = $errores['celular'] ?? null;
?>
<div class="page-head">
  <div>
    <div class="page-title">Mi perfil</div>
    <p style="color:var(--faint);margin:4px 0 0">Tus datos de contacto para el Área de Epidemiología.</p>
  </div>
</div>

<div class="card section" style="max-width:480px;">
  <div class="section-body">
    <form method="post" action="/perfil">
      <?= \App\Core\Csrf::campoOculto() ?>
      <div class="fields">
        <div class="field" style="grid-column:1/-1">
          <label class="fl">Nombre</label>
          <div><?= e($nombreCompleto ?: (\App\Core\Auth::usuario()['nombre'] ?? '')) ?></div>
        </div>
        <div class="field" style="grid-column:1/-1">
          <label class="fl">Documento</label>
          <div class="mono"><?= e($documento) ?></div>
          <span class="hint">Entras al sistema con este número.</span>
        </div>
        <div class="field" style="grid-column:1/-1">
          <label class="fl" for="celular">Celular <span class="hint" style="display:inline">(opcional)</span></label>
          <div class="control <?= $errorCelular ? 'err' : '' ?>">
            <input type="tel" id="celular" name="celular" value="<?= e($celular) ?>" inputmode="numeric" maxlength="20" autocomplete="tel" placeholder="9XXXXXXXX">
          </div>
          <?php if ($errorCelular): ?><span class="hint err"><?= e($errorCelular) ?></span>
          <?php else: ?><span class="hint">Para que el Área de Epidemiología pueda contactarte. Déjalo en blanco para quitarlo.</span><?php endif; ?>
        </div>
      </div>
      <div style="display:flex;gap:10px;margin-top:20px;flex-wrap:wrap">
        <button class="btn btn-primary" type="submit">Guardar</button>
        <a class="btn btn-quiet" href="/perfil/contrasena">Cambiar contraseña</a>
      </div>
    </form>
  </div>
</div>
