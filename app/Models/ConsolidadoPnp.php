<?php
namespace App\Models;

/**
 * "Registro semanal de notificación epidemiológica consolidada" del Área de
 * Epidemiología PNP (hoja CONSOLIDADA TITULAR, 2026-10-21). Decisión del
 * usuario: cada caso se registra (registro de otras enfermedades; el cólera,
 * en la ficha A00) y el consolidado los cuenta. Qué códigos van en cada grupo
 * lo dice cie10_vigilancia.consolidado.
 *
 * Desde EdaIraDiario::VIGENTE_DESDE (SE 49 de 2026) EDA, disentería, IRA,
 * neumonía, SOB y asma salen del formulario diario de conteos
 * (EdaIraDiario), y los registros por paciente de esos grupos ya no cuentan
 * (se listan en "no_cuentan" para avisar). El cólera sigue saliendo de sus
 * fichas.
 *
 * Tres tablas, con una fila por situación (T titular, F familiar, AC alumno
 * o cadete, P particular), provincia y distrito de residencia (en el
 * formulario diario, los del establecimiento):
 *   - EDA y cólera: diarrea aguda, sospechosos de cólera y disentería; casos,
 *     defunciones y hospitalizados por <1a, 1-4a y 5a+.
 *   - IRA, asma y SOB: IRA (no neumonía), neumonía, neumonía grave /
 *     enfermedad muy grave (NG+EMG), hospitalizados NG+EMG, defunciones
 *     intra y extrahospitalarias (N+NG+EMG) en menores de 5 años; SOB y asma
 *     por <2a, 2-4a y 5a+.
 *   - Neumonía de 5 años a más: casos, hospitalizados y defunciones intra y
 *     extrahospitalarias por 5-9, 10-19, 20-59 y 60+.
 * Los casos descartados no cuentan.
 */
class ConsolidadoPnp
{
    public const NOMBRE = 'Registro semanal de notificación epidemiológica consolidada';

    /**
     * Columnas de cada tabla, como en el Excel del área: grupo => [subgrupo
     * => [etiqueta => clave]] (EDA, tres niveles) o grupo => [etiqueta =>
     * clave] (IRA y neumonía, dos niveles). Las comparten la pantalla y el CSV.
     */
    public static function columnas(): array
    {
        $edadesEda = ['<1a' => 'm1', '1-4a' => 'a1_4', '5a+' => 'a5'];
        $eda = [];
        foreach (['EDA' => 'Diarrea aguda (no incluye sospechosos de cólera)', 'COLERA' => 'Sospechosos de cólera', 'DISENTERIA' => 'Disentería'] as $grupo => $titulo) {
            foreach (['casos' => 'N.° de casos', 'def' => 'N.° de def.', 'hosp' => 'N.° de hosp.'] as $medida => $subtitulo) {
                $eda[$titulo][$subtitulo] = array_map(fn($rango) => "$grupo.$medida.$rango", $edadesEda);
            }
        }
        $menores5 = fn(string $prefijo) => array_map(fn($rango) => "$prefijo.$rango", ['<2m' => 'm0_1', '2-11m' => 'm2_11', '1-4a' => 'a1_4']);
        $sobAsma = fn(string $grupo) => array_map(fn($rango) => "$grupo.casos.$rango", ['<2a' => 'a0_1', '2-4a' => 'a2_4', '5a+' => 'a5']);
        $neumonia = [];
        foreach (['a5_9' => '5 - 9 años', 'a10_19' => '10 - 19 años', 'a20_59' => '20 - 59 años', 'a60' => '60 años a más'] as $rango => $titulo) {
            $neumonia[$titulo] = ['Casos' => "casos.$rango", 'Hosp.' => "hosp.$rango", 'Def. int.' => "def_int.$rango", 'Def. ext.' => "def_ext.$rango"];
        }

        return [
            'eda' => $eda,
            'ira' => [
                'Casos de IRA (no neumonía)' => ['<2m' => 'IRA.casos.m0_1', '2-11m' => 'IRA.casos.m2_11', '1-4a' => 'IRA.casos.a1_4', '5a+' => 'IRA.casos.a5'],
                'Casos de neumonía' => ['2-11m' => 'N.casos.m2_11', '1-4a' => 'N.casos.a1_4'],
                'Neumonía grave / enf. muy grave' => $menores5('NG.casos'),
                'Hospitalizados NG + EMG' => $menores5('NG.hosp'),
                'Defunción intrahospitalaria (N + NG + EMG)' => $menores5('N.def_int'),
                'Defunción extrahospitalaria (N + NG + EMG)' => $menores5('N.def_ext'),
                'Casos de SOB' => $sobAsma('SOBA'),
                'Casos de asma' => $sobAsma('ASMA'),
            ],
            'neumonia' => $neumonia,
        ];
    }

    /** Claves de columna de una tabla, en orden (aplana columnas()). */
    public static function clavesDe(array $grupos): array
    {
        $claves = [];
        array_walk_recursive($grupos, function ($clave) use (&$claves) {
            $claves[] = $clave;
        });

        return $claves;
    }

