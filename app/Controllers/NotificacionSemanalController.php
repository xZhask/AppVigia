<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Flash;
use App\Core\MailService;
use App\Models\Enfermedad;
use App\Models\Establecimiento;
use App\Models\FebrilesSinCasos;
use App\Models\NotificacionSemanal;
use App\Models\RedSalud;
use DateTimeImmutable;

/**
 * Notificación semanal (2026-10-17). El REGISTRADOR cierra cada SE de su
 * establecimiento, tenga casos o no (las enfermedades sin fichas quedan
 * notificadas sin casos); el ADMIN sigue el cumplimiento nacional, recuerda
 * a los pendientes y reabre semanas con motivo. Ver NotificacionSemanal.
 */
class NotificacionSemanalController extends Controller
{
    /** Semanas del historial del registrador y de la mini-serie del ADMIN. */
    private const SEMANAS_HISTORIAL = 12;

    public function index(): void
    {
        $usuario = Auth::usuario();
        $ahora = new DateTimeImmutable();
        $actual = semanaEpidemiologica($ahora->format('Y-m-d'));
        [$anio, $semana] = $this->semanaPedida($_GET, $actual);
        $historial = $this->semanasHasta($actual, self::SEMANAS_HISTORIAL);
        $datos = [
            'tituloVista' => 'Notificación semanal',
            'rutaActual'  => 'notificacion-semanal',
            'vistaAncha'  => true,
            'anio'        => $anio,
            'semana'      => $semana,
            'actual'      => $actual,
            'enCurso'     => [$anio, $semana] === [$actual['anio'], $actual['semana']],
            'plazo'       => NotificacionSemanal::plazo($anio, $semana),
            'ahora'       => $ahora,
            'primeraSe'   => $historial[0],
        ];

        if ($usuario['rol'] === 'REGISTRADOR') {
            $this->vistaRegistrador($usuario, $datos, $historial);
        } else {
            $this->vistaAdmin($datos);
        }
    }

    private function vistaRegistrador(array $usuario, array $datos, array $historial): void
    {
        $establecimientoId = (int) $usuario['establecimiento_id'];
        $establecimiento = $this->establecimientoConRed($establecimientoId);
        ['anio' => $anio, 'semana' => $semana] = $datos;
        $cierre = NotificacionSemanal::deSemana($establecimientoId, $anio, $semana);
        $fichas = NotificacionSemanal::fichasPorEnfermedad($establecimientoId, $anio, $semana);
        $resumen = NotificacionSemanal::fichasDeSemana($anio, $semana, $establecimientoId)[$establecimientoId] ?? ['fichas' => 0, 'tardias' => 0];

        $cierres = NotificacionSemanal::delRango($establecimientoId, [$historial[0]['anio'], $historial[0]['semana']], [end($historial)['anio'], end($historial)['semana']]);
        $semanas = [];
        foreach ($historial as $s) {
            $semanas[] = $s + ['estado' => NotificacionSemanal::estado($cierres[$establecimientoId . '|' . $s['anio'] . '-' . $s['semana']] ?? null, $s['anio'], $s['semana'], $datos['ahora'])];
        }

        $this->vista('notificacion/registrador', $datos + [
            'establecimiento' => $establecimiento,
            'cierre'          => $cierre,
            'conservaATiempo' => NotificacionSemanal::conservaATiempo($cierre),
            'estado'          => NotificacionSemanal::estado($cierre, $anio, $semana, $datos['ahora']),
            // Las de notificación mensual (B24) no se cierran por semana: solo
            // aparecen si tienen fichas en esta SE.
            'enfermedades'    => array_values(array_filter(Enfermedad::activas(), fn($en) => $en['tipo_notif'] !== 'MENSUAL' || !empty($fichas[$en['id']]))),
            'fichas'          => $fichas,
            'tardias'         => $resumen['tardias'],
            'historial'       => $semanas,
            // Registro de febriles: desde FebrilesSinCasos::OBLIGATORIA_DESDE
            // (2026-11-11) un día sin febriles, negativa ni "sin atención"
            // impide cerrar; los días anteriores solo avisan.
            'diasFebrilesBloquean' => $bloquean = FebrilesSinCasos::pendientesParaCierre($establecimientoId, $anio, $semana),
            'diasFebrilesPendientes' => array_values(array_diff(array_keys(array_filter(
                FebrilesSinCasos::estadoDias($establecimientoId, inicioSemanaEpidemiologica($anio, $semana)->format('Y-m-d'), inicioSemanaEpidemiologica($anio, $semana)->modify('+6 days')->format('Y-m-d')),
                fn($d) => $d['estado'] === 'PEND'
            )), $bloquean)),
            // EDAs e IRAs: lo que falta reportar solo avisa. Por semana desde
            // EdaIraDiario::SEMANAL_DESDE (2026-12-21); antes, por día si ya
            // cargó alguno.
            'edaIraSemana' => $edaIraSemanal = \App\Models\EdaIraDiario::esSemanalPara($establecimientoId, $anio, $semana) ? \App\Models\EdaIraDiario::semana($establecimientoId, $anio, $semana)['estado'] : null,
            'diasEdaIraPendientes' => $edaIraSemanal !== null ? [] : array_keys(array_filter(
                \App\Models\EdaIraDiario::estadoDias($establecimientoId, inicioSemanaEpidemiologica($anio, $semana)->format('Y-m-d'), inicioSemanaEpidemiologica($anio, $semana)->modify('+6 days')->format('Y-m-d')),
                fn($d) => $d['estado'] === 'PEND'
            )),
        ]);
    }

