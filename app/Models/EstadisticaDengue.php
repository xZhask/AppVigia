<?php
namespace App\Models;

use App\Core\Database;

/**
 * Estadística de dengue (2026-12-19) para Estadística DIRSAPOL, la central:
 * qué IPRESS reportan dengue cada día y cuántos casos y personas, con lo
 * que las IPRESS ya registran en la ficha A97. No les pide nada nuevo,
 * salvo el botón voluntario «sin casos» (DengueSinCasos).
 *
 * Decisiones del usuario (19/12):
 * - El día es la fecha de notificación.
 * - Solo dengue, por tipo: A97.0, A97.1 y A97.2 (la A97 también notifica
 *   chikungunya, zika y otras arbovirosis: esas no entran).
 * - Casos = fichas A97 no anuladas; personas = pacientes distintos. Los
 *   descartados se muestran aparte y no suman a casos ni personas.
 * - Los febriles con diagnóstico de dengue que aún no pasaron a ficha se
 *   muestran como alerta, sin sumar.
 *
 * Todo se lee fila por fila y se cuenta en PHP: no hay GROUP BY sobre la
 * expresión del diagnóstico (MariaDB 10.11 lo rechaza con 1055).
 */
class EstadisticaDengue
{
    public const TIPOS = [
        'A97.0' => 'Sin signos de alarma',
        'A97.1' => 'Con signos de alarma',
        'A97.2' => 'Dengue grave',
    ];

    /** Rango máximo en días del cuadro IPRESS × día (con más, se muestran los últimos). */
    public const DIAS_GRILLA = 31;

    /** Hasta este largo, la tendencia va por día; más largo, por semana epidemiológica. */
    public const DIAS_TENDENCIA_DIARIA = 62;

    /** Código CIE-10 del diagnóstico elegido en la ficha ("A97.1"), o NULL. */
    private static function sqlDx(): string
    {
        return "SUBSTRING_INDEX(SUBSTRING_INDEX(" . Caso::SQL_OPCION_CIE10 . ", '(CIE-10: ', -1), ')', 1)";
    }

