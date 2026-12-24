<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Caso;
use App\Models\DengueSinCasos;
use App\Models\EstadisticaDengue;
use App\Models\NotificacionSemanal;
use App\Models\RedSalud;
use App\Models\Tablero;

/**
 * Panel de vigilancia (rediseño 2026-10-17): un periodo global por SE para
 * todas las tarjetas, tabla de enfermedades con mini-curvas, curva de UNA
 * enfermedad con su corredor endémico, mapa de cumplimiento de notificación
 * (con la notificación semanal negativa), clasificación, oportunidad e
 * inmediatas recientes. Todo dentro del alcance del usuario.
 */
class PanelController extends Controller
{
    /** Columnas máximas del mapa de cumplimiento (el año completo no cabe legible). */
    private const SEMANAS_MAX_MAPA = 26;
    /** Filas visibles del mapa antes de "Ver los demás". */
    private const FILAS_MAPA = 12;

    public function index(): void
    {
        $usuario = Auth::usuario();
        // Estadística DIRSAPOL (2026-12-19) no tiene Panel: entra a su pantalla.
        if ($usuario['rol'] === 'ESTADISTICA') {
            header('Location: /estadistica-dengue');
            exit;
        }
        // Recuadro «Dengue» del registrador: hoy y ayer, con el botón «sin casos».
        $recuadroDengue = $usuario['rol'] === 'REGISTRADOR' && $usuario['establecimiento_id']
            ? DengueSinCasos::recuadro((int) $usuario['establecimiento_id']) : null;
        // Pacientes de dengue internados hace más de 10 días sin alta (2026-12-23).
        $internadosSinAlta = $recuadroDengue !== null ? EstadisticaDengue::internadosSinAlta((int) $usuario['establecimiento_id']) : [];
        // Fichas de dengue en probable hace más de 14 días (2026-12-24): confirmar o descartar.
        $probablesSinCerrar = $recuadroDengue !== null ? EstadisticaDengue::probablesSinCerrar((int) $usuario['establecimiento_id']) : [];
        if (Caso::contarTodos() === 0) {
            $this->vista('panel/index', ['tituloVista' => 'Panel de vigilancia', 'rutaActual' => '', 'totalFichas' => 0, 'recuadroDengue' => $recuadroDengue, 'internadosSinAlta' => $internadosSinAlta, 'probablesSinCerrar' => $probablesSinCerrar]);
            return;
        }

        $periodo = Tablero::periodo(is_string($_GET['periodo'] ?? null) ? $_GET['periodo'] : '4');
        // Badges (2026-12-17): fichas, registro PNP y febriles, combinables.
        $categorias = Caso::leerCategorias($_GET['cat'] ?? null);
        $actual = $periodo['actual'];
        $config = require __DIR__ . '/../../config/config.php';
        $minimoAnios = (int) ($config['reportes']['anios_minimos_corredor'] ?? 2);

        // Semanas de las series: desde lo más antiguo entre la SE 1 del año,
        // las últimas 12 SE (mini-curvas) y el inicio del periodo.
        $hace11 = semanaEpidemiologica(date('Y-m-d', strtotime('-77 days')));
        $inicios = [[$actual['anio'], 1], [$hace11['anio'], $hace11['semana']], $periodo['desde']];
        usort($inicios, fn($a, $b) => $a <=> $b);
        $desdeSeries = $inicios[0];
        $semanasSeries = semanasEnRango($desdeSeries[0], $desdeSeries[1], $actual['anio'], $actual['semana']);
        $series = Tablero::seriesPorEnfermedad($usuario, $desdeSeries, $periodo['hasta'], $categorias);

        $clavesPeriodo = array_map(fn($s) => $s['anio'] . '-' . $s['semana'], $periodo['semanas']);
        $claves12 = array_slice(array_map(fn($s) => $s['anio'] . '-' . $s['semana'], $semanasSeries), -12);
        $enfermedades = [];
        foreach ($series as $id => $serie) {
            $id = (string) $id; // "1" o "1:A97.1" (Tablero::seriesPorEnfermedad)
            $corredor = Tablero::corredor($serie['historia'], $minimoAnios);
            $enPeriodo = 0;
            $sobre = 0;
            foreach ($periodo['semanas'] as $semana) {
                $n = $serie['serie'][$semana['anio'] . '-' . $semana['semana']] ?? 0;
                $enPeriodo += $n;
                if ($corredor && $n > 0 && $n > $corredor[$semana['semana']]['q3']) {
                    $sobre++;
                }
            }
            $anio = 0;
            foreach ($serie['serie'] as $clave => $n) {
                if (str_starts_with($clave, $actual['anio'] . '-')) {
                    $anio += $n;
                }
            }
            // Fila agrupada (2026-12-22): sus códigos bajo el nombre y, si
            // tiene forma grave, cuántos graves en el periodo (en rojo).
            $desglose = isset($serie['codigos']) ? self::desglose($serie, $clavesPeriodo, $actual['anio']) : [];
            $graves = array_filter($desglose, fn($d) => $d['grave']);
            $enfermedades[] = [
                'id'        => $id,
                'nombre'    => $serie['enfermedad']['nombre'],
                'cie10'     => $desglose
                    ? implode(' · ', array_filter([self::resumenCodigos($desglose), $serie['enfermedad']['cie10']]))
                    : $serie['enfermedad']['cie10'],
                'graves'    => array_sum(array_column($graves, 'periodo')),
                'ficha'     => $serie['enfermedad']['ficha'] ?? null,
                'inmediata' => $serie['enfermedad']['tipo_notif'] === 'INMEDIATA' || array_sum(array_column($graves, 'anio')) > 0,
                'mini'      => array_map(fn($c) => ['clave' => $c, 'n' => $serie['serie'][$c] ?? 0,
                    'sobre' => $corredor && ($serie['serie'][$c] ?? 0) > $corredor[(int) explode('-', $c)[1]]['q3']], $claves12),
                'periodo'   => $enPeriodo,
                'anio'      => $anio,
                'situacion' => $corredor === null ? 'sin_historia' : ($sobre ? 'sobre' : 'esperado'),
            ];
        }
        // Lo activo arriba: casos del periodo, luego del año, luego el nombre.
        usort($enfermedades, fn($a, $b) => [-$a['periodo'], -$a['anio'], $a['nombre']] <=> [-$b['periodo'], -$b['anio'], $b['nombre']]);

        // Un enlace viejo (?enfermedad=1) a una ficha que ahora se separa por
        // diagnóstico abre su primer diagnóstico.
        $idElegida = is_string($_GET['enfermedad'] ?? null) ? $_GET['enfermedad'] : '';
        // Un enlace a un código ya agrupado ("35:J06.9", "1:A97.1", antes
        // del 2026-12-22) abre la fila de su grupo ("35:V112", "1:Dengue").
        if (!isset($series[$idElegida]) && preg_match('/^(\d+):([A-Z]\d.*)$/', $idElegida, $m)) {
            foreach ([true, false] as $esRegistro) {
                $grupo = Tablero::claveGrupo($m[2], $esRegistro);
                if ($grupo !== null && isset($series[$m[1] . ':' . $grupo])) {
                    $idElegida = $m[1] . ':' . $grupo;
                    break;
                }
            }
        }
        if (!isset($series[$idElegida])) {
            $mismaFicha = array_values(array_filter(array_keys($series), fn($clave) => $idElegida !== '' && str_starts_with((string) $clave, $idElegida . ':')));
            $idElegida = $mismaFicha ? (string) $mismaFicha[0] : ($enfermedades[0]['id'] ?? null);
        }
        $curva = $idElegida !== null ? $this->curva($series[$idElegida], $semanasSeries, $periodo, $actual, $minimoAnios) : null;

        // Mapa de cumplimiento: las semanas del periodo (al menos 8, a lo más 26).
        $semanasMapa = array_slice($semanasSeries, -max(8, min(self::SEMANAS_MAX_MAPA, $periodo['n'])));
        $redId = Caso::redDelJefe($usuario)
            ?? ($usuario['rol'] !== 'REGISTRADOR' && ctype_digit((string) ($_GET['red'] ?? '')) ? (int) $_GET['red'] : null);
        $cumplimiento = Tablero::cumplimiento($usuario, $semanasMapa, $redId);
        // Cuántos ya cerraron la SE que toca cerrar (la anterior hasta su plazo).
        $objetivo = NotificacionSemanal::semanaObjetivo();
        $notificaronActual = 0;
        foreach ($cumplimiento['filas'] as $fila) {
            foreach ($fila['celdas'] as $celda) {
                if ($celda['semana'] == $objetivo && in_array($celda['estado'], ['T', 'L'], true)) {
                    $notificaronActual++;
                }
            }
        }

        $this->vista('panel/index', [
            'tituloVista'   => 'Panel de vigilancia',
            'rutaActual'    => '',
            'vistaAncha'    => true,
            'totalFichas'   => 1,
            'periodo'       => $periodo,
            'metricas'      => Tablero::metricas($usuario, $periodo, $categorias),
            'categorias'    => $categorias,
            'conteoCategorias' => Caso::conteoPorCategoria($usuario, ['se_desde' => $periodo['desde'], 'se_hasta' => $periodo['hasta']]),
            'enfermedades'  => $enfermedades,
            'idElegida'     => $idElegida,
            'curva'         => $curva,
            'cumplimiento'  => $cumplimiento,
            'notificaronActual' => $notificaronActual,
            'semanaObjetivo' => $objetivo,
            'filasMapa'     => self::FILAS_MAPA,
            'redes'         => $usuario['rol'] === 'ADMIN' ? RedSalud::ordenadas() : [],
            'redId'         => $redId,
            'clasificacion' => Tablero::clasificacion($usuario, $periodo, $categorias),
            'dias'          => Tablero::diasHastaNotificar($usuario, $periodo, $categorias),
            'inmediatas'    => Tablero::inmediatasRecientes($usuario),
            'esRegistrador' => $usuario['rol'] === 'REGISTRADOR',
            'recuadroDengue' => $recuadroDengue,
            'internadosSinAlta' => $internadosSinAlta,
            'probablesSinCerrar' => $probablesSinCerrar,
        ]);
    }

