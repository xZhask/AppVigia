<?php
use App\Core\Csrf;
use App\Core\EnvioUnico;
use App\Models\Cie10Vigilancia;
use App\Models\Enfermedad;

require __DIR__ . '/../partials/campos-por-clave.php';

// nucleo_incluidos (PETICION_HC_Y_LABORATORIO.md, Parte 1): mismo mecanismo
// que nucleo_omitidos, polaridad invertida -- campos del núcleo ocultos por
// defecto que una ficha declara para mostrar. "N.° de historia clínica"
// vive acá (junto al documento de identidad, card "Datos de la persona") y
// no en datos-paciente-nucleo.php porque esa es la ubicación exacta que ya
// tenía validada visualmente el hardcodeo de O95 que reemplaza.
$nucleoIncluidos = [];
if (!empty($enfermedad['nucleo_incluidos'])) {
    $decodificadoNucleoIncluidos = json_decode($enfermedad['nucleo_incluidos'], true);
    $nucleoIncluidos = is_array($decodificadoNucleoIncluidos) ? $decodificadoNucleoIncluidos : [];
}
$nucleoIncluye = fn(string $campo): bool => in_array($campo, $nucleoIncluidos, true);

$enfermedadesPorGrupo = [];
foreach ($enfermedades as $enf) {
    // Dengue (2026-12-28): la coyuntura va en su propio grupo, primero (la
    // consulta ya la trae primera). Ver Enfermedad::DESTACADAS.
    $grupoEnf = in_array($enf['cie10'] ?? '', Enfermedad::DESTACADAS, true) && $enf['modalidad'] !== 'REGISTRO'
        ? Enfermedad::GRUPO_DESTACADAS : ($enf['familia'] ?? 'Otros eventos bajo vigilancia');
    $enfermedadesPorGrupo[$grupoEnf][] = $enf;
}

$establecimientoNombreInicial = $establecimientoUsuarioNombre;
if ($puedeElegirEstablecimiento) {
    foreach ($establecimientos as $est) {
        if ((string) $est['id'] === (string) $valoresFijos['establecimiento_id']) {
            $establecimientoNombreInicial = $est['nombre'];
            break;
        }
    }
}

// Encabezado de contexto (2026-10-16, revisión de UI): la enfermedad es el
// título de la página y no una tarjeta más entre las secciones. Las mismas
// variables las lee layouts/shell.php (View::render las comparte): la ruta
// superior, el título de la pestaña y la barra compacta que aparece en la
// barra superior al bajar.
$nombreEnfermedad = $enfermedad['nombre_corto'] ?: $enfermedad['nombre'];
$esInmediata = ($enfermedad['tipo_notif'] ?? '') === 'INMEDIATA';
// Registros PNP (2026-10-21): formato del Área de Epidemiología PNP, no
// ficha MINSA; su "CIE-10" (REG-PNP, REG-FEB) es solo la clave del manifiesto.
$esRegistroPnp = Enfermedad::esRegistro($enfermedad);
// Diagnósticos no sujetos a vigilancia (2026-12-10): REG-NOV no está en la
// ventana "Cambiar enfermedad" (se entra por su menú) y no se notifica.
$esSinVigilancia = Enfermedad::esSinVigilancia($enfermedad);
$etiquetaCie = $esSinVigilancia ? 'No sujeto a vigilancia' : ($esRegistroPnp ? 'Registro PNP' : 'CIE-10 · ' . ($enfermedad['cie10'] ?? '—'));
// Su diagnóstico (hipertensión, obesidad) acota la lista de códigos CIE-10:
// ficha.js cambia data-prefijos-dx al elegirlo.
$prefijosSinVigilancia = $esSinVigilancia ? \App\Models\DiagnosticoSinVigilancia::prefijosPorGrupo() : [];
$prefijosDxSinVigilancia = '';
if ($esSinVigilancia && ($campoGrupoNov = \App\Models\CampoDef::porClave((int) $enfermedad['id'], 'nov_diagnostico'))) {
    $prefijosDxSinVigilancia = $prefijosSinVigilancia[(string) ($valoresCampos[(int) $campoGrupoNov['id']] ?? '')] ?? '';
}
$enfermedadFueraDeLista = !in_array((int) $enfermedad['id'], array_map('intval', array_column($enfermedades, 'id')), true);
$casoOrigen = $casoOrigen ?? null;
$abrirSugerenciasCie10 = $abrirSugerenciasCie10 ?? false;
// El registro de otras enfermedades se titula con su diagnóstico
// ("Leptospirosis", etiqueta "A27.0"), que el JS actualiza al cambiar el
// código. La etiqueta #cieTag sigue diciendo "Registro PNP": varias reglas de
// ficha.js leen su texto para reconocer la ficha (un B26.9 activaría B26).
$esRegistroOtras = ($enfermedad['cie10'] ?? '') === Cie10Vigilancia::REGISTRO_OTRAS;
$dxRegistro = '';
if ($esRegistroOtras && is_string($claveDx = nucleoAjuste($enfermedad, 'cie10_dx_desde'))) {
    $campoDx = \App\Models\CampoDef::porClave((int) $enfermedad['id'], $claveDx);
    $dxRegistro = $campoDx && empty($erroresCampos[(int) $campoDx['id']]) ? (string) ($valoresCampos[(int) $campoDx['id']] ?? '') : '';
}
$nombreDx = $dxRegistro !== '' ? Cie10Vigilancia::nombreDiagnostico($dxRegistro) : null;
// EDA e IRA (2026-11-26): abierto desde un grupo del listado ("Infección
// respiratoria aguda (no neumonía)"), el registro se titula con el grupo
// mientras no haya diagnóstico, en vez de "Otras enfermedades".
$grupoRegistro = $esRegistroOtras ? ($grupoRegistro ?? null) : null;
if ($grupoRegistro) {
    $nombreEnfermedad = $grupoRegistro['descripcion'];
    // La lista del diagnóstico empieza por el código del grupo (A09.x en EDA,
    // no la fiebre tifoidea A01), 2026-11-27.
    $prefijosDx = array_map('trim', explode(',', (string) $grupoRegistro['prefijos']));
    $propio = str_replace('.', '', strtok((string) $grupoRegistro['codigo'], '-'));
    usort($prefijosDx, fn($a, $b) => ($b === $propio) <=> ($a === $propio));
    $grupoRegistro['prefijos'] = implode(',', $prefijosDx);
}
$tituloEncabezado = $nombreDx ?? $nombreEnfermedad;
// El tipo de notificación también sigue al diagnóstico (listado PNP: la peste
// es inmediata aunque el registro sea semanal).
$tipoNotifBase = (string) $enfermedad['tipo_notif'];
$tipoNotif = $nombreDx !== null ? (Cie10Vigilancia::notificacionDe($dxRegistro) ?? $tipoNotifBase) : $tipoNotifBase;
$esInmediata = $tipoNotif === 'INMEDIATA';
// Ventana "Cambiar enfermedad" (2026-10-21): los códigos del registro que se
// parecen a una ficha (varicela sin complicaciones y "Varicela con
// complicaciones") van justo debajo de ella, cada uno con su criterio de uso;
// los demás, en su propio grupo. EDA e IRA (2026-11-26) van arriba, en su
// propio grupo: es lo que más se registra y "EDA" llevaba a "EDA grave /
// cólera". La ficha con la que se confunden muestra igual su criterio.
$vigilanciaSinFicha = Cie10Vigilancia::sinFicha();
$vigilanciaEdaIra = Cie10Vigilancia::edaIra();
$codigosEdaIra = array_column($vigilanciaEdaIra, 'codigo');
$fichasConParEdaIra = array_flip(array_filter(array_column($vigilanciaEdaIra, 'par_cie10')));
$vigilanciaPorPar = [];
foreach ($vigilanciaSinFicha as $vig) {
    if (!empty($vig['par_cie10']) && !in_array($vig['codigo'], $codigosEdaIra, true)) {
        $vigilanciaPorPar[$vig['par_cie10']][] = $vig;
    }
}
$registroOtras = null;
foreach ($enfermedades as $enf) {
    if (($enf['cie10'] ?? '') === Cie10Vigilancia::REGISTRO_OTRAS && (int) $enf['tiene_definicion'] === 1) {
        $registroOtras = $enf;
    }
}
$tituloVista = ($esRegistroPnp ? 'Nuevo registro · ' : 'Nueva ficha · ') . ($nombreDx ?? $nombreEnfermedad);
$crumbDetalle = $nombreDx ?? $nombreEnfermedad;
ob_start(); ?>
<div class="ctxbar" id="ctxBar" aria-hidden="true">
  <span class="ctxbar-franja"></span>
  <span class="ctxbar-nombre" data-titulo-dx><?= e($tituloEncabezado) ?></span>
  <span class="tag"><?= e($esSinVigilancia ? 'No sujeto a vigilancia' : ($esRegistroPnp ? 'Registro PNP' : ($enfermedad['cie10'] ?? '—'))) ?></span>
  <?php if ($esRegistroOtras): ?><span class="tag mono" data-tag-dx<?= $dxRegistro === '' ? ' hidden' : '' ?>><?= e($dxRegistro) ?></span><?php endif; ?>
  <?php if (!$esSinVigilancia): ?><span class="badge-notif <?= $esInmediata ? 'inmediata' : '' ?>"<?= $esRegistroOtras ? ' data-notif-dx="corto" data-notif-base="' . e($tipoNotifBase) . '"' : '' ?>><i></i><?= e(etiquetaTipoNotif($tipoNotif)) ?></span><?php endif; ?>
  <span class="ctxbar-avance"><span class="barra-avance"><span data-avance-barra></span></span><span data-avance-texto></span></span>
  <?php if (!$esSinVigilancia): ?><button type="button" class="btn-enlace" data-abrir-enfermedad>Cambiar</button><?php endif; ?>
