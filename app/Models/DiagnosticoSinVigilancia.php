<?php
namespace App\Models;

use App\Core\Database;

/**
 * Diagnósticos no sujetos a vigilancia (2026-12-10,
 * PLAN_DIAGNOSTICOS_NO_VIGILANCIA.md): hipertensión arterial y obesidad, que
 * los establecimientos registran para su propio control. Son filas de `caso`
 * de la enfermedad REG-NOV (modalidad SIN_VIGILANCIA), una por atención, como
 * febriles. No se notifican: Caso::condicionesListado(), la Notificación
 * semanal y los reportes de vigilancia las dejan fuera.
 *
 * Para agregar un diagnóstico (diabetes, dislipidemia): su grupo en GRUPOS, la
 * opción en el SELECT nov_diagnostico del manifiesto (el valor es la clave de
 * GRUPOS) y una sección con sus campos que dependa de esa opción.
 */
class DiagnosticoSinVigilancia
{
    public const REGISTRO = 'REG-NOV';

    /**
     * Grupos de diagnóstico: clave = valor de nov_diagnostico. "prefijos":
     * los códigos CIE-10 que admite (sin punto, como Cie10::delGrupo()).
     * "medidas": claves de los campos propios que muestran el listado y el
     * historial, en orden.
     */
    public const GRUPOS = [
        'HIPERTENSION_ARTERIAL' => [
            'nombre'   => 'Hipertensión arterial',
            'corto'    => 'HTA',
            'prefijos' => ['I10', 'I11', 'I12', 'I13', 'I15'],
            'medidas'  => ['nov_pa_sistolica', 'nov_pa_diastolica', 'nov_hta_tipo_caso', 'nov_hta_tratamiento'],
        ],
        'OBESIDAD' => [
            'nombre'   => 'Obesidad',
            'corto'    => 'Obesidad',
            'prefijos' => ['E66'],
            'medidas'  => ['nov_peso', 'nov_talla', 'nov_imc', 'nov_imc_clasificacion', 'nov_perimetro_abdominal'],
        ],
    ];

    /** Grupos de edad del resumen (años cumplidos): [etiqueta, desde, hasta]. */
    public const GRUPOS_EDAD = [
        ['0-11', 0, 11], ['12-17', 12, 17], ['18-29', 18, 29], ['30-59', 30, 59], ['60+', 60, 200],
    ];

    /** La enfermedad REG-NOV, o null si no está cargada o está inactiva. */
    public static function enfermedad(): ?array
    {
        $enfermedad = Enfermedad::buscarPorCie10(self::REGISTRO);

        return $enfermedad && $enfermedad['activo'] ? $enfermedad : null;
    }

    /** Clave de GRUPOS a la que pertenece un código CIE-10 ("I10.X" -> HIPERTENSION_ARTERIAL), o null. */
    public static function grupoDeCodigo(string $codigo): ?string
    {
        $clave = Cie10::clave($codigo);
        foreach (self::GRUPOS as $grupo => $datos) {
            foreach ($datos['prefijos'] as $prefijo) {
                if ($clave !== '' && str_starts_with($clave, $prefijo)) {
                    return $grupo;
                }
            }
        }

        return null;
    }

    /** {"HIPERTENSION_ARTERIAL": "I10,I11,...", ...} para el formulario (ficha.js). */
    public static function prefijosPorGrupo(): array
    {
        return array_map(fn(array $g): string => implode(',', $g['prefijos']), self::GRUPOS);
    }