    /**
     * Curva de una enfermedad: casos por SE con el corredor endémico (zonas
     * de éxito, seguridad, alarma y epidemia por cuartiles de los años
     * anteriores) o, sin historia suficiente, sin bandas y con una nota.
     */
    private function curva(array $serie, array $semanas, array $periodo, array $actual, int $minimoAnios): array
    {
        $corredor = Tablero::corredor($serie['historia'], $minimoAnios);
        $clavesPeriodo = array_map(fn($s) => $s['anio'] . '-' . $s['semana'], $periodo['semanas']);
        $puntos = [];
        foreach ($semanas as $semana) {
            $clave = $semana['anio'] . '-' . $semana['semana'];
            $n = $serie['serie'][$clave] ?? 0;
            $zona = $corredor[$semana['semana']] ?? null;
            $puntos[] = [
                'semana'   => $semana,
                'n'        => $n,
                'zona'     => $zona,
                'sobre'    => $zona && $n > 0 && $n > $zona['q3'],
                'periodo'  => in_array($clave, $clavesPeriodo, true),
            ];
        }
        return [
            'enfermedad' => $serie['enfermedad'],
            'puntos'     => $puntos,
            'conCorredor' => $corredor !== null,
            'aniosHistoria' => count($serie['historia']),
            'minimoAnios' => $minimoAnios,
            // Registro PNP agrupado: casos de cada código en el periodo.
            'desglose'   => isset($serie['codigos']) ? self::desglose($serie, $clavesPeriodo, $actual['anio']) : [],
        ];
    }