    private function vistaAdmin(array $datos): void
    {
        ['anio' => $anio, 'semana' => $semana, 'ahora' => $ahora] = $datos;
        $texto = fn(string $clave): string => is_string($_GET[$clave] ?? null) ? trim($_GET[$clave]) : '';
        $redDelJefe = \App\Models\Caso::redDelJefe(Auth::usuario());
        $redId = $redDelJefe ?? (ctype_digit($texto('red')) ? (int) $texto('red') : null);
        $filtroEstado = in_array($texto('estado'), ['T', 'L', 'P'], true) ? $texto('estado') : '';
        $busqueda = $texto('q');

        // Mini-serie: las 11 SE anteriores a la elegida.
        $previas = array_slice($this->semanasHasta(['anio' => $anio, 'semana' => $semana], self::SEMANAS_HISTORIAL), 0, -1);
        $cierres = NotificacionSemanal::delRango(null, [$previas[0]['anio'], $previas[0]['semana']], [$anio, $semana]);
        $fichas = NotificacionSemanal::fichasDeSemana($anio, $semana);
        $registradores = NotificacionSemanal::registradores();

        $filas = [];
        $conteo = ['T' => 0, 'L' => 0, 'P' => 0];
        foreach (NotificacionSemanal::establecimientos($redId) as $establecimiento) {
            $id = (int) $establecimiento['id'];
            $cierre = $cierres[$id . '|' . $anio . '-' . $semana] ?? null;
            $estado = NotificacionSemanal::estado($cierre, $anio, $semana, $ahora);
            $conteo[$estado === 'X' ? 'P' : $estado]++;
            $filas[] = $establecimiento + [
                'estado'        => $estado,
                'cierre'        => $cierre && $cierre['anulada_en'] === null ? $cierre : null,
                'reabierta'     => $cierre && $cierre['anulada_en'] !== null ? $cierre : null,
                'solicitud'     => $cierre && $cierre['anulada_en'] === null && $cierre['reapertura_solicitada_en'] !== null,
                'fichas'        => $fichas[$id]['fichas'] ?? 0,
                'tardias'       => $fichas[$id]['tardias'] ?? 0,
                'registradores' => array_column($registradores[$id] ?? [], 'nombre'),
                'serie'         => array_map(fn($s) => $s + ['estado' => NotificacionSemanal::estado($cierres[$id . '|' . $s['anio'] . '-' . $s['semana']] ?? null, $s['anio'], $s['semana'], $ahora)], $previas),
            ];
        }
        $total = count($filas);
        $visibles = array_values(array_filter($filas, function (array $fila) use ($filtroEstado, $busqueda): bool {
            if ($filtroEstado !== '' && ($fila['estado'] === 'X' ? 'P' : $fila['estado']) !== $filtroEstado) {
                return false;
            }
            return $busqueda === '' || mb_stripos($fila['nombre'], $busqueda) !== false || mb_stripos((string) $fila['red_nombre'], $busqueda) !== false;
        }));
        // Lo que hay que atender, arriba: solicitudes, pendientes, tardías, a tiempo.
        $orden = ['X' => 1, 'P' => 1, 'L' => 2, 'T' => 3];
        usort($visibles, fn($a, $b) => [$a['solicitud'] ? 0 : $orden[$a['estado']], $a['nombre']] <=> [$b['solicitud'] ? 0 : $orden[$b['estado']], $b['nombre']]);

        $this->vista('notificacion/admin', $datos + [
            'filas'        => $visibles,
            'total'        => $total,
            'conteo'       => $conteo,
            'previas'      => $previas,
            'redes'        => $redDelJefe === null ? RedSalud::ordenadas() : [],
            'redId'        => $redId,
            'filtroEstado' => $filtroEstado,
            'busqueda'     => $busqueda,
            'solicitudes'  => count(array_filter($filas, fn($f) => $f['solicitud'])),
        ]);
    }