</div>
<?php $topbarContexto = ob_get_clean();
?>

<form method="post" action="/casos/nuevo"<?= $esRegistroPnp ? ' data-registro-pnp="' . ($esSinVigilancia ? 'sin-vigilancia' : (($enfermedad['cie10'] ?? '') === Cie10Vigilancia::REGISTRO_OTRAS ? 'otras' : 'febriles')) . '"' : '' ?><?= $abrirSugerenciasCie10 ? ' data-abrir-cie10' : '' ?><?= $grupoRegistro ? ' data-prefijos-dx="' . e($grupoRegistro['prefijos']) . '"' : '' ?><?= $esSinVigilancia ? ' data-prefijos-dx="' . e($prefijosDxSinVigilancia) . '" data-prefijos-grupos="' . e(json_encode($prefijosSinVigilancia)) . '"' : '' ?>>
  <?= Csrf::campoOculto() ?><?= EnvioUnico::campoOculto() ?>
  <?php if ($grupoRegistro): ?><input type="hidden" name="grupo_registro" value="<?= e($grupoRegistro['codigo']) ?>"><?php endif; ?>
  <script type="application/json" id="mapaCampos"><?= json_encode($mapaClaveNombreCampos, JSON_UNESCAPED_UNICODE) ?></script>

  <section class="ctx-head" id="ctxHead">
    <div class="ctx-main">
      <div class="eyebrow ctx-eyebrow"><?= $esSinVigilancia ? 'Nuevo registro · no se notifica' : ($esRegistroPnp ? 'Nuevo registro' : 'Nueva ficha de notificación') ?></div>
      <h1 class="ctx-title" data-titulo-dx data-titulo-base="<?= e($nombreEnfermedad) ?>"><?= e($tituloEncabezado) ?></h1>
      <div class="ctx-meta">
        <?php if ($esRegistroOtras): ?><span class="tag mono" data-tag-dx<?= $dxRegistro === '' ? ' hidden' : '' ?>><?= e($dxRegistro) ?></span><?php endif; ?>
        <span class="tag" id="cieTag"><?= e($etiquetaCie) ?></span>
        <?php if (!$esSinVigilancia): ?><span class="badge-notif <?= $esInmediata ? 'inmediata' : '' ?>" id="tipoNotifTag"<?= $esRegistroOtras ? ' data-notif-dx="largo" data-notif-base="' . e($tipoNotifBase) . '"' : '' ?>><i></i><?= e(etiquetaTipoNotif($tipoNotif, true)) ?></span><?php endif; ?>
      </div>
      <p class="ctx-desc"><?= $esSinVigilancia
        ? 'Registro de atención para el control del establecimiento. No es de vigilancia epidemiológica: no entra en la notificación semanal ni en los reportes.'
        : ($esRegistroPnp
        ? 'Formato del Área de Epidemiología de la Dirección de Salud Policial. Si el diagnóstico tiene ficha MINSA, se notifica en esa ficha.'
        : 'El formulario sigue la ficha modelo MINSA de esta enfermedad.') ?>
        <?php
        $anclaGuia = $esSinVigilancia ? 'otros-diagnosticos' : ($esRegistroPnp ? 'registros-pnp' : ([
            'Z21' => 'z21', 'A50' => 'a50', 'O95' => 'o95', 'Y59.0' => 'y59', 'P96' => 'p96',
            'Y07' => 'y07-v99', 'V99' => 'y07-v99', 'B24' => 'b24', 'A97' => 'dengue',
        ][$enfermedad['cie10'] ?? ''] ?? 'registrar'));
        ?>
        <a class="enlace-txt" href="/ayuda#<?= e($anclaGuia) ?>" target="_blank" rel="noopener" title="Se abre en otra pestaña: lo que escribió aquí no se pierde">¿Cómo se registra?</a></p>
    </div>
    <?php if (!$esSinVigilancia): ?>
    <button type="button" class="btn btn-ghost ctx-cambiar" data-abrir-enfermedad>
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 7h13l-3-3M17 17H4l3 3"/></svg>
      Cambiar enfermedad
    </button>
    <?php endif; ?>
    <?php // El select sigue siendo el dato: viaja en el POST y lo leen varias
    // partes de ficha.js (data-cie10, texto de la opción). Oculto y sin
    // buscador; lo cambia la ventana "Cambiar enfermedad". ?>
      <select class="disease" id="diseaseSel" name="enfermedad_id" hidden data-sin-buscador>
        <?php if ($enfermedadFueraDeLista): ?>
          <option value="<?= (int) $enfermedad['id'] ?>" data-cie10="<?= e($enfermedad['cie10'] ?? '') ?>" data-tipo-notif="<?= e($enfermedad['tipo_notif']) ?>" data-nombre-corto="<?= e($nombreEnfermedad) ?>" selected><?= e($nombreEnfermedad) ?></option>
        <?php endif; ?>
        <?php foreach ($enfermedadesPorGrupo as $familia => $lista): ?>
          <optgroup label="<?= e($familia) ?>">
            <?php foreach ($lista as $enf): ?>
              <?php $disabled = (int) $enf['tiene_definicion'] === 0 ? ' disabled' : ''; ?>
              <option value="<?= (int) $enf['id'] ?>" data-cie10="<?= e($enf['cie10'] ?? '') ?>" data-claves="<?= e($enf['palabras_clave'] ?? '') ?>" data-tipo-notif="<?= e($enf['tipo_notif']) ?>" data-nombre-corto="<?= e($enf['nombre_corto'] ?: $enf['nombre']) ?>" <?= seleccionado($enfermedad['id'], $enf['id']) ?><?= $disabled ?>><?= e($enf['nombre_corto'] ?: $enf['nombre']) ?></option>
            <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
  </section>

  <?php if ($casoOrigen): ?>
    <input type="hidden" name="caso_origen_id" value="<?= (int) $casoOrigen['id'] ?>">
  <?php endif; ?>
  <div class="grid form-grid">
    <div>
      <div id="dupeSlot"></div>
      <?php if (!empty($duplicadoInicial)): ?><script type="application/json" id="dupeInicial"><?= json_encode($duplicadoInicial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script><?php endif; ?>
      <?php if ($casoOrigen): ?>
        <div class="dupe" style="margin-bottom:16px">
          <span class="di"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg></span>
          <div class="body"><b>Desde el registro <a href="/casos/<?= (int) $casoOrigen['id'] ?>"><?= e($casoOrigen['codigo']) ?></a></b>
            (<?= e($casoOrigen['enfermedad_nombre']) ?><?= !empty($casoOrigen['cie10_dx']) ? ' · ' . e($casoOrigen['cie10_dx']) : '' ?>). La persona, el establecimiento y la fecha vienen de ese registro; al guardar, la ficha queda enlazada a él.</div>
        </div>
      <?php endif; ?>

      <!-- 1. Notificación -->
      <div class="card section">
        <div class="section-head">
          <span class="section-num">1</span><h3>Notificación</h3>
          <span style="margin-left:auto;display:flex;align-items:center;gap:6px">
            <span class="eyebrow">SE de la ficha</span>
            <span class="tag mono" id="seBadge" title="Se recalcula al guardar, según la fecha de notificación">SE <?= $semanaEpiPreview ?> · <?= $anioEpiPreview ?></span>
          </span>
        </div>
        <div class="section-body">
          <div class="fields thirds">
            <?php if ($puedeElegirEstablecimiento): ?>
              <div class="field" style="grid-column: span 2">
                <label class="fl">Establecimiento (EESS) <span class="req">*</span></label>
                <div class="control <?= isset($erroresFijos['establecimiento_id']) ? 'err' : '' ?>">
                  <svg class="lead" width="14" height="14" viewBox="0 0 14 14"><path d="M7 1.5 2 4v7h10V4L7 1.5Z" stroke="currentColor" stroke-width="1.2" fill="none"/></svg>
                  <select name="establecimiento_id" data-min-width="420">
                    <option value="">Seleccionar…</option>
                    <?php foreach ($establecimientos as $est): ?>
                      <option value="<?= (int) $est['id'] ?>" <?= seleccionado($valoresFijos['establecimiento_id'], $est['id']) ?>><?= e($est['nombre']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <?php if (isset($erroresFijos['establecimiento_id'])): ?><span class="hint err"><?= e($erroresFijos['establecimiento_id']) ?></span><?php else: ?><span class="hint">Del padrón RENIPRESS</span><?php endif; ?>
              </div>
            <?php else: ?>
              <input type="hidden" name="establecimiento_id" value="<?= (int) $valoresFijos['establecimiento_id'] ?>">
            <?php endif; ?>
            <?php // nucleo_ajustes.fecha_notif_en (2026-10-16): la ficha la pinta en su
            // cadena de fechas (partials/campos/fecha-notif-nucleo.php). ?>
            <?php if (!claveFechaNotifEn($enfermedad)): ?>
            <div class="field">
              <!-- A44 (pág. 42, cotejo 2026-08-18): el PDF pide "FECHA ENCUESTA", no
                   "Fecha de notificación" -- mismo campo núcleo (fecha_notif), solo
                   cambia la etiqueta para esta ficha. -->
              <label class="fl"><?= e(etiquetaNucleo($enfermedad, 'fecha_notif', (($enfermedad['cie10'] ?? null) === 'A44') ? 'Fecha de encuesta' : 'Fecha de notificación')) ?> <span class="req">*</span></label>
              <div class="control mono <?= isset($erroresFijos['fecha_notif']) ? 'err' : '' ?>">
                <input type="date" id="fechaNotif" name="fecha_notif" value="<?= e($valoresFijos['fecha_notif']) ?>" min="1900-01-01" max="<?= date('Y-m-d') ?>">
              </div>
              <?php if (isset($erroresFijos['fecha_notif'])): ?>
                <span class="hint err"><?= e($erroresFijos['fecha_notif']) ?></span>
              <?php endif; ?>
            </div>
            <?php endif; ?>
          </div>
          <?php // nucleo_omitidos: 'captacion' (cotejo Z21, 2026-09-11) es la
          // versión declarativa de esta misma lista de CIE-10, para no
          // seguir agregando fichas a mano en código compartido. Las 12 que
          // ya estaban siguen igual. ?>
          <div id="notificacionCaptacionWrap" <?= (in_array($enfermedad['cie10'] ?? null, ['A80', 'B05', 'O95', 'P35.0', 'A35', 'A33', 'A37.0', 'A97', 'A44', 'B55', 'B04X', 'A00'], true) || nucleoOmitido($enfermedad, 'captacion')) ? 'hidden' : '' ?>>
            <?php require __DIR__ . '/../partials/notificacion-captacion.php'; ?>
          </div>
          <?php require __DIR__ . '/../partials/notificacion-fechas-b05.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-o95.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-b26.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-p350.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-a35.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-a33.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-a370.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-b01.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-a97.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-b57.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-a95.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-b04x.php'; ?>
          <?php require __DIR__ . '/../partials/notificacion-fechas-a00.php'; ?>
          <?php // campos_notificacion (cotejo Z21, 2026-09-11): reemplazo
          // declarativo de los 13 partials de arriba -- la ficha declara por
          // clave qué campo_def suyos se pintan acá dentro. No imprime nada
          // en las fichas que no lo declaran. ?>
          <?php require __DIR__ . '/../partials/notificacion-campos-declarados.php'; ?>
        </div>
      </div>

      <!-- 2. persona -->
      <?php
      // nucleo_condicional 'persona' (pedido del usuario, 2026-09-12): en las
      // fichas que lo declaran (Z21), la tarjeta aparece recién cuando se
      // eligió de quién son los datos, y con el título de esa rama; mientras
      // tanto la reemplaza un aviso. Etiquetas pegadas al marcado para que el
      // HTML de las demás fichas quede idéntico -- ver tarjetaPersonaCondicional().
      $tarjetaPersona = tarjetaPersonaCondicional($enfermedad, $valoresCampos);
      echo $tarjetaPersona['aviso']; ?><div class="card section"<?= $tarjetaPersona['atributos'] ?>>
        <div class="section-head"><span class="section-num">2</span><h3><?= $tarjetaPersona['titulo'] ?></h3></div>
        <div class="section-body">
          <div class="eyebrow persona-sub">Identificación</div>
          <div class="lookup fields thirds">
            <div class="field">
              <label class="fl">Documento de identidad <span class="req">*</span></label>
              <div class="control input-group doc-id-group">
                <div class="addon" style="width: 75px;">
                  <select id="tipoDoc" name="tipo_doc" data-nosearch="true" data-min-width="75">
                    <?php foreach (['DNI', 'CE', 'PTP', 'PAS', 'OTRO'] as $tipo): ?>
                      <option value="<?= $tipo ?>" <?= seleccionado($valoresFijos['tipo_doc'], $tipo) ?>><?= $tipo ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="input-main mono <?= isset($erroresFijos['num_doc']) ? 'err' : '' ?>">
                  <input type="text" id="numDoc" name="num_doc" value="<?= e($valoresFijos['num_doc']) ?>" placeholder="8 dígitos" inputmode="numeric" autocomplete="off">
                </div>
              </div>
              <?php if (isset($erroresFijos['num_doc'])): ?><span class="hint err"><?= e($erroresFijos['num_doc']) ?></span><?php endif; ?>
            </div>
            <?php // campos_persona (Z21, 2026-09-12): campo_def que la ficha declara
            // para esta tarjeta, junto al documento -- ver
            // persona-campos-declarados.php. No imprime nada en las demás fichas.
            require __DIR__ . '/../partials/persona-campos-declarados.php';
            // nucleo_ajustes.sin_documento (P96, 2026-09-13): casilla "Sin
            // documento de identidad". No imprime nada en las demás fichas.
            // Por rama (A50, 2026-09-14): también si solo una rama la declara.
            if (nucleoAjuste($enfermedad, 'sin_documento') || reglasAjusteNucleo($enfermedad, 'sin_documento')) {
                require __DIR__ . '/../partials/sin-documento.php';
            }
            $esO95Index = (($enfermedad['cie10'] ?? null) === 'O95'); ?>
            <div class="field" data-nucleo-incluido="n_historia_clinica" <?= $nucleoIncluye('n_historia_clinica') ? '' : 'hidden style="display:none;"' ?>>
              <label class="fl">N.° de historia clínica</label>
              <div class="control mono">
                <input type="text" name="n_historia_clinica" value="<?= e($valoresFijos['n_historia_clinica'] ?? '') ?>" placeholder="Ej.: 004512">
              </div>
            </div>
          </div>
          <?php // Ayuda y resultado de la búsqueda en una sola línea a lo ancho,
          // bajo la fila (2026-11-16): dentro de la columna del DNI ocupaba 3
          // líneas y desalineaba "N.° de historia clínica". Se ve uno a la vez. ?>
          <div class="doc-mensajes">
            <?php if (!isset($erroresFijos['num_doc'])): ?><span class="hint" id="ayudaDocumento">Con DNI, apellidos y nombres se completan del padrón o RENIEC. Los menores de edad se registran a mano.</span><?php endif; ?>
            <span class="hint" id="buscandoPacienteHint" hidden>Consultando padrón y RENIEC…</span>
          </div>
          <div class="found" id="found" style="display:none">
            <div class="pa" id="foundIniciales"></div>
            <div><div class="pn" id="foundNombre"></div><div class="pd" id="foundDetalle"></div></div>
            <div class="src"><svg width="13" height="13" viewBox="0 0 13 13"><path d="M2.5 6.5 5.5 9.5l5-6" stroke="currentColor" stroke-width="1.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg> <span id="foundFuente">Autocompletado del padrón</span></div>
          </div>

          <!-- Nombres/Apellidos antes de Sexo/Fecha de nacimiento (pedido del
               usuario, cotejo B55 2026-08-25): coincide con el orden real del
               PDF en todas las fichas revisadas ("Apellidos y Nombres" siempre
               antes de "Fecha de Nacimiento") -- antes iba al revés, sin base
               documental. Cambio de layout puro (sin tocar name= ni JS), mismos
               campos que ya tenía la app. -->
          <div class="fields thirds" style="margin-top:16px">
            <div class="field">
              <label class="fl">Apellido paterno <span class="req">*</span></label>
              <div class="control <?= isset($erroresFijos['apellido_paterno']) ? 'err' : '' ?>">
                <input type="text" id="apellidoPaterno" name="apellido_paterno" value="<?= e($valoresFijos['apellido_paterno']) ?>">
              </div>
              <?php if (isset($erroresFijos['apellido_paterno'])): ?><span class="hint err"><?= e($erroresFijos['apellido_paterno']) ?></span><?php endif; ?>
            </div>
            <div class="field">
              <label class="fl">Apellido materno</label>
              <div class="control">
                <input type="text" id="apellidoMaterno" name="apellido_materno" value="<?= e($valoresFijos['apellido_materno']) ?>">
              </div>
            </div>
            <div class="field">
              <label class="fl">Nombres<?= marcaObligatorioNombres($enfermedad, $valoresCampos) ?></label>
              <div class="control <?= isset($erroresFijos['nombres']) ? 'err' : '' ?>">
                <input type="text" id="nombres" name="nombres" value="<?= e($valoresFijos['nombres']) ?>">
              </div>
              <?php if (isset($erroresFijos['nombres'])): ?><span class="hint err"><?= e($erroresFijos['nombres']) ?></span><?php endif; ?>
            </div>
          </div>

          <?php // Edad con unidad junto a la fecha (rediseño 2026-11-16): solo fichas con unidades_edad.
          $unidadesEdadPersona = json_decode((string) ($enfermedad['unidades_edad'] ?? ''), true);
          $unidadesEdadPersona = is_array($unidadesEdadPersona) ? $unidadesEdadPersona : []; ?>
          <div class="fields thirds" style="margin-top:14px">
            <?php
            // nucleo_condicional 'sexo' (pedido del usuario, 2026-09-12): hay
            // fichas donde una rama no pregunta el sexo (Z21: la gestante lo
            // es por definición) y otra sí (el niño nacido expuesto). Se
            // envuelve como cualquier otro bloque condicionado; el valor que
            // se guarda cuando el bloque no aplica lo decide el servidor
            // (valor_fijo), no un <input hidden> con el mismo name.
            // Las etiquetas van PEGADAS al marcado: en las 23 fichas que no
            // lo declaran la envoltura es '' y el HTML debe quedar idéntico,
            // sin siquiera un espacio de más.
            [$abreSexoCondicional, $cierraSexoCondicional] = envolturaNucleoCondicional($enfermedad, 'sexo', $valoresCampos);
            echo $abreSexoCondicional; ?><div class="field o95-hide" <?= $esO95Index ? 'hidden style="display:none;"' : '' ?>>
              <label class="fl"><?= e(etiquetaNucleo($enfermedad, 'sexo', 'Sexo')) ?></label>
              <div class="control">
                <select id="sexo" name="sexo" data-nosearch="true">
                  <option value="">Seleccionar…</option>
                  <option value="F" <?= seleccionado($valoresFijos['sexo'] ?? '', 'F') ?>>Femenino</option>
                  <option value="M" <?= seleccionado($valoresFijos['sexo'] ?? '', 'M') ?>>Masculino</option>
                </select>
              </div>
            </div>
            <?php // El cierre se emite pegado a la etiqueta PHP siguiente, y
            // no al final de la línea del div: PHP se come el salto de línea
            // que va inmediatamente después de una etiqueta de cierre, y eso
            // pegaría dos líneas del HTML en las 23 fichas donde esta
            // envoltura es cadena vacía. (Ojo: nunca escribir una etiqueta de
            // cierre dentro de un comentario, PHP la interpreta igual.)
            echo $cierraSexoCondicional; ?><?php if ($esO95Index): ?>
              <input type="hidden" name="sexo" value="F">
            <?php endif; ?>
            <div class="field">
              <label class="fl"><?= etiquetaFechaNacimiento($enfermedad, $valoresCampos) ?></label>
              <div style="display:flex;gap:8px;align-items:center">
                <div class="control mono <?= isset($erroresFijos['fecha_nac']) ? 'err' : '' ?>" style="flex:1">
                  <input type="date" id="fechaNac" name="fecha_nac" value="<?= e($valoresFijos['fecha_nac']) ?>" min="1900-01-01" max="<?= date('Y-m-d') ?>"<?= atributosFechaNacDesconocida($enfermedad, ($valoresFijos['fecha_nac_desconocida'] ?? '') === '1') ?>>
                </div>
                <?php // nucleo_ajustes.edad_a_la_fecha (P96, 2026-10-16): la edad se cuenta hasta esa fecha de la ficha.
                $claveEdadALaFecha = nucleoAjuste($enfermedad, 'edad_a_la_fecha');
                $campoEdadALaFecha = is_string($claveEdadALaFecha) ? \App\Models\CampoDef::porClave((int) $enfermedad['id'], $claveEdadALaFecha) : null; ?>
              </div>
              <span class="hint"<?= $unidadesEdadPersona ? ' hidden' : '' ?>>Edad: <b id="edadCalculada"<?= $campoEdadALaFecha ? ' data-edad-a-la-fecha="campo_' . (int) $campoEdadALaFecha['id'] . '"' : '' ?>>—</b></span>
<?php // fecha_nac_desconocida (A50, 2026-09-14): casilla "Desconocido"; '' en las fichas que no la declaran. ?>
<?= casillaFechaNacDesconocida($enfermedad, $valoresCampos, ($valoresFijos['fecha_nac_desconocida'] ?? '') === '1') ?>
              <?php if (isset($erroresFijos['fecha_nac'])): ?><span class="hint err"><?= e($erroresFijos['fecha_nac']) ?></span><?php endif; ?>
            </div>
            <?php if ($unidadesEdadPersona) require __DIR__ . '/../partials/edad-con-unidad.php'; ?>
          <?php // campos_persona.nacimiento (P96, 2026-09-13): "Hora de
          // nacimiento" junto a su fecha. Pegado al cierre de la fila para no
          // cambiar el HTML de las fichas que no declaran nada.
          $filaCamposPersona = 'nacimiento'; require __DIR__ . '/../partials/persona-campos-declarados.php'; unset($filaCamposPersona); ?></div>
          <div data-nucleo-incluido="nacimiento_distrito_id" <?= $nucleoIncluye('nacimiento_distrito_id') ? '' : 'hidden style="display:none;"' ?>>
            <div class="eyebrow persona-sub">Lugar de nacimiento</div>
            <?php
            (function (array $valoresFijos): void {
                $prefijo = 'nacimiento-ubigeo';
                $nombreCampoDepartamento = 'nacimiento_departamento_id';
                $nombreCampoProvincia = 'nacimiento_provincia_id';
                $nombreCampoDistrito = 'nacimiento_distrito_id';
                $distritoRequerido = false;
                $errorDistrito = null;
                extract(contextoUbigeo($valoresFijos['nacimiento_distrito_id'] ?? null));
                require __DIR__ . '/../partials/selector-ubigeo.php';
            })($valoresFijos);
            ?>
          </div>
          <?php
          // Datos genuinamente personales antes que datos de residencia
          // (pedido del usuario, cotejo B04X 2026-08-29): este partial se
          // requiere ANTES del selector de Departamento/Provincia/Distrito
          // de abajo a propósito, para que Edad, Celular, Etnia, Gestante...
          // no queden intercalados entre los campos de residencia. Ver
          // datos-paciente-nucleo-residencia.php (requerido más abajo) para
          // el resto del núcleo.
          ?><div class="persona-bloque"><div class="eyebrow persona-sub">Otros datos</div>
          <?php require __DIR__ . '/../partials/datos-paciente-nucleo.php'; ?></div>

          <?php
          // nucleo_condicional (cotejo Z21, 2026-09-11): la residencia
          // habitual solo la pide una de las dos ramas de la ficha. Cuando
          // está condicionada, el <select> de Distrito NO lleva `required`:
          // un required dentro de un bloque oculto bloquea el submit sin
          // mostrar ningún error (bug real de B26, memoria
          // bug_b26_fecha_inicio_sintomas_bloquea_submit). El servidor lo
          // sigue exigiendo cuando la rama está activa.
          [$abreResidenciaCondicional, $cierraResidenciaCondicional] = envolturaNucleoCondicional($enfermedad, 'residencia', $valoresCampos);
          ?>
          <?= $abreResidenciaCondicional ?>
          <div>
            <?php // nucleo_ajustes.titulo_residencia (P96, 2026-09-13): el título
            // del PDF, "Residencia habitual de la madre". Desde el rediseño del
            // 2026-11-16 el subtítulo se pinta en todas las fichas. ?>
            <div class="eyebrow persona-sub"><?= e(nucleoAjuste($enfermedad, 'titulo_residencia') ?? 'Residencia habitual') ?></div>
            <?php
            $prefijo = 'pac-ubigeo';
            $errorDistrito = $erroresFijos['distrito_id'] ?? null;
            if ($abreResidenciaCondicional !== '') { $distritoRequerido = false; }
            require __DIR__ . '/../partials/selector-ubigeo.php';
            if ($abreResidenciaCondicional !== '') { unset($distritoRequerido); }
            ?>
          </div>
          <?= $cierraResidenciaCondicional ?>

          <?php require __DIR__ . '/../partials/datos-paciente-nucleo-residencia.php'; ?>

          <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--line)">
            <?php require __DIR__ . '/../partials/condicion-paciente.php'; ?>
          </div>
        </div>
      </div>

      <!-- 3. Migración (cotejo B57, 2026-08-21, sección "IV. Migración" del
           PDF pág. 40; sumado A95, cotejo 2026-08-22, "III. MIGRACION" pág.
           26) -- tarjeta propia entre "Datos de la persona" y "Antecedentes
           epidemiológicos", no dentro de datos-paciente-nucleo.php (pedido
           del usuario: Migración no es parte de "Datos de la persona"). -->
      <?php if (!empty($enfermedad['migracion_reciente'])): ?>
      <div class="card section">
        <div class="section-head"><span class="section-num">3</span><h3>Migración</h3></div>
        <div class="section-body">
          <?php require __DIR__ . '/../partials/' . (($enfermedad['cie10'] ?? null) === 'A95' ? 'migracion-a95.php' : 'migracion-b57.php'); ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- 3. III. Lugar probable de infección (B26 Parotiditis) -->
      <?php require __DIR__ . '/../partials/lugar-probable-infeccion-b26.php'; ?>

      <!-- 3. III. Lugar probable de infección (B01 Varicela) -->
      <?php require __DIR__ . '/../partials/lugar-probable-infeccion-b01.php'; ?>

      <!-- 4. IV. Cuadro clínico (B26 Parotiditis) -->
      <?php require __DIR__ . '/../partials/cuadro-clinico-b26.php'; ?>

      <!-- 5. V. Antecedentes de vacunación y VII. Observaciones (B26 Parotiditis) -->
      <?php require __DIR__ . '/../partials/antecedentes-vacunacion-b26.php'; ?>

      <div id="secciones-clinicas">
        <?php
        $numeroSeccionInicial = !empty($enfermedad['migracion_reciente']) ? 4 : 3;
        require __DIR__ . '/../partials/secciones-clinicas.php';
        ?>
      </div>

      <?php
      $isPfa = ($enfermedad['cie10'] ?? '') === 'A80';
      $isB05 = ($enfermedad['cie10'] ?? '') === 'B05';
      $isB26 = ($enfermedad['cie10'] ?? '') === 'B26';
      // Ítem Z.2: P35.0 muestra "Viajes" (los de la madre) condicionado al
      // booleano "¿Durante el embarazo viajó fuera del país?", dentro de
      // "Antecedentes de la madre" (secciones-clinicas.php) -- no siempre
      // visible acá, mismo trato que B05 con su propio booleano de viaje.
      $isP350 = ($enfermedad['cie10'] ?? '') === 'P35.0';
      // A37.0 (2026-08-06): "¿Viajó...?" y "¿Algún miembro de la
      // familia...?" gatean sus propias tablas caso_viaje/caso_contacto
      // dentro de "Lugar probable de infección" (secciones-clinicas.php) --
      // mismo trato que B05/P35.0 arriba, no siempre visibles acá.
      $isA370 = ($enfermedad['cie10'] ?? '') === 'A37.0';
      // A97 (2026-08-14): ítem 21 del PDF ("¿Dónde estuvo en las últimas dos
      // semanas...?") es la tabla de viajes SIN gate -- va justo al inicio
      // de "Antecedentes epidemiológicos" (antes de "Caso autóctono"), no al
      // final en esta tarjeta genérica. Mismo trato que B05/P35.0/A37.0
      // arriba, pero sin booleano disparador: se renderiza siempre, dentro
      // de secciones-clinicas.php.
      $isA97 = ($enfermedad['cie10'] ?? '') === 'A97';
      // A44 (cotejo 2026-08-18): "Viaje a localidades o comunidades vecinas"
      // (pág. 42 del PDF) reposicionada dentro de "Inicio de la enfermedad"
      // (secciones-clinicas.php), mismo trato que A97 arriba.
      $isA44 = ($enfermedad['cie10'] ?? '') === 'A44';
      // B57 (cotejo 2026-08-21): "Listado de localidades que el paciente
      // visitó en los últimos 10 días" (pág. 40 del PDF) reposicionada en
      // su propia tarjeta "3. Migración" (migracion-b57.php, ver arriba),
      // no en "Antecedentes epidemiológicos" -- mismo trato que A97/A44.
      $isB57 = ($enfermedad['cie10'] ?? '') === 'B57';
      // A95 (cotejo 2026-08-22): "¿Viajó en los últimos 6 meses?" (pág. 26
      // del PDF) gatea su propia tabla caso_viaje dentro de "Antecedentes
      // epidemiológicos" (secciones-clinicas.php, hook por clave
      // a95_viajo_en_los_ultimos_6_meses) -- mismo trato que A97/A44/B57
      // arriba, para no duplicarla en la tarjeta fija genérica.
      $isA95 = ($enfermedad['cie10'] ?? '') === 'A95';
      // B55 (cotejo 2026-08-25): "Pruebas de laboratorio" inyecta el mismo
      // widget "caso_muestra" dentro de su propia sección campo_def
      // (secciones-clinicas.php) -- mismo trato que A95 arriba, para no
      // duplicarlo en la tarjeta fija genérica de más abajo.
      $isB55 = ($enfermedad['cie10'] ?? '') === 'B55';
      // B04X (cotejo 2026-08-29): "Viajó en los últimos 21 días" (ítem 30) y
      // "Exposición con caso probable/confirmado" (ítem 33) gatean sus
      // propias tablas caso_viaje/caso_contacto dentro de "Lugar probable de
      // infección y exposición" (secciones-clinicas.php) -- mismo trato que
      // A37.0 arriba, no siempre visibles acá.
      $isB04X = ($enfermedad['cie10'] ?? '') === 'B04X';
      // A00 (cotejo 2026-09-07): mismo trato que A95/B55/B04X -- "V.
      // LABORATORIO" se declara como sección campo_def propia (con el widget
      // de caso_muestra inyectado dentro, ver secciones-clinicas.php) para
      // que caiga ANTES de "VI. Clasificación" como en el papel; la tarjeta
      // genérica de Laboratorio se dibuja después de TODAS las secciones y
      // duplicaría el mismo widget al final del formulario.
      $isA00 = ($enfermedad['cie10'] ?? '') === 'A00';
      $mostrarContactos = ((int) ($enfermedad['usa_contactos'] ?? 0) === 1) && !$isPfa && !$isB05 && !$isB26 && !$isP350 && !$isA370 && !$isB04X;
      $mostrarViajes = ((int) ($enfermedad['usa_viajes'] ?? 0) === 1) && !$isPfa && !$isB05 && !$isB26 && !$isP350 && !$isA370 && !$isA97 && !$isA44 && !$isB57 && !$isA95 && !$isB04X;
      $mostrarVacunas = ((int) ($enfermedad['usa_vacunas'] ?? 0) === 1) && !$isPfa && !$isB05 && !$isB26 && !$isP350 && !$isA370;
      $mostrarLugarInf = ((int) ($enfermedad['usa_lugar_infeccion'] ?? 0) === 1) && !$isPfa && !$isB05 && !$isB26 && !$isP350 && !$isA370;
      // Roles con columnas_sujeto que NO tienen sección propia en el
      // manifiesto (PETICION_P35_RUBEOLA_CONGENITA.md Fase 2): los que sí
      // tienen sección ya se anclan solos dentro de secciones-clinicas.php
      // (2c) -- repetirlos acá sería doble render. P96 no declara ninguna
      // sección con rol_sujeto propio, así que cae acá igual que siempre.
      $rolesSujetoAqui = rolesSujetoSinAnclaje($enfermedad['columnas_sujeto'] ?? null, \App\Models\CampoDef::rolesConSeccionPropia((int) $enfermedad['id']));
      $tieneAntecedentesEpidemiologicos = ($mostrarContactos || $mostrarViajes || $mostrarVacunas || $mostrarLugarInf || !empty($rolesSujetoAqui)) && !$isB26;
      ?>

      <!-- 4. Antecedentes epidemiológicos -->
      <div class="card section" id="cardAntecedentesEpidemiologicos" <?= $tieneAntecedentesEpidemiologicos ? '' : 'hidden' ?>>
        <div class="section-head"><span class="section-num"><?= $numeroSeccion ?></span><h3>Antecedentes epidemiológicos</h3></div>
        <div class="section-body">
          <?php if ($mostrarContactos && ($enfermedad['cie10'] ?? '') !== 'B05'): ?>
            <div class="eyebrow" style="margin-bottom:10px">Contactos</div>
            <?php require __DIR__ . '/../partials/tablas-hijas/contactos.php'; ?>
          <?php endif; ?>

          <?php if ($mostrarViajes && ($enfermedad['cie10'] ?? '') !== 'B05'): ?>
            <div class="eyebrow" style="margin:22px 0 10px">Viajes</div>
            <?php require __DIR__ . '/../partials/tablas-hijas/viajes.php'; ?>
          <?php endif; ?>

          <?php if ($mostrarVacunas && ($enfermedad['cie10'] ?? '') !== 'B05'): ?>
            <div class="eyebrow" style="margin:22px 0 10px">Antecedentes vacunales</div>
            <?php require __DIR__ . '/../partials/tablas-hijas/vacunas.php'; ?>
          <?php endif; ?>

          <?php if ($mostrarLugarInf && ($enfermedad['cie10'] ?? '') !== 'B05'): ?>
            <div class="eyebrow" style="margin:22px 0 10px">Lugar probable de infección</div>
            <?php require __DIR__ . '/../partials/tablas-hijas/lugar-infeccion.php'; ?>
          <?php endif; ?>

          <?php foreach ($rolesSujetoAqui as $rolActual): ?>
            <?php
            $columnasDeclaradas = columnasSujeto($enfermedad['columnas_sujeto'] ?? null, $rolActual);
            $tituloBloque = tituloSujeto($enfermedad['titulo_sujeto'] ?? null, $rolActual);
            $valoresSujetoActual = $valoresSujetoPorRol[$rolActual] ?? [];
            require __DIR__ . '/../partials/tablas-hijas/residencia-madre.php';
            ?>
          <?php endforeach; ?>
        </div>
      </div>
      <?php if ($tieneAntecedentesEpidemiologicos) $numeroSeccion++; ?>

      <!-- 5. Laboratorio -->
      <?php
      // A95 (cotejo 2026-08-23): "Laboratorio" (caso_muestra, "+ Agregar
      // muestra") ya se inyecta dentro de la sección campo_def "Laboratorio"
      // (secciones-clinicas.php, justo después de "Datos del laboratorio")
      // -- mostrar TAMBIÉN esta tarjeta genérica al final del formulario
      // duplicaba el mismo widget 2 veces. Mismo criterio que $mostrarViajes
      // arriba (usa_muestras se queda en 1, solo se suprime esta 2.ª
      // posición para A95).
      // B04X (cotejo 2026-09-03, Sección VII): igual que A95/B55, su
      // Laboratorio se declara como sección propia (solo_tabla_hija) para que
      // caiga antes de Clasificación, como en el PDF -- esta tarjeta genérica
      // se dibuja después de todas las secciones y lo duplicaría al final.
      $mostrarLaboratorioGenerico = (int) ($enfermedad['usa_muestras'] ?? 0) === 1 && !$isA95 && !$isB55 && !$isB04X && !$isA00;
      ?>
      <div class="card section" id="seccionLaboratorioCard" <?= $mostrarLaboratorioGenerico ? '' : 'hidden' ?>>
        <div class="section-head"><span class="section-num"><?= $numeroSeccion ?></span><h3>Laboratorio</h3></div>
        <div class="section-body" id="seccionLaboratorioBody">
          <?php
          // "hidden" solo esconde visualmente -- sin este if, los <select>/
          // <input> de muestras.php se siguen renderizando (y enviando en el
          // submit, HTML no excluye campos "hidden" salvo que además estén
          // "disabled") aunque la tarjeta esté oculta para A95/B55. Bug real
          // hallado 2026-08-25 al reactivar caso_muestra para B55: editar.php
          // duplicaba cada fila de muestra al guardar (la copia oculta de acá
          // también posteaba sus propios muestra_tipo_prueba[] con los mismos
          // datos precargados). A95 tiene el mismo riesgo latente (nunca
          // disparado: ningún caso A95 real tiene muestras guardadas todavía).
          if ($mostrarLaboratorioGenerico): ?>
            <?php require __DIR__ . '/../partials/tablas-hijas/muestras.php'; ?>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($mostrarLaboratorioGenerico) $numeroSeccion++; ?>
