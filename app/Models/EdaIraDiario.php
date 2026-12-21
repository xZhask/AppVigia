<?php
namespace App\Models;

use App\Core\Database;

/**
 * Formulario diario de EDAs e IRAs (2026-12-15, decisión del usuario con el
 * Área de Epidemiología). Desde VIGENTE_DESDE, EDA, disentería, IRA,
 * neumonía, SOB y asma ya no se registran por paciente: cada establecimiento
 * reporta cada día cuántos hubo, por tipo de beneficiario, en las casillas
 * de los formularios de NOTI (CDC-MINSA). Se agregan las que el consolidado
 * del Área pide y no todas las NOTI tienen: IRA de 5 años a más (por grupo
 * de edad), SOB y asma de 5 años a más, y SOB y asma por separado (NOTI los
 * suma).
 *
 * NOTI, el consolidado semanal del Área y la sábana consolidada suman los
 * días de la semana (ConsolidadoPnp). Antes de VIGENTE_DESDE cuentan los
 * registros por paciente, que se conservan; desde entonces esos registros ya
 * no cuentan, para no contar un caso dos veces.
 *
 * Desde SEMANAL_DESDE (2026-12-21, pedido del Área) el reporte es SEMANAL:
 * una sola fila por SE, con fecha = su domingo y semanal = 1, y menos tipos
 * de beneficiario (BENEFICIARIOS_SEMANAL). Las SE anteriores siguen por día
 * solo para la IPRESS que ya cargó algún día en ellas; la que no reportó
 * nada las carga con el formulario semanal (esSemanalPara()).
 *
 * Tablas: eda_ira_dia (un día reportado; sin conteos = sin casos) y
 * eda_ira_conteo (las casillas distintas de cero). El cólera sigue en su
 * ficha (A00).
 */
class EdaIraDiario
{
    /**
     * Primera SE con formulario diario: [año, SE]. Era la 50; el 16/12 se
     * adelantó a la 49 para que las IPRESS carguen sus conteos de esa semana
     * (sus registros por paciente de EDA/IRA dejan de contar).
     */
    public const VIGENTE_DESDE = [2026, 49];

    /**
     * Semana de transición (2026-12-19, pedido del usuario): la SE 48 se
     * decide por IPRESS. La que no tiene registros por paciente de EDA/IRA
     * en esa semana puede cargar el formulario diario. La que sí los tiene
     * sigue contando esos registros y no puede usar el formulario esa semana.
     * Si una IPRESS ya cargó días de la SE 48, esa semana va por el
     * formulario: sus registros por paciente de esa SE dejan de contar, y
     * ya no se aceptan registros nuevos de EDA/IRA en esa semana.
     */
    public const TRANSICION = [2026, 48];

    /**
     * Primera SE con reporte semanal: [año, SE]. Los días que ya se hubieran
     * cargado en una SE semanal cuentan sumados hasta que la IPRESS guarda la
     * semana completa, que los reemplaza (guardarSemana()).
     */
    public const SEMANAL_DESDE = [2026, 51];

    /**
     * Tipos del reporte semanal (2026-12-21): sin disponibilidad, que cuenta
     * en Titular en actividad, y sin Particular, que ya no se reporta.
     */
    public const BENEFICIARIOS_SEMANAL = [
        'TITULAR_ACT' => 'Titular en actividad (incluye disponibilidad)',
        'TITULAR_RET' => 'Titular en retiro',
        'FAMILIAR'    => 'Familiar',
        'ALUMNO'      => 'Alumno',
        'CADETE'      => 'Cadete',
    ];

    /**
     * Tipos de beneficiario del formulario por día (decisión del Área, 2026-12-15: titulares y
     * familiares, y del titular su situación: actividad, retiro o
     * disponibilidad). Alumno y cadete por separado desde el 18/12 (el Área
     * quiere saber cuál es); antes iban juntos en FORMACION.
     */
    public const BENEFICIARIOS = [
        'TITULAR_ACT'  => 'Titular en actividad',
        'TITULAR_RET'  => 'Titular en retiro',
        'TITULAR_DISP' => 'Titular en disponibilidad',
        'FAMILIAR'     => 'Familiar',
        'ALUMNO'       => 'Alumno',
        'CADETE'       => 'Cadete',
        'PARTICULAR'   => 'Particular',
    ];

    /**
     * Tipos que ya no se ofrecen pero pueden estar guardados: «Alumno o
     * cadete» juntos (15/12 al 18/12). El formulario solo los muestra en los
     * días que los tienen, para pasarlos a Alumno o a Cadete.
     */
    public const BENEFICIARIOS_ANTERIORES = [
        'FORMACION' => 'Alumno o cadete (sin separar)',
    ];