    /**
     * @param array{anio: int, semana: int, establecimiento_id: ?int, usuario: array} $filtros
     * @return array{eda: array, ira: array, neumonia: array, total: int}
     */
    public static function semana(array $filtros): array
    {
        $filas = FormatoPnp::casos(
            $filtros,
            "((e.cie10 = :otras AND c.cie10_dx IS NOT NULL) OR e.cie10 = 'A00') AND c.clasificacion <> 'DESCARTADO'",
            ['otras' => Cie10Vigilancia::REGISTRO_OTRAS]
        );
        $valores = FormatoPnp::valores(array_column($filas, 'id'));

        $tablas = ['eda' => [], 'ira' => [], 'neumonia' => []];
        $total = 0;
        $noCuentan = [];
        foreach ($filas as $fila) {
            $grupo = $fila['modalidad'] === 'FICHA' ? 'COLERA' : Cie10Vigilancia::grupoConsolidado((string) $fila['cie10_dx']);
            if (self::reemplazadoPorDiario($fila, $grupo)) {
                $noCuentan[] = ['id' => (int) $fila['id'], 'codigo' => (string) $fila['codigo'], 'cie10' => (string) $fila['cie10_dx']];
                continue;
            }
            $edad = self::edad($fila);
            if ($grupo === null || $edad === null) {
                continue;
            }
            $v = $valores[(int) $fila['id']] ?? [];
            $fallecido = (bool) $fila['fallecido'];
            $lugarDefuncion = $v['reg_lugar_defuncion']['valor'] ?? '';
            $intra = $fallecido && $lugarDefuncion === 'INTRAHOSPITALARIA';
            $extra = $fallecido && $lugarDefuncion === 'EXTRAHOSPITALARIA';
            $hospitalizado = (bool) $fila['hospitalizado'] || $intra;
            $clave = implode('|', [self::situacion($fila), (string) $fila['provincia_residencia'], (string) $fila['distrito_residencia']]);
            $sumar = function (string $tabla, string $columna) use (&$tablas, $clave): void {
                $tablas[$tabla][$clave][$columna] = ($tablas[$tabla][$clave][$columna] ?? 0) + 1;
            };
            $total++;

            if (in_array($grupo, ['EDA', 'COLERA', 'DISENTERIA'], true)) {
                $rango = $edad['anios'] < 1 ? 'm1' : ($edad['anios'] < 5 ? 'a1_4' : 'a5');
                $sumar('eda', "$grupo.casos.$rango");
                if ($fallecido) {
                    $sumar('eda', "$grupo.def.$rango");
                }
                if ($hospitalizado) {
                    $sumar('eda', "$grupo.hosp.$rango");
                }
            } elseif ($grupo === 'IRA') {
                $sumar('ira', 'IRA.casos.' . self::rangoMenor5($edad, true));
            } elseif ($grupo === 'SOBA' || $grupo === 'ASMA') {
                $sumar('ira', "$grupo.casos." . ($edad['anios'] < 2 ? 'a0_1' : ($edad['anios'] < 5 ? 'a2_4' : 'a5')));
            } elseif ($grupo === 'NEUMONIA' && $edad['anios'] < 5) {
                $rango = self::rangoMenor5($edad, false);
                // En un menor de 2 meses toda neumonía es grave (AIEPI): el
                // formato no tiene columna de neumonía <2m.
                $grave = $rango === 'm0_1' || ($v['reg_neumonia_grave']['valor'] ?? '') === 'SI';
                $sumar('ira', ($grave ? 'NG' : 'N') . '.casos.' . $rango);
                if ($grave && $hospitalizado) {
                    $sumar('ira', 'NG.hosp.' . $rango);
                }
                if ($intra || $extra) {
                    $sumar('ira', 'N.' . ($intra ? 'def_int' : 'def_ext') . '.' . $rango);
                }
            } elseif ($grupo === 'NEUMONIA') {
                $rango = $edad['anios'] < 10 ? 'a5_9' : ($edad['anios'] < 20 ? 'a10_19' : ($edad['anios'] < 60 ? 'a20_59' : 'a60'));
                $sumar('neumonia', "casos.$rango");
                if ($hospitalizado) {
                    $sumar('neumonia', "hosp.$rango");
                }
                if ($intra || $extra) {
                    $sumar('neumonia', ($intra ? 'def_int' : 'def_ext') . ".$rango");
                }
            }
        }

        $total += self::sumarDiarioAlConsolidado($tablas, $filtros);

        foreach ($tablas as $nombre => $porFila) {
            ksort($porFila);
            $tablas[$nombre] = [];
            foreach ($porFila as $clave => $columnas) {
                [$situacion, $provincia, $distrito] = explode('|', $clave);
                $tablas[$nombre][] = ['situacion' => $situacion, 'provincia' => $provincia, 'distrito' => $distrito, 'n' => $columnas];
            }
        }

        return $tablas + ['total' => $total, 'no_cuentan' => $noCuentan];
    }