<?php
// clasificacion-caso-p350.php (ítem Z.8): reposiciona "Clasificación del
// caso" de P35.0 después de Laboratorio y antes de "Seguimiento de
// excreción viral" -- acá adentro (no como tag PHP aparte) para no sumar
// una línea de espacio en blanco al HTML de las otras 23 fichas.
if ($isP350) require __DIR__ . '/../partials/clasificacion-caso-p350.php';

// clasificacion-caso-a370.php (2026-08-07): mismo motivo que P35.0 arriba
// -- "Clasificación final" reposicionada después de Laboratorio.
if ($isA370) require __DIR__ . '/../partials/clasificacion-caso-a370.php';

// personal-salud-a370.php (2026-10-12): sección X del PDF ("Personal de
// salud que llena la ficha"), después de Clasificación final y antes de la
// tarjeta "Investigador" (sección XI).
if ($isA370) require __DIR__ . '/../partials/personal-salud-a370.php';

// observaciones-b01.php (2026-08-09): mismo motivo que P35.0/A37.0 arriba
// -- "Observaciones" reposicionada después de Laboratorio.
$isB01 = ($enfermedad['cie10'] ?? '') === 'B01';
if ($isB01) require __DIR__ . '/../partials/observaciones-b01.php';

// Bloques condicionales de tabla hija (capacidad 6): segundo(s) conjunto(s)
// de filas de caso_muestra, visibles solo cuando la Clasificación del caso
// toma uno de sus valores_activadores. Numerados igual que Laboratorio: la
// ficha los declara siempre (estructural), la visibilidad la decide el
// valor en vivo (dep-wrap). Un solo bloque PHP, sin línea en blanco ni
// etiqueta de cierre suelta -- para no imprimir nada de más cuando
// $bloquesCondicionalesMuestra está vacío (23/24 fichas).
foreach (($bloquesCondicionalesMuestra ?? []) as $bloqueMuestra):
    $filasBloque = $filasBloquesMuestra[$bloqueMuestra['contexto']] ?? [];
    $erroresBloque = [];
    $clasificacionActualBloque = $bloqueMuestra['campo_padre_id'] !== null
        ? (string) ($valoresCampos[$bloqueMuestra['campo_padre_id']] ?? '')
        : ($clasificacionActual ?? opcionesClasificacionPara($enfermedad)[0]);
    require __DIR__ . '/../partials/tablas-hijas/muestras-condicional.php';
    $numeroSeccion++;