    /** Valor de un campo de la ficha por su clave. */
    private static function sqlCampo(string $clave): string
    {
        return "(SELECT cv_$clave.valor FROM caso_valor cv_$clave JOIN campo_def cd_$clave ON cd_$clave.id = cv_$clave.campo_def_id
                  WHERE cv_$clave.caso_id = c.id AND cd_$clave.clave = '$clave' LIMIT 1)";
    }

    /**
     * Fichas de dengue (A97.0, A97.1, A97.2) no anuladas, con fecha de
     * notificación entre $desde y $hasta. Incluye las descartadas.
     *
     * @param array{red_id?: ?int, establecimiento_id?: ?int, establecimientos?: int[]} $filtros
     * @return list<array{id: int, codigo: string, establecimiento_id: int, persona_id: int, fecha: string, dx: string,
     *                    clasificacion: string, descartado: bool, hospitalizado: bool, referido: bool, fallecido: bool}>
     */
    public static function casos(string $desde, string $hasta, array $filtros = []): array
    {
        $condiciones = ["e.cie10 = 'A97'", "e.modalidad = 'FICHA'", 'c.anulado = 0', 'c.fecha_notif BETWEEN :desde AND :hasta'];
        $parametros = ['desde' => $desde, 'hasta' => $hasta];
        if (!empty($filtros['red_id'])) {
            $condiciones[] = 'est.red_id = :red';
            $parametros['red'] = (int) $filtros['red_id'];
        }
        if (!empty($filtros['establecimiento_id'])) {
            $condiciones[] = 'c.establecimiento_id = :est';
            $parametros['est'] = (int) $filtros['establecimiento_id'];
        }
        if (isset($filtros['establecimientos'])) {
            $ids = array_values(array_unique(array_map('intval', $filtros['establecimientos'])));
            $condiciones[] = $ids ? 'c.establecimiento_id IN (' . implode(',', $ids) . ')' : '1 = 0';
        }
        $consulta = Database::conexion()->prepare(
            'SELECT c.id, c.codigo, c.establecimiento_id, c.persona_id, c.fecha_notif, c.clasificacion, c.hospitalizado, c.fallecido,
                    ' . self::sqlDx() . ' AS dx,
                    ' . self::sqlCampo('a97_hospitalizado') . ' AS hosp_campo,
                    ' . self::sqlCampo('a97_fue_referido') . ' AS referido,
                    ' . self::sqlCampo('a97_fallecio') . ' AS fallecio
               FROM caso c
               JOIN enfermedad e        ON e.id = c.enfermedad_id
               JOIN establecimiento est ON est.id = c.establecimiento_id
              WHERE ' . implode(' AND ', $condiciones) . '
           ORDER BY c.fecha_notif, c.id'
        );
        $consulta->execute($parametros);

        $casos = [];
        foreach ($consulta as $fila) {
            $dx = (string) $fila['dx'];
            if (!isset(self::TIPOS[$dx])) {
                continue;
            }
            $casos[] = [
                'id'                 => (int) $fila['id'],
                'codigo'             => (string) $fila['codigo'],
                'establecimiento_id' => (int) $fila['establecimiento_id'],
                'persona_id'         => (int) $fila['persona_id'],
                'fecha'              => (string) $fila['fecha_notif'],
                'dx'                 => $dx,
                'clasificacion'      => (string) $fila['clasificacion'],
                'descartado'         => $fila['clasificacion'] === 'DESCARTADO',
                'hospitalizado'      => (int) $fila['hospitalizado'] === 1 || $fila['hosp_campo'] === '1',
                'referido'           => $fila['referido'] === '1',
                'fallecido'          => (int) $fila['fallecido'] === 1 || $fila['fallecio'] === '1',
            ];
        }

        return $casos;
    }

    /** Fichas de dengue de un establecimiento en un día (cualquier clasificación). */
    public static function fichasDelDia(int $establecimientoId, string $fecha): int
    {
        return count(self::casos($fecha, $fecha, ['establecimiento_id' => $establecimientoId]));
    }

    /**
     * Fichas de dengue por establecimiento y día (cualquier clasificación).
     *
     * @param int[] $establecimientoIds
     * @return array<int, array<string, int>>
     */
    public static function fichasPorDia(array $establecimientoIds, string $desde, string $hasta): array
    {
        $resultado = [];
        foreach (self::casos($desde, $hasta, ['establecimientos' => $establecimientoIds]) as $caso) {
            $resultado[$caso['establecimiento_id']][$caso['fecha']] = ($resultado[$caso['establecimiento_id']][$caso['fecha']] ?? 0) + 1;
        }

        return $resultado;
    }

    /**
     * Todo lo de la pantalla para un rango de fechas y un alcance.
     *
     * @param array{red_id: ?int, establecimiento_id: ?int} $filtros
     */
    public static function resumen(string $desde, string $hasta, array $filtros, string $agrupar = ''): array
    {
        $establecimientos = NotificacionSemanal::establecimientos($filtros['red_id'] ?? null);
        if (!empty($filtros['establecimiento_id'])) {
            $establecimientos = array_values(array_filter($establecimientos, fn($e) => (int) $e['id'] === (int) $filtros['establecimiento_id']));
        }
        $casos = self::casos($desde, $hasta, $filtros);
        $validos = array_values(array_filter($casos, fn($c) => !$c['descartado']));

        // Indicadores.
        $hoy = date('Y-m-d');
        $porTipo = array_fill_keys(array_keys(self::TIPOS), 0);
        $clasificacion = ['PROBABLE' => 0, 'CONFIRMADO' => 0, 'OTRA' => 0];
        $hospitalizados = $referidos = $fallecidos = $deHoy = 0;
        foreach ($validos as $c) {
            $porTipo[$c['dx']]++;
            $clasificacion[isset($clasificacion[$c['clasificacion']]) ? $c['clasificacion'] : 'OTRA']++;
            $hospitalizados += (int) $c['hospitalizado'];
            $referidos += (int) $c['referido'];
            $fallecidos += (int) $c['fallecido'];
            $deHoy += (int) ($c['fecha'] === $hoy);
        }
        $indicadores = [
            'casos'          => count($validos),
            'personas'       => count(array_unique(array_column($validos, 'persona_id'))),
            'por_tipo'       => $porTipo,
            'probables'      => $clasificacion['PROBABLE'],
            'confirmados'    => $clasificacion['CONFIRMADO'],
            'sin_clasificar' => $clasificacion['OTRA'],
            'descartados'    => count($casos) - count($validos),
            'hospitalizados' => $hospitalizados,
            'referidos'      => $referidos,
            'fallecidos'     => $fallecidos,
            'letalidad'      => $validos ? $fallecidos / count($validos) : null,
            'hoy'            => $deHoy,
            'hoy_en_rango'   => $hoy >= $desde && $hoy <= $hasta,
            'ipress_con_casos' => count(array_unique(array_column($validos, 'establecimiento_id'))),
        ];

        // Por IPRESS: las que tuvieron alguna ficha de dengue en el periodo.
        $porIpress = [];
        $nombres = array_column($establecimientos, null, 'id');
        foreach ($casos as $c) {
            $id = $c['establecimiento_id'];
            $porIpress[$id] ??= ['id' => $id, 'casos' => 0, 'personas' => [], 'por_tipo' => array_fill_keys(array_keys(self::TIPOS), 0),
                'probables' => 0, 'confirmados' => 0, 'descartados' => 0, 'hospitalizados' => 0, 'referidos' => 0, 'fallecidos' => 0];
            $fila = &$porIpress[$id];
            if ($c['descartado']) {
                $fila['descartados']++;
            } else {
                $fila['casos']++;
                $fila['personas'][$c['persona_id']] = true;
                $fila['por_tipo'][$c['dx']]++;
                $fila['probables'] += (int) ($c['clasificacion'] === 'PROBABLE');
                $fila['confirmados'] += (int) ($c['clasificacion'] === 'CONFIRMADO');
                $fila['hospitalizados'] += (int) $c['hospitalizado'];
                $fila['referidos'] += (int) $c['referido'];
                $fila['fallecidos'] += (int) $c['fallecido'];
            }
            unset($fila);
        }
        $ultima = self::ultimaFicha(array_keys($porIpress));
        $nombresTodos = $porIpress ? self::nombresEstablecimientos(array_keys($porIpress)) : [];
        foreach ($porIpress as $id => &$fila) {
            $fila['personas'] = count($fila['personas']);
            $fila['nombre'] = $nombresTodos[$id]['nombre'] ?? '';
            $fila['red_nombre'] = $nombresTodos[$id]['red_nombre'] ?? null;
            $fila['ultima'] = $ultima[$id] ?? null;
        }
        unset($fila);
        $porIpress = array_values($porIpress);
        usort($porIpress, fn($a, $b) => [-$a['casos'], -$a['descartados'], $a['nombre']] <=> [-$b['casos'], -$b['descartados'], $b['nombre']]);

        return [
            'casos'       => $casos,
            'indicadores' => $indicadores,
            'porIpress'   => $porIpress,
            'grilla'      => self::grilla($establecimientos, $casos, $desde, $hasta),
            'tendencia'   => self::tendencia($validos, $desde, $hasta, $agrupar),
            'febrilesSinFicha' => self::febrilesSinFicha($desde, $hasta, $filtros),
            'totalEstablecimientos' => count($establecimientos),
        ];
    }

    /** Nombre y red de cada establecimiento (también los inactivos que tengan fichas). */
    private static function nombresEstablecimientos(array $ids): array
    {
        $ids = array_map('intval', $ids);

        return Database::conexion()->query(
            'SELECT es.id, es.nombre, r.nombre AS red_nombre FROM establecimiento es LEFT JOIN red_salud r ON r.id = es.red_id
              WHERE es.id IN (' . implode(',', $ids) . ')'
        )->fetchAll(\PDO::FETCH_UNIQUE);
    }

    /**
     * Fecha de la última ficha de dengue de cada establecimiento, sin límite
     * de fechas. Agrupa por la columna, no por la expresión (MariaDB).
     *
     * @return array<int, string>
     */
    public static function ultimaFicha(array $establecimientoIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $establecimientoIds)));
        if (!$ids) {
            return [];
        }
        $tipos = "'" . implode("', '", array_keys(self::TIPOS)) . "'";

        return Database::conexion()->query(
            "SELECT c.establecimiento_id, MAX(c.fecha_notif) AS ultima
               FROM caso c JOIN enfermedad e ON e.id = c.enfermedad_id
              WHERE e.cie10 = 'A97' AND e.modalidad = 'FICHA' AND c.anulado = 0
                AND c.establecimiento_id IN (" . implode(',', $ids) . ')
                AND ' . self::sqlDx() . " IN ($tipos)
           GROUP BY c.establecimiento_id"
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    /**
     * IPRESS × día: 'CON' (fichas de dengue, cualquier clasificación), 'SIN'
     * (marcó sin casos; 'tardia' si fue después del plazo), 'ATN' (sin
     * atención: domingo o feriado de una IPRESS de nivel I, o avisado en
     * febriles, con 'motivo'), 'NR' (sin reporte) o 'FUT'. Con un rango largo, los últimos
     * DIAS_GRILLA días.
     */
    private static function grilla(array $establecimientos, array $casos, string $desde, string $hasta): array
    {
        $inicio = max($desde, (new \DateTimeImmutable($hasta))->modify('-' . (self::DIAS_GRILLA - 1) . ' days')->format('Y-m-d'));
        $dias = [];
        for ($d = new \DateTimeImmutable($inicio); $d->format('Y-m-d') <= $hasta; $d = $d->modify('+1 day')) {
            $dias[] = $d->format('Y-m-d');
        }
        $ids = array_map(fn($e) => (int) $e['id'], $establecimientos);
        $fichas = [];
        foreach ($casos as $c) {
            if ($c['fecha'] >= $inicio) {
                $fichas[$c['establecimiento_id']][$c['fecha']] = ($fichas[$c['establecimiento_id']][$c['fecha']] ?? 0) + 1;
            }
        }
        $marcas = $ids ? DengueSinCasos::activas($ids, $inicio, $hasta) : [];
        $hoy = date('Y-m-d');
        // Hasta hoy, no hasta $hasta: el plazo de los últimos días puede pasar del rango.
        $avisos = FebrilesSinCasos::avisosSinAtencion($ids, $inicio, $hoy);
        $filas = [];
        $conteo = ['CON' => 0, 'SIN' => 0, 'ATN' => 0, 'NR' => 0];
        foreach ($establecimientos as $e) {
            $id = (int) $e['id'];
            $categoria = $e['categoria'] ?? null;
            $celdas = [];
            $resumen = ['CON' => 0, 'SIN' => 0, 'ATN' => 0, 'NR' => 0];
            foreach ($dias as $f) {
                $n = $fichas[$id][$f] ?? 0;
                $marca = $marcas[$id][$f] ?? null;
                $motivo = DengueSinCasos::sinAtencion($f, $categoria, $avisos[$id] ?? []);
                if ($n > 0) {
                    $estado = 'CON';
                } elseif ($marca) {
                    $estado = 'SIN';
                } elseif ($motivo !== null) {
                    $estado = 'ATN';
                } else {
                    $estado = $f > $hoy ? 'FUT' : 'NR';
                }
                if ($estado !== 'FUT') {
                    $resumen[$estado]++;
                }
                $celdas[$f] = [
                    'estado' => $estado,
                    'n'      => $n,
                    'tardia' => $estado === 'SIN' && substr((string) $marca['creado_en'], 0, 10) > DengueSinCasos::plazo($f, $categoria, $avisos[$id] ?? []),
                    'motivo' => $estado === 'ATN' ? $motivo : null,
                ];
            }
            $filas[] = $e + ['celdas' => $celdas, 'resumen' => $resumen];
        }
        // Hoy (o el último día del rango): cuántas IPRESS en cada estado.
        $ultimoDia = min($hasta, $hoy);
        foreach ($filas as $fila) {
            if (isset($fila['celdas'][$ultimoDia]) && isset($conteo[$fila['celdas'][$ultimoDia]['estado']])) {
                $conteo[$fila['celdas'][$ultimoDia]['estado']]++;
            }
        }
        // Las que reportan casos arriba; luego las que marcaron; al final las sin reporte.
        usort($filas, fn($a, $b) => [-$a['resumen']['CON'], -$a['resumen']['SIN'], $a['nombre']] <=> [-$b['resumen']['CON'], -$b['resumen']['SIN'], $b['nombre']]);

        return ['dias' => $dias, 'filas' => $filas, 'recortada' => $inicio > $desde, 'ultimoDia' => $ultimoDia, 'conteo' => $conteo];
    }

    /**
     * Casos (sin descartados) por día o por SE y tipo de dengue. $agrupar:
     * 'dia', 'se' o '' (según el largo del rango).
     */
    private static function tendencia(array $validos, string $desde, string $hasta, string $agrupar): array
    {
        $dias = (int) (new \DateTimeImmutable($desde))->diff(new \DateTimeImmutable($hasta))->days + 1;
        $agrupar = in_array($agrupar, ['dia', 'se'], true) ? $agrupar : ($dias <= self::DIAS_TENDENCIA_DIARIA ? 'dia' : 'se');
        $claves = [];
        if ($agrupar === 'dia') {
            for ($d = new \DateTimeImmutable($desde); $d->format('Y-m-d') <= $hasta; $d = $d->modify('+1 day')) {
                $claves[$d->format('Y-m-d')] = $d->format('d/m');
            }
        } else {
            $a = semanaEpidemiologica($desde);
            $b = semanaEpidemiologica($hasta);
            foreach (semanasEnRango($a['anio'], $a['semana'], $b['anio'], $b['semana']) as $s) {
                $claves[$s['anio'] . '-' . $s['semana']] = 'SE ' . $s['semana'] . ($a['anio'] !== $b['anio'] ? '·' . substr((string) $s['anio'], 2) : '');
            }
        }
        $puntos = [];
        foreach ($claves as $clave => $etiqueta) {
            $puntos[$clave] = ['etiqueta' => $etiqueta, 'por_tipo' => array_fill_keys(array_keys(self::TIPOS), 0), 'total' => 0];
        }
        foreach ($validos as $c) {
            if ($agrupar === 'dia') {
                $clave = $c['fecha'];
            } else {
                $s = semanaEpidemiologica($c['fecha']);
                $clave = $s['anio'] . '-' . $s['semana'];
            }
            if (isset($puntos[$clave])) {
                $puntos[$clave]['por_tipo'][$c['dx']]++;
                $puntos[$clave]['total']++;
            }
        }

        return ['agrupar' => $agrupar, 'puntos' => array_values($puntos)];
    }

    /**
     * Febriles con diagnóstico de dengue que aún no pasaron a ficha
     * («Pasar a ficha MINSA»), por establecimiento: casos que faltan completar.
     *
     * @return list<array{id: int, nombre: string, red_nombre: ?string, n: int}>
     */
    public static function febrilesSinFicha(string $desde, string $hasta, array $filtros = []): array
    {
        $tipos = "'" . implode("', '", array_keys(self::TIPOS)) . "'";
        $condiciones = ['e.cie10 = :feb', 'c.anulado = 0', "c.cie10_dx IN ($tipos)", 'c.fecha_notif BETWEEN :desde AND :hasta',
            'NOT EXISTS (SELECT 1 FROM caso cf WHERE cf.caso_origen_id = c.id AND cf.anulado = 0)'];
        $parametros = ['feb' => Cie10Vigilancia::REGISTRO_FEBRILES, 'desde' => $desde, 'hasta' => $hasta];
        if (!empty($filtros['red_id'])) {
            $condiciones[] = 'est.red_id = :red';
            $parametros['red'] = (int) $filtros['red_id'];
        }
        if (!empty($filtros['establecimiento_id'])) {
            $condiciones[] = 'c.establecimiento_id = :est';
            $parametros['est'] = (int) $filtros['establecimiento_id'];
        }
        $consulta = Database::conexion()->prepare(
            'SELECT est.id, est.nombre, r.nombre AS red_nombre, COUNT(*) AS n
               FROM caso c
               JOIN enfermedad e        ON e.id = c.enfermedad_id
               JOIN establecimiento est ON est.id = c.establecimiento_id
          LEFT JOIN red_salud r         ON r.id = est.red_id
              WHERE ' . implode(' AND ', $condiciones) . '
           GROUP BY est.id, est.nombre, r.nombre
           ORDER BY n DESC, est.nombre'
        );
        $consulta->execute($parametros);

        return array_map(fn($f) => ['id' => (int) $f['id'], 'nombre' => $f['nombre'], 'red_nombre' => $f['red_nombre'], 'n' => (int) $f['n']], $consulta->fetchAll());
    }

    /**
     * Base nominal: una fila por ficha de dengue del rango (incluye las
     * descartadas), con los datos del paciente de la sábana individual.
     */
    public static function nominal(string $desde, string $hasta, array $filtros): array
    {
        $casos = self::casos($desde, $hasta, $filtros);
        if (!$casos) {
            return [];
        }
        $porId = array_column($casos, null, 'id');
        $a = semanaEpidemiologica($desde);
        $b = semanaEpidemiologica($hasta);
        $sabana = FormatoPnp::sabana([
            'desde' => [$a['anio'], $a['semana']], 'hasta' => [$b['anio'], $b['semana']],
            'red_id' => $filtros['red_id'] ?? null, 'establecimiento_id' => $filtros['establecimiento_id'] ?? null,
            'usuario' => ['rol' => 'ADMIN', 'id' => 0],
        ]);
        $sabana = array_values(array_filter($sabana, fn($f) => isset($porId[(int) $f['id']])));
        $valores = FormatoPnp::valores(array_column($sabana, 'id'));
        $filas = [];
        foreach ($sabana as $f) {
            $c = $porId[(int) $f['id']];
            $v = $valores[(int) $f['id']] ?? [];
            $valor = fn(string $clave): string => (string) ($v[$clave]['valor'] ?? '');
            $fecha = fn(string $clave): string => fechaIsoValida($valor($clave)) ?: '';
            $opcion = fn(string $clave): string => (string) ($v[$clave]['etiqueta'] ?? '');
            $filas[] = $f + [
                'tipo'              => self::TIPOS[$c['dx']],
                'clasificacion_txt' => datosClasificacion($c['clasificacion'])['etiqueta'],
                'es_descartado'     => $c['descartado'],
                'persona_id'        => $c['persona_id'],
                'clasificacion'     => $c['clasificacion'],
                // Vacuna contra el dengue (2026-12-21; dosis y año como el ítem 50
                // de la ficha V.03 desde el 2026-12-23): vacío si la ficha no lo dice.
                'vacuna'            => str_replace('Í', 'I', mb_strtoupper($opcion('a97_vacuna_dengue'))),
                'vacuna_dosis'      => $opcion('a97_vacuna_dengue_dosis'),
                'vacuna_anio'       => $valor('a97_vacuna_dengue_anio'),
                // Evolución (ítems 62-71 de la V.03) y tratamiento ambulatorio (PNP).
                'lugar'             => $valor('a97_hospital_c_s'),
                'uci'               => $valor('a97_ingreso_uci') === '1',
                'fecha_uci'         => $fecha('a97_fecha_ingreso_uci'),
                'fecha_alta_ficha'  => $fecha('a97_fecha_de_alta'),
                'fallecido_relacionado' => $opcion('a97_fallecido_relacionado'),
                'ambulatorio'       => $valor('a97_tratamiento_ambulatorio') === 'SI',
                'ambulatorio_resp'  => $valor('a97_tratamiento_ambulatorio'),
                'fecha_alta_ambulatoria' => $fecha('a97_fecha_alta_ambulatoria'),
                'es_hospitalizado'  => $c['hospitalizado'],
                'fecha_hosp'        => $fecha('a97_fecha_de_hospitalizacion'),
                'es_referido'       => $c['referido'],
                'fecha_referencia'  => $fecha('a97_fecha_de_referencia'),
                'destino'           => $valor('a97_hospital_c_s'),
                'es_fallecido'      => $c['fallecido'],
                'fecha_defuncion'   => $fecha('a97_fecha_de_defuncion'),
                // Pruebas de laboratorio en «Pendiente» (2026-12-28).
                'pruebas_pendientes' => self::pruebasPendientes($valor('a97_pruebas_de_laboratorio'), $valor('a97_otros_prueba_especificar')),
            ];
        }
        usort($filas, fn($x, $y) => [$x['notificacion'], $x['establecimiento'], $x['id']] <=> [$y['notificacion'], $y['establecimiento'], $y['id']]);

        return $filas;
    }

    /**
     * Nombres de las pruebas en «Pendiente» de la tabla de laboratorio de la
     * ficha (2026-12-28), en el orden del papel: «ELISA NS1 dengue»,
     * «Otros: …». Vacío si no hay ninguna.
     *
     * @return list<string>
     */
    private static function pruebasPendientes(string $json, string $otros): array
    {
        static $filas = null;
        $panel = json_decode($json, true);
        if (!is_array($panel) || !str_contains($json, 'PENDIENTE')) {
            return [];
        }
        if ($filas === null) {
            $config = Database::conexion()->query(
                "SELECT cd.config FROM campo_def cd
                   JOIN seccion_def s ON s.id = cd.seccion_id
                   JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
                  WHERE cd.clave = 'a97_pruebas_de_laboratorio' LIMIT 1"
            )->fetchColumn();
            $filas = json_decode((string) $config, true)['filas'] ?? [];
        }
        $pendientes = [];
        foreach ($panel as $indice => $fila) {
            if (is_array($fila) && ($fila['_radio'] ?? '') === 'PENDIENTE') {
                $nombre = (string) ($filas[(int) $indice] ?? '');
                $pendientes[] = $nombre === 'Otros' && trim($otros) !== '' ? 'Otros: ' . trim($otros) : $nombre;
            }
        }

        return array_values(array_filter($pendientes, fn($n) => $n !== ''));
    }

    /** Días que se miran hacia atrás desde la fecha de corte del reporte diario. */
    public const DIAS_REPORTE_DIARIO = 365;

    /**
     * Fichas sin respuesta a «¿Recibe tratamiento ambulatorio?» (las anteriores
     * al 23/12/2026 o en blanco), sin hospitalización: entran como ambulatorios
     * «sin dato» si el inicio de síntomas (o la notificación) cae en estos
     * últimos días antes del corte (decisión del usuario, 2026-12-23: un dengue
     * dura unas 2 semanas; así no se arrastran casos ya curados).
     */
    public const DIAS_SIN_DATO = 30;

    public const SIN_FECHA_ALTA = 'Sin fecha de alta registrada';
    public const SIN_DATO_AMBULATORIO = 'Sin dato de tratamiento ambulatorio: completar la ficha';

    /**
     * Reporte diario para la Comandancia General (2026-12-23, pedido del Área
     * de Epidemiología): efectivos y derechohabientes con dengue (sin
     * particulares ni descartados) que a la fecha de corte están:
     * - hospitalizados: ingresaron y no tienen alta (fecha de alta de la
     *   ficha o de «Observaciones adicionales (PNP)», o condición de egreso
     *   Alta / Retiro voluntario). Un referido sigue en la lista;
     * - en tratamiento ambulatorio: lo marcó la IPRESS y no tiene alta de ese
     *   tratamiento, o la tiene después del corte. Si además fue hospitalizado,
     *   el tratamiento en casa terminó al internarlo (alta ambulatoria hasta la
     *   fecha de hospitalización) o va después del alta del hospital y solo
     *   cuenta desde esa alta; también, con «sin dato», los
     *   no hospitalizados que no respondieron la pregunta (DIAS_SIN_DATO);
     * - fallecidos: aparte, los del año de la fecha de corte.
     * Mira las fichas notificadas en el último año hasta el corte.
     *
     * @return array{hospitalizados: list<array>, ambulatorios: list<array>, fallecidos: list<array>}
     */
    public static function diario(string $corte, array $filtros): array
    {
        $desde = (new \DateTimeImmutable($corte))->modify('-' . self::DIAS_REPORTE_DIARIO . ' days')->format('Y-m-d');
        $filas = array_values(array_filter(
            self::nominal($desde, $corte, $filtros),
            fn($f) => !$f['es_descartado'] && $f['condicion_texto'] !== 'PARTICULAR'
        ));
        $hosp = self::datosHospitalizacion(array_map(fn($f) => (int) $f['id'], $filas));
        $resultado = ['hospitalizados' => [], 'ambulatorios' => [], 'fallecidos' => []];
        foreach ($filas as $f) {
            [$bloque, $f] = self::situacion($f, $hosp[(int) $f['id']] ?? [], $corte);
            if ($bloque === 'fallecidos') {
                $defuncion = $f['fecha_defuncion'] ?: $f['notificacion'];
                if ($defuncion <= $corte && substr($defuncion, 0, 4) === substr($corte, 0, 4)) {
                    $resultado['fallecidos'][] = $f;
                }
            } elseif ($bloque !== null) {
                $resultado[$bloque][] = $f;
            }
        }
        if (!empty($filtros['recibidos']) && !empty($filtros['establecimiento_id'])) {
            // Referidos a esta IPRESS: cuentan mientras siguen internados (o si fallecieron).
            $recibidos = self::recibidos((int) $filtros['establecimiento_id'], $desde, $corte);
            $hospRecibidos = self::datosHospitalizacion(array_map(fn($f) => (int) $f['id'], $recibidos));
            foreach ($recibidos as $f) {
                [$bloque, $f] = self::situacion($f, $hospRecibidos[(int) $f['id']] ?? [], $corte);
                $defuncion = $f['fecha_defuncion'] ?: $f['notificacion'];
                if ($bloque === 'hospitalizados'
                    || ($bloque === 'fallecidos' && $defuncion <= $corte && substr($defuncion, 0, 4) === substr($corte, 0, 4))) {
                    $resultado[$bloque][] = $f;
                }
            }
        }
        $orden = fn($a, $b) => [$a['red'], $a['establecimiento'], $a['nombre']] <=> [$b['red'], $b['establecimiento'], $b['nombre']];
        foreach ($resultado as &$lista) {
            usort($lista, $orden);
        }

        return $resultado;
    }

    /**
     * Pacientes que hospitalizó un establecimiento en fichas de otro
     * (2026-12-24, «Registrar la hospitalización en esa ficha»): filas de
     * nominal() notificadas entre $desde y $hasta, con 'recibido' = true y
     * 'recibido_de' (la IPRESS que notificó). Se reconocen por la bitácora
     * HOSPITALIZACION de un usuario de ese establecimiento. Sin descartados
     * ni particulares, como el reporte diario.
     *
     * @return list<array>
     */
    public static function recibidos(int $establecimientoId, string $desde, string $hasta): array
    {
        $consulta = Database::conexion()->prepare(
            "SELECT DISTINCT c.id, c.establecimiento_id
               FROM caso_bitacora b
               JOIN usuario u ON u.id = b.usuario_id
               JOIN caso c    ON c.id = b.caso_id
              WHERE b.accion = 'HOSPITALIZACION' AND u.establecimiento_id = :est
                AND c.establecimiento_id <> :est2 AND c.anulado = 0
                AND c.fecha_notif BETWEEN :desde AND :hasta"
        );
        $consulta->execute(['est' => $establecimientoId, 'est2' => $establecimientoId, 'desde' => $desde, 'hasta' => $hasta]);
        $porOrigen = [];
        foreach ($consulta as $fila) {
            $porOrigen[(int) $fila['establecimiento_id']][(int) $fila['id']] = true;
        }
        $filas = [];
        // Una base nominal por IPRESS de origen (suelen ser una o dos), no del país.
        foreach ($porOrigen as $origen => $ids) {
            foreach (self::nominal($desde, $hasta, ['establecimiento_id' => $origen]) as $f) {
                if (isset($ids[(int) $f['id']]) && !$f['es_descartado'] && $f['condicion_texto'] !== 'PARTICULAR') {
                    $filas[] = $f + ['recibido' => true, 'recibido_de' => nombreEnOracion($f['establecimiento'])];
                }
            }
        }

        return $filas;
    }

    /**
     * Dónde está un paciente a la fecha de corte (reporte diario y
     * seguimiento): 'hospitalizados', 'ambulatorios' (también «sin dato»),
     * 'fallecidos' o null (de alta o sin seguimiento). Completa la fila con
     * servicio, cama, fecha de alta, días, alta_txt, sin_dato y situacion_txt.
     * $h: datosHospitalizacion() del caso.
     *
     * @return array{0: ?string, 1: array}
     */
    private static function situacion(array $f, array $h, string $corte): array
    {
        $dias = fn(string $desdeFecha): ?int => $desdeFecha !== '' && $desdeFecha <= $corte
            ? (int) (new \DateTimeImmutable($desdeFecha))->diff(new \DateTimeImmutable($corte))->days : null;
        $desdeSinDato = (new \DateTimeImmutable($corte))->modify('-' . (self::DIAS_SIN_DATO - 1) . ' days')->format('Y-m-d');
        $f['servicio'] = $h['servicio'] ?? '';
        $f['cama'] = $h['cama'] ?? '';
        $f['fecha_alta'] = $f['fecha_alta_ficha'] ?: ($h['fecha_alta'] ?? '');
        $f['condicion_egreso'] = $h['condicion_egreso'] ?? '';
        $f['dias'] = null;
        $f['alta_txt'] = '';
        $f['sin_dato'] = false;
        $f['situacion_txt'] = '';
        if ($f['es_fallecido']) {
            $f['situacion_txt'] = 'Fallecido';
            return ['fallecidos', $f];
        }
        $ingreso = $f['fecha_hosp'] ?: $f['notificacion'];
        // La condición de egreso solo decide si no hay fecha de alta: con
        // fecha, a un corte anterior seguía internado.
        $conAlta = $f['fecha_alta'] !== ''
            ? $f['fecha_alta'] <= $corte
            : in_array($f['condicion_egreso'], ['ALTA', 'RETIRO_VOLUNTARIO'], true);
        if ($f['es_hospitalizado'] && $ingreso <= $corte && !$conAlta) {
            $f['dias'] = $dias($ingreso);
            $f['situacion_txt'] = $f['es_referido'] || $f['condicion_egreso'] === 'REFERIDO' ? 'Referido' : 'Hospitalizado';
            // Alta después del corte: a esa fecha seguía hospitalizado.
            $f['alta_txt'] = $f['fecha_alta'] !== '' ? fechaIsoADmy($f['fecha_alta']) : self::SIN_FECHA_ALTA;
            return ['hospitalizados', $f];
        }
        if ($f['ambulatorio'] && ($f['fecha_alta_ambulatoria'] === '' || $f['fecha_alta_ambulatoria'] > $corte)
            // Con hospitalización, el tratamiento en casa es anterior
            // (terminó hasta el día del internamiento) o posterior: en ese
            // caso solo cuenta desde el alta del hospital.
            && (!$f['es_hospitalizado'] || $conAlta
                || ($f['fecha_alta_ambulatoria'] !== '' && $f['fecha_alta_ambulatoria'] <= $ingreso))) {
            $f['dias'] = $dias($f['inicio_sintomas'] ?: $f['notificacion']);
            $f['situacion_txt'] = 'En tratamiento ambulatorio';
            $f['alta_txt'] = $f['fecha_alta_ambulatoria'] !== '' ? fechaIsoADmy($f['fecha_alta_ambulatoria']) : self::SIN_FECHA_ALTA;
            return ['ambulatorios', $f];
        }
        if ($f['ambulatorio_resp'] === '' && !$f['es_hospitalizado'] && ($f['inicio_sintomas'] ?: $f['notificacion']) >= $desdeSinDato) {
            $f['dias'] = $dias($f['inicio_sintomas'] ?: $f['notificacion']);
            $f['situacion_txt'] = 'Sin dato de tratamiento';
            $f['alta_txt'] = self::SIN_DATO_AMBULATORIO;
            $f['sin_dato'] = true;
            return ['ambulatorios', $f];
        }
        $f['situacion_txt'] = 'Sin seguimiento activo';
        return [null, $f];
    }

    /** Días por defecto del seguimiento de pacientes (por fecha de notificación). */
    public const DIAS_SEGUIMIENTO = 90;

    /** Gravedad de la situación de una ficha (menor = más grave), para elegir la de una persona con varias fichas. */
    private const GRAVEDAD_SITUACION = [
        'Fallecido' => 0, 'Hospitalizado' => 1, 'Referido' => 1, 'En tratamiento ambulatorio' => 2,
        'Sin dato de tratamiento' => 3, 'Sin seguimiento activo' => 4, 'Descartado' => 5,
    ];

    /**
     * Días de internamiento sin fecha de alta a partir de los cuales se avisa
     * (2026-12-23, pedido de Epidemiología): un dengue rara vez pasa una
     * semana internado; más de esto suele ser un alta que nadie anotó, sobre
     * todo si estuvo en un hospital que no usa VIGÍA.
     */
    public const DIAS_ALERTA_ALTA = 10;

    /** Hospitalizado (o referido) hoy, sin fecha de alta, hace más de DIAS_ALERTA_ALTA días. */
    private static function alertaAlta(array $f): bool
    {
        return in_array($f['situacion_txt'], ['Hospitalizado', 'Referido'], true)
            && $f['fecha_alta'] === '' && $f['dias'] !== null && $f['dias'] > self::DIAS_ALERTA_ALTA;
    }

    /**
     * Días en «Probable» desde la notificación a partir de los cuales se avisa
     * (2026-12-24, pedido de la jefa de Epidemiología): para entonces el
     * resultado de laboratorio ya debería estar y la ficha, confirmada o
     * descartada.
     */
    public const DIAS_ALERTA_PROBABLE = 14;

    /** Días desde la notificación de una ficha en «Probable» si pasan de DIAS_ALERTA_PROBABLE; si no, null. */
    private static function diasProbable(array $f, string $hoy): ?int
    {
        if ($f['clasificacion'] !== 'PROBABLE' || !fechaIsoValida((string) $f['notificacion']) || $f['notificacion'] > $hoy) {
            return null;
        }
        $dias = (int) (new \DateTimeImmutable($f['notificacion']))->diff(new \DateTimeImmutable($hoy))->days;

        return $dias > self::DIAS_ALERTA_PROBABLE ? $dias : null;
    }

    /**
     * Estados del filtro del seguimiento => situacion_txt que abarcan
     * (SIN_ALTA: además, alertaAlta(); PROBABLE_PLAZO: cualquier situación
     * con alguna ficha en probable más allá del plazo).
     */
    public const ESTADOS_SEGUIMIENTO = [
        'HOSPITALIZADO' => ['Hospitalizado', 'Referido'],
        'SIN_ALTA'      => ['Hospitalizado', 'Referido'],
        'PROBABLE_PLAZO' => ['Fallecido', 'Hospitalizado', 'Referido', 'En tratamiento ambulatorio', 'Sin dato de tratamiento', 'Sin seguimiento activo'],
        'AMBULATORIO'   => ['En tratamiento ambulatorio'],
        'SIN_DATO'      => ['Sin dato de tratamiento'],
        'ALTA'          => ['Sin seguimiento activo'],
        'FALLECIDO'     => ['Fallecido'],
    ];

    /**
     * Seguimiento de pacientes con dengue (2026-12-23, pedido de
     * Epidemiología): una entrada por persona con sus fichas A97 del periodo
     * (por fecha de notificación), su situación de hoy (misma regla que el
     * reporte diario) y una línea de tiempo armada con las fechas de la ficha
     * y la bitácora (cambios de clasificación, hospitalización registrada por
     * otro establecimiento, caso nuevo pese a un posible duplicado). Más de
     * una ficha de la misma persona queda a la vista (posible duplicado).
     * Filtros: desde, hasta, red_id, q (nombre, documento, CIP o código),
     * estado (ESTADOS_SEGUIMIENTO), clasificacion ('' = probables y
     * confirmados, TODAS incluye descartados), varias (solo con más de una).
     *
     * @return list<array{persona_id: int, nombre: string, fichas: list<array>, actual: array, eventos: list<array>, ultima: string}>
     */
    public static function seguimiento(array $filtros): array
    {
        $hoy = date('Y-m-d');
        $filas = self::nominal($filtros['desde'], $filtros['hasta'], $filtros);
        if (($filtros['clasificacion'] ?? '') !== 'TODAS') {
            $filas = array_values(array_filter($filas, fn($f) => ($filtros['clasificacion'] ?? '') === ''
                ? !$f['es_descartado'] : $f['clasificacion'] === $filtros['clasificacion']));
        }
        if (!$filas) {
            return [];
        }
        $ids = array_map(fn($f) => (int) $f['id'], $filas);
        $hosp = self::datosHospitalizacion($ids);
        $bitacora = self::bitacoraSeguimiento($ids);

        $personas = [];
        foreach ($filas as $f) {
            [, $f] = self::situacion($f, $hosp[(int) $f['id']] ?? [], $hoy);
            if ($f['es_descartado']) {
                $f['situacion_txt'] = 'Descartado';
                $f['dias'] = null;
                $f['sin_dato'] = false;
                $f['alta_txt'] = '';
            }
            $f['alerta_alta'] = self::alertaAlta($f);
            $f['dias_probable'] = self::diasProbable($f, $hoy);
            $f['bitacora'] = $bitacora[(int) $f['id']] ?? [];
            $personas[$f['persona_id']][] = $f;
        }

        $q = self::sinTildes(trim((string) ($filtros['q'] ?? '')));
        $estados = self::ESTADOS_SEGUIMIENTO[$filtros['estado'] ?? ''] ?? null;
        $resultado = [];
        foreach ($personas as $personaId => $fichas) {
            usort($fichas, fn($a, $b) => [$a['notificacion'], $a['id']] <=> [$b['notificacion'], $b['id']]);
            // Situación de hoy: la más grave entre sus fichas (un fallecido o
            // un hospitalizado no deja de serlo por tener otra ficha más
            // reciente); a igual gravedad, la más reciente.
            $actual = end($fichas);
            foreach ($fichas as $f) {
                if ((self::GRAVEDAD_SITUACION[$f['situacion_txt']] ?? 9) <= (self::GRAVEDAD_SITUACION[$actual['situacion_txt']] ?? 9)
                    && ((self::GRAVEDAD_SITUACION[$f['situacion_txt']] ?? 9) < (self::GRAVEDAD_SITUACION[$actual['situacion_txt']] ?? 9) || $f['id'] > $actual['id'])) {
                    $actual = $f;
                }
            }
            if ($q !== '') {
                $texto = self::sinTildes(implode(' ', array_merge(
                    [$actual['nombre'], $actual['dni'], $actual['cip']],
                    array_column($fichas, 'codigo')
                )));
                if (!str_contains($texto, $q)) {
                    continue;
                }
            }
            if ($estados !== null && !in_array($actual['situacion_txt'], $estados, true)) {
                continue;
            }
            if (($filtros['estado'] ?? '') === 'SIN_ALTA' && !$actual['alerta_alta']) {
                continue;
            }
            // Fichas de la persona que siguen en probable pasado el plazo (la más antigua primero).
            $probablesVencidas = array_values(array_filter($fichas, fn($f) => $f['dias_probable'] !== null));
            if (($filtros['estado'] ?? '') === 'PROBABLE_PLAZO' && !$probablesVencidas) {
                continue;
            }
            if (!empty($filtros['varias']) && count($fichas) < 2) {
                continue;
            }
            $eventos = [];
            $ultima = '';
            foreach ($fichas as $f) {
                foreach (self::eventosFicha($f) as $evento) {
                    $eventos[] = $evento;
                }
                foreach ($f['bitacora'] as $b) {
                    $ultima = max($ultima, $b['fecha']);
                }
            }
            usort($eventos, fn($a, $b) => [$a['fecha'], $a['orden']] <=> [$b['fecha'], $b['orden']]);
            $resultado[] = [
                'persona_id' => (int) $personaId,
                'nombre'     => $actual['nombre'],
                'fichas'     => $fichas,
                'actual'     => $actual,
                'eventos'    => $eventos,
                'ultima'     => $ultima,
                'probables_vencidas' => $probablesVencidas,
            ];
        }
        // Primero los que siguen en atención, luego por días y nombre.
        $peso = ['Hospitalizado' => 0, 'Referido' => 0, 'En tratamiento ambulatorio' => 1, 'Sin dato de tratamiento' => 2,
                 'Sin seguimiento activo' => 3, 'Fallecido' => 4, 'Descartado' => 5];
        usort($resultado, fn($a, $b) => [$peso[$a['actual']['situacion_txt']] ?? 9, -($a['actual']['dias'] ?? -1), $a['nombre']]
            <=> [$peso[$b['actual']['situacion_txt']] ?? 9, -($b['actual']['dias'] ?? -1), $b['nombre']]);

        return $resultado;
    }

    /**
     * Fichas de dengue de un establecimiento (las que notificó) con el
     * paciente hospitalizado hoy, sin fecha de alta, hace más de
     * DIAS_ALERTA_ALTA días: el aviso del Panel del registrador para que
     * actualice el alta. Mira el último año; sin descartados ni fallecidos.
     *
     * @return list<array{id: int, codigo: string, nombre: string, lugar: string, ingreso: string, dias: int}>
     */
    public static function internadosSinAlta(int $establecimientoId): array
    {
        $hoy = date('Y-m-d');
        $desde = (new \DateTimeImmutable($hoy))->modify('-' . self::DIAS_REPORTE_DIARIO . ' days')->format('Y-m-d');
        $filtros = ['establecimiento_id' => $establecimientoId];
        // Sin hospitalizados en el año no hace falta armar la base nominal.
        $candidatos = array_filter(self::casos($desde, $hoy, $filtros), fn($c) => $c['hospitalizado'] && !$c['descartado'] && !$c['fallecido']);
        if (!$candidatos) {
            return [];
        }
        $idsCandidatos = array_flip(array_column($candidatos, 'id'));
        $filas = array_filter(self::nominal($desde, $hoy, $filtros), fn($f) => isset($idsCandidatos[(int) $f['id']]));
        $hosp = self::datosHospitalizacion(array_map(fn($f) => (int) $f['id'], $filas));
        $resultado = [];
        foreach ($filas as $f) {
            [, $f] = self::situacion($f, $hosp[(int) $f['id']] ?? [], $hoy);
            if (!self::alertaAlta($f)) {
                continue;
            }
            $resultado[] = [
                'id' => (int) $f['id'], 'codigo' => (string) $f['codigo'], 'nombre' => (string) $f['nombre'],
                'lugar' => trim((string) $f['lugar']), 'ingreso' => $f['fecha_hosp'] ?: $f['notificacion'], 'dias' => (int) $f['dias'],
            ];
        }
        usort($resultado, fn($a, $b) => $b['dias'] <=> $a['dias']);

        return $resultado;
    }

    /**
     * Fichas de dengue de un establecimiento (las que notificó) que siguen en
     * «Probable» más de DIAS_ALERTA_PROBABLE días después de la notificación:
     * el aviso del Panel del registrador para que confirme o descarte. Mira
     * el último año; las más antiguas primero.
     *
     * @return list<array{id: int, codigo: string, nombre: string, notificacion: string, dias: int}>
     */
    public static function probablesSinCerrar(int $establecimientoId): array
    {
        $hoy = date('Y-m-d');
        $desde = (new \DateTimeImmutable($hoy))->modify('-' . self::DIAS_REPORTE_DIARIO . ' days')->format('Y-m-d');
        $hasta = (new \DateTimeImmutable($hoy))->modify('-' . (self::DIAS_ALERTA_PROBABLE + 1) . ' days')->format('Y-m-d');
        $filtros = ['establecimiento_id' => $establecimientoId];
        $candidatos = array_filter(self::casos($desde, $hasta, $filtros), fn($c) => $c['clasificacion'] === 'PROBABLE');
        if (!$candidatos) {
            return [];
        }
        $idsCandidatos = array_flip(array_column($candidatos, 'id'));
        $resultado = [];
        foreach (self::nominal($desde, $hasta, $filtros) as $f) {
            $dias = isset($idsCandidatos[(int) $f['id']]) ? self::diasProbable($f, $hoy) : null;
            if ($dias === null) {
                continue;
            }
            $resultado[] = [
                'id' => (int) $f['id'], 'codigo' => (string) $f['codigo'], 'nombre' => (string) $f['nombre'],
                'notificacion' => (string) $f['notificacion'], 'dias' => $dias,
                'pendientes' => $f['pruebas_pendientes'],
            ];
        }
        usort($resultado, fn($a, $b) => [$b['dias'], $a['id']] <=> [$a['dias'], $b['id']]);

        return $resultado;
    }

    /** Días por defecto de la lista de confirmados recientes (por fecha de confirmación). */
    public const DIAS_CONFIRMADOS = 30;

    /**
     * Confirmados recientes (2026-12-24, pedido de la jefa de Epidemiología:
     * «la última actualización de casos confirmados»): fichas de dengue que
     * hoy están en «Confirmado», con la fecha en que se confirmaron. Esa
     * fecha es la del último cambio de clasificación a Confirmado de la
     * bitácora (se registra desde julio de 2026, antes de la primera subida);
     * si la ficha nunca cambió de clasificación, se registró ya confirmada y
     * vale la fecha de registro. Filtros: desde y hasta (fecha de
     * confirmación), red_id, q (nombre, documento, CIP o código).
     *
     * @return list<array> filas de nominal() con fecha_confirmacion (Y-m-d H:i:s),
     *         origen_confirmacion, confirmado_por y situacion_txt; la más reciente primero
     */
    public static function confirmados(array $filtros): array
    {
        $hoy = date('Y-m-d');
        // Se confirma después de notificar: basta mirar las notificaciones
        // del año anterior a «desde» hasta «hasta».
        $desdeNotif = (new \DateTimeImmutable($filtros['desde']))->modify('-' . self::DIAS_REPORTE_DIARIO . ' days')->format('Y-m-d');
        $filtrosCasos = ['red_id' => $filtros['red_id'] ?? null, 'establecimiento_id' => $filtros['establecimiento_id'] ?? null];
        $candidatos = array_filter(self::casos($desdeNotif, $filtros['hasta'], $filtrosCasos), fn($c) => $c['clasificacion'] === 'CONFIRMADO');
        if (!$candidatos) {
            return [];
        }
        $ids = array_map(fn($c) => (int) $c['id'], $candidatos);
        $confirmacion = self::fechasConfirmacion($ids);
        $enRango = [];
        foreach ($confirmacion as $id => $dato) {
            $dia = substr($dato['fecha'], 0, 10);
            if ($dia >= $filtros['desde'] && $dia <= $filtros['hasta']) {
                $enRango[$id] = $dato;
            }
        }
        if (!$enRango) {
            return [];
        }
        $q = self::sinTildes(trim((string) ($filtros['q'] ?? '')));
        $filas = array_values(array_filter(self::nominal($desdeNotif, $filtros['hasta'], $filtrosCasos), fn($f) => isset($enRango[(int) $f['id']])));
        $hosp = self::datosHospitalizacion(array_map(fn($f) => (int) $f['id'], $filas));
        $resultado = [];
        foreach ($filas as $f) {
            if ($q !== '' && !str_contains(self::sinTildes(implode(' ', [$f['nombre'], $f['dni'], $f['cip'], $f['codigo']])), $q)) {
                continue;
            }
            [, $f] = self::situacion($f, $hosp[(int) $f['id']] ?? [], $hoy);
            $dato = $enRango[(int) $f['id']];
            $resultado[] = $f + [
                'fecha_confirmacion'  => $dato['fecha'],
                'origen_confirmacion' => $dato['origen'],
                'confirmado_por'      => $dato['usuario'],
            ];
        }
        usort($resultado, fn($a, $b) => [$b['fecha_confirmacion'], $b['id']] <=> [$a['fecha_confirmacion'], $a['id']]);

        return $resultado;
    }

    /**
     * Fecha, forma y usuario de la confirmación de cada ficha: el último
     * «De X a CONFIRMADO» de la bitácora o, si no cambió nunca, el registro.
     *
     * @return array<int, array{fecha: string, origen: string, usuario: string}>
     */
    private static function fechasConfirmacion(array $ids): array
    {
        $consulta = Database::conexion()->query(
            "SELECT b.caso_id, b.accion, b.detalle, b.fecha, COALESCE(u.nombre, '') AS usuario
               FROM caso_bitacora b LEFT JOIN usuario u ON u.id = b.usuario_id
              WHERE b.caso_id IN (" . implode(',', array_map('intval', $ids)) . ")
                AND b.accion IN ('CREACION', 'CLASIFICACION')
           ORDER BY b.fecha, b.id"
        );
        $creacion = [];
        $cambio = [];
        foreach ($consulta as $fila) {
            $id = (int) $fila['caso_id'];
            if ($fila['accion'] === 'CREACION') {
                $creacion[$id] ??= ['fecha' => (string) $fila['fecha'], 'origen' => 'Registrada como confirmada', 'usuario' => (string) $fila['usuario']];
            } elseif (preg_match('/^De (\w+) a CONFIRMADO\.?$/u', (string) $fila['detalle'], $m)) {
                $cambio[$id] = ['fecha' => (string) $fila['fecha'], 'origen' => 'De ' . datosClasificacion($m[1])['etiqueta'] . ' a Confirmado', 'usuario' => (string) $fila['usuario']];
            }
        }
        // Fichas sin bitácora de registro (no debería haber): su fecha de creación.
        $faltan = array_diff(array_map('intval', $ids), array_keys($creacion), array_keys($cambio));
        if ($faltan) {
            foreach (Database::conexion()->query('SELECT id, creado_en FROM caso WHERE id IN (' . implode(',', $faltan) . ')') as $fila) {
                $creacion[(int) $fila['id']] = ['fecha' => (string) $fila['creado_en'], 'origen' => 'Registrada como confirmada', 'usuario' => ''];
            }
        }

        return $cambio + $creacion;
    }

    /** Hitos de una ficha para la línea de tiempo: fecha (Y-m-d o Y-m-d H:i), orden dentro del día, texto y detalle. */
    private static function eventosFicha(array $f): array
    {
        $eventos = [];
        $agregar = function (string $fecha, int $orden, string $texto, string $detalle = '', string $tipo = '') use (&$eventos, $f) {
            if ($fecha !== '') {
                $eventos[] = ['fecha' => $fecha, 'orden' => $orden, 'texto' => $texto, 'detalle' => $detalle, 'tipo' => $tipo, 'codigo' => $f['codigo'], 'caso_id' => (int) $f['id']];
            }
        };
        $agregar($f['inicio_sintomas'], 1, 'Inicio de síntomas');
        $agregar($f['notificacion'], 2, 'Notificado: ' . $f['tipo'], nombreEnOracion($f['establecimiento']) . ' · ficha ' . $f['codigo'], 'notificacion');
        $agregar($f['fecha_hosp'], 3, 'Hospitalizado', $f['lugar'], 'hospital');
        $agregar($f['fecha_uci'], 4, 'Ingreso a UCI', '', 'grave');
        $agregar($f['fecha_referencia'], 5, 'Referido', '', 'hospital');
        $agregar($f['fecha_alta'], 6, 'Alta del hospital', $f['condicion_egreso'] !== '' ? (CONDICIONES_EGRESO[$f['condicion_egreso']] ?? '') : '', 'alta');
        $agregar($f['fecha_alta_ambulatoria'], 7, 'Alta del tratamiento ambulatorio', '', 'alta');
        $agregar($f['fecha_defuncion'], 8, 'Fallecido', $f['fallecido_relacionado'] !== '' ? 'Relacionado a la arbovirosis: ' . $f['fallecido_relacionado'] : '', 'grave');
        foreach ($f['bitacora'] as $b) {
            $texto = match ($b['accion']) {
                'CLASIFICACION'   => 'Cambio de clasificación',
                'HOSPITALIZACION' => 'Hospitalización registrada por otro establecimiento',
                'DUPLICADO_NUEVO' => 'Registrada como caso nuevo pese a un posible duplicado',
                default           => null,
            };
            if ($texto !== null) {
                $agregar(substr($b['fecha'], 0, 16), 9, $texto, self::detalleBitacora($b), $b['accion'] === 'CLASIFICACION' ? 'clasificacion' : '');
            }
        }
        return $eventos;
    }

    /** «De PROBABLE a CONFIRMADO.» con las etiquetas de la clasificación, más quién lo hizo. */
    private static function detalleBitacora(array $b): string
    {
        $detalle = (string) $b['detalle'];
        if ($b['accion'] === 'CLASIFICACION' && preg_match('/^De (\w+) a (\w+)\.?$/u', $detalle, $m)) {
            $detalle = datosClasificacion($m[1])['etiqueta'] . ' → ' . datosClasificacion($m[2])['etiqueta'];
        }
        return trim($detalle . ($b['usuario'] !== '' ? ' · ' . $b['usuario'] : ''));
    }

    /** Movimientos de bitácora que importan al seguimiento, por caso. */
    private static function bitacoraSeguimiento(array $ids): array
    {
        $consulta = Database::conexion()->query(
            "SELECT b.caso_id, b.accion, b.detalle, b.fecha, COALESCE(u.nombre, '') AS usuario
               FROM caso_bitacora b LEFT JOIN usuario u ON u.id = b.usuario_id
              WHERE b.caso_id IN (" . implode(',', array_map('intval', $ids)) . ")
                AND b.accion IN ('CREACION', 'EDICION', 'CLASIFICACION', 'HOSPITALIZACION', 'DUPLICADO_NUEVO')
           ORDER BY b.fecha, b.id"
        );
        $datos = [];
        foreach ($consulta as $fila) {
            $datos[(int) $fila['caso_id']][] = [
                'accion' => (string) $fila['accion'], 'detalle' => (string) $fila['detalle'],
                'fecha' => (string) $fila['fecha'], 'usuario' => (string) $fila['usuario'],
            ];
        }
        return $datos;
    }

    private static function sinTildes(string $texto): string
    {
        return strtr(mb_strtolower($texto), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    }

    /** Servicio, cama, fecha de alta y condición de egreso del bloque común de hospitalización (caso.hosp_*). */
    private static function datosHospitalizacion(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $consulta = Database::conexion()->query(
            'SELECT c.id, c.fecha_alta, c.hosp_condicion_egreso, c.hosp_cama, COALESCE(sh.nombre, c.hosp_servicio_otro) AS servicio
               FROM caso c LEFT JOIN servicio_hospitalario sh ON sh.id = c.hosp_servicio_id
              WHERE c.id IN (' . implode(',', array_map('intval', $ids)) . ')'
        );
        $datos = [];
        foreach ($consulta as $fila) {
            $datos[(int) $fila['id']] = [
                'fecha_alta'       => (string) ($fila['fecha_alta'] ?? ''),
                'condicion_egreso' => (string) ($fila['hosp_condicion_egreso'] ?? ''),
                'cama'             => (string) ($fila['hosp_cama'] ?? ''),
                'servicio'         => (string) ($fila['servicio'] ?? ''),
            ];
        }

        return $datos;
    }
}