    /**
     * ¿Es un registro por paciente de EDA/IRA (no cólera) de una SE con
     * formulario diario? Esos ya no cuentan: el día se reporta en
     * EdaIraDiario y contarlos sumaría el caso dos veces.
     */
    private static function reemplazadoPorDiario(array $fila, ?string $grupo): bool
    {
        if ($grupo === null || $grupo === 'COLERA') {
            return false;
        }
        [$anio, $semana] = [(int) $fila['anio_epi'], (int) $fila['semana_epi']];

        // Semana de transición (EdaIraDiario::TRANSICION): solo si esa IPRESS
        // ya cargó días del formulario en esa SE.
        return EdaIraDiario::vigente($anio, $semana)
            || (EdaIraDiario::esTransicion($anio, $semana) && EdaIraDiario::tieneDias((int) $fila['establecimiento_id'], $anio, $semana));
    }

    /** Columnas <5 años del formulario diario de IRAs (las demás son de 5 años a más). */
    private const FILAS_MENOR5 = ['m0_1', 'm2_11', 'a1_4'];

    /** ¿La columna del formulario diario es de casos (y no hosp. ni defunciones)? */
    private static function esColumnaDeCasos(string $formulario, string $columna): bool
    {
        return $formulario === 'EDA' ? str_ends_with($columna, '.casos') : in_array($columna, ['iras', 'neum_no_grave', 'neum_grave', 'sob', 'asma'], true);
    }

    /**
     * Suma el formulario diario de la semana a las tablas del consolidado del
     * Área, con la provincia y el distrito del establecimiento (el formulario
     * no pide lugar). Devuelve los casos sumados.
     */
    private static function sumarDiarioAlConsolidado(array &$tablas, array $filtros): int
    {
        $total = 0;
        foreach (EdaIraDiario::sumas($filtros) as $r) {
            $clave = implode('|', [EdaIraDiario::SITUACION[$r['beneficiario']], (string) $r['provincia'], (string) $r['distrito']]);
            $n = (int) $r['valor'];
            $sumar = function (string $tabla, string $columna) use (&$tablas, $clave, $n): void {
                $tablas[$tabla][$clave][$columna] = ($tablas[$tabla][$clave][$columna] ?? 0) + $n;
            };
            [$fila, $columna] = [$r['fila'], $r['columna']];
            if ($r['formulario'] === 'EDA') {
                [$tipo, $medida] = explode('.', $columna);
                $rango = in_array($fila, ['m1', 'a1_4'], true) ? $fila : 'a5';
                $sumar('eda', ($tipo === 'acuosa' ? 'EDA' : 'DISENTERIA') . ".$medida.$rango");
            } elseif ($columna === 'iras') {
                // Con NOTI ampliado hay IRAS por grupo de 5 años a más: el Área los pide juntos.
                $sumar('ira', 'IRA.casos.' . (in_array($fila, self::FILAS_MENOR5, true) ? $fila : 'a5'));
            } elseif ($columna === 'sob' || $columna === 'asma') {
                $rango = ['sob_0_1' => 'a0_1', 'sob_2_4' => 'a2_4', 'a5' => 'a5'][$fila];
                $sumar('ira', ($columna === 'sob' ? 'SOBA' : 'ASMA') . ".casos.$rango");
            } elseif (in_array($fila, self::FILAS_MENOR5, true)) {
                $sumar('ira', match ($columna) {
                    'neum_no_grave' => "N.casos.$fila",
                    'neum_grave'    => "NG.casos.$fila",
                    'hosp'          => "NG.hosp.$fila",
                    default         => "N.$columna.$fila", // def_int, def_ext
                });
            } else {
                $sumar('neumonia', ($columna === 'neum_no_grave' ? 'casos' : $columna) . ".$fila");
            }
            if (self::esColumnaDeCasos($r['formulario'], $columna)) {
                $total += $n;
            }
        }

        return $total;
    }

    public const NOTI = 'EDAs e IRAs para NOTI (CDC-MINSA)';

    /** Filas del formulario de EDAs de NOTI: clave => etiqueta. */
    public const NOTI_EDADES_EDA = ['m1' => '< 1a', 'a1_4' => '1-4 a', 'a5_11' => '5-11 a', 'a12_17' => '12-17 a', 'a18_29' => '18-29 a', 'a30_59' => '30-59 a', 'a60' => '>60 a'];

    /** Columnas del formulario de IRAs de NOTI: clave => etiqueta. */
    public const NOTI_COLUMNAS_IRA = [
        'iras' => 'IRAS', 'neum_no_grave' => 'Neum. no grave', 'neum_grave' => 'Neum. grave',
        'hosp' => 'Hosp.', 'def_int' => 'Def. intrahospitalarias', 'def_ext' => 'Def. extrahospitalarias', 'sob_asma' => 'SOB/ASMA',
    ];