endforeach;
?>

      <?php // Servicio y N.° de cama (2026-12-16): ficha.js lo mueve bajo la pregunta de hospitalización. ?>
      <?php require __DIR__ . '/../partials/hospitalizacion-servicio.php'; ?>

      <?php // "Observaciones adicionales (PNP)" (2026-10-21): descanso médico y alta. ?>
      <?php if (!nucleoOmitido($enfermedad, 'observaciones_pnp')): ?>
      <?php require __DIR__ . '/../partials/observaciones-pnp.php'; $numeroSeccion++; ?>
      <?php endif; ?>

      <!-- Investigador -->
      <?php // nucleo_omitidos: 'investigador' (cotejo Z21, 2026-09-11) -- una
      // ficha cuyo PDF no trae el bloque de quién investiga no lo pinta, y
      // así tampoco llega nada suyo en el POST. ?>
      <?php if (!nucleoOmitido($enfermedad, 'investigador')):
          // nucleo_condicional 'investigador' (Y59.0, 2026-10-11): la tarjeta
          // solo con el valor declarado (la etapa de investigación completa).
          [$abreInvestigadorCondicional, $cierraInvestigadorCondicional] = envolturaNucleoCondicional($enfermedad, 'investigador', $valoresCampos ?? []); ?>
      <?= $abreInvestigadorCondicional ?>
      <div class="card section">
        <div class="section-head"><span class="section-num"><?= $numeroSeccion ?></span><h3><?= e(tituloInvestigador($enfermedad)) ?></h3></div>
        <div class="section-body">
          <?php require __DIR__ . '/../partials/investigador.php'; ?>
        </div>
      </div>
      <?= $cierraInvestigadorCondicional ?>
      <?php $numeroSeccion++; ?>
      <?php endif; ?>

      <?php
      // B04X, sección XI del PDF (ítems 61-62): "Personal de epidemiología
      // quien realiza el control de calidad". Va acá, después de la tarjeta
      // "Investigador" (que cubre la sección X, "Personal de salud quien llena
      // la ficha"), porque las secciones campo_def se pintan todas antes -- el
      // partial se encarga de la tarjeta y del $numeroSeccion++.
      if ($isB04X) require __DIR__ . '/../partials/personal-epidemiologia-b04x.php';
      ?>

      <!-- Clasificación del caso -->
      <?php // nucleo_omitidos: 'clasificacion' (cotejo Z21, 2026-09-11) -- la
      // versión declarativa del `if` de B26 de al lado: una ficha cuyo PDF no
      // clasifica el caso no pinta la tarjeta y su caso.clasificacion queda
      // en el valor por defecto de la ficha. ?>
      <?php if (!nucleoOmitido($enfermedad, 'clasificacion')): ?>
      <?php $esB26Clasif = (($enfermedad['cie10'] ?? '') === 'B26'); ?>
      <div class="card section" id="cardClasificacionCaso" <?= $esB26Clasif ? 'hidden style="display:none;"' : '' ?>>
        <div class="section-head"><span class="section-num"><?= $numeroSeccion ?></span><h3>Clasificación del caso</h3></div>
        <div class="section-body">
          <?php require __DIR__ . '/../partials/clasificacion-chips.php'; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <!-- Right rail -->
    <aside class="rail">
      <div class="card rail-card">
        <div class="avance-cab"><span class="eyebrow">Avance de la ficha</span><b class="mono" data-avance-texto></b></div>
        <div class="barra-avance"><span data-avance-barra></span></div>
        <div class="progress" id="progresoFicha"></div>
      </div>
      <div class="rail-actions">
        <button class="btn btn-primary" type="submit">
          <svg width="14" height="14" viewBox="0 0 14 14"><path d="M2.5 7.5 6 11l5.5-6.5" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>
          Registrar ficha
        </button>
