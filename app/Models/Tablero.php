<?php
namespace App\Models;

use App\Core\Database;
use App\Core\Estadistica;

/**
 * Datos del Panel de vigilancia (rediseño 2026-10-17). Todo respeta el
 * alcance del usuario (Caso::alcance) y un periodo global por semana
 * epidemiológica: SE actual, últimas 4 SE, últimas 12 SE o el año.
 */
class Tablero
{
    public const PERIODOS = ['actual' => 'SE actual', '4' => 'Últimas 4 SE', '12' => 'Últimas 12 SE', 'anio' => 'Año'];

    /**
     * Periodo pedido y el anterior del mismo largo (para comparar). Las SE
     * son [anio, semana].
     */
    public static function periodo(string $clave): array
    {
        $clave = array_key_exists($clave, self::PERIODOS) ? $clave : '4';
        $hoy = new \DateTimeImmutable('today');
        $actual = semanaEpidemiologica($hoy->format('Y-m-d'));
        $hasta = [$actual['anio'], $actual['semana']];
        if ($clave === 'anio') {
            $desde = [$actual['anio'], 1];
            $semanas = semanasEnRango($desde[0], 1, $hasta[0], $hasta[1]);
            $n = count($semanas);
            // El año anterior hasta la misma SE.
            $anterior = [[$actual['anio'] - 1, 1], [$actual['anio'] - 1, min($actual['semana'], semanasEpidemiologicasDelAnio($actual['anio'] - 1))]];
            $etiqueta = 'SE 1–' . $actual['semana'] . ' · ' . $actual['anio'];
            $corta = 'Año ' . $actual['anio'];
        } else {
            $n = $clave === 'actual' ? 1 : (int) $clave;
            $inicio = semanaEpidemiologica($hoy->modify('-' . (7 * ($n - 1)) . ' days')->format('Y-m-d'));
            $desde = [$inicio['anio'], $inicio['semana']];
            $semanas = semanasEnRango($desde[0], $desde[1], $hasta[0], $hasta[1]);
            $antHasta = semanaEpidemiologica($hoy->modify('-' . (7 * $n) . ' days')->format('Y-m-d'));
            $antDesde = semanaEpidemiologica($hoy->modify('-' . (7 * (2 * $n - 1)) . ' days')->format('Y-m-d'));
            $anterior = [[$antDesde['anio'], $antDesde['semana']], [$antHasta['anio'], $antHasta['semana']]];
            $etiqueta = $n === 1
                ? 'SE ' . $actual['semana'] . ' · ' . $actual['anio']
                : 'SE ' . $desde[1] . ($desde[0] !== $hasta[0] ? ' · ' . $desde[0] : '') . '–' . $hasta[1] . ' · ' . $hasta[0];
            $corta = $n === 1 ? 'SE ' . $actual['semana'] : $n . ' SE';
        }

        return [
            'clave'    => $clave,
            'desde'    => $desde,
            'hasta'    => $hasta,
            'semanas'  => $semanas,
            'n'        => $n,
            'anterior' => $anterior,
            'etiqueta' => $etiqueta,
            'corta'    => $corta,
            'actual'   => $actual,
        ];
    }

