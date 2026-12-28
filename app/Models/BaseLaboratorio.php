<?php
namespace App\Models;

use App\Core\Database;

/**
 * Base de laboratorio (2026-12-17): la base de seguimiento de laboratorio
 * de enfermedades transmisibles que el Hospital Central LNS lleva en Excel,
 * armada con lo que ya se registra en VIGÍA. Una fila por muestra (o por
 * prueba del panel de dengue); el caso sin muestras va en una fila con esas
 * columnas vacías. Incluye los descartados: es la base del seguimiento de
 * los resultados, no de los casos.
 *
 * Los casos son los de la sábana individual (FormatoPnp::sabana: fichas MINSA
 * y registros de otras enfermedades, sin EDA/IRA), menos los eventos que no
 * son enfermedades transmisibles (violencia, accidentes, muerte materna y
 * perinatal). Las fechas de ingreso y egreso y la condición de egreso salen
 * de los campos propios de cada ficha (nucleo_ajustes.hospitalizacion.*_desde)
 * o de las columnas comunes del caso.
 */
class BaseLaboratorio
{
    public const NOMBRE = 'Base de laboratorio de enfermedades transmisibles';

    /** Eventos de la sábana que no son enfermedades transmisibles. */
    public const EXCLUIDAS = ['Y07', 'V99', 'O95', 'P96'];

    /**
     * Panel de pruebas del dengue (A97, MATRIZ "Pruebas de laboratorio"): cada
     * fila marcada (no "No realizado") es una prueba. Tipo de muestra según
     * la prueba y fecha de toma de la 1.ª o 2.ª muestra.
     */
    private const PANEL_A97 = [
        'campo'        => 'a97_pruebas_de_laboratorio',
        'toma_1'       => 'a97_fecha_de_toma_primera_muestra',
        'toma_2'       => 'a97_fecha_de_toma_segunda_muestra',
        'otros'        => 'a97_otros_prueba_especificar',
        'columna_fecha' => 'Fecha de resultado',
    ];

    /** Resultados de serología/PCR de caso_muestra (B05, P35.0). */
    private const RESULTADO_SERO = ['PENDIENTE' => 'Pendiente', 'POSITIVO' => 'Positivo', 'NEGATIVO' => 'Negativo', 'INDETERMINADO' => 'Indeterminado'];