<?php // nucleo_ajustes.registrar_y_agregar_otra (P96, 2026-09-14): guarda y
// abre la siguiente ficha con el mismo establecimiento y fecha de
// notificación. En columna 0 para no cambiar el HTML de las demás fichas.
if (nucleoAjuste($enfermedad, 'registrar_y_agregar_otra')): ?>
        <button class="btn btn-ghost" type="submit" name="despues_de_registrar" value="agregar_otra" title="Guarda esta ficha y abre otra con el mismo establecimiento y fecha de notificación">
          <svg width="14" height="14" viewBox="0 0 14 14"><path d="M7 2.5v9M2.5 7h9" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round"/></svg>
          Registrar y agregar otra
        </button>
<?php endif; ?>
<?php // "Guardar borrador" oculto hasta que funcione (2026-11-05): ver HOJA_DE_RUTA.md §3. ?>
      </div>
      <?php // Antes una tarjeta fija encima del botón principal; ahora una ayuda a pedido. ?>
      <div class="ayuda-rail">
        <button type="button" class="btn-enlace" aria-expanded="false" aria-controls="ayudaValidacion" data-alternar-ayuda>¿Cómo se valida esta ficha?</button>
        <p id="ayudaValidacion" hidden>Distritos, establecimientos y campos clínicos vienen de catálogos oficiales. Antes de guardar, el servidor valida obligatorios, fechas y valores de catálogo.</p>
      </div>
      <div class="card rail-card">
        <div class="eyebrow" style="margin-bottom:10px">Resumen de la ficha</div>
        <div style="display:grid;gap:8px;font-size:12.5px">
          <div style="display:flex;justify-content:space-between;gap:8px">
            <span style="color:var(--muted)">Enfermedad</span>
            <span id="resumenEnfermedad" style="font-weight:600;text-align:right"><?= e($enfermedad['nombre_corto'] ?: $enfermedad['nombre']) ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;gap:8px">
            <span style="color:var(--muted)">Establecimiento</span>
            <span id="resumenEstablecimiento" style="font-weight:600;text-align:right"><?= e($establecimientoNombreInicial ? capitalizarNombre($establecimientoNombreInicial) : '—') ?></span>
          </div>
          <div style="display:flex;justify-content:space-between;gap:8px">
            <span style="color:var(--muted)">Notificación</span>
            <span id="resumenTipoNotif" style="font-weight:600;text-align:right"><?= e($esSinVigilancia ? 'No se notifica' : etiquetaTipoNotif($enfermedad['tipo_notif'])) ?></span>
          </div>
        </div>
      </div>
    </aside>
  </div>
  <?= $avisoClavesFaltantesCampos() ?>