    /**
     * Registros (no anulados) con los filtros de la pantalla: establecimiento
     * (ya acotado por el rol), rango de fechas de atención, grupo y, para el
     * historial, una persona. Cada fila trae sus campos propios por clave en
     * "valores".
     *
     * @param array{establecimiento_id?: ?int, red_id?: ?int, desde?: string, hasta?: string, grupo?: string, persona_id?: ?int} $filtros
     */
    public static function registros(array $filtros): array
    {
        $enfermedad = Enfermedad::buscarPorCie10(self::REGISTRO);
        if (!$enfermedad) {
            return [];
        }
        $condiciones = ['c.enfermedad_id = :enf', 'c.anulado = 0'];
        $parametros = ['enf' => (int) $enfermedad['id']];
        if (!empty($filtros['establecimiento_id'])) {
            $condiciones[] = 'c.establecimiento_id = :est';
            $parametros['est'] = (int) $filtros['establecimiento_id'];
        }
        if (!empty($filtros['red_id'])) {
            $condiciones[] = 'es.red_id = :red';
            $parametros['red'] = (int) $filtros['red_id'];
        }
        if (!empty($filtros['desde'])) {
            $condiciones[] = 'c.fecha_notif >= :desde';
            $parametros['desde'] = $filtros['desde'];
        }
        if (!empty($filtros['hasta'])) {
            $condiciones[] = 'c.fecha_notif <= :hasta';
            $parametros['hasta'] = $filtros['hasta'];
        }
        if (!empty($filtros['persona_id'])) {
            $condiciones[] = 'c.persona_id = :persona';
            $parametros['persona'] = (int) $filtros['persona_id'];
        }
        $consulta = Database::conexion()->prepare(
            'SELECT c.id, c.codigo, c.fecha_notif, c.cie10_dx, c.edad_valor, c.edad_unidad, c.persona_id,
                    p.tipo_doc, p.num_doc, p.apellido_paterno, p.apellido_materno, p.nombres, p.sexo, p.fecha_nac,
                    p.n_historia_clinica, p.condicion, es.nombre AS establecimiento
               FROM caso c
               JOIN persona p          ON p.id = c.persona_id
               JOIN establecimiento es ON es.id = c.establecimiento_id
              WHERE ' . implode(' AND ', $condiciones) . '
           ORDER BY c.fecha_notif DESC, c.id DESC'
        );
        $consulta->execute($parametros);
        $filas = $consulta->fetchAll();
        if (!$filas) {
            return [];
        }

        // Campos propios por clave, de una sola consulta.
        $ids = implode(',', array_map('intval', array_column($filas, 'id')));
        $valores = [];
        foreach (Database::conexion()->query(
            "SELECT cv.caso_id, cd.clave, COALESCE(ci.etiqueta, cv.valor) AS valor
               FROM caso_valor cv
               JOIN campo_def cd ON cd.id = cv.campo_def_id
          LEFT JOIN catalogo_item ci ON ci.catalogo_id = cd.catalogo_id AND ci.valor = cv.valor
              WHERE cv.caso_id IN ($ids)"
        )->fetchAll() as $fila) {
            $valores[(int) $fila['caso_id']][$fila['clave']] = $fila['valor'];
        }
        $grupoFiltro = (string) ($filtros['grupo'] ?? '');
        $resultado = [];
        foreach ($filas as $fila) {
            $fila['valores'] = $valores[(int) $fila['id']] ?? [];
            $fila['grupo'] = self::grupoDeCodigo((string) $fila['cie10_dx']);
            if ($grupoFiltro !== '' && $fila['grupo'] !== $grupoFiltro) {
                continue;
            }
            $fila['edad_anios'] = self::edadEnAnios($fila);
            $resultado[] = $fila;
        }

        return $resultado;
    }

    /**
     * Resumen para el establecimiento: atenciones por mes, y por sexo y grupo
     * de edad, de cada grupo de diagnóstico. Personas distintas aparte (un
     * hipertenso que vuelve cada mes son varias atenciones, una persona).
     *
     * @return array{meses: array<string, array<string, int>>, sexo_edad: array<string, array<string, array<string, int>>>, personas: array<string, int>, total: array<string, int>}
     */
    public static function resumen(array $registros): array
    {
        $meses = $sexoEdad = $personas = $total = [];
        foreach ($registros as $fila) {
            $grupo = $fila['grupo'] ?? 'OTRO';
            $mes = substr((string) $fila['fecha_notif'], 0, 7);
            $meses[$mes][$grupo] = ($meses[$mes][$grupo] ?? 0) + 1;
            $edad = self::grupoEdad($fila['edad_anios']);
            $sexo = in_array($fila['sexo'], ['M', 'F'], true) ? $fila['sexo'] : '-';
            $sexoEdad[$grupo][$edad][$sexo] = ($sexoEdad[$grupo][$edad][$sexo] ?? 0) + 1;
            $personas[$grupo][(int) $fila['persona_id']] = true;
            $total[$grupo] = ($total[$grupo] ?? 0) + 1;
        }
        krsort($meses);

        return [
            'meses'     => $meses,
            'sexo_edad' => $sexoEdad,
            'personas'  => array_map('count', $personas),
            'total'     => $total,
        ];
    }

    /** Etiqueta de GRUPOS_EDAD para una edad en años, o "Sin edad". */
    public static function grupoEdad(?int $anios): string
    {
        if ($anios === null) {
            return 'Sin edad';
        }
        foreach (self::GRUPOS_EDAD as [$etiqueta, $desde, $hasta]) {
            if ($anios >= $desde && $anios <= $hasta) {
                return $etiqueta;
            }
        }

        return 'Sin edad';
    }

    /** Edad en años a la fecha de atención: de la fecha de nacimiento o, sin ella, la declarada. */
    private static function edadEnAnios(array $fila): ?int
    {
        if (!empty($fila['fecha_nac'])) {
            $nacimiento = \DateTime::createFromFormat('Y-m-d', substr((string) $fila['fecha_nac'], 0, 10));
            $atencion = \DateTime::createFromFormat('Y-m-d', (string) $fila['fecha_notif']);
            if ($nacimiento && $atencion && $nacimiento <= $atencion) {
                return $nacimiento->diff($atencion)->y;
            }
        }
        if ($fila['edad_valor'] === null) {
            return null;
        }

        return $fila['edad_unidad'] === 'ANIOS' ? (int) $fila['edad_valor'] : 0;
    }
}
