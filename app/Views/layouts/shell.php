<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Models\NotificacionSemanal;

$mensajeFlash = Flash::obtener();
$rutaActual = $rutaActual ?? '';
$tituloVista = $tituloVista ?? 'Panel';
$usuarioActual = Auth::usuario();

// Badge de Fichas (2026-10-17): las abiertas sin clasificación final, no el
// total, para que el número indique algo pendiente.
$esJefeRed = ($usuarioActual['rol'] ?? '') === 'JEFE_RED';
// Estadística DIRSAPOL (2026-12-19): solo ve la estadística de dengue.
$esEstadistica = ($usuarioActual['rol'] ?? '') === 'ESTADISTICA';
$fichasPendientes = $usuarioActual && !$esJefeRed && !$esEstadistica ? \App\Models\Caso::contarPendientes($usuarioActual) : 0;

// Notificación semanal (2026-10-17): estado de la SE que toca cerrar. El
// REGISTRADOR ve si la suya está pendiente o cerrada; el ADMIN, cuántos
// establecimientos faltan.
$notifSemanal = null;
if ($usuarioActual && !$usuarioActual['perfil_incompleto'] && !$esEstadistica) {
    $objetivoSe = NotificacionSemanal::semanaObjetivo();
    if ($usuarioActual['rol'] === 'REGISTRADOR') {
        $cierreSe = NotificacionSemanal::deSemana((int) $usuarioActual['establecimiento_id'], $objetivoSe['anio'], $objetivoSe['semana']);
        $estadoSe = NotificacionSemanal::estado($cierreSe, $objetivoSe['anio'], $objetivoSe['semana']);
        $notifSemanal = ['cerrada' => in_array($estadoSe, ['T', 'L'], true), 'semana' => $objetivoSe['semana']];
    } else {
        $cierresSe = NotificacionSemanal::delRango(null, [$objetivoSe['anio'], $objetivoSe['semana']], [$objetivoSe['anio'], $objetivoSe['semana']]);
        $establecimientosSe = array_column(NotificacionSemanal::establecimientos(\App\Models\Caso::redDelJefe($usuarioActual)), 'id');
        $cerradasSe = count(array_filter($cierresSe, fn($c) => $c['anulada_en'] === null && in_array($c['establecimiento_id'], $establecimientosSe)));
        $notifSemanal = ['pendientes' => max(0, count($establecimientosSe) - $cerradasSe), 'semana' => $objetivoSe['semana']];
    }
}

// Semana del calendario del MINSA (domingo a sábado), la misma que se guarda en
// cada caso: date('W') es la semana ISO y en 2026 marcaba una de más.
['anio' => $anioEpi, 'semana' => $semanaEpi] = semanaEpidemiologica(date('Y-m-d'));

$rolesEtiqueta = [
    'ADMIN'       => 'Administrador',
    'REGISTRADOR' => 'Registrador/a',
    'JEFE_RED'    => 'Jefe/a de red',
    'ESTADISTICA' => 'Estadística DIRSAPOL',
];

// Registro diario de febriles (registro PNP, 2026-10-21): acceso directo, se
// llena varias veces al día. Activo en "Nueva ficha" cuando es esa enfermedad.
$registroFebriles = \App\Models\Enfermedad::buscarPorCie10(\App\Models\Cie10Vigilancia::REGISTRO_FEBRILES);
$registroFebriles = $registroFebriles && $registroFebriles['activo'] ? $registroFebriles : null;
// Lleva a la hoja del día (/febriles), con el botón para registrar.
$enFebriles = $registroFebriles && ($rutaActual === 'febriles'
    || ($rutaActual === 'casos/nuevo' && (int) ($enfermedad['id'] ?? 0) === (int) $registroFebriles['id']));
// Diagnósticos no sujetos a vigilancia (2026-12-10): mismo patrón, para los
// tres roles (el jefe de red, solo lectura).
$registroOtrosDx = \App\Models\DiagnosticoSinVigilancia::enfermedad();
$enOtrosDx = $registroOtrosDx && ($rutaActual === 'otros-diagnosticos'
    || ($rutaActual === 'casos/nuevo' && (int) ($enfermedad['id'] ?? 0) === (int) $registroOtrosDx['id']));