    /**
     * @param array{desde: int[], hasta: int[], red_id: ?int, establecimiento_id: ?int, usuario: array} $filtros
     */
    public static function filas(array $filtros): array
    {
        $casos = FormatoPnp::sabana($filtros);
        if (!$casos) {
            return [];
        }
        $extra = self::datosCaso(array_column($casos, 'id'));
        $casos = array_values(array_filter($casos, fn(array $c) => !in_array($extra[(int) $c['id']]['enfermedad_cie10'] ?? '', self::EXCLUIDAS, true)));
        $ids = array_column($casos, 'id');
        if (!$ids) {
            return [];
        }
        $valores = FormatoPnp::valores($ids);
        $muestras = self::muestras($ids);
        $ajustes = [];

        $filas = [];
        foreach ($casos as $c) {
            $id = (int) $c['id'];
            $x = $extra[$id] ?? [];
            $v = $valores[$id] ?? [];
            $ajustes[$x['enfermedad_id'] ?? 0] ??= hospitalizacionDeFicha(['nucleo_ajustes' => $x['nucleo_ajustes'] ?? null]) ?? [];
            $hosp = $ajustes[$x['enfermedad_id'] ?? 0];
            $valor = fn(?string $clave): string => $clave !== null && ($v[$clave]['valor'] ?? '') !== VALOR_DESCONOCIDO ? (string) ($v[$clave]['valor'] ?? '') : '';
            $fecha = fn(?string $clave): string => fechaIsoValida($valor($clave)) ?: '';

            $condicionEgreso = '';
            if ((int) ($x['fallecido'] ?? 0) === 1) {
                $condicionEgreso = 'Fallecido';
            } elseif (($hosp['condicion_egreso_desde'] ?? null) !== null && $valor($hosp['condicion_egreso_desde']) !== '') {
                $condicionEgreso = (string) ($v[$hosp['condicion_egreso_desde']]['etiqueta'] ?? $valor($hosp['condicion_egreso_desde']));
            } elseif (!empty($x['hosp_condicion_egreso'])) {
                $condicionEgreso = CONDICIONES_EGRESO[$x['hosp_condicion_egreso']] ?? '';
            }

            // VIH/SIDA va con las iniciales, como en su formato: sin teléfono ni domicilio.
            $reservado = in_array($x['enfermedad_cie10'] ?? '', FormatoPnp::CIE10_VIH, true);
            $caso = [
                'id'              => $id,
                'codigo'          => $c['codigo'],
                'establecimiento' => $c['establecimiento'],
                'red'             => $c['red'],
                'anio'            => $c['anio'],
                'mes'             => $c['mes'],
                'semana'          => $c['semana'],
                'historia'        => $reservado ? '' : (string) ($x['n_historia_clinica'] ?? ''),
                'nombre'          => $c['nombre'],
                'dni'             => $c['dni'],
                'sexo'            => $c['sexo_texto'],
                'edad'            => $c['edad'],
                'condicion'       => $c['condicion_texto'],
                'grado'           => $c['grado'],
                'situacion_pnp'   => $c['situacion_pnp'],
                'unidad'          => $c['unidad'],
                'telefono'        => $reservado ? '' : (string) ($x['celular'] ?? ''),
                'direccion'       => $reservado ? '' : (string) ($x['direccion'] ?? ''),
                'distrito'        => (string) ($x['distrito'] ?? ''),
                'departamento'    => (string) ($x['departamento'] ?? ''),
                'lugar_infeccion' => implode(' · ', array_filter([$c['lugar_provincia'], $c['lugar_distrito'], $c['lugar_localidad']])),
                'cie10'           => $c['cie10'],
                'diagnostico'     => $c['diagnostico'],
                'tipo_dx'         => datosClasificacion((string) ($x['clasificacion'] ?? ''))['etiqueta'],
                'inicio_sintomas' => $c['inicio_sintomas'],
                'notificacion'    => $c['notificacion'],
                'hospitalizado'   => $c['hospitalizado'],
                'fecha_ingreso'   => ($hosp['fecha_ingreso_desde'] ?? null) !== null ? $fecha($hosp['fecha_ingreso_desde']) : (string) ($x['hosp_fecha_ingreso'] ?? ''),
                'servicio'        => (string) ($x['servicio'] ?? '') !== '' ? (string) $x['servicio'] : (string) ($x['hosp_servicio_otro'] ?? ''),
                'cama'            => (string) ($x['hosp_cama'] ?? ''),
                'fecha_egreso'    => (($hosp['fecha_egreso_desde'] ?? null) !== null ? $fecha($hosp['fecha_egreso_desde']) : '') ?: (string) ($x['fecha_alta'] ?? ''),
                'condicion_egreso' => $condicionEgreso,
                'entrega'         => ENTREGAS_RESULTADO[$x['resultado_entrega'] ?? ''] ?? '',
                'fecha_entrega'   => (string) ($x['resultado_entrega_fecha'] ?? ''),
            ];

            $pruebas = array_merge($muestras[$id] ?? [], ($x['enfermedad_cie10'] ?? '') === 'A97' ? self::panelA97((int) $x['enfermedad_id'], $v) : []);
            $vacia = ['numero' => null, 'tipo_muestra' => '', 'prueba' => '', 'fecha_toma' => '', 'resultado' => '', 'fecha_resultado' => '', 'detalle' => ''];
            foreach ($pruebas ?: [$vacia] as $i => $prueba) {
                $filas[] = $caso + array_merge($prueba, ['numero' => $pruebas ? $i + 1 : null, 'muestras_del_caso' => count($pruebas)]);
            }
        }

        return $filas;
    }

    /** Lo que la sábana individual no trae: hospitalización, egreso, entrega, teléfono, domicilio. */
    private static function datosCaso(array $ids): array
    {
        $parametros = [];
        $marcadores = [];
        foreach (array_values($ids) as $i => $id) {
            $parametros['c' . $i] = (int) $id;
            $marcadores[] = ':c' . $i;
        }
        $consulta = Database::conexion()->prepare(
            'SELECT c.id, c.enfermedad_id, c.clasificacion, c.fallecido, c.fecha_alta, c.hosp_fecha_ingreso, c.hosp_servicio_otro, c.hosp_cama,
                    c.hosp_condicion_egreso, c.resultado_entrega, c.resultado_entrega_fecha,
                    e.cie10 AS enfermedad_cie10, e.nucleo_ajustes, sh.nombre AS servicio,
                    p.celular, p.n_historia_clinica, p.direccion, d.nombre AS distrito, dep.nombre AS departamento
               FROM caso c
               JOIN enfermedad e ON e.id = c.enfermedad_id
               JOIN persona p ON p.id = c.persona_id
          LEFT JOIN servicio_hospitalario sh ON sh.id = c.hosp_servicio_id
          LEFT JOIN distrito d ON d.id = p.distrito_id
          LEFT JOIN departamento dep ON dep.id = d.departamento_id
              WHERE c.id IN (' . implode(', ', $marcadores) . ')'
        );
        $consulta->execute($parametros);
        $datos = [];
        foreach ($consulta->fetchAll() as $fila) {
            $datos[(int) $fila['id']] = $fila;
        }

        return $datos;
    }