    /** POST: el registrador cierra una SE de su establecimiento. */
    public function cerrar(): void
    {
        $usuario = Auth::usuario();
        [$anio, $semana, $volver] = $this->entradaPost();
        Auth::exigirRol('REGISTRADOR');
        $establecimientoId = (int) $usuario['establecimiento_id'];
        $plazo = NotificacionSemanal::plazo($anio, $semana);
        $motivo = trim((string) ($_POST['motivo_tardio'] ?? ''));
        $cierre = NotificacionSemanal::deSemana($establecimientoId, $anio, $semana);
        $tardia = new DateTimeImmutable() > $plazo && !NotificacionSemanal::conservaATiempo($cierre);

        if ($cierre && $cierre['anulada_en'] === null) {
            Flash::set("La SE $semana ya estaba cerrada.");
        } elseif ($faltan = FebrilesSinCasos::pendientesParaCierre($establecimientoId, $anio, $semana)) {
            Flash::set('Registro de febriles: falta notificar ' . count($faltan) . ' día' . (count($faltan) === 1 ? '' : 's') . ' de la SE ' . $semana
                . ' (' . implode(', ', array_map(fn($f) => date('d/m', strtotime($f)), $faltan)) . '). Registra sus febriles o notifícalos sin febriles antes de cerrar.');
        } elseif (($_POST['confirmo'] ?? '') !== '1') {
            Flash::set('Marca la confirmación de que no hay más casos por notificar.');
        } elseif ($tardia && $motivo === '') {
            Flash::set('El plazo venció: indica el motivo del cierre tardío.');
        } else {
            NotificacionSemanal::cerrar($establecimientoId, $anio, $semana, (int) $usuario['id'], $tardia, $tardia ? mb_substr($motivo, 0, 255) : null);
            Flash::set("SE $semana cerrada" . ($tardia ? ' fuera de plazo.' : '.'));
        }
        header('Location: ' . $volver);
        exit;
    }