$navItems = [
    ['ruta' => '',            'etiqueta' => 'Panel',       'crumb' => 'Panel'],
    ['ruta' => 'casos',       'etiqueta' => 'Fichas',      'crumb' => 'Fichas', 'contador' => $fichasPendientes],
    ['ruta' => 'casos/nuevo', 'etiqueta' => 'Nueva ficha', 'crumb' => 'Nueva ficha'],
    ['ruta' => 'febriles',    'etiqueta' => 'Registro de febriles', 'crumb' => 'Registro de febriles'],
    ['ruta' => 'eda-ira',     'etiqueta' => 'EDAs e IRAs', 'crumb' => 'EDAs e IRAs'],
    ['ruta' => 'otros-diagnosticos', 'etiqueta' => 'Otros diagnósticos', 'crumb' => 'Diagnósticos no sujetos a vigilancia'],
    ['ruta' => 'notificacion-semanal', 'etiqueta' => 'Notificación semanal', 'crumb' => 'Notificación semanal'],
    ['ruta' => 'reportes',    'etiqueta' => 'Reportes',    'crumb' => 'Reportes'],
    ['ruta' => 'estadistica-dengue', 'etiqueta' => 'Estadística de dengue', 'crumb' => 'Estadística de dengue'],
    ['ruta' => 'iaas/ronda',       'etiqueta' => 'Ronda diaria',       'crumb' => 'IAAS · Ronda diaria'],
    ['ruta' => 'iaas/servicios',   'etiqueta' => 'Servicios vigilados', 'crumb' => 'IAAS · Servicios vigilados'],
    ['ruta' => 'iaas/casos',       'etiqueta' => 'Casos IAAS',         'crumb' => 'IAAS · Casos'],
    ['ruta' => 'iaas/exposicion',  'etiqueta' => 'Exposición laboral', 'crumb' => 'IAAS · Exposición laboral'],
    ['ruta' => 'iaas/indicadores', 'etiqueta' => 'Indicadores',        'crumb' => 'IAAS · Indicadores'],
    ['ruta' => 'iaas',             'etiqueta' => 'IAAS',               'crumb' => 'IAAS'],
    ['ruta' => 'catalogos/iaas',   'etiqueta' => 'Parámetros IAAS',    'crumb' => 'Parámetros IAAS'],
    ['ruta' => 'catalogos/establecimientos', 'etiqueta' => 'Establecimientos', 'crumb' => 'Establecimientos'],
    ['ruta' => 'catalogos/enfermedades',     'etiqueta' => 'Enfermedades',     'crumb' => 'Enfermedades'],
    ['ruta' => 'catalogos/usuarios',         'etiqueta' => 'Usuarios',         'crumb' => 'Usuarios'],
    ['ruta' => 'sistema/errores',            'etiqueta' => 'Errores',          'crumb' => 'Errores del sistema'],
    ['ruta' => 'perfil',                     'etiqueta' => 'Mi perfil',        'crumb' => 'Mi perfil'],
    ['ruta' => 'perfil/contrasena',          'etiqueta' => 'Cambiar contraseña', 'crumb' => 'Cambiar contraseña'],
    ['ruta' => 'ayuda',                      'etiqueta' => 'Ayuda',            'crumb' => 'Ayuda'],
];

$crumbActual = 'Panel';
$coincidenciaExacta = false;
foreach ($navItems as $item) {
    if ($item['ruta'] === $rutaActual) {
        $crumbActual = $item['crumb'];
        $coincidenciaExacta = true;
        break;
    }
}
if (!$coincidenciaExacta) {
    foreach ($navItems as $item) {
        if ((str_starts_with($item['ruta'], 'catalogos/') || str_starts_with($item['ruta'], 'sistema/')) && str_starts_with($rutaActual, $item['ruta'] . '/')) {
            $crumbActual = $item['crumb'];
            break;
        }
    }
}

$puedeVerCatalogos = Auth::tieneRol('ADMIN');