</form>

<?php // Ventana "Cambiar enfermedad" (2026-10-16): buscador por nombre o CIE-10,
// agrupado como el selector anterior. Si ya se escribió algo, pide confirmar:
// cambiar recarga el formulario y lo escrito no pasa a la otra ficha. ?>
<div class="modal-fondo" id="modalEnfermedad" hidden>
  <div class="modal-caja" role="dialog" aria-modal="true" aria-labelledby="modalEnfermedadTitulo">
    <div class="modal-cab">
      <h3 id="modalEnfermedadTitulo">Cambiar enfermedad</h3>
      <p>Elige la enfermedad o evento bajo vigilancia.</p>
    </div>
    <div data-paso="elegir">
      <div class="modal-busca">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
        <input type="text" placeholder="Buscar por nombre o CIE-10" autocomplete="off" data-buscar-enfermedad>
      </div>
      <div class="modal-lista" data-lista-enfermedades>
        <?php // Grupos de la ventana (2026-12-28): la coyuntura (dengue) se pinta
        // antes que el acceso a EDAs e IRAs; el resto, después, como siempre.
        $pintarGruposModal = function (array $gruposModal) use ($registroOtras, $vigilanciaPorPar, $fichasConParEdaIra, $enfermedad): void { ?>
        <?php foreach ($gruposModal as $familia => $lista): ?>
          <div class="modal-grupo"><?= e($familia) ?></div>
          <?php foreach ($lista as $enf): $pares = $registroOtras ? ($vigilanciaPorPar[$enf['cie10'] ?? ''] ?? []) : []; ?>
            <button type="button" class="modal-item<?= (int) $enf['id'] === (int) $enfermedad['id'] ? ' actual' : '' ?>"
                    data-id="<?= (int) $enf['id'] ?>" data-nombre="<?= e($enf['nombre_corto'] ?: $enf['nombre']) ?>"
                    data-busqueda="<?= e(mb_strtolower(($enf['nombre_corto'] ?: $enf['nombre']) . ' ' . $enf['nombre'] . ' ' . ($enf['cie10'] ?? '') . ' ' . ($enf['palabras_clave'] ?? '') . ' ' . implode(' ', array_column($pares, 'descripcion')))) ?>"
                    <?= (int) $enf['tiene_definicion'] === 0 ? 'disabled' : '' ?>>
              <span class="mono modal-cie"><?= e(Enfermedad::esRegistro($enf) ? 'PNP' : ($enf['cie10'] ?? '')) ?></span>
              <span class="modal-nombre"><?= e($enf['nombre_corto'] ?: $enf['nombre']) ?><?php if (($pares || isset($fichasConParEdaIra[$enf['cie10'] ?? ''])) && !empty($enf['criterio'])): ?><small class="modal-criterio">Ficha MINSA · <?= e($enf['criterio']) ?></small><?php endif; ?></span>
              <?php if ($enf['tipo_notif'] === 'INMEDIATA'): ?><span class="modal-inm">Inmediata</span><?php endif; ?>
            </button>
            <?php foreach ($pares as $vig): ?>
              <button type="button" class="modal-item modal-par" data-id="<?= (int) $registroOtras['id'] ?>" data-nombre="<?= e($vig['descripcion']) ?>"
                      data-url="/casos/nuevo?<?= e(http_build_query(['enfermedad_id' => (int) $registroOtras['id'], 'cie10' => $vig['codigo']])) ?>"
                      data-busqueda="<?= e(mb_strtolower($vig['descripcion'] . ' ' . $vig['codigo'] . ' ' . str_replace(',', ' ', $vig['prefijos']) . ' ' . ($enf['nombre_corto'] ?: $enf['nombre']) . ' ' . ($enf['palabras_clave'] ?? ''))) ?>">
                <span class="mono modal-cie"><?= e($vig['codigo']) ?></span>
                <span class="modal-nombre"><?= e($vig['descripcion']) ?><small class="modal-criterio">Registro PNP · <?= e($vig['indicacion']) ?></small></span>
              </button>
            <?php endforeach; ?>
          <?php endforeach; ?>
        <?php endforeach; ?>
        <?php };
        $gruposCoyuntura = array_intersect_key($enfermedadesPorGrupo, [Enfermedad::GRUPO_DESTACADAS => true]);
        $pintarGruposModal($gruposCoyuntura); ?>
        <?php // EDA e IRA (2026-11-26): lo que más se registra, primero. Abre el
        // registro PNP con el grupo puesto ("J00-J06" = IRA). Desde el
        // formulario diario (2026-12-15) ya no se registran por paciente: un
        // solo acceso lleva al formulario, y "eda", "ira", "neumonía"... lo encuentran. ?>
        <?php if ($registroOtras && $vigilanciaEdaIra && \App\Models\EdaIraDiario::vigenteEnFecha(date('Y-m-d'))): ?>
          <div class="modal-grupo">EDA e IRA</div>
          <button type="button" class="modal-item" data-id="eda-ira" data-nombre="EDAs e IRAs" data-url="/eda-ira"
                  data-busqueda="<?= e(mb_strtolower('edas iras formulario semanal ' . implode(' ', array_map(fn($v) => $v['descripcion'] . ' ' . $v['codigo'] . ' ' . str_replace(',', ' ', $v['prefijos']) . ' ' . $v['alias'], $vigilanciaEdaIra)))) ?>">
            <span class="mono modal-cie">Semanal</span>
            <span class="modal-nombre">EDAs e IRAs · reporte semanal<small class="modal-criterio">Diarrea aguda, disentería, IRA, neumonía, SOB y asma: se reportan los conteos de la semana, no por paciente</small></span>
          </button>
        <?php elseif ($registroOtras && $vigilanciaEdaIra): ?>
          <div class="modal-grupo">EDA e IRA · Registro PNP</div>
          <?php foreach ($vigilanciaEdaIra as $vig): ?>
            <button type="button" class="modal-item" data-id="<?= (int) $registroOtras['id'] ?>" data-nombre="<?= e($vig['descripcion']) ?>"
                    data-url="/casos/nuevo?<?= e(http_build_query(['enfermedad_id' => (int) $registroOtras['id'], 'cie10' => $vig['codigo']])) ?>"
                    data-busqueda="<?= e(mb_strtolower($vig['descripcion'] . ' ' . $vig['codigo'] . ' ' . str_replace(',', ' ', $vig['prefijos']) . ' ' . $vig['alias'])) ?>">
              <span class="mono modal-cie"><?= e($vig['codigo']) ?></span>
              <span class="modal-nombre"><?= e($vig['descripcion']) ?><?php if (!empty($vig['indicacion'])): ?><small class="modal-criterio"><?= e($vig['indicacion']) ?></small><?php endif; ?></span>
            </button>
          <?php endforeach; ?>
        <?php endif; ?>
        <?php $pintarGruposModal(array_diff_key($enfermedadesPorGrupo, $gruposCoyuntura)); ?>
        <div class="modal-vacio" hidden>Ninguna enfermedad de la lista coincide.</div>
        <?php // Registros PNP (2026-10-21): los códigos del listado de
        // vigilancia PNP sin ficha MINSA abren el registro de otras
        // enfermedades con el diagnóstico ya puesto. ?>
        <?php if ($registroOtras): ?>
          <div class="modal-grupo">Otras enfermedades · Registro PNP</div>
          <?php foreach ($vigilanciaSinFicha as $vig): if (in_array($vig['codigo'], $codigosEdaIra, true) || (!empty($vig['par_cie10']) && Cie10Vigilancia::parDe($vig['codigo']))) continue; ?>
            <button type="button" class="modal-item" data-id="<?= (int) $registroOtras['id'] ?>" data-nombre="<?= e($vig['descripcion']) ?>"
                    data-url="/casos/nuevo?<?= e(http_build_query(['enfermedad_id' => (int) $registroOtras['id'], 'cie10' => $vig['codigo']])) ?>"
                    data-busqueda="<?= e(mb_strtolower($vig['descripcion'] . ' ' . $vig['codigo'] . ' ' . str_replace(',', ' ', $vig['prefijos']))) ?>">
              <span class="mono modal-cie"><?= e($vig['codigo']) ?></span>
              <span class="modal-nombre"><?= e($vig['descripcion']) ?><?php if (!empty($vig['indicacion'])): ?><small class="modal-criterio"><?= e($vig['indicacion']) ?></small><?php endif; ?></span>
              <?php if ($vig['notificacion'] === 'INMEDIATA'): ?><span class="modal-inm">Inmediata</span><?php endif; ?>
            </button>
          <?php endforeach; ?>
          <?php // "Otras enfermedades" (2026-12-17, base de laboratorio del Hospital
          // Central LNS): un diagnóstico que no está en la lista (rickettsiosis,
          // amebiasis...) se registra igual en el registro PNP, con cualquier
          // CIE-10 del catálogo MINSA. Se ve siempre, aunque la búsqueda no
          // encuentre nada; si el código tiene ficha MINSA, el registro lo
          // rechaza y dice cuál usar. ?>
          <div class="modal-grupo">¿No está en la lista?</div>
          <button type="button" class="modal-item" data-siempre data-id="<?= (int) $registroOtras['id'] ?>" data-nombre="Otra enfermedad"
                  data-url="/casos/nuevo?<?= e(http_build_query(['enfermedad_id' => (int) $registroOtras['id']])) ?>"
                  data-busqueda="otra otras enfermedad enfermedades diagnostico cie10">
            <span class="mono modal-cie">CIE-10</span>
            <span class="modal-nombre">Otra enfermedad (cualquier CIE-10)<small class="modal-criterio">Registro PNP: elige el diagnóstico en el formulario. Si el código tiene ficha MINSA, se te indicará cuál usar.</small></span>
          </button>
        <?php endif; ?>
      </div>
    </div>
    <div class="modal-confirma" data-paso="confirmar" hidden>
      <div class="modal-aviso">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
        <div>Ya ingresaste datos en la ficha de <b><?= e($nombreEnfermedad) ?></b>. Al cambiar a <b data-destino-enfermedad></b> se carga otro formulario y esos datos no pasan a la nueva ficha.</div>
      </div>
      <div class="modal-acciones">
        <button type="button" class="btn btn-ghost" data-volver>Volver</button>
        <button type="button" class="btn btn-primary" data-cambiar-sin-guardar>Cambiar sin guardar</button>
      </div>
    </div>
  </div>
</div>