    /**
     * Filas del formulario de IRAs de NOTI con las columnas que tienen casilla
     * en cada una (las demás están vacías en NOTI): clave => [etiqueta, columnas].
     */
    public const NOTI_FILAS_IRA = [
        'm0_1'    => ['<02 m.', ['iras', 'neum_grave', 'hosp', 'def_int', 'def_ext']],
        'm2_11'   => ['02-11 m.', ['iras', 'neum_no_grave', 'neum_grave', 'hosp', 'def_int', 'def_ext']],
        'a1_4'    => ['01-04 a', ['iras', 'neum_no_grave', 'neum_grave', 'hosp', 'def_int', 'def_ext']],
        'a5_9'    => ['05-09 años', ['neum_no_grave', 'hosp', 'def_int', 'def_ext']],
        'a10_19'  => ['10-19 años', ['neum_no_grave', 'hosp', 'def_int', 'def_ext']],
        'a20_59'  => ['20-59 años', ['neum_no_grave', 'hosp', 'def_int', 'def_ext']],
        'a60'     => ['60 años a más', ['neum_no_grave', 'hosp', 'def_int', 'def_ext']],
        'sob_0_1' => ['<02 a', ['sob_asma']],
        'sob_2_4' => ['02-04 a.', ['sob_asma']],
    ];

    /**
     * Filas de IRAs de NOTI de un lugar: con NOTI ampliado (ver
     * EdaIraDiario::FILAS_5_MAS), IRAS en cada grupo de 5 años a más y
     * SOB/ASMA de 05 años a más.
     */
    public static function notiFilasIra(bool $ampliada): array
    {
        $filas = self::NOTI_FILAS_IRA;
        if ($ampliada) {
            foreach (EdaIraDiario::FILAS_5_MAS as $fila) {
                array_unshift($filas[$fila][1], 'iras');
            }
            $filas['a5'] = ['05 años a más', ['sob_asma']];
        }

        return $filas;
    }