    /**
     * Casos de cada código de una fila agrupada (Tablero::seriesPorEnfermedad),
     * en el periodo y en el año, de más a menos.
     *
     * @return list<array{codigo: string, nombre: string, grave: bool, periodo: int, anio: int}>
     */
    private static function desglose(array $grupo, array $clavesPeriodo, int $anio): array
    {
        $filas = [];
        foreach ($grupo['codigos'] as $codigo => $serie) {
            $enAnio = 0;
            foreach ($serie as $clave => $n) {
                if (str_starts_with($clave, $anio . '-')) {
                    $enAnio += $n;
                }
            }
            $filas[] = [
                'codigo'  => (string) $codigo,
                'nombre'  => $grupo['nombres'][$codigo] ?? '',
                'grave'   => isset($grupo['graves'][$codigo]),
                'periodo' => array_sum(array_intersect_key($serie, array_flip($clavesPeriodo))),
                'anio'    => $enAnio,
            ];
        }
        usort($filas, fn($a, $b) => [-$a['periodo'], -$a['anio'], $a['codigo']] <=> [-$b['periodo'], -$b['anio'], $b['codigo']]);

        return $filas;
    }

    /** "J00.X, J02.9, J03.9 +2": los tres códigos con más casos. */
    private static function resumenCodigos(array $desglose): string
    {
        $codigos = array_column($desglose, 'codigo');

        return implode(', ', array_slice($codigos, 0, 3)) . (count($codigos) > 3 ? ' +' . (count($codigos) - 3) : '');
    }
}