    /** Nombre corto (pestañas del formulario). */
    public const BENEFICIARIOS_CORTO = [
        'TITULAR_ACT' => 'Titular · actividad', 'TITULAR_RET' => 'Titular · retiro', 'TITULAR_DISP' => 'Titular · disponibilidad',
        'FAMILIAR' => 'Familiar', 'ALUMNO' => 'Alumno', 'CADETE' => 'Cadete', 'FORMACION' => 'Alumno o cadete', 'PARTICULAR' => 'Particular',
    ];

    /** Condición y situación PNP en la sábana consolidada, como en la individual. */
    public const CONDICION_SABANA = [
        'TITULAR_ACT' => 'TITULAR', 'TITULAR_RET' => 'TITULAR', 'TITULAR_DISP' => 'TITULAR',
        'FAMILIAR' => 'FAMILIAR', 'ALUMNO' => 'ALUMNO', 'CADETE' => 'CADETE', 'FORMACION' => 'ALUMNO O CADETE', 'PARTICULAR' => 'PARTICULAR',
    ];
    public const SITUACION_SABANA = [
        'TITULAR_ACT' => 'ACTIVIDAD', 'TITULAR_RET' => 'RETIRO', 'TITULAR_DISP' => 'DISPONIBILIDAD',
        'FAMILIAR' => 'NO APLICA', 'ALUMNO' => 'NO APLICA', 'CADETE' => 'NO APLICA', 'FORMACION' => 'NO APLICA', 'PARTICULAR' => 'NO APLICA',
    ];

    /**
     * Situación en el consolidado semanal del Área: T:<ACT|RET|DISP>, F, AC
     * (alumno o cadete: el formato del Área tiene una sola columna A/C), P.
     */
    public const SITUACION = [
        'TITULAR_ACT' => 'T:ACT', 'TITULAR_RET' => 'T:RET', 'TITULAR_DISP' => 'T:DISP',
        'FAMILIAR' => 'F', 'ALUMNO' => 'AC', 'CADETE' => 'AC', 'FORMACION' => 'AC', 'PARTICULAR' => 'P',
    ];

    /** Todos los tipos que se pueden guardar o leer (los vigentes y los anteriores). */
    public static function todosLosBeneficiarios(): array
    {
        return self::BENEFICIARIOS + self::BENEFICIARIOS_ANTERIORES;
    }

    /**
     * Tipos que muestra el formulario de un día: los vigentes y, si ese día
     * tiene casos en uno anterior (FORMACION), también ese, después de Cadete.
     *
     * @return array<string, string>
     */
    public static function beneficiariosDelDia(array $conteos, bool $semanal = false): array
    {
        $lista = [];
        foreach ($semanal ? self::BENEFICIARIOS_SEMANAL : self::BENEFICIARIOS as $clave => $nombre) {
            $lista[$clave] = $nombre;
            if ($clave === 'CADETE') {
                foreach (self::BENEFICIARIOS_ANTERIORES as $anterior => $nombreAnterior) {
                    if (self::hayCasos($conteos[$anterior] ?? [])) {
                        $lista[$anterior] = $nombreAnterior;
                    }
                }
            }
        }

        return $lista;
    }