    /**
     * EDAs e IRAs de la semana con las casillas de los formularios de NOTI
     * (CDC-MINSA), para copiarlas allá (2026-11-26, aprobado por Epidemiología:
     * a NOTI van cantidades con sus criterios; VIGÍA guarda cada atención).
     * Una hoja por lugar probable de infección, porque NOTI pide uno por
     * formulario. Cuenta los mismos registros que el consolidado semanal, sin
     * las fichas de cólera (se notifican aparte, en la notificación individual).
     *
     *  - EDAs: diarrea acuosa (EDA) y disentérica, por < 1a ... >60 a: casos,
     *    hospitalizaciones y defunciones.
     *  - IRAs: IRA (no neumonía) en menores de 5; neumonía no grave y grave
     *    (en menores de 2 meses toda neumonía es grave), sus hospitalizaciones
     *    y defunciones intra y extrahospitalarias; SOB y asma sumados en
     *    menores de 5. IRA, SOB y asma de 5 años a más no tienen casilla.
     *
     * @param array{anio: int, semana: int, establecimiento_id: ?int, usuario: array} $filtros
     * @return array{lugares: list<array{nombre: string, eda: array, ira: array, total: int}>, sin_gravedad: list<array>, sin_edad: list<array>, sin_casilla: array<string, int>, total: int}
     */
    public static function noti(array $filtros): array
    {
        $filas = FormatoPnp::casos(
            $filtros,
            "e.cie10 = :otras AND c.cie10_dx IS NOT NULL AND c.clasificacion <> 'DESCARTADO'",
            ['otras' => Cie10Vigilancia::REGISTRO_OTRAS]
        );
        $valores = FormatoPnp::valores(array_column($filas, 'id'));

        $lugares = [];
        $sinGravedad = $sinEdad = $noCuentan = [];
        $sinCasilla = ['IRA' => 0, 'SOB' => 0, 'ASMA' => 0];
        $total = 0;
        foreach ($filas as $fila) {
            $grupo = Cie10Vigilancia::grupoConsolidado((string) $fila['cie10_dx']);
            if (!in_array($grupo, ['EDA', 'DISENTERIA', 'IRA', 'NEUMONIA', 'SOBA', 'ASMA'], true)) {
                continue;
            }
            $caso = ['id' => (int) $fila['id'], 'codigo' => (string) $fila['codigo'], 'cie10' => (string) $fila['cie10_dx']];
            if (self::reemplazadoPorDiario($fila, $grupo)) {
                $noCuentan[] = $caso;
                continue;
            }
            $edad = self::edad($fila);
            if ($edad === null) {
                $sinEdad[] = $caso;
                continue;
            }
            $anios = $edad['anios'];
            $v = $valores[(int) $fila['id']] ?? [];
            $fallecido = (bool) $fila['fallecido'];
            $lugarDefuncion = $v['reg_lugar_defuncion']['valor'] ?? '';
            $intra = $fallecido && $lugarDefuncion === 'INTRAHOSPITALARIA';
            $hospitalizado = (bool) $fila['hospitalizado'] || $intra;

            $clave = (string) ($fila['lugar_contagio_distrito_id'] ?? '');
            $lugares[$clave] ??= [
                'nombre' => $clave === '' ? '' : implode(' / ', array_filter(array_map('trim', [(string) $fila['lugar_departamento'], (string) $fila['lugar_provincia'], (string) $fila['lugar_distrito']]))),
                'eda' => [], 'ira' => [], 'total' => 0, 'diario' => false,
            ];
            $sumar = function (string $tabla, string $filaNoti, string $columna) use (&$lugares, $clave): void {
                $lugares[$clave][$tabla][$filaNoti][$columna] = ($lugares[$clave][$tabla][$filaNoti][$columna] ?? 0) + 1;
            };

            if ($grupo === 'EDA' || $grupo === 'DISENTERIA') {
                $rango = $anios < 1 ? 'm1' : ($anios < 5 ? 'a1_4' : ($anios < 12 ? 'a5_11' : ($anios < 18 ? 'a12_17' : ($anios < 30 ? 'a18_29' : ($anios < 60 ? 'a30_59' : 'a60')))));
                $tipo = $grupo === 'EDA' ? 'acuosa' : 'disenterica';
                $sumar('eda', $rango, "$tipo.casos");
                if ($hospitalizado) {
                    $sumar('eda', $rango, "$tipo.hosp");
                }
                if ($fallecido) {
                    $sumar('eda', $rango, "$tipo.def");
                }
            } elseif ($grupo === 'IRA') {
                if ($anios >= 5) {
                    $sinCasilla['IRA']++;
                    continue;
                }
                $sumar('ira', self::rangoMenor5($edad, false), 'iras');
            } elseif ($grupo === 'SOBA' || $grupo === 'ASMA') {
                if ($anios >= 5) {
                    $sinCasilla[$grupo === 'SOBA' ? 'SOB' : 'ASMA']++;
                    continue;
                }
                $sumar('ira', $anios < 2 ? 'sob_0_1' : 'sob_2_4', 'sob_asma');
            } else {
                $rango = $anios < 5 ? self::rangoMenor5($edad, false)
                    : ($anios < 10 ? 'a5_9' : ($anios < 20 ? 'a10_19' : ($anios < 60 ? 'a20_59' : 'a60')));
                if ($anios < 5) {
                    $gravedad = $v['reg_neumonia_grave']['valor'] ?? '';
                    if ($rango !== 'm0_1' && $gravedad === '') {
                        // Sin decir si es grave no tiene columna: se avisa para corregirlo.
                        $sinGravedad[] = $caso;
                        continue;
                    }
                    $sumar('ira', $rango, ($rango === 'm0_1' || $gravedad === 'SI') ? 'neum_grave' : 'neum_no_grave');
                } else {
                    $sumar('ira', $rango, 'neum_no_grave');
                }
                if ($hospitalizado) {
                    $sumar('ira', $rango, 'hosp');
                }
                if ($fallecido) {
                    $sumar('ira', $rango, $intra ? 'def_int' : 'def_ext');
                }
            }
            $lugares[$clave]['total']++;
            $total++;
        }

        // Formulario diario (desde EdaIraDiario::VIGENTE_DESDE): sin lugar
        // probable de infección, va en el del establecimiento. Clave propia
        // ("diario:<distrito>") para no mezclarlo con registros por paciente.
        foreach (EdaIraDiario::sumas($filtros) as $r) {
            $clave = 'diario:' . $r['distrito_id'];
            $lugares[$clave] ??= [
                'nombre' => implode(' / ', array_filter(array_map('trim', [(string) $r['departamento'], (string) $r['provincia'], (string) $r['distrito']]))),
                'eda' => [], 'ira' => [], 'total' => 0, 'diario' => true, 'ampliada' => false, 'extra' => false,
            ];
            $n = (int) $r['valor'];
            [$fila, $columna] = [$r['fila'], $r['columna']];
            $ampliada = (bool) $r['ira_ampliada'];
            if ($ampliada) {
                $lugares[$clave]['ampliada'] = true;
            }
            if ($r['formulario'] === 'IRA' && [$fila, $columna] === EdaIraDiario::IRAS_5_MAS_ANTERIOR) {
                // IRAS sin grupo de edad (antes del desglose): ningún NOTI la tiene.
                $sinCasilla['IRA'] += $n;
                continue;
            }
            if (!$ampliada && $r['formulario'] === 'IRA' && EdaIraDiario::casillaSoloArea($fila, $columna, false)) {
                // IRAS de 5 años a más o SOB/asma de 05 años a más en un
                // establecimiento sin la marca: se muestran igual (para que
                // nadie deje de ver lo que registró), con un aviso en la vista.
                $lugares[$clave]['extra'] = true;
            }
            $tabla = $r['formulario'] === 'EDA' ? 'eda' : 'ira';
            $columnaNoti = in_array($columna, ['sob', 'asma'], true) ? 'sob_asma' : $columna;
            $lugares[$clave][$tabla][$fila][$columnaNoti] = ($lugares[$clave][$tabla][$fila][$columnaNoti] ?? 0) + $n;
            if (self::esColumnaDeCasos($r['formulario'], $columna)) {
                $lugares[$clave]['total'] += $n;
                $total += $n;
            }
        }

        // Primero los lugares con nombre, en orden alfabético; al final, el
        // de los registros sin lugar probable de infección.
        uksort($lugares, fn($a, $b) => [$a === '', $lugares[$a]['nombre']] <=> [$b === '', $lugares[$b]['nombre']]);

        return [
            'lugares'      => array_values(array_filter($lugares, fn($l) => $l['total'] > 0)),
            'sin_gravedad' => $sinGravedad,
            'sin_edad'     => $sinEdad,
            'sin_casilla'  => array_filter($sinCasilla),
            'no_cuentan'   => $noCuentan,
            'total'        => $total,
        ];
    }