    /** POST: el registrador pide reabrir una SE cerrada; avisa a los ADMIN por correo si está configurado. */
    public function solicitarReapertura(): void
    {
        $usuario = Auth::usuario();
        [$anio, $semana, $volver] = $this->entradaPost();
        Auth::exigirRol('REGISTRADOR');
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        $establecimientoId = (int) $usuario['establecimiento_id'];

        if ($motivo === '') {
            Flash::set('Indica el motivo de la solicitud.');
        } elseif (!NotificacionSemanal::solicitarReapertura($establecimientoId, $anio, $semana, (int) $usuario['id'], mb_substr($motivo, 0, 255))) {
            Flash::set("La SE $semana no está cerrada: no hace falta reabrirla.");
        } else {
            $establecimiento = Establecimiento::buscar($establecimientoId);
            $admins = Database::conexion()->query("SELECT email FROM usuario WHERE rol = 'ADMIN' AND activo = 1")->fetchAll();
            foreach ($admins as $admin) {
                MailService::enviar($admin['email'], "VIGÍA SPNP: solicitud de reapertura de la SE $semana",
                    "{$usuario['nombre']} (" . ($establecimiento['nombre'] ?? '') . ") solicita reabrir la SE $semana · $anio.\n\nMotivo: $motivo\n\nRevísala en Notificación semanal.");
            }
            Flash::set('Solicitud enviada. La semana sigue cerrada hasta que un administrador la reabra.');
        }
        header('Location: ' . $volver);
        exit;
    }

    /** POST (ADMIN): reabre la SE de un establecimiento, con motivo. */
    public function reabrir(): void
    {
        $usuario = Auth::usuario();
        [$anio, $semana, $volver] = $this->entradaPost();
        Auth::exigirRol('ADMIN');
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        $establecimiento = Establecimiento::buscar((int) ($_POST['establecimiento_id'] ?? 0));

        if (!$establecimiento) {
            Flash::set('Establecimiento no válido.');
        } elseif ($motivo === '') {
            Flash::set('Indica el motivo de la reapertura.');
        } elseif (!NotificacionSemanal::reabrir((int) $establecimiento['id'], $anio, $semana, (int) $usuario['id'], mb_substr($motivo, 0, 255))) {
            Flash::set('Esa semana no estaba cerrada.');
        } else {
            Flash::set('SE ' . $semana . ' de ' . nombreEnOracion($establecimiento['nombre']) . ' reabierta.');
        }
        header('Location: ' . $volver);
        exit;
    }

    /**
     * POST (ADMIN): recordatorio por correo a los registradores de un
     * establecimiento, o de todos los que no cerraron la SE.
     */
    public function recordar(): void
    {
        [$anio, $semana, $volver] = $this->entradaPost();
        Auth::exigirRol('ADMIN', 'JEFE_RED');
        $soloId = (int) ($_POST['establecimiento_id'] ?? 0);
        $cierres = NotificacionSemanal::delRango($soloId ?: null, [$anio, $semana], [$anio, $semana]);
        $registradores = NotificacionSemanal::registradores();
        $plazo = NotificacionSemanal::plazo($anio, $semana);

        $establecimientos = 0;
        $sinCorreo = 0;
        $enviados = 0;
        // El jefe de red solo recorre su red: otro establecimiento_id no encuentra nada.
        foreach (NotificacionSemanal::establecimientos(\App\Models\Caso::redDelJefe(Auth::usuario())) as $establecimiento) {
            $id = (int) $establecimiento['id'];
            if (($soloId && $id !== $soloId) || in_array(NotificacionSemanal::estado($cierres[$id . '|' . $anio . '-' . $semana] ?? null, $anio, $semana), ['T', 'L'], true)) {
                continue;
            }
            $establecimientos++;
            // Destinatarios (2026-11-09): el correo de la IPRESS (puede ser
            // compartido) y el de cada registrador activo, sin repetir.
            $destinos = [];
            if (!empty($establecimiento['correo'])) {
                $destinos[mb_strtolower($establecimiento['correo'])] = 'equipo de ' . nombreEnOracion($establecimiento['nombre']);
            }
            foreach ($registradores[$id] ?? [] as $registrador) {
                if (!empty($registrador['email']) && !isset($destinos[mb_strtolower($registrador['email'])])) {
                    $destinos[mb_strtolower($registrador['email'])] = $registrador['nombre'];
                }
            }
            if (!$destinos) {
                $sinCorreo++;
                continue;
            }
            foreach ($destinos as $correo => $nombre) {
                $enviados += MailService::enviar($correo, "VIGÍA SPNP: falta cerrar la SE $semana",
                    "Hola, {$nombre}:\n\n" . nombreEnOracion($establecimiento['nombre']) . " todavía no cerró la SE $semana · $anio"
                    . ' (plazo: ' . $plazo->format('d/m/Y H:i') . ").\n\nCerrar la semana es obligatorio aunque no haya casos: entra a VIGÍA SPNP, Notificación semanal.") ? 1 : 0;
            }
        }

        if ($establecimientos === 0) {
            Flash::set('No hay establecimientos pendientes en esa semana.');
        } elseif ($enviados === 0) {
            Flash::set('No se envió ningún recordatorio: ' . ($sinCorreo === $establecimientos ? 'los establecimientos pendientes no tienen correo de la IPRESS ni registradores con correo.' : 'el correo no está configurado (config: mail.desde).'));
        } else {
            Flash::set("Recordatorio enviado a $enviados correo" . ($enviados === 1 ? '' : 's') . ($sinCorreo ? " · $sinCorreo establecimiento(s) sin correo de la IPRESS ni registradores con correo." : '.'));
        }
        header('Location: ' . $volver);
        exit;
    }