    /** Condición de rango de SE sobre c.anio_epi/c.semana_epi, con marcadores propios. */
    private static function rango(array $desde, array $hasta, array &$parametros, string $sufijo): string
    {
        $parametros["ad1$sufijo"] = $desde[0];
        $parametros["ad2$sufijo"] = $desde[0];
        $parametros["sd$sufijo"] = $desde[1];
        $parametros["ah1$sufijo"] = $hasta[0];
        $parametros["ah2$sufijo"] = $hasta[0];
        $parametros["sh$sufijo"] = $hasta[1];

        return "((c.anio_epi > :ad1$sufijo OR (c.anio_epi = :ad2$sufijo AND c.semana_epi >= :sd$sufijo))
             AND (c.anio_epi < :ah1$sufijo OR (c.anio_epi = :ah2$sufijo AND c.semana_epi <= :sh$sufijo)))";
    }

    /**
     * WHERE con el alcance y sin anuladas. Sin $categorias, solo fichas (lo
     * de siempre); con ellas, lo que marquen los badges del Panel
     * (Caso::CATEGORIAS, 2026-12-17).
     *
     * @return array{0: string, 1: array}
     */
    private static function base(array $usuario, array $categorias = []): array
    {
        [$condiciones, $parametros] = Caso::alcance($usuario, $categorias ? ['categorias' => $categorias] : []);
        $condiciones[] = 'c.anulado = 0';
        $condiciones[] = Caso::SQL_SIN_REGISTRO_PASADO_A_FICHA;
        return [implode(' AND ', $condiciones), $parametros];
    }

    private static function consultar(string $sql, array $parametros): array
    {
        $consulta = Database::conexion()->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetchAll();
    }

    /**
     * KPI del panel: los de siempre, pero sobre el periodo elegido y con su
     * comparación. El total ("fichas") sigue los badges; confirmados, en
     * investigación y validación son solo de fichas (los registros no se
     * clasifican ni se investigan).
     */
    public static function metricas(array $usuario, array $periodo, array $categorias = []): array
    {
        [$where, $parametros] = self::base($usuario, $categorias);
        $actual = self::rango($periodo['desde'], $periodo['hasta'], $parametros, 'a');
        $anterior = self::rango($periodo['anterior'][0], $periodo['anterior'][1], $parametros, 'p');
        $noFinales = "'" . implode("','", Caso::CLASIFICACIONES_NO_FINALES) . "'";
        // Cada rango se evalúa una vez por fila en la subconsulta: con
        // sentencias preparadas reales un marcador no se puede repetir.
        $fila = self::consultar(
            "SELECT COALESCE(SUM(t.en_act), 0) AS fichas, COALESCE(SUM(t.en_ant), 0) AS fichas_ant,
                    COALESCE(SUM(t.ficha AND t.en_act AND t.clasificacion = 'CONFIRMADO'), 0) AS confirmados,
                    COALESCE(SUM(t.ficha AND t.en_ant AND t.clasificacion = 'CONFIRMADO'), 0) AS confirmados_ant,
                    COALESCE(SUM(t.ficha AND t.estado = 'ABIERTA'), 0) AS abiertas,
                    COALESCE(SUM(t.ficha AND t.estado = 'ABIERTA' AND t.clasificacion IN ('', $noFinales)), 0) AS sin_final,
                    COALESCE(SUM(t.ficha AND t.estado = 'VALIDACION'), 0) AS en_validacion,
                    COUNT(DISTINCT CASE WHEN t.ficha AND t.estado = 'VALIDACION' THEN t.establecimiento_id END) AS en_validacion_est
               FROM (SELECT c.estado, c.clasificacion, c.establecimiento_id, e.modalidad = 'FICHA' AS ficha, $actual AS en_act, $anterior AS en_ant
                       " . Caso::FROM_LISTADO . " WHERE $where) t",
            $parametros
        )[0] ?? [];

        return array_map('intval', $fila);
    }

    /**
     * Formas clínicas de una misma enfermedad que el Panel muestra en una sola
     * fila, con su desglose bajo la curva (2026-12-22). El corredor endémico
     * es el de la enfermedad; la forma grave (notificación inmediata) se
     * resalta en la fila. Zika, Mayaro, Oropouche, sarampión y rubéola siguen
     * aparte: son otras enfermedades.
     */
    private const GRUPOS_FICHA = [
        'A97.0' => 'Dengue', 'A97.1' => 'Dengue', 'A97.2' => 'Dengue',
        'A92.0' => 'Chikungunya', 'A92.G' => 'Chikungunya',
    ];

    /**
     * Casos por enfermedad y semana desde $desde hasta la SE actual, y la
     * historia de años anteriores para el corredor endémico.
     *
     * @return array<string, array> "id" o "id:CIE-10" => [enfermedad, serie[clave "anio-se"] => n, historia[anio][se] => n]
     */
    public static function seriesPorEnfermedad(array $usuario, array $desde, array $hasta, array $categorias = []): array
    {
        // Las fichas que eligen el diagnóstico en una opción (A97: dengue,
        // chikungunya, zika; B05: sarampión, rubéola) se separan por ese
        // CIE-10 (2026-11-25): clave "1:A97.1". Sin opción específica, o en
        // las demás fichas, la clave es el id de la ficha.
        // Registro PNP (2026-12-17): por su diagnóstico (cie10_dx), agrupado
        // desde el 2026-12-22 por enfermedad de vigilancia; febriles, una sola
        // fila (FEBRILES_JUNTOS).
        $dx = "CASE WHEN e.cie10 = 'REG-FEB' THEN NULL WHEN e.modalidad = 'REGISTRO' THEN NULLIF(c.cie10_dx, '')
                    ELSE SUBSTRING_INDEX(SUBSTRING_INDEX(" . Caso::SQL_OPCION_CIE10 . ", '(CIE-10: ', -1), ')', 1) END";
        $datos = [];
        [$where, $parametros] = self::base($usuario, $categorias);
        $rango = self::rango($desde, $hasta, $parametros, 's');
        foreach (self::consultar(
            "SELECT c.enfermedad_id, $dx AS dx, c.anio_epi, c.semana_epi, COUNT(*) AS n " . Caso::FROM_LISTADO
            . " WHERE $where AND $rango GROUP BY c.enfermedad_id, dx, c.anio_epi, c.semana_epi",
            $parametros
        ) as $fila) {
            $datos[(int) $fila['enfermedad_id']][(string) $fila['dx']]['serie'][$fila['anio_epi'] . '-' . $fila['semana_epi']] = (int) $fila['n'];
        }
        [$where, $parametros] = self::base($usuario, $categorias);
        $parametros['anio_hist'] = $hasta[0];
        foreach (self::consultar(
            "SELECT c.enfermedad_id, $dx AS dx, c.anio_epi, c.semana_epi, COUNT(*) AS n " . Caso::FROM_LISTADO
            . " WHERE $where AND c.anio_epi < :anio_hist GROUP BY c.enfermedad_id, dx, c.anio_epi, c.semana_epi",
            $parametros
        ) as $fila) {
            $datos[(int) $fila['enfermedad_id']][(string) $fila['dx']]['historia'][(int) $fila['anio_epi']][(int) $fila['semana_epi']] = (int) $fila['n'];
        }

        $opciones = self::opcionesCie10();
        $series = [];
        foreach (Enfermedad::todos('nombre') as $enfermedad) {
            // Los registros PNP (2026-10-21) entran desde el 2026-12-17 si su
            // badge está marcado; REG-NOV nunca (no es vigilancia).
            $modalidad = $enfermedad['modalidad'] ?? 'FICHA';
            $categoria = $modalidad === 'FICHA' ? 'FICHA' : $enfermedad['cie10'];
            if (!$enfermedad['activo'] || !in_array($categoria, $categorias ?: ['FICHA'], true)) {
                continue;
            }
            $esRegistro = $modalidad === 'REGISTRO';
            $id = (int) $enfermedad['id'];
            $porDx = $datos[$id] ?? [];
            $especificos = array_diff(array_keys($porDx), ['']);
            sort($especificos);
            // Filas agrupadas (2026-12-22), con cada código en 'codigos' para
            // el desglose bajo la curva y los de notificación inmediata en
            // 'graves': los registros PNP por enfermedad de vigilancia (J00,
            // J02.9, J03.9… son una IRA; los que no son de vigilancia, en
            // «Otros diagnósticos») y, en las fichas, las formas clínicas de
            // una misma enfermedad (GRUPOS_FICHA). Lo demás, una fila por código.
            foreach ($especificos as $codigo) {
                $grupo = self::claveGrupo($codigo, $esRegistro);
                if ($grupo === null) {
                    $series["$id:$codigo"] = [
                        'enfermedad' => array_merge($enfermedad, [
                            'nombre'     => $opciones[$codigo] ?? $codigo,
                            'cie10'      => $codigo,
                            'tipo_notif' => Cie10Vigilancia::notificacionDe($codigo) ?? $enfermedad['tipo_notif'],
                            'ficha'      => $enfermedad['nombre'],
                        ]),
                        'serie'    => $porDx[$codigo]['serie'] ?? [],
                        'historia' => $porDx[$codigo]['historia'] ?? [],
                    ];
                    continue;
                }
                $clave = "$id:$grupo";
                $entidad = $esRegistro ? Cie10Vigilancia::entidad($codigo) : null;
                $series[$clave] ??= [
                    'enfermedad' => array_merge($enfermedad, [
                        'nombre'     => $esRegistro ? ($entidad['descripcion'] ?? 'Otros diagnósticos') : $grupo,
                        'cie10'      => $esRegistro ? Caso::CATEGORIAS[$categoria] : '',
                        'tipo_notif' => $entidad['notificacion'] ?? $enfermedad['tipo_notif'],
                        'ficha'      => $enfermedad['nombre'],
                    ]),
                    'serie' => [], 'historia' => [], 'codigos' => [], 'nombres' => [], 'graves' => [],
                ];
                foreach ($porDx[$codigo]['serie'] ?? [] as $se => $n) {
                    $series[$clave]['serie'][$se] = ($series[$clave]['serie'][$se] ?? 0) + $n;
                }
                foreach ($porDx[$codigo]['historia'] ?? [] as $anioHist => $semanas) {
                    foreach ($semanas as $se => $n) {
                        $series[$clave]['historia'][$anioHist][$se] = ($series[$clave]['historia'][$anioHist][$se] ?? 0) + $n;
                    }
                }
                $series[$clave]['codigos'][$codigo] = $porDx[$codigo]['serie'] ?? [];
                $series[$clave]['nombres'][$codigo] = $esRegistro ? (descripcionCie10($codigo) ?? '') : ($opciones[$codigo] ?? '');
                if (!$esRegistro && Cie10Vigilancia::notificacionDe($codigo) === 'INMEDIATA') {
                    $series[$clave]['graves'][$codigo] = true;
                }
            }
            // La ficha como tal: siempre si no se separó, y si se separó solo
            // cuando tiene casos sin código específico ("Otras arbovirosis").
            // Un registro sin casos no ocupa fila (no es una enfermedad).
            if ((!$especificos && (!$esRegistro || isset($porDx['']))) || ($especificos && isset($porDx['']))) {
                $fila = $especificos ? array_merge($enfermedad, ['nombre' => ($enfermedad['nombre_corto'] ?: $enfermedad['nombre']) . ' · otros']) : $enfermedad;
                if ($esRegistro) {
                    $fila['cie10'] = Caso::CATEGORIAS[$categoria] . ($especificos ? ' · sin diagnóstico' : '');
                }
                $series[(string) $id] = [
                    'enfermedad' => $fila,
                    'serie'      => $porDx['']['serie'] ?? [],
                    'historia'   => $porDx['']['historia'] ?? [],
                ];
            }
        }

        return $series;
    }

    /**
     * Grupo del Panel de un código, o null si va en su propia fila. Registro
     * PNP: "V112" (fila 112 de cie10_vigilancia) u "OTROS". Ficha: el nombre
     * de GRUPOS_FICHA ("Dengue"). Un enlace viejo ("35:J06.9", "1:A97.1") se
     * traduce con él.
     */
    public static function claveGrupo(string $codigo, bool $esRegistro): ?string
    {
        if (!$esRegistro) {
            return self::GRUPOS_FICHA[$codigo] ?? null;
        }
        $entidad = Cie10Vigilancia::entidad($codigo);

        return $entidad ? 'V' . $entidad['id'] : 'OTROS';
    }

    /**
     * Nombre de cada CIE-10 que traen las opciones de las fichas: "A97.1" =>
     * "Dengue con signos de alarma". Solo catálogos que usa algún campo: hay
     * catálogos viejos sin uso con códigos que cambiaron (A92.5 era
     * chikungunya grave hasta el 2026-12-17).
     */
    private static function opcionesCie10(): array
    {
        $opciones = [];
        foreach (Database::conexion()->query("SELECT DISTINCT ci.etiqueta FROM catalogo_item ci JOIN campo_def cd ON cd.catalogo_id = ci.catalogo_id WHERE ci.etiqueta LIKE '%(CIE-10: %'")->fetchAll(\PDO::FETCH_COLUMN) as $etiqueta) {
            if (preg_match('/^(.*?)\s*\(CIE-10: ([A-Z0-9.]+)\)/u', (string) $etiqueta, $m)) {
                $opciones[$m[2]] ??= $m[1];
            }
        }

        return $opciones;
    }

    /**
     * Corredor endémico por SE (cuartiles de los años anteriores con datos;
     * una semana sin casos en un año con datos cuenta como 0). null si no
     * hay $minimoAnios de historia.
     *
     * @return ?array<int, array{q1: float, q2: float, q3: float}> semana => cuartiles
     */
    public static function corredor(array $historia, int $minimoAnios): ?array
    {
        if (count($historia) < $minimoAnios) {
            return null;
        }
        $corredor = [];
        for ($se = 1; $se <= 53; $se++) {
            $valores = [];
            foreach ($historia as $porSemana) {
                $valores[] = $porSemana[$se] ?? 0;
            }
            $corredor[$se] = [
                'q1' => Estadistica::percentil($valores, 25),
                'q2' => Estadistica::percentil($valores, 50),
                'q3' => Estadistica::percentil($valores, 75),
            ];
        }
        return $corredor;
    }

    /**
     * Clasificación del periodo: las 4 genéricas siempre, más las que haya, y
     * al final «Sin clasificación» (febriles y registros sin Tipo de Dx) si
     * los hay. El registro PNP cuenta con su Tipo de Dx (2026-12-18).
     */
    public static function clasificacion(array $usuario, array $periodo, array $categorias = []): array
    {
        [$where, $parametros] = self::base($usuario, $categorias);
        $rango = self::rango($periodo['desde'], $periodo['hasta'], $parametros, 'k');
        $totales = [];
        foreach (self::consultar(
            "SELECT " . Caso::SQL_CLASIFICACION_LISTA . " AS clasificacion, COUNT(*) AS n " . Caso::FROM_LISTADO
            . " WHERE $where AND $rango GROUP BY e.modalidad, c.clasificacion", // no por la expresión: MariaDB da 1055
            $parametros
        ) as $fila) {
            $codigo = (string) $fila['clasificacion'];
            $totales[$codigo] = ($totales[$codigo] ?? 0) + (int) $fila['n'];
        }
        $resultado = [];
        foreach (array_keys(CATALOGO_CLASIFICACION) as $codigo) {
            if (in_array($codigo, ['SOSPECHOSO', 'PROBABLE', 'CONFIRMADO', 'DESCARTADO'], true) || !empty($totales[$codigo])) {
                $resultado[$codigo] = (int) ($totales[$codigo] ?? 0);
            }
        }
        if (!empty($totales[Consolidado::SIN_CLASIFICACION])) {
            $resultado[Consolidado::SIN_CLASIFICACION] = (int) $totales[Consolidado::SIN_CLASIFICACION];
        }
        return $resultado;
    }

    /** Días entre el inicio de síntomas y la notificación, de las fichas del periodo que tienen ambas fechas. */
    public static function diasHastaNotificar(array $usuario, array $periodo, array $categorias = []): array
    {
        [$where, $parametros] = self::base($usuario, $categorias);
        $rango = self::rango($periodo['desde'], $periodo['hasta'], $parametros, 'o');
        return array_map('intval', array_column(self::consultar(
            "SELECT GREATEST(0, DATEDIFF(c.fecha_notif, c.fecha_inicio_sintomas)) AS dias " . Caso::FROM_LISTADO
            . " WHERE $where AND $rango AND c.fecha_inicio_sintomas IS NOT NULL ORDER BY dias",
            $parametros
        ), 'dias'));
    }

    /**
     * Las últimas fichas de enfermedades de notificación inmediata. Si la
     * ficha trae un diagnóstico específico, manda el de ese código
     * (2026-11-25): la ficha A97 es inmediata, pero A97.0 y A97.1 son
     * semanales; A97.2 (dengue grave) sí es inmediata.
     */
    public static function inmediatasRecientes(array $usuario, int $limite = 5): array
    {
        [$where, $parametros] = self::base($usuario);
        $filas = self::consultar(
            "SELECT c.id, c.codigo, c.fecha_notif, c.clasificacion, e.nombre AS enfermedad_nombre, e.cie10, c.cie10_dx,
                    " . Caso::SQL_OPCION_CIE10 . " AS opcion_cie10, est.nombre AS establecimiento_nombre " . Caso::FROM_LISTADO
            . " WHERE $where AND e.tipo_notif = 'INMEDIATA' ORDER BY c.fecha_notif DESC, c.id DESC LIMIT " . (int) ($limite * 10),
            $parametros
        );
        $filas = array_filter($filas, fn(array $fila) => diagnosticoDelCaso($fila) === null
            || (Cie10Vigilancia::notificacionDe(cie10DelCaso($fila)) ?? 'INMEDIATA') === 'INMEDIATA');

        return array_slice(array_values($filas), 0, $limite);
    }

    /**
     * Cumplimiento de notificación por establecimiento y SE, según el cierre
     * semanal (NotificacionSemanal): 'T' cerrada a tiempo, 'L' fuera de
     * plazo, 'X' sin cerrar con el plazo vencido (no notificó), 'P' sin
     * cerrar con el plazo vigente. Cada celda trae sus fichas.
     *
     * @return array{semanas: array, filas: array}
     */
    public static function cumplimiento(array $usuario, array $semanas, ?int $redId): array
    {
        $db = Database::conexion();
        if ($usuario['rol'] === 'REGISTRADOR') {
            $consulta = $db->prepare('SELECT es.id, es.nombre, r.nombre AS red_nombre FROM establecimiento es LEFT JOIN red_salud r ON r.id = es.red_id WHERE es.id = :id');
            $consulta->execute(['id' => (int) $usuario['establecimiento_id']]);
        } else {
            $consulta = $db->prepare('SELECT es.id, es.nombre, r.nombre AS red_nombre FROM establecimiento es LEFT JOIN red_salud r ON r.id = es.red_id
                                       WHERE es.activo = 1' . ($redId ? ' AND es.red_id = :red' : '') . ' ORDER BY es.nombre');
            $consulta->execute($redId ? ['red' => $redId] : []);
        }
        $establecimientos = $consulta->fetchAll();
        if (!$establecimientos || !$semanas) {
            return ['semanas' => $semanas, 'filas' => []];
        }
        $primera = $semanas[0];
        $ultima = end($semanas);

        $parametros = [];
        $rango = self::rango([$primera['anio'], $primera['semana']], [$ultima['anio'], $ultima['semana']], $parametros, 'h');
        // Fichas y, aparte, atenciones de registros PNP (2026-11-24): antes
        // solo se contaban las fichas y la celda decía "sin fichas" aunque
        // la IPRESS hubiera registrado atenciones.
        $fichas = [];
        $registros = [];
        foreach (self::consultar("SELECT c.establecimiento_id, c.anio_epi, c.semana_epi, SUM(e.modalidad = 'FICHA') AS n, SUM(e.modalidad = 'REGISTRO') AS r
                                    FROM caso c JOIN enfermedad e ON e.id = c.enfermedad_id WHERE c.anulado = 0 AND $rango GROUP BY 1, 2, 3", $parametros) as $fila) {
            $clave = $fila['establecimiento_id'] . '|' . $fila['anio_epi'] . '-' . $fila['semana_epi'];
            $fichas[$clave] = (int) $fila['n'];
            $registros[$clave] = (int) $fila['r'];
        }
        $cierres = NotificacionSemanal::delRango($usuario['rol'] === 'REGISTRADOR' ? (int) $usuario['establecimiento_id'] : null, [$primera['anio'], $primera['semana']], [$ultima['anio'], $ultima['semana']]);

        $ahora = new \DateTimeImmutable();
        $filas = [];
        foreach ($establecimientos as $establecimiento) {
            $celdas = [];
            $cumplidas = 0;
            $evaluadas = 0;
            foreach ($semanas as $semana) {
                $clave = $establecimiento['id'] . '|' . $semana['anio'] . '-' . $semana['semana'];
                $estado = NotificacionSemanal::estado($cierres[$clave] ?? null, $semana['anio'], $semana['semana'], $ahora);
                if ($estado !== 'P') {
                    $evaluadas++;
                    $cumplidas += $estado === 'X' ? 0 : 1;
                }
                $celdas[] = ['semana' => $semana, 'estado' => $estado, 'fichas' => $fichas[$clave] ?? 0, 'registros' => $registros[$clave] ?? 0];
            }
            $filas[] = $establecimiento + [
                'celdas'     => $celdas,
                'porcentaje' => $evaluadas ? (int) round($cumplidas / $evaluadas * 100) : null,
            ];
        }
        // De menor a mayor cumplimiento: lo que hay que atender, arriba.
        usort($filas, fn($a, $b) => [$a['porcentaje'] ?? 101, $a['nombre']] <=> [$b['porcentaje'] ?? 101, $b['nombre']]);

        return ['semanas' => $semanas, 'filas' => $filas];
    }
}