    /** Muestras de caso_muestra por caso, con las etiquetas de los catálogos compartidos. */
    private static function muestras(array $ids): array
    {
        $parametros = [];
        $marcadores = [];
        foreach (array_values($ids) as $i => $id) {
            $parametros['c' . $i] = (int) $id;
            $marcadores[] = ':c' . $i;
        }
        $consulta = Database::conexion()->prepare(
            'SELECT * FROM caso_muestra WHERE caso_id IN (' . implode(', ', $marcadores) . ') ORDER BY caso_id, contexto IS NOT NULL, fecha_toma IS NULL, fecha_toma, id'
        );
        $consulta->execute($parametros);
        $etiquetas = [];
        foreach (Database::conexion()->query('SELECT catalogo_id, valor, etiqueta FROM catalogo_item WHERE catalogo_id IN (3, 4, 5)') as $item) {
            $etiquetas[(int) $item['catalogo_id']][$item['valor']] = $item['etiqueta'];
        }
        $texto = fn(int $catalogo, ?string $valor): string => (string) ($etiquetas[$catalogo][(string) $valor] ?? (string) $valor);

        $porCaso = [];
        foreach ($consulta->fetchAll() as $m) {
            // B05 y P35.0 guardan IgM, IgG y PCR en columnas propias, cada una con su fecha.
            $partes = [];
            $fechasResultado = [];
            foreach (['resultado_igm' => 'IgM', 'resultado_igg' => 'IgG', 'resultado_pcr' => 'PCR'] as $columna => $prueba) {
                if ((string) ($m[$columna] ?? '') !== '') {
                    $partes[] = $prueba . ': ' . (self::RESULTADO_SERO[$m[$columna]] ?? $m[$columna]);
                    $fechasResultado[] = (string) ($m['fecha_result_' . strtolower($prueba)] ?? '');
                }
            }
            $resultado = (string) ($m['resultado'] ?? '') !== '' ? $texto(3, $m['resultado']) : implode('; ', $partes);
            $detalle = array_filter([
                (string) ($m['agente_aislado'] ?? ''),
                (string) ($m['serogrupo'] ?? '') !== '' ? 'Serogrupo ' . $m['serogrupo'] . ((string) ($m['serotipo'] ?? '') !== '' ? ' ' . $m['serotipo'] : '') : '',
                (string) ($m['genotipo'] ?? '') !== '' ? 'Genotipo ' . $m['genotipo'] : '',
                (string) ($m['titulacion'] ?? '') !== '' ? 'Título ' . $m['titulacion'] : '',
                (string) ($m['observaciones'] ?? ''),
            ]);
            $porCaso[(int) $m['caso_id']][] = [
                'tipo_muestra'    => $texto(4, $m['tipo_muestra']),
                'prueba'          => $texto(5, $m['tipo_prueba']),
                'fecha_toma'      => (string) ($m['fecha_toma'] ?? ''),
                'resultado'       => $resultado,
                'fecha_resultado' => (string) ($m['fecha_result'] ?? '') ?: (string) (array_values(array_filter($fechasResultado))[0] ?? ''),
                'detalle'         => implode(' · ', $detalle),
            ];
        }

        return $porCaso;
    }

    /** Pruebas marcadas del panel de dengue (A97), como filas de muestra. */
    private static function panelA97(int $enfermedadId, array $v): array
    {
        $panel = json_decode((string) ($v[self::PANEL_A97['campo']]['valor'] ?? ''), true);
        if (!is_array($panel)) {
            return [];
        }
        $campo = CampoDef::porClave($enfermedadId, self::PANEL_A97['campo']);
        $configPanel = json_decode((string) ($campo['config'] ?? ''), true) ?: [];
        $filasPanel = $configPanel['filas'] ?? [];
        // Índice de «Fecha de resultado» según el config (era 3; es 4 desde que
        // se agregó «Pendiente», 2026-12-28).
        $columnaFecha = array_search(self::PANEL_A97['columna_fecha'], $configPanel['columnas'] ?? [], true);
        $fechaDe = fn(string $clave): string => fechaIsoValida((string) ($v[$clave]['valor'] ?? '')) ?: '';

        $pruebas = [];
        foreach ($panel as $indice => $fila) {
            $marcado = is_array($fila) ? (string) ($fila['_radio'] ?? '') : (string) $fila;
            if ($marcado === '' || mb_strtoupper($marcado) === 'NO REALIZADO') {
                continue;
            }
            $nombre = (string) ($filasPanel[(int) $indice] ?? '');
            if ($nombre === 'Otros' && ($v[self::PANEL_A97['otros']]['valor'] ?? '') !== '') {
                $nombre = 'Otros: ' . $v[self::PANEL_A97['otros']]['valor'];
            }
            // «Prueba molecular orina» desde la ficha V.03 (2026-12-23); «qRT-PCR Orina» antes.
            $tipo = mb_stripos($nombre, 'orina') !== false ? 'Orina' : (mb_stripos($nombre, 'tejido') !== false || mb_stripos($nombre, 'inmunohisto') !== false ? 'Tejido' : 'Suero');
            $pruebas[] = [
                'tipo_muestra'    => $tipo,
                'prueba'          => $nombre,
                'fecha_toma'      => $fechaDe(str_contains($nombre, '2.ª muestra') ? self::PANEL_A97['toma_2'] : self::PANEL_A97['toma_1']),
                'resultado'       => mb_convert_case(mb_strtolower($marcado), MB_CASE_TITLE),
                'fecha_resultado' => is_array($fila) && $columnaFecha !== false ? (fechaIsoValida((string) ($fila[$columnaFecha] ?? '')) ?: '') : '',
                'detalle'         => '',
            ];
        }

        return $pruebas;
    }
}