    /**
     * Cumplimiento del registro de febriles (2026-11-11), ADMIN y JEFE_RED
     * (solo su red): una fila por IPRESS y una columna por día de la SE, con
     * el estado de FebrilesSinCasos::estadoVarios().
     */
    public function febriles(): void
    {
        Auth::exigirRol('ADMIN', 'JEFE_RED');
        $this->vista('notificacion/febriles', $this->datosFebriles($_GET) + [
            'tituloVista' => 'Cumplimiento de febriles',
            'rutaActual'  => 'notificacion-semanal',
            'vistaAncha'  => true,
        ]);
    }

    public function exportarFebriles(): void
    {
        Auth::exigirRol('ADMIN', 'JEFE_RED');
        $datos = $this->datosFebriles($_GET);
        $nombresDia = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
        $columnas = [['titulo' => 'Macrorregión / red', 'anchoMax' => 24], ['titulo' => 'Establecimiento', 'anchoMax' => 40], ['titulo' => 'Categoría', 'tipo' => 'centro']];
        foreach ($datos['dias'] as $d) {
            $columnas[] = ['titulo' => $nombresDia[(int) date('w', strtotime($d))] . ' ' . date('d/m', strtotime($d)), 'grupo' => 'Día', 'tipo' => 'centro', 'ancho' => 14];
        }
        $columnas[] = ['titulo' => 'Pendientes', 'tipo' => 'entero'];
        $columnas[] = ['titulo' => 'Fuera de plazo', 'tipo' => 'entero'];
        $filas = [];
        foreach ($datos['filas'] as $fila) {
            $celdas = [];
            foreach ($datos['dias'] as $d) {
                $e = $fila['dias'][$d];
                $celdas[] = match ($e['estado']) {
                    'CON'   => $e['febriles'] . ' febril' . ($e['febriles'] === 1 ? '' : 'es'),
                    'SIN'   => 'Sin febriles' . ($e['tardia'] ? ' (tarde)' : ''),
                    'ATN'   => 'Sin atención' . ($e['auto'] ? ' (' . mb_strtolower($e['auto']) . ')' : '') . ($e['tardia'] ? ' (tarde)' : ''),
                    'PEND'  => 'PENDIENTE',
                    default => '',
                };
            }
            $filas[] = array_merge([$fila['red_nombre'] ?? '', nombreEnOracion($fila['nombre']), $fila['categoria'] ?? ''], $celdas, [$fila['pendientes'], $fila['tardias']]);
        }
        $inicio = inicioSemanaEpidemiologica($datos['anio'], $datos['semana']);
        (new \App\Core\LibroXlsx('Cumplimiento del registro de febriles', (string) (Auth::usuario()['nombre'] ?? '')))
            ->titulo('CUMPLIMIENTO DEL REGISTRO DIARIO DE FEBRILES')
            ->datos([
                'Semana' => 'SE ' . $datos['semana'] . ' - ' . $datos['anio'] . ' (del ' . $inicio->format('d/m') . ' al ' . $inicio->modify('+6 days')->format('d/m/Y') . ')',
                'Macrorregión / red' => $datos['redNombre'] ?? 'Todas',
                'IPRESS al día' => $datos['conteo']['D'] . ' de ' . $datos['total'],
            ], 3)
            ->nota('Nivel I: domingos y feriados nacionales figuran sin atención sin notificarse. Plazo de cada día: hasta el día siguiente.')
            ->tabla($columnas, $filas, ['congelar' => true, 'filtro' => true, 'vacio' => 'Sin establecimientos con este filtro'])
            ->descargar('cumplimiento_febriles_' . $datos['anio'] . '_SE' . str_pad((string) $datos['semana'], 2, '0', STR_PAD_LEFT));
        exit;
    }