    /** Diagnóstico de la sábana DIRSAPOL para cada grupo del consolidado. */
    private const DX_SABANA = ['EDA' => 'DIARREA', 'DISENTERIA' => 'DISENTERIA', 'COLERA' => 'COLERA', 'IRA' => 'IRA', 'NEUMONIA' => 'NEUMONIA', 'SOBA' => 'SOB', 'ASMA' => 'ASMA'];

    /** Orden de los grupos de edad en la sábana. */
    public const EDADES_SABANA = ['<2M', '2-11M', '<1A', '<2A', '1-4A', '2-4A', '5A+', '5-9A', '10-19A', '20-59A', '60A+', 'SIN EDAD'];

    /**
     * Sábana consolidada de EDA/IRA de Epidemiología DIRSAPOL (2026-11-25,
     * fase 2 de docs/propuesta-sabanas-dirsapol.md): los mismos casos que el
     * consolidado semanal (registros PNP con diagnóstico y fichas de cólera,
     * sin descartados), contados por SE, establecimiento, condición,
     * diagnóstico y grupo de edad, en el formato largo del Área. Decisión del
     * usuario: sale de los registros de VIGÍA; las IPRESS no mandan conteos.
     *
     * Una consulta liviana que se suma fila por fila: un año del país son
     * decenas de miles de registros.
     *
     * @param array{desde: int[], hasta: int[], red_id: ?int, establecimiento_id: ?int} $filtros
     * @return list<array{anio: int, semana: int, mes: string, red: string, establecimiento: string, condicion: string, situacion: string, dx: string, edad: string, etareo: string, casos: int, hosp: int, def: int, cierre: ?string}>
     */
    public static function sabana(array $filtros): array
    {
        $parametros = [
            'otras'    => Cie10Vigilancia::REGISTRO_OTRAS,
            'se_desde' => $filtros['desde'][0] * 100 + $filtros['desde'][1],
            'se_hasta' => $filtros['hasta'][0] * 100 + $filtros['hasta'][1],
        ];
        $condiciones = [
            'c.anulado = 0',
            "c.clasificacion <> 'DESCARTADO'",
            "((e.cie10 = :otras AND c.cie10_dx IS NOT NULL) OR e.cie10 = 'A00')",
            '(c.anio_epi * 100 + c.semana_epi) BETWEEN :se_desde AND :se_hasta',
        ];
        if (!empty($filtros['establecimiento_id'])) {
            $condiciones[] = 'c.establecimiento_id = :establecimiento_id';
            $parametros['establecimiento_id'] = (int) $filtros['establecimiento_id'];
        }
        if (!empty($filtros['red_id'])) {
            $condiciones[] = 'es.red_id = :red_id';
            $parametros['red_id'] = (int) $filtros['red_id'];
        }
        $consulta = \App\Core\Database::conexion()->prepare(
            "SELECT c.id, c.cie10_dx, c.fecha_notif, c.anio_epi, c.semana_epi, c.hospitalizado, c.fallecido, c.edad_valor, c.edad_unidad,
                    e.modalidad, p.fecha_nac, p.condicion, p.situacion_pnp, g.nivel AS grado_nivel, es.nombre AS establecimiento, rs.nombre AS red,
                    c.establecimiento_id,
                    (SELECT cv.valor FROM caso_valor cv JOIN campo_def cd ON cd.id = cv.campo_def_id
                      WHERE cv.caso_id = c.id AND cd.clave = 'reg_lugar_defuncion' LIMIT 1) AS lugar_defuncion
               FROM caso c
               JOIN enfermedad e       ON e.id = c.enfermedad_id
               JOIN persona p          ON p.id = c.persona_id
               JOIN establecimiento es ON es.id = c.establecimiento_id
          LEFT JOIN red_salud rs       ON rs.id = es.red_id
          LEFT JOIN grado_pnp g        ON g.id = p.grado_id
              WHERE " . implode(' AND ', $condiciones)
        );
        $consulta->execute($parametros);

        $grupos = [];
        while ($fila = $consulta->fetch()) {
            $grupo = $fila['modalidad'] === 'FICHA' ? 'COLERA' : Cie10Vigilancia::grupoConsolidado((string) $fila['cie10_dx']);
            if ($grupo === null || self::reemplazadoPorDiario($fila, $grupo)) {
                continue;
            }
            $edad = self::edad($fila);
            $rango = self::edadSabana($grupo, $edad);
            // Situación PNP como en la sábana individual (2026-12-15).
            $situacion = $fila['condicion'] === 'EFECTIVO' ? (string) ($fila['situacion_pnp'] ?? '') : 'NO APLICA';
            $clave = implode('|', [$fila['anio_epi'], $fila['semana_epi'], $fila['establecimiento_id'], FormatoPnp::condicionTexto($fila), $situacion, self::DX_SABANA[$grupo], $rango]);
            $grupos[$clave] ??= [
                'anio' => (int) $fila['anio_epi'], 'semana' => (int) $fila['semana_epi'],
                'establecimiento_id' => (int) $fila['establecimiento_id'],
                'red' => (string) $fila['red'], 'establecimiento' => (string) $fila['establecimiento'],
                'condicion' => FormatoPnp::condicionTexto($fila), 'situacion' => $situacion, 'dx' => self::DX_SABANA[$grupo], 'edad' => $rango,
                'etareo' => $edad === null ? '' : ($edad['anios'] < 5 ? '<5A' : '5A+'),
                'casos' => 0, 'hosp' => 0, 'def' => 0,
            ];
            $grupos[$clave]['casos']++;
            // Como en el consolidado semanal: la defunción intrahospitalaria
            // cuenta también como hospitalizado.
            $grupos[$clave]['hosp'] += (int) ((bool) $fila['hospitalizado'] || ($fila['fallecido'] && $fila['lugar_defuncion'] === 'INTRAHOSPITALARIA'));
            $grupos[$clave]['def'] += (int) (bool) $fila['fallecido'];
        }

        self::sumarDiarioALaSabana($grupos, $filtros);

        $cierres = self::cierres($filtros);
        $meses = [];
        $orden = array_flip(self::EDADES_SABANA);
        $filas = array_values($grupos);
        foreach ($filas as &$fila) {
            $semana = $fila['anio'] . '-' . $fila['semana'];
            $meses[$semana] ??= FormatoPnp::mesDeSemana($fila['anio'], $fila['semana']);
            $fila['mes'] = $meses[$semana];
            $fila['cierre'] = $cierres[$fila['establecimiento_id'] . '|' . $semana] ?? null;
        }
        unset($fila);
        usort($filas, fn(array $a, array $b) => [$a['anio'], $a['semana'], $a['red'], $a['establecimiento'], $a['condicion'], $a['situacion'], $a['dx'], $orden[$a['edad']]]
            <=> [$b['anio'], $b['semana'], $b['red'], $b['establecimiento'], $b['condicion'], $b['situacion'], $b['dx'], $orden[$b['edad']]]);

        return $filas;
    }