    private static function hayCasos(array $formularios): bool
    {
        foreach ($formularios as $filas) {
            foreach ((array) $filas as $columnas) {
                foreach ((array) $columnas as $valor) {
                    if ((int) $valor > 0) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** EDAs: los dos cuadros de NOTI; filas = ConsolidadoPnp::NOTI_EDADES_EDA. */
    public const EDA_TIPOS = ['acuosa' => 'Diarrea acuosa', 'disenterica' => 'Diarrea disentérica'];
    public const EDA_MEDIDAS = ['casos' => 'N.º de casos', 'hosp' => 'N.º de hospitalizaciones', 'def' => 'N.º de defunciones'];

    /** IRAs: columnas (SOB y asma por separado: NOTI los suma). */
    public const IRA_COLUMNAS = [
        'iras' => 'IRAS', 'neum_no_grave' => 'Neum. no grave', 'neum_grave' => 'Neum. grave', 'hosp' => 'Hosp.',
        'def_int' => 'Def. intrahospitalarias', 'def_ext' => 'Def. extrahospitalarias', 'sob' => 'SOB', 'asma' => 'Asma',
    ];

    /**
     * IRAs: filas con sus casillas, como NOTI más IRAS de 5 años a más por
     * grupo de edad y la fila «05 años a más» de SOB y asma (2026-12-15,
     * decisión del usuario: todas las IPRESS registran IRAS de 5 años a más
     * desglosadas; el Área las recibe sumadas).
     *
     * La casilla IRAS de la fila «05 años a más» es de antes del desglose
     * (13-15/12): sigue siendo válida para no perder esos datos, pero el
     * formulario solo la muestra si tiene un valor (ver IRAS_5_MAS_ANTERIOR).
     */
    public const IRA_FILAS = [
        'm0_1'    => ['<02 m.', ['iras', 'neum_grave', 'hosp', 'def_int', 'def_ext']],
        'm2_11'   => ['02-11 m.', ['iras', 'neum_no_grave', 'neum_grave', 'hosp', 'def_int', 'def_ext']],
        'a1_4'    => ['01-04 a', ['iras', 'neum_no_grave', 'neum_grave', 'hosp', 'def_int', 'def_ext']],
        'a5_9'    => ['05-09 años', ['iras', 'neum_no_grave', 'hosp', 'def_int', 'def_ext']],
        'a10_19'  => ['10-19 años', ['iras', 'neum_no_grave', 'hosp', 'def_int', 'def_ext']],
        'a20_59'  => ['20-59 años', ['iras', 'neum_no_grave', 'hosp', 'def_int', 'def_ext']],
        'a60'     => ['60 años a más', ['iras', 'neum_no_grave', 'hosp', 'def_int', 'def_ext']],
        'sob_0_1' => ['<02 a', ['sob', 'asma']],
        'sob_2_4' => ['02-04 a.', ['sob', 'asma']],
        'a5'      => ['05 años a más', ['iras', 'sob', 'asma']],
    ];

    /** Casilla de IRAS sin desglose (fila «05 años a más»), de antes del 15/12. */
    public const IRAS_5_MAS_ANTERIOR = ['a5', 'iras'];

    /** Filas de IRAs que NOTI no tiene (sin NOTI ampliado, solo van al consolidado del Área). */
    public const IRA_FILAS_SOLO_AREA = ['a5'];

    /**
     * NOTI con IRAS de 5 años a más por grupo de edad (2026-12-15): algunas
     * IPRESS (p. ej. Chaclacayo) tienen en NOTI casillas de IRAS en 05-09,
     * 10-19, 20-59 y 60 años a más, y SOB/ASMA de 05 años a más; otras
     * (p. ej. Carabayllo), solo las de menores de 5. No hay norma pública que
     * diga de qué depende (la DS 061 define IRA y SOB/asma solo en menores de
     * 5), así que el ADMIN lo marca por establecimiento en el catálogo
     * (establecimiento.noti_ira_ampliada). La marca solo cambia el formato
     * NOTI: el formulario diario es el mismo para todos.
     */
    public const FILAS_5_MAS = ['a5_9', 'a10_19', 'a20_59', 'a60'];

    /** ¿El establecimiento tiene en NOTI IRAS de 5 años a más por grupo de edad? */
    public static function ampliada(?int $establecimientoId): bool
    {
        if (!$establecimientoId) {
            return false;
        }
        $consulta = Database::conexion()->prepare('SELECT noti_ira_ampliada FROM establecimiento WHERE id = :id');
        $consulta->execute(['id' => $establecimientoId]);

        return (bool) $consulta->fetchColumn();
    }

    /**
     * ¿La casilla IRA no tiene lugar en el NOTI de ese establecimiento (va
     * solo al consolidado del Área)? IRAS de 5 años a más y SOB/asma de 05
     * años a más, salvo con NOTI ampliado.
     */
    public static function casillaSoloArea(string $fila, string $columna, bool $ampliada): bool
    {
        if ([$fila, $columna] === self::IRAS_5_MAS_ANTERIOR) {
            return true;
        }

        return !$ampliada && ($fila === 'a5' || ($columna === 'iras' && in_array($fila, self::FILAS_5_MAS, true)));
    }

    /**
     * Edades posibles por tipo de beneficiario (2026-12-15, pedido del
     * usuario): titulares desde los 18; alumno o cadete de 17 a 29 (hasta la
     * fila 18-29 de EDAs). Una fila
     * queda si su grupo de edad incluye alguna edad posible.
     */
    public const EDAD_MINIMA = ['TITULAR_ACT' => 18, 'TITULAR_RET' => 18, 'TITULAR_DISP' => 18, 'ALUMNO' => 17, 'CADETE' => 17, 'FORMACION' => 17];
    public const EDAD_MAXIMA = ['ALUMNO' => 29, 'CADETE' => 29, 'FORMACION' => 29];

    /** Edades (años cumplidos) de cada fila: [mínima, máxima]; null = sin tope. */
    private const EDADES_FILA = [
        'EDA' => ['m1' => [0, 0], 'a1_4' => [1, 4], 'a5_11' => [5, 11], 'a12_17' => [12, 17], 'a18_29' => [18, 29], 'a30_59' => [30, 59], 'a60' => [60, null]],
        'IRA' => [
            'm0_1' => [0, 0], 'm2_11' => [0, 0], 'a1_4' => [1, 4], 'a5_9' => [5, 9], 'a10_19' => [10, 19], 'a20_59' => [20, 59], 'a60' => [60, null],
            'sob_0_1' => [0, 1], 'sob_2_4' => [2, 4], 'a5' => [5, null],
        ],
    ];

    /** ¿Ese tipo de beneficiario puede tener casos en esa fila (grupo de edad)? */
    public static function filaAplica(string $beneficiario, string $formulario, string $fila): bool
    {
        [$desde, $hasta] = self::EDADES_FILA[$formulario][$fila] ?? [0, null];
        $minima = self::EDAD_MINIMA[$beneficiario] ?? 0;
        $maxima = self::EDAD_MAXIMA[$beneficiario] ?? null;

        return ($hasta === null || $hasta >= $minima) && ($maxima === null || $desde <= $maxima);
    }

    /** Texto de las edades posibles: «desde los 18 años», «de 17 a 30 años». */
    public static function edadesPosibles(string $beneficiario): ?string
    {
        $minima = self::EDAD_MINIMA[$beneficiario] ?? null;
        $maxima = self::EDAD_MAXIMA[$beneficiario] ?? null;
        if ($minima === null && $maxima === null) {
            return null;
        }

        return $maxima === null ? "desde los $minima años" : 'de ' . ($minima ?? 0) . " a $maxima años";
    }

    /** ¿Esa SE se reporta completa, en un solo formulario semanal? */
    public static function esSemanal(int $anio, int $semana): bool
    {
        return $anio * 100 + $semana >= self::SEMANAL_DESDE[0] * 100 + self::SEMANAL_DESDE[1];
    }

    /**
     * ¿Ese establecimiento reporta esa SE con el formulario semanal? Desde
     * SEMANAL_DESDE, siempre. Antes (SE 48 a 50, 2026-12-21), si usa el
     * formulario y no cargó días por separado: la que ya empezó por día,
     * termina por día.
     */
    public static function esSemanalPara(?int $establecimientoId, int $anio, int $semana): bool
    {
        if (self::esSemanal($anio, $semana)) {
            return true;
        }
        if (!$establecimientoId || !self::diarioPara($establecimientoId, $anio, $semana)) {
            return false;
        }

        return !in_array("$anio-$semana", self::semanasPorDia($establecimientoId), true);
    }

    public static function esSemanalEnFecha(?int $establecimientoId, string $fecha): bool
    {
        $se = semanaEpidemiologica($fecha);

        return self::esSemanalPara($establecimientoId, $se['anio'], $se['semana']);
    }

    /** SE ("año-semana") en las que el establecimiento cargó días por separado. */
    private static function semanasPorDia(int $establecimientoId): array
    {
        $consulta = Database::conexion()->prepare('SELECT DISTINCT anio_epi, semana_epi FROM eda_ira_dia WHERE establecimiento_id = :e AND semanal = 0');
        $consulta->execute(['e' => $establecimientoId]);

        return array_map(fn($f) => $f['anio_epi'] . '-' . $f['semana_epi'], $consulta->fetchAll());
    }

    /** «SE 51 de 2026», la primera semanal, para los textos. */
    public static function textoSemanalDesde(): string
    {
        return 'SE ' . self::SEMANAL_DESDE[1] . ' de ' . self::SEMANAL_DESDE[0];
    }

    /** Tipo con el que cuenta un beneficiario en una SE semanal; null = no se reporta. */
    private static function beneficiarioSemanal(string $beneficiario): ?string
    {
        return match ($beneficiario) {
            'TITULAR_DISP' => 'TITULAR_ACT',
            'PARTICULAR'   => null,
            default        => $beneficiario,
        };
    }

    /** ¿Esa SE usa el formulario de conteos (y no los registros por paciente)? */
    public static function vigente(int $anio, int $semana): bool
    {
        return $anio * 100 + $semana >= self::VIGENTE_DESDE[0] * 100 + self::VIGENTE_DESDE[1];
    }

    public static function vigenteEnFecha(string $fecha): bool
    {
        $se = semanaEpidemiologica($fecha);

        return self::vigente($se['anio'], $se['semana']);
    }

    /** Primer día con formulario diario (domingo de VIGENTE_DESDE). */
    public static function primerDia(): string
    {
        return inicioSemanaEpidemiologica(...self::VIGENTE_DESDE)->format('Y-m-d');
    }

    /** Primer día que el formulario puede abrir: el domingo de la semana de transición. */
    public static function primerDiaPosible(): string
    {
        return inicioSemanaEpidemiologica(...self::TRANSICION)->format('Y-m-d');
    }

    public static function esTransicion(int $anio, int $semana): bool
    {
        return [$anio, $semana] === self::TRANSICION;
    }

    /**
     * ¿Ese establecimiento reporta esa SE con el formulario diario? Desde
     * VIGENTE_DESDE, siempre. En la semana de transición, si ya cargó días o
     * si no tiene registros por paciente de EDA/IRA que cuenten.
     */
    public static function diarioPara(int $establecimientoId, int $anio, int $semana): bool
    {
        if (self::vigente($anio, $semana)) {
            return true;
        }
        if (!self::esTransicion($anio, $semana)) {
            return false;
        }

        return self::tieneDias($establecimientoId, $anio, $semana)
            || !self::tieneRegistrosPorPaciente($establecimientoId, $anio, $semana);
    }

    public static function diarioParaFecha(int $establecimientoId, string $fecha): bool
    {
        $se = semanaEpidemiologica($fecha);

        return self::diarioPara($establecimientoId, $se['anio'], $se['semana']);
    }

    /** ¿Ya guardó algún día del formulario en esa SE? */
    public static function tieneDias(int $establecimientoId, int $anio, int $semana): bool
    {
        static $cache = [];
        $clave = "$establecimientoId-$anio-$semana";
        if (!isset($cache[$clave])) {
            $consulta = Database::conexion()->prepare(
                'SELECT 1 FROM eda_ira_dia WHERE establecimiento_id = :e AND anio_epi = :a AND semana_epi = :s LIMIT 1'
            );
            $consulta->execute(['e' => $establecimientoId, 'a' => $anio, 's' => $semana]);
            $cache[$clave] = (bool) $consulta->fetchColumn();
        }

        return $cache[$clave];
    }

    /**
     * ¿Tiene en esa SE registros por paciente de EDA/IRA que cuentan en el
     * consolidado (registro PNP, sin anular ni descartar; el cólera no)?
     */
    public static function tieneRegistrosPorPaciente(int $establecimientoId, int $anio, int $semana): bool
    {
        $consulta = Database::conexion()->prepare(
            "SELECT DISTINCT c.cie10_dx FROM caso c JOIN enfermedad e ON e.id = c.enfermedad_id
              WHERE e.cie10 = :otras AND c.cie10_dx IS NOT NULL AND c.anulado = 0 AND c.clasificacion <> 'DESCARTADO'
                AND c.establecimiento_id = :e AND c.anio_epi = :a AND c.semana_epi = :s"
        );
        $consulta->execute(['otras' => Cie10Vigilancia::REGISTRO_OTRAS, 'e' => $establecimientoId, 'a' => $anio, 's' => $semana]);
        foreach ($consulta->fetchAll(\PDO::FETCH_COLUMN) as $dx) {
            $grupo = Cie10Vigilancia::grupoConsolidado((string) $dx);
            if ($grupo !== null && $grupo !== 'COLERA') {
                return true;
            }
        }

        return false;
    }

    /** Casillas válidas: ["EDA|m1|acuosa.casos" => true, ...]. */
    public static function casillas(): array
    {
        static $casillas = null;
        if ($casillas !== null) {
            return $casillas;
        }
        $casillas = [];
        foreach (array_keys(ConsolidadoPnp::NOTI_EDADES_EDA) as $fila) {
            foreach (array_keys(self::EDA_TIPOS) as $tipo) {
                foreach (array_keys(self::EDA_MEDIDAS) as $medida) {
                    $casillas["EDA|$fila|$tipo.$medida"] = true;
                }
            }
        }
        foreach (self::IRA_FILAS as $fila => [, $columnas]) {
            foreach ($columnas as $columna) {
                $casillas["IRA|$fila|$columna"] = true;
            }
        }

        return $casillas;
    }

    /** El día reportado de un establecimiento, con quién lo registró y corrigió, o null. */
    public static function delDia(int $establecimientoId, string $fecha): ?array
    {
        $consulta = Database::conexion()->prepare(
            'SELECT d.*, u.nombre AS usuario_nombre, ua.nombre AS actualizado_por_nombre
               FROM eda_ira_dia d
               JOIN usuario u ON u.id = d.usuario_id
          LEFT JOIN usuario ua ON ua.id = d.actualizado_por
              WHERE d.establecimiento_id = :e AND d.fecha = :f'
        );
        $consulta->execute(['e' => $establecimientoId, 'f' => $fecha]);

        return $consulta->fetch() ?: null;
    }

    /** Conteos de un día: [beneficiario][formulario][fila][columna] => n. */
    public static function conteos(int $diaId): array
    {
        $consulta = Database::conexion()->prepare('SELECT beneficiario, formulario, fila, columna, valor FROM eda_ira_conteo WHERE dia_id = :d');
        $consulta->execute(['d' => $diaId]);
        $conteos = [];
        foreach ($consulta as $c) {
            $conteos[$c['beneficiario']][$c['formulario']][$c['fila']][$c['columna']] = (int) $c['valor'];
        }

        return $conteos;
    }

    /** Lo cargado en una SE: la fila semanal si existe, y si no, sus días. */
    private static function filasDeSemana(int $establecimientoId, int $anio, int $semana): array
    {
        $consulta = Database::conexion()->prepare(
            'SELECT d.*, u.nombre AS usuario_nombre, ua.nombre AS actualizado_por_nombre
               FROM eda_ira_dia d
               JOIN usuario u ON u.id = d.usuario_id
          LEFT JOIN usuario ua ON ua.id = d.actualizado_por
              WHERE d.establecimiento_id = :e AND d.anio_epi = :a AND d.semana_epi = :s
           ORDER BY d.fecha'
        );
        $consulta->execute(['e' => $establecimientoId, 'a' => $anio, 's' => $semana]);

        return $consulta->fetchAll();
    }

    /**
     * Una SE semanal de un establecimiento:
     *   - estado: 'CON' o 'SIN' (semana guardada, con o sin casos), 'PARCIAL'
     *     (solo tiene días cargados por separado: falta guardar la semana),
     *     'PEND' o 'FUT' (aún no empieza);
     *   - conteos sumados, casos, la fila semanal (registro) y, si es parcial,
     *     los días cargados y sus casos de Particular, que ya no se cuentan.
     *
     * @return array{estado: string, casos: int, conteos: array, registro: ?array, dias: string[], particulares: int}
     */
    public static function semana(int $establecimientoId, int $anio, int $semana): array
    {
        $filas = self::filasDeSemana($establecimientoId, $anio, $semana);
        $registro = null;
        $conteos = [];
        $casos = $particulares = 0;
        foreach ($filas as $fila) {
            if ((int) $fila['semanal'] === 1) {
                $registro = $fila;
            }
            foreach (self::conteos((int) $fila['id']) as $beneficiario => $formularios) {
                $destino = self::beneficiarioSemanal($beneficiario);
                foreach ($formularios as $formulario => $grupos) {
                    foreach ($grupos as $grupo => $columnas) {
                        foreach ($columnas as $columna => $n) {
                            $esCaso = str_ends_with($columna, 'casos') || in_array($columna, ['iras', 'neum_no_grave', 'neum_grave', 'sob', 'asma'], true);
                            if ($destino === null) {
                                $particulares += $esCaso ? $n : 0;
                                continue;
                            }
                            $conteos[$destino][$formulario][$grupo][$columna] = ($conteos[$destino][$formulario][$grupo][$columna] ?? 0) + $n;
                            $casos += $esCaso ? $n : 0;
                        }
                    }
                }
            }
        }
        $estado = match (true) {
            $registro !== null => $casos > 0 ? 'CON' : 'SIN',
            $filas !== []      => 'PARCIAL',
            inicioSemanaEpidemiologica($anio, $semana)->format('Y-m-d') > date('Y-m-d') => 'FUT',
            default            => 'PEND',
        };

        return [
            'estado' => $estado, 'casos' => $casos, 'conteos' => $conteos, 'registro' => $registro,
            'dias' => $registro ? [] : array_column($filas, 'fecha'), 'particulares' => $particulares,
        ];
    }

    /**
     * Guarda la SE completa en una sola fila (fecha = domingo, semanal = 1),
     * que reemplaza lo anterior y los días cargados por separado: el
     * formulario ya los mostró sumados.
     */
    public static function guardarSemana(int $establecimientoId, int $anio, int $semana, int $usuarioId, array $conteos): void
    {
        self::guardar($establecimientoId, inicioSemanaEpidemiologica($anio, $semana)->format('Y-m-d'), $usuarioId, $conteos, true);
    }

    /**
     * Guarda el día completo (reemplaza lo anterior). $conteos con la forma de
     * conteos(); solo se guardan las casillas válidas mayores que cero. Sin
     * ninguna, el día queda notificado sin casos.
     */
    public static function guardar(int $establecimientoId, string $fecha, int $usuarioId, array $conteos, bool $semanal = false): void
    {
        $pdo = Database::conexion();
        $se = semanaEpidemiologica($fecha);
        $casillas = self::casillas();
        $permitidos = $semanal ? self::BENEFICIARIOS_SEMANAL + self::BENEFICIARIOS_ANTERIORES : self::todosLosBeneficiarios();
        $pdo->beginTransaction();
        try {
            if ($semanal) {
                $pdo->prepare('DELETE FROM eda_ira_dia WHERE establecimiento_id = :e AND anio_epi = :a AND semana_epi = :s AND fecha <> :f')
                    ->execute(['e' => $establecimientoId, 'a' => $se['anio'], 's' => $se['semana'], 'f' => $fecha]);
            }
            $existente = self::delDia($establecimientoId, $fecha);
            if ($existente) {
                $diaId = (int) $existente['id'];
                $pdo->prepare('UPDATE eda_ira_dia SET actualizado_por = :u, actualizado_en = CURRENT_TIMESTAMP, semanal = :semanal WHERE id = :id')
                    ->execute(['u' => $usuarioId, 'semanal' => (int) $semanal, 'id' => $diaId]);
                $pdo->prepare('DELETE FROM eda_ira_conteo WHERE dia_id = :id')->execute(['id' => $diaId]);
            } else {
                $pdo->prepare('INSERT INTO eda_ira_dia (establecimiento_id, fecha, anio_epi, semana_epi, semanal, usuario_id) VALUES (:e, :f, :a, :s, :semanal, :u)')
                    ->execute(['e' => $establecimientoId, 'f' => $fecha, 'a' => $se['anio'], 's' => $se['semana'], 'semanal' => (int) $semanal, 'u' => $usuarioId]);
                $diaId = (int) $pdo->lastInsertId();
            }
            $insertar = $pdo->prepare('INSERT INTO eda_ira_conteo (dia_id, beneficiario, formulario, fila, columna, valor) VALUES (:d, :b, :fo, :fi, :c, :v)');
            foreach ($conteos as $beneficiario => $formularios) {
                if (!isset($permitidos[$beneficiario])) {
                    continue;
                }
                foreach ($formularios as $formulario => $filas) {
                    foreach ($filas as $fila => $columnas) {
                        foreach ($columnas as $columna => $valor) {
                            if ((int) $valor > 0 && isset($casillas["$formulario|$fila|$columna"]) && self::filaAplica($beneficiario, $formulario, $fila)) {
                                $insertar->execute(['d' => $diaId, 'b' => $beneficiario, 'fo' => $formulario, 'fi' => $fila, 'c' => $columna, 'v' => (int) $valor]);
                            }
                        }
                    }
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Errores de coherencia de un día: en cada fila, hospitalizaciones y
     * defunciones no pueden pasar de los casos (EDA) o de las neumonías (IRA).
     *
     * @return string[]
     */
    public static function errores(array $conteos): array
    {
        $errores = [];
        foreach ($conteos as $beneficiario => $formularios) {
            $quien = self::todosLosBeneficiarios()[$beneficiario] ?? $beneficiario;
            foreach (ConsolidadoPnp::NOTI_EDADES_EDA as $fila => $edad) {
                foreach (self::EDA_TIPOS as $tipo => $titulo) {
                    $n = fn(string $medida): int => (int) ($formularios['EDA'][$fila]["$tipo.$medida"] ?? 0);
                    if ($n('hosp') > $n('casos') || $n('def') > $n('casos')) {
                        $errores[] = "$quien · $titulo, $edad: hospitalizaciones y defunciones no pueden ser más que los casos.";
                    }
                }
            }
            foreach (self::IRA_FILAS as $fila => [$edad]) {
                $n = fn(string $columna): int => (int) ($formularios['IRA'][$fila][$columna] ?? 0);
                $neumonias = $n('neum_no_grave') + $n('neum_grave');
                if ($n('hosp') > $neumonias || $n('def_int') + $n('def_ext') > $neumonias) {
                    $errores[] = "$quien · IRAs, $edad: hospitalizaciones y defunciones de neumonía no pueden ser más que las neumonías.";
                }
            }
        }

        return $errores;
    }

    /**
     * Estado de cada día de un rango para un establecimiento: 'CON' (reportado
     * con casos), 'SIN' (reportado sin casos), 'PEND' (ya pasó o es hoy, sin
     * reportar), 'FUT' (aún no llega) o 'ANTES' (antes del formulario diario).
     *
     * @return array<string, array{estado: string, casos: int}>
     */
    public static function estadoDias(int $establecimientoId, string $desde, string $hasta): array
    {
        $consulta = Database::conexion()->prepare(
            "SELECT d.fecha, COALESCE(SUM(CASE WHEN c.columna LIKE '%casos' OR c.columna IN ('iras','neum_no_grave','neum_grave','sob','asma') THEN c.valor END), 0) AS casos
               FROM eda_ira_dia d LEFT JOIN eda_ira_conteo c ON c.dia_id = d.id
              WHERE d.establecimiento_id = :e AND d.fecha BETWEEN :desde AND :hasta
           GROUP BY d.fecha"
        );
        $consulta->execute(['e' => $establecimientoId, 'desde' => $desde, 'hasta' => $hasta]);
        $reportados = array_map('intval', array_column($consulta->fetchAll(), 'casos', 'fecha'));

        $hoy = date('Y-m-d');
        // Semana de transición: sus días se abren solo si la IPRESS la reporta
        // con el formulario (diarioPara).
        $primerDia = self::diarioPara($establecimientoId, ...self::TRANSICION) ? self::primerDiaPosible() : self::primerDia();
        $estados = [];
        for ($d = new \DateTimeImmutable($desde); $d->format('Y-m-d') <= $hasta; $d = $d->modify('+1 day')) {
            $f = $d->format('Y-m-d');
            $estado = match (true) {
                $f < $primerDia                  => 'ANTES',
                isset($reportados[$f])           => $reportados[$f] > 0 ? 'CON' : 'SIN',
                $f > $hoy                        => 'FUT',
                default                          => 'PEND',
            };
            $estados[$f] = ['estado' => $estado, 'casos' => $reportados[$f] ?? 0];
        }

        return $estados;
    }

    /**
     * Conteos sumados por SE, establecimiento, beneficiario y casilla, con los
     * datos del establecimiento que piden los reportes. $filtros como los de
     * FormatoPnp::casos(): anio + semana o desde/hasta ([año, SE]),
     * establecimiento_id, red_id y usuario (un REGISTRADOR solo ve el suyo).
     * En las SE semanales, lo cargado por día en disponibilidad cuenta en
     * actividad y lo de Particular no cuenta (puede repetir la casilla de
     * actividad en dos filas: quien la usa siempre suma).
     *
     * @return list<array{anio: int, semana: int, establecimiento_id: int, establecimiento: string, red: string, ira_ampliada: int|string, distrito_id: string, distrito: string, provincia: string, departamento: string, beneficiario: string, formulario: string, fila: string, columna: string, valor: int}>
     */
    public static function sumas(array $filtros): array
    {
        $condiciones = [];
        $parametros = [];
        if (isset($filtros['desde'], $filtros['hasta'])) {
            $condiciones[] = '(d.anio_epi * 100 + d.semana_epi) BETWEEN :se_desde AND :se_hasta';
            $parametros += ['se_desde' => $filtros['desde'][0] * 100 + $filtros['desde'][1], 'se_hasta' => $filtros['hasta'][0] * 100 + $filtros['hasta'][1]];
        } else {
            $condiciones[] = 'd.anio_epi = :anio AND d.semana_epi = :semana';
            $parametros += ['anio' => $filtros['anio'], 'semana' => $filtros['semana']];
        }
        if (!empty($filtros['establecimiento_id'])) {
            $condiciones[] = 'd.establecimiento_id = :establecimiento_id';
            $parametros['establecimiento_id'] = (int) $filtros['establecimiento_id'];
        }
        if (!empty($filtros['red_id'])) {
            $condiciones[] = 'es.red_id = :red_id';
            $parametros['red_id'] = (int) $filtros['red_id'];
        }
        if (($filtros['usuario']['rol'] ?? '') === 'REGISTRADOR') {
            $condiciones[] = 'd.establecimiento_id = :establecimiento_usuario';
            $parametros['establecimiento_usuario'] = (int) $filtros['usuario']['establecimiento_id'];
        }
        $consulta = Database::conexion()->prepare(
            'SELECT d.anio_epi AS anio, d.semana_epi AS semana, d.establecimiento_id, es.nombre AS establecimiento, rs.nombre AS red,
                    es.distrito_id, di.nombre AS distrito, pr.nombre AS provincia, de.nombre AS departamento,
                    es.noti_ira_ampliada AS ira_ampliada, c.beneficiario, c.formulario, c.fila, c.columna, SUM(c.valor) AS valor
               FROM eda_ira_dia d
               JOIN eda_ira_conteo c    ON c.dia_id = d.id
               JOIN establecimiento es  ON es.id = d.establecimiento_id
          LEFT JOIN red_salud rs        ON rs.id = es.red_id
          LEFT JOIN distrito di         ON di.id = es.distrito_id
          LEFT JOIN provincia pr        ON pr.id = di.provincia_id
          LEFT JOIN departamento de     ON de.id = pr.departamento_id
              WHERE ' . implode(' AND ', $condiciones) . '
           GROUP BY d.anio_epi, d.semana_epi, d.establecimiento_id, es.nombre, rs.nombre, es.distrito_id, di.nombre, pr.nombre, de.nombre, es.noti_ira_ampliada,
                    c.beneficiario, c.formulario, c.fila, c.columna'
        );
        $consulta->execute($parametros);

        $filas = [];
        foreach ($consulta->fetchAll() as $f) {
            if (self::esSemanal((int) $f['anio'], (int) $f['semana'])) {
                $f['beneficiario'] = self::beneficiarioSemanal($f['beneficiario']);
                if ($f['beneficiario'] === null) {
                    continue;
                }
            }
            $filas[] = array_map(fn($v) => $v ?? '', $f);
        }

        return $filas;
    }
}