    /** Filas del cuadro de febriles para ?anio=&semana=&red=&estado=&q= (la SE en curso si no viene). */
    private function datosFebriles(array $get): array
    {
        $actual = semanaEpidemiologica(date('Y-m-d'));
        [$anio, $semana] = isset($get['semana']) ? $this->semanaPedida($get, $actual) : [$actual['anio'], $actual['semana']];
        $texto = fn(string $clave): string => is_string($get[$clave] ?? null) ? trim($get[$clave]) : '';
        $redDelJefe = \App\Models\Caso::redDelJefe(Auth::usuario());
        $redId = $redDelJefe ?? (ctype_digit($texto('red')) ? (int) $texto('red') : null);
        $filtroEstado = in_array($texto('estado'), ['D', 'P'], true) ? $texto('estado') : '';
        $busqueda = $texto('q');

        $inicio = inicioSemanaEpidemiologica($anio, $semana);
        $dias = [];
        for ($i = 0; $i < 7; $i++) {
            $dias[] = $inicio->modify("+$i days")->format('Y-m-d');
        }
        $establecimientos = NotificacionSemanal::establecimientos($redId);
        $categorias = $establecimientos ? Database::conexion()->query('SELECT id, categoria FROM establecimiento WHERE id IN (' . implode(',', array_map(fn($e) => (int) $e['id'], $establecimientos)) . ')')->fetchAll(\PDO::FETCH_KEY_PAIR) : [];
        $estados = FebrilesSinCasos::estadoVarios(array_column($establecimientos, 'id'), $dias[0], $dias[6]);

        $filas = [];
        $conteo = ['D' => 0, 'P' => 0, 'dias' => 0, 'tardias' => 0];
        foreach ($establecimientos as $establecimiento) {
            $id = (int) $establecimiento['id'];
            $deEste = $estados[$id] ?? [];
            $pendientes = count(array_filter($deEste, fn($e) => $e['estado'] === 'PEND'));
            $tardias = count(array_filter($deEste, fn($e) => $e['tardia']));
            $conteo[$pendientes ? 'P' : 'D']++;
            $conteo['dias'] += $pendientes;
            $conteo['tardias'] += $tardias;
            $filas[] = $establecimiento + ['categoria' => $categorias[$id] ?? null, 'dias' => $deEste, 'pendientes' => $pendientes, 'tardias' => $tardias];
        }
        $total = count($filas);
        $visibles = array_values(array_filter($filas, function (array $fila) use ($filtroEstado, $busqueda): bool {
            if ($filtroEstado !== '' && ($fila['pendientes'] ? 'P' : 'D') !== $filtroEstado) {
                return false;
            }
            return $busqueda === '' || mb_stripos($fila['nombre'], $busqueda) !== false || mb_stripos((string) $fila['red_nombre'], $busqueda) !== false;
        }));
        // Las que deben días, arriba.
        usort($visibles, fn($a, $b) => [-$a['pendientes'], $a['nombre']] <=> [-$b['pendientes'], $b['nombre']]);
        $todasRedes = RedSalud::ordenadas();
        $redes = $redDelJefe === null ? $todasRedes : [];
        $redNombre = $redId !== null ? (array_column($todasRedes, 'nombre', 'id')[$redId] ?? null) : null;

        return [
            'anio' => $anio, 'semana' => $semana, 'actual' => $actual, 'dias' => $dias,
            'filas' => $visibles, 'total' => $total, 'conteo' => $conteo,
            'redes' => $redes, 'redId' => $redId, 'redNombre' => $redNombre,
            'filtroEstado' => $filtroEstado, 'busqueda' => $busqueda,
            'esJefeRed' => $redDelJefe !== null,
        ];
    }