    /** Grupo de edad de la sábana para cada fila del formulario diario. */
    private const EDAD_SABANA_DIARIO = [
        'm1' => '<1A', 'a1_4' => '1-4A', 'm0_1' => '<2M', 'm2_11' => '2-11M', 'a5' => '5A+',
        'a5_9' => '5-9A', 'a10_19' => '10-19A', 'a20_59' => '20-59A', 'a60' => '60A+', 'sob_0_1' => '<2A', 'sob_2_4' => '2-4A',
    ];

    /** Suma el formulario diario del periodo a las filas de la sábana consolidada. */
    private static function sumarDiarioALaSabana(array &$grupos, array $filtros): void
    {
        foreach (EdaIraDiario::sumas($filtros) as $r) {
            [$fila, $columna] = [$r['fila'], $r['columna']];
            if ($r['formulario'] === 'EDA') {
                [$tipo, $medida] = explode('.', $columna);
                $dx = $tipo === 'acuosa' ? 'DIARREA' : 'DISENTERIA';
                $edad = self::EDAD_SABANA_DIARIO[$fila] ?? '5A+';
            } else {
                $dx = match ($columna) { 'iras' => 'IRA', 'sob' => 'SOB', 'asma' => 'ASMA', default => 'NEUMONIA' };
                $medida = match ($columna) { 'hosp' => 'hosp', 'def_int', 'def_ext' => 'def', default => 'casos' };
                // IRA, SOB y asma de 5 años a más van juntos, como en los registros por paciente.
                $edad = $columna === 'iras' && !in_array($fila, self::FILAS_MENOR5, true) ? '5A+' : self::EDAD_SABANA_DIARIO[$fila];
            }
            $condicion = EdaIraDiario::CONDICION_SABANA[$r['beneficiario']];
            $situacion = EdaIraDiario::SITUACION_SABANA[$r['beneficiario']];
            $clave = implode('|', [$r['anio'], $r['semana'], $r['establecimiento_id'], $condicion, $situacion, $dx, $edad]);
            $grupos[$clave] ??= [
                'anio' => (int) $r['anio'], 'semana' => (int) $r['semana'],
                'establecimiento_id' => (int) $r['establecimiento_id'],
                'red' => (string) $r['red'], 'establecimiento' => (string) $r['establecimiento'],
                'condicion' => $condicion, 'situacion' => $situacion, 'dx' => $dx, 'edad' => $edad,
                'etareo' => in_array($edad, ['<2M', '2-11M', '<1A', '<2A', '1-4A', '2-4A'], true) ? '<5A' : '5A+',
                'casos' => 0, 'hosp' => 0, 'def' => 0,
            ];
            $grupos[$clave][$medida] += (int) $r['valor'];
        }
    }