// Errores sin resolver (2026-10-27), para la insignia del ADMIN. Sin la
// tabla (migración sin correr) no rompe las páginas.
$erroresPendientes = 0;
if ($puedeVerCatalogos) {
    try {
        $erroresPendientes = \App\Models\ErrorRegistro::contarPendientes();
    } catch (\PDOException $e) {
        error_log('Menú errores: ' . $e->getMessage());
    }
}

// Grupo IAAS (2026-10-26). El REGISTRADOR ve su establecimiento; el ADMIN, el
// que eligió en el módulo. Sin hospitalización: solo exposición laboral e
// indicadores. Si las tablas aún no existen (migración sin correr), el grupo
// se muestra sin insignias en vez de romper todas las páginas.
$iaasMenu = ['sin_hosp' => false, 'ronda' => 0, 'casos' => 0, 'mes' => 0];
if ($usuarioActual && !$usuarioActual['perfil_incompleto'] && !$esEstadistica) {
    $iaasEst = $usuarioActual['rol'] === 'ADMIN' ? ($_SESSION['iaas_est'] ?? null) : $usuarioActual['establecimiento_id'];
    if ($iaasEst) {
        try {
            $iaasConfig = \App\Models\IaasSala::configuracion((int) $iaasEst);
            $iaasMenu['sin_hosp'] = $iaasConfig && $iaasConfig['sin_hospitalizacion'];
            if ($iaasConfig && !$iaasMenu['sin_hosp']) {
                $iaasMenu['ronda'] = \App\Models\IaasRonda::salasPendientesHoy((int) $iaasEst);
                $iaasMenu['casos'] = \App\Models\IaasCaso::contarPorCompletar((int) $iaasEst);
                $iaasMenu['mes'] = \App\Models\IaasIndicadores::salasSinCerrarMesAnterior((int) $iaasEst);
            }
        } catch (\PDOException $e) {
            error_log('Menú IAAS: ' . $e->getMessage());
        }
    }
}
$enIaas = fn(string $seccion) => $rutaActual === 'iaas/' . $seccion || str_starts_with($rutaActual, 'iaas/' . $seccion . '/');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>VIGÍA SPNP · <?= htmlspecialchars($tituloVista) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Serif:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="icon" href="<?= e(asset('/favicon.svg')) ?>" type="image/svg+xml">
<link rel="icon" href="<?= e(asset('/favicon-32.png')) ?>" sizes="32x32">
<link rel="apple-touch-icon" href="<?= e(asset('/apple-touch-icon.png')) ?>">
<link rel="stylesheet" href="<?= e(asset('/css/theme.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/css/dark.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/css/campos-dinamicos.css')) ?>">
<script>
  (function(){
    var t = document.cookie.match(/(^|; )theme=([^;]+)/);
    t = t ? t[2] : (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    if (t === 'dark') document.documentElement.setAttribute('data-theme', 'dark');
  })();
</script>
<meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
<script src="<?= e(asset('/js/errores.js')) ?>"></script>
<script src="<?= e(asset('/js/envio-unico.js')) ?>"></script>
<script src="<?= e(asset('/js/carga-pagina.js')) ?>"></script>
</head>
<body<?= $mensajeFlash !== null ? ' data-flash="' . e($mensajeFlash) . '"' : '' ?>>
<div class="app">

  <!-- ============ SIDEBAR ============ -->
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <div class="marca-azulejo">
        <img src="<?= e(asset('/img/logo-vigia-spnp-color.svg')) ?>" alt="" width="40" height="39">
      </div>
      <div>
        <div class="brand-name">VIGÍA SPNP</div>
        <div class="brand-sub">Red de vigilancia SPNP</div>
      </div>
    </div>

    <nav class="nav">
      <?php if (!$usuarioActual['perfil_incompleto'] && $esEstadistica): ?>
      <div class="nav-label">Estadística</div>
      <a class="nav-item<?= $rutaActual === 'estadistica-dengue' ? ' active' : '' ?>" href="/estadistica-dengue">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="M3 14V7M6.5 14V4M10 14v-5M13.5 14V3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
        Estadística de dengue
      </a>
      <a class="nav-item<?= $rutaActual === 'ayuda' ? ' active' : '' ?>" href="/ayuda/estadistica">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none" aria-hidden="true"><circle cx="8.5" cy="8.5" r="6" stroke="currentColor" stroke-width="1.4"/><path d="M6.7 6.8a1.9 1.9 0 1 1 2.9 1.6c-.7.4-1.1.9-1.1 1.6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="M8.5 12.2h.01" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
        Ayuda
      </a>
      <?php elseif (!$usuarioActual['perfil_incompleto']): ?>
      <div class="nav-label">Operación</div>
      <a class="nav-item<?= $rutaActual === '' ? ' active' : '' ?>" href="/">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="M2 9.5 5 9.5 7 5 9.5 13 12 3 14 8.5 15.5 8.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Panel
      </a>
      <?php if (!$esJefeRed): ?>
      <a class="nav-item<?= $rutaActual === 'casos' ? ' active' : '' ?>" href="/casos">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><rect x="2.5" y="2" width="12" height="13" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M5.5 6h6M5.5 9h6M5.5 12h3.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        Fichas
        <?php if ($fichasPendientes > 0): ?><span class="count pendientes mono" title="Fichas abiertas sin clasificación final"><?= number_format($fichasPendientes, 0, ',', ' ') ?></span><?php endif; ?>
      </a>
      <a class="nav-item<?= $rutaActual === 'casos/nuevo' && !$enFebriles && !$enOtrosDx ? ' active' : '' ?>" href="/casos/nuevo">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="M8.5 3.5v10M3.5 8.5h10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
        Nueva ficha
      </a>
      <?php if ($registroFebriles): ?>
      <a class="nav-item<?= $enFebriles ? ' active' : '' ?>" href="/febriles">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="M7 10.2V3.5a1.5 1.5 0 0 1 3 0v6.7a3 3 0 1 1-3 0Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M8.5 7v4.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        Registro de febriles
      </a>
      <?php endif; ?>
      <?php // EDAs e IRAs (2026-12-15): formulario de conteos, semanal desde la SE 51. ?>
      <a class="nav-item<?= $rutaActual === 'eda-ira' ? ' active' : '' ?>" href="/eda-ira">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><rect x="2.5" y="2.5" width="12" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M2.5 6.5h12M2.5 10.5h12M6.5 2.5v12M10.5 2.5v12" stroke="currentColor" stroke-width="1.2"/></svg>
        EDAs e IRAs
      </a>
      <?php endif; ?>
      <?php if ($registroOtrosDx): ?>
      <a class="nav-item<?= $enOtrosDx ? ' active' : '' ?>" href="/otros-diagnosticos" title="Diagnósticos no sujetos a vigilancia">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><rect x="2.5" y="2.5" width="12" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M8.5 5.5v6M5.5 8.5h6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        Otros diagnósticos
      </a>
      <?php endif; ?>
      <a class="nav-item<?= $rutaActual === 'notificacion-semanal' ? ' active' : '' ?>" href="/notificacion-semanal">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><rect x="2.5" y="3.5" width="12" height="11" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M2.5 7h12M6 2v3M11 2v3M6.5 10.5l1.5 1.5 2.7-2.7" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Notificación semanal
        <?php if (isset($notifSemanal['cerrada'])): ?>
          <span class="estado-se<?= $notifSemanal['cerrada'] ? ' ok' : '' ?>" title="SE <?= $notifSemanal['semana'] ?>"><?= $notifSemanal['cerrada'] ? 'Cerrada' : 'Pendiente' ?></span>
        <?php elseif (!empty($notifSemanal['pendientes'])): ?>
          <span class="count pendientes mono" title="Establecimientos sin cerrar la SE <?= $notifSemanal['semana'] ?>"><?= $notifSemanal['pendientes'] ?></span>
        <?php endif; ?>
      </a>
      <a class="nav-item<?= $rutaActual === 'reportes' ? ' active' : '' ?>" href="/reportes">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="M3 14V7M6.5 14V4M10 14v-5M13.5 14V3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
        Reportes
      </a>
      <?php // Estadística de dengue (2026-12-24): también el registrador (su IPRESS) y el jefe de red (su red). ?>
      <a class="nav-item<?= $rutaActual === 'estadistica-dengue' ? ' active' : '' ?>" href="/estadistica-dengue" title="<?= e($puedeVerCatalogos ? 'Estadística diaria de dengue (vista de Estadística DIRSAPOL)' : ($esJefeRed ? 'Estadística de dengue de su red' : 'Estadística de dengue de su IPRESS')) ?>">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="M2.5 14.5h12M4.5 11.5l3-3.5 2.5 2 4-5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Estadística de dengue
      </a>

      <a class="nav-item<?= $rutaActual === 'ayuda' ? ' active' : '' ?>" href="<?= $esJefeRed ? '/ayuda/jefe-red' : ($puedeVerCatalogos ? '/ayuda/administrador' : '/ayuda') ?>">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none" aria-hidden="true"><circle cx="8.5" cy="8.5" r="6" stroke="currentColor" stroke-width="1.4"/><path d="M6.7 6.8a1.9 1.9 0 1 1 2.9 1.6c-.7.4-1.1.9-1.1 1.6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/><path d="M8.5 12.2h.01" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
        Ayuda
      </a>

      <?php if (!$esJefeRed): ?>
      <div class="nav-label" title="Infecciones asociadas a la atención de salud">IAAS</div>
      <?php if (!$iaasMenu['sin_hosp']): ?>
      <a class="nav-item<?= $enIaas('ronda') || $enIaas('servicios') ? ' active' : '' ?>" href="/iaas/ronda">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><rect x="2.5" y="2.5" width="12" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="m5.5 8.7 2 2 4-4.2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Ronda diaria
        <?php if ($iaasMenu['ronda'] > 0): ?><span class="count pendientes mono" title="Salas con dispositivos sin marcar hoy"><?= $iaasMenu['ronda'] ?></span><?php endif; ?>
      </a>
      <a class="nav-item<?= $enIaas('casos') ? ' active' : '' ?>" href="/iaas/casos">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="M4 2.5h6l3 3V14a.5.5 0 0 1-.5.5h-8.5A.5.5 0 0 1 3.5 14V3a.5.5 0 0 1 .5-.5Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><circle cx="8.5" cy="9.5" r="2.2" stroke="currentColor" stroke-width="1.3"/><path d="M8.5 6.3v1M8.5 11.7v1M5.3 9.5h1M10.7 9.5h1" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg>
        Casos IAAS
        <?php if ($iaasMenu['casos'] > 0): ?><span class="count pendientes mono" title="Fichas IAAS por completar"><?= $iaasMenu['casos'] ?></span><?php endif; ?>
      </a>
      <?php endif; ?>
      <a class="nav-item<?= $enIaas('exposicion') ? ' active' : '' ?>" href="/iaas/exposicion">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="m10.5 2.5 4 4M12.5 4.5 6 11l-2.5.5L4 9l6.5-6.5M3.5 13.5l1.5-1.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Exposición laboral
      </a>
      <a class="nav-item<?= $enIaas('indicadores') ? ' active' : '' ?>" href="/iaas/indicadores">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="M2.5 14.5h12M4.5 11.5l3-3.5 2.5 2 4-5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Indicadores
        <?php if ($iaasMenu['mes'] > 0): ?><span class="estado-se" title="Salas sin cerrar el mes anterior">Mes pendiente</span><?php endif; ?>
      </a>

      <?php endif; ?>

      <?php if ($puedeVerCatalogos): ?>
      <div class="nav-label">Catálogos</div>
      <a class="nav-item<?= $rutaActual === 'catalogos/establecimientos' || str_starts_with($rutaActual, 'catalogos/establecimientos/') || $rutaActual === 'catalogos/redes' || str_starts_with($rutaActual, 'catalogos/redes/') || $rutaActual === 'catalogos/servicios' ? ' active' : '' ?>" href="/catalogos/establecimientos">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="M8.5 2 3 5v9h11V5L8.5 2Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M7 14v-3h3v3" stroke="currentColor" stroke-width="1.4"/></svg>
        Establecimientos
      </a>
      <a class="nav-item<?= $rutaActual === 'catalogos/enfermedades' || str_starts_with($rutaActual, 'catalogos/enfermedades/') ? ' active' : '' ?>" href="/catalogos/enfermedades">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><circle cx="8.5" cy="8.5" r="6" stroke="currentColor" stroke-width="1.4"/><path d="M8.5 5.5v6M5.5 8.5h6" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        Enfermedades
      </a>
      <a class="nav-item<?= $rutaActual === 'catalogos/usuarios' || str_starts_with($rutaActual, 'catalogos/usuarios/') || $rutaActual === 'catalogos/grados' || str_starts_with($rutaActual, 'catalogos/grados/') || $rutaActual === 'catalogos/unidades' || str_starts_with($rutaActual, 'catalogos/unidades/') ? ' active' : '' ?>" href="/catalogos/usuarios">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><circle cx="8.5" cy="6" r="2.6" stroke="currentColor" stroke-width="1.4"/><path d="M3.5 14c0-2.6 2.2-4.2 5-4.2S13.5 11.4 13.5 14" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        Usuarios
      </a>
      <a class="nav-item<?= $rutaActual === 'catalogos/iaas' ? ' active' : '' ?>" href="/catalogos/iaas">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><circle cx="8.5" cy="8.5" r="2.2" stroke="currentColor" stroke-width="1.4"/><path d="M8.5 2v2M8.5 13v2M2 8.5h2M13 8.5h2M3.9 3.9l1.4 1.4M11.7 11.7l1.4 1.4M3.9 13.1l1.4-1.4M11.7 5.3l1.4-1.4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        Parámetros IAAS
      </a>
      <a class="nav-item<?= $rutaActual === 'sistema/errores' ? ' active' : '' ?>" href="/sistema/errores">
        <svg width="17" height="17" viewBox="0 0 17 17" fill="none"><path d="M8.5 2.5 15 14H2L8.5 2.5Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/><path d="M8.5 7v3M8.5 12h.01" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
        Errores
        <?php if ($erroresPendientes > 0): ?><span class="count pendientes mono" title="Errores sin resolver"><?= $erroresPendientes ?></span><?php endif; ?>
      </a>
      <?php endif; ?>
      <?php endif; ?>
    </nav>

    <div class="sidebar-foot">
      <a href="/perfil" title="Mi perfil" style="display:flex;align-items:center;gap:10px;min-width:0;color:inherit;text-decoration:none">
        <div class="avatar"><?= e(iniciales($usuarioActual['nombre'] ?? '')) ?></div>
        <div class="who"><?= e($usuarioActual['nombre'] ?? '') ?><small><?= e($rolesEtiqueta[$usuarioActual['rol'] ?? ''] ?? '') ?></small></div>
      </a>
      <a class="icon-btn" href="/perfil/contrasena" title="Cambiar contraseña" aria-label="Cambiar contraseña" style="margin-left:auto;flex-shrink:0;background:transparent;border-color:var(--sidebar-line);color:var(--sidebar-text)">
        <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><circle cx="5.5" cy="10.5" r="3" stroke="currentColor" stroke-width="1.3"/><path d="M7.7 8.3 13.5 2.5M11 5l2 2M9.5 6.5l1.5 1.5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
      </a>
      <form method="post" action="/logout" style="flex-shrink:0" data-envio-libre>
        <?= Csrf::campoOculto() ?>
        <button class="icon-btn" type="submit" title="Cerrar sesión" style="background:transparent;border-color:var(--sidebar-line);color:var(--sidebar-text)">
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M6 2.5H3.5a1 1 0 0 0-1 1v9a1 1 0 0 0 1 1H6" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><path d="M13 8H6.5M13 8l-2.5-2.3M13 8l-2.5 2.3" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </button>
      </form>
    </div>
  </aside>

  <!-- ============ MAIN ============ -->
  <div class="main">
    <header class="topbar">
      <button class="icon-btn menu-toggle" id="menuToggle" aria-label="Menú">
        <svg width="16" height="16" viewBox="0 0 16 16"><path d="M2 4h12M2 8h12M2 12h12" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
      </button>
      <?php // $crumbDetalle / $topbarContexto (2026-10-16): una vista puede
      // nombrar lo que muestra (la enfermedad en Nueva ficha) y traer una
      // barra compacta que reemplaza a la ruta al bajar (clase .compacto). ?>
      <div class="topbar-ranura">
        <div class="crumb"><b><?= htmlspecialchars($crumbActual) ?></b> · <?= htmlspecialchars($crumbDetalle ?? ($rutaActual === 'otros-diagnosticos' ? 'control del establecimiento' : 'vigilancia epidemiológica')) ?></div>
        <?= $topbarContexto ?? '' ?>
      </div>
      <div class="topbar-right">
        <?php if (($usuarioActual['rol'] ?? '') !== 'ADMIN' && !empty($usuarioActual['establecimiento_nombre'])): ?>
          <div class="se-badge" title="<?= e($usuarioActual['establecimiento_nombre']) ?>">
            <span class="se-dot"></span>
            <svg width="14" height="14" viewBox="0 0 14 14" style="margin-right:4px;vertical-align:-2px"><path d="M7 1.5 2 4v7h10V4L7 1.5Z" stroke="currentColor" stroke-width="1.2" fill="none"/></svg>
            <?= e(mb_strlen($usuarioActual['establecimiento_nombre']) > 28 ? mb_substr($usuarioActual['establecimiento_nombre'], 0, 27) . '…' : $usuarioActual['establecimiento_nombre']) ?>
          </div>
        <?php endif; ?>
        <?php if ($esJefeRed && !empty($usuarioActual['red_nombre'])): ?>
          <div class="se-badge" title="Tu red"><span class="se-dot"></span><?= e($usuarioActual['red_nombre']) ?></div>
        <?php endif; ?>
        <div class="se-badge" title="Semana epidemiológica de hoy"><span class="se-dot"></span> Semana actual <b class="mono">SE&nbsp;<?= $semanaEpi ?></b> · <?= $anioEpi ?></div>
        <button class="icon-btn" id="themeToggle" aria-label="Cambiar tema" title="Cambiar tema">
          <svg class="ic-moon" width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M14 10.5a6.5 6.5 0 0 1-8.5-8.5A7 7 0 1 0 14 10.5Z" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
          <svg class="ic-sun" width="16" height="16" viewBox="0 0 16 16" fill="none" style="display:none"><circle cx="8" cy="8" r="3.5" stroke="currentColor" stroke-width="1.4"/><path d="M8 2V1M8 15v-1M2 8H1M15 8h-1M4 4l-.5-.5M12.5 12.5l-.5-.5M4 12l-.5.5M12.5 3.5l-.5.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
        </button>
        <button class="icon-btn" aria-label="Alertas" disabled title="Disponible en una próxima fase">
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M4 6.5a4 4 0 0 1 8 0c0 3.5 1.2 4.5 1.2 4.5H2.8S4 10 4 6.5Z" stroke="currentColor" stroke-width="1.3"/><path d="M6.5 13a1.5 1.5 0 0 0 3 0" stroke="currentColor" stroke-width="1.3"/></svg>
        </button>
      </div>
    </header>

    <main class="view<?= !empty($vistaAncha) ? ' view-ancha' : '' ?>">
      <?= $contenido ?>
    </main>

  </div>
</div>

<div class="toast" id="toast"></div>

<script src="<?= e(asset('/js/shell.js')) ?>"></script>
<script src="<?= e(asset('/js/selector-busqueda.js')) ?>"></script>
<script src="<?= e(asset('/js/ubigeo.js')) ?>"></script>
<script src="<?= e(asset('/js/filtro-tabla.js')) ?>"></script>
<script src="<?= e(asset('/js/filas-dinamicas.js')) ?>"></script>
<script src="<?= e(asset('/js/ficha.js')) ?>"></script>
</body>
</html>