    /** CSRF, SE válida y no futura, y la URL de vuelta (siempre esta pantalla). */
    private function entradaPost(): array
    {
        $anio = (int) ($_POST['anio'] ?? 0);
        $semana = (int) ($_POST['semana'] ?? 0);
        $volver = '/notificacion-semanal';
        if (is_string($_POST['volver'] ?? null) && str_starts_with($_POST['volver'], '?')) {
            $volver .= $_POST['volver'];
        }
        $actual = semanaEpidemiologica(date('Y-m-d'));
        $error = null;
        if (!Csrf::valido($_POST['csrf_token'] ?? null)) {
            $error = 'La sesión del formulario expiró. Vuelve a intentarlo.';
        } elseif ($anio < 2000 || $semana < 1 || $semana > semanasEpidemiologicasDelAnio($anio)) {
            $error = 'Semana no válida.';
        } elseif ([$anio, $semana] > [$actual['anio'], $actual['semana']]) {
            $error = 'Esa semana todavía no empieza.';
        }
        if ($error !== null) {
            Flash::set($error);
            header('Location: ' . $volver);
            exit;
        }

        return [$anio, $semana, $volver];
    }

    /** SE de ?anio=&semana= (no futura); si no viene, la que toca cerrar. */
    private function semanaPedida(array $get, array $actual): array
    {
        $anio = (int) ($get['anio'] ?? 0);
        $semana = (int) ($get['semana'] ?? 0);
        if ($anio < 2000 || $semana < 1 || $semana > semanasEpidemiologicasDelAnio(max(2000, $anio)) || [$anio, $semana] > [$actual['anio'], $actual['semana']]) {
            $objetivo = NotificacionSemanal::semanaObjetivo();
            return [$objetivo['anio'], $objetivo['semana']];
        }

        return [$anio, $semana];
    }

    /** Las $n SE que terminan en $hasta (incluida). */
    private function semanasHasta(array $hasta, int $n): array
    {
        $desde = semanaEpidemiologica(inicioSemanaEpidemiologica($hasta['anio'], $hasta['semana'])->modify('-' . (7 * ($n - 1)) . ' days')->format('Y-m-d'));

        return semanasEnRango($desde['anio'], $desde['semana'], $hasta['anio'], $hasta['semana']);
    }

    private function establecimientoConRed(int $id): array
    {
        $consulta = Database::conexion()->prepare('SELECT es.*, r.nombre AS red_nombre FROM establecimiento es LEFT JOIN red_salud r ON r.id = es.red_id WHERE es.id = :id');
        $consulta->execute(['id' => $id]);

        return $consulta->fetch() ?: ['id' => $id, 'nombre' => '', 'red_nombre' => null];
    }
}