    /** Fecha en que cada IPRESS cerró cada SE del periodo (Notificación semanal), por "establecimiento|año-SE". */
    private static function cierres(array $filtros): array
    {
        $consulta = \App\Core\Database::conexion()->prepare(
            'SELECT establecimiento_id, anio_epi, semana_epi, DATE(creado_en) AS fecha FROM notificacion_semanal
              WHERE anulada_en IS NULL AND (anio_epi * 100 + semana_epi) BETWEEN :se_desde AND :se_hasta'
        );
        $consulta->execute(['se_desde' => $filtros['desde'][0] * 100 + $filtros['desde'][1], 'se_hasta' => $filtros['hasta'][0] * 100 + $filtros['hasta'][1]]);
        $cierres = [];
        foreach ($consulta->fetchAll() as $fila) {
            $cierres[$fila['establecimiento_id'] . '|' . $fila['anio_epi'] . '-' . $fila['semana_epi']] = $fila['fecha'];
        }

        return $cierres;
    }

    /** Grupo de edad de la sábana, con los rangos de cada diagnóstico en el consolidado semanal. */
    private static function edadSabana(string $grupo, ?array $edad): string
    {
        if ($edad === null) {
            return 'SIN EDAD';
        }
        $anios = $edad['anios'];
        $menor5 = fn() => $anios >= 1 ? '1-4A' : ($edad['meses'] < 2 ? '<2M' : '2-11M');

        return match ($grupo) {
            'EDA', 'DISENTERIA', 'COLERA' => $anios < 1 ? '<1A' : ($anios < 5 ? '1-4A' : '5A+'),
            'IRA'                         => $anios < 5 ? $menor5() : '5A+',
            'SOBA', 'ASMA'                => $anios < 2 ? '<2A' : ($anios < 5 ? '2-4A' : '5A+'),
            default                       => $anios < 5 ? $menor5() : ($anios < 10 ? '5-9A' : ($anios < 20 ? '10-19A' : ($anios < 60 ? '20-59A' : '60A+'))),
        };
    }

    /** <2m, 2-11m, 1-4a (y 5a+ si $con5): claves de columna. */
    private static function rangoMenor5(array $edad, bool $con5): string
    {
        if ($edad['anios'] >= 5) {
            return $con5 ? 'a5' : 'a1_4';
        }
        if ($edad['anios'] >= 1) {
            return 'a1_4';
        }

        return $edad['meses'] < 2 ? 'm0_1' : 'm2_11';
    }

    /**
     * Como EdaIraDiario::SITUACION (2026-12-15): T:ACT / T:RET / T:DISP
     * titular por su situación (T si no la tiene), F familiar, AC alumno o
     * cadete, P particular.
     */
    private static function situacion(array $fila): string
    {
        if (($fila['condicion'] ?? '') === 'EFECTIVO') {
            $abreviatura = ['ACTIVIDAD' => 'ACT', 'RETIRO' => 'RET', 'DISPONIBILIDAD' => 'DISP'][$fila['situacion_pnp'] ?? ''] ?? null;

            return $abreviatura ? "T:$abreviatura" : 'T';
        }

        return ['DERECHOHABIENTE' => 'F', 'EN_FORMACION' => 'AC', 'PARTICULAR' => 'P'][$fila['condicion'] ?? ''] ?? '';
    }

    /** Lo que va en la columna T del consolidado: ACT, RET, DISP, X (titular sin situación) o vacío. */
    public static function marcaTitular(string $situacion): string
    {
        return str_starts_with($situacion, 'T') ? (substr($situacion, 2) ?: 'X') : '';
    }

    /**
     * Edad a la fecha de notificación en años cumplidos y meses totales; sin
     * fecha de nacimiento, la edad declarada. null si no hay ninguna.
     *
     * @return array{anios: int, meses: int}|null
     */
    private static function edad(array $fila): ?array
    {
        $nacimiento = $fila['fecha_nac'] ? \DateTime::createFromFormat('Y-m-d', substr((string) $fila['fecha_nac'], 0, 10)) : false;
        $referencia = \DateTime::createFromFormat('Y-m-d', (string) $fila['fecha_notif']);
        if ($nacimiento && $referencia && $nacimiento <= $referencia) {
            $diferencia = $nacimiento->diff($referencia);

            return ['anios' => $diferencia->y, 'meses' => $diferencia->y * 12 + $diferencia->m];
        }
        if ($fila['edad_valor'] === null) {
            return null;
        }
        $valor = (int) $fila['edad_valor'];
        $meses = match ($fila['edad_unidad']) {
            'ANIOS' => $valor * 12,
            'MESES' => $valor,
            'SEMANAS' => intdiv($valor * 84, 365), // meses cumplidos: 7 días × 12 / 365
            default => 0, // días, horas, minutos
        };

        return ['anios' => intdiv($meses, 12), 'meses' => $meses];
    }
}
