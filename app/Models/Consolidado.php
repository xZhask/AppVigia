<?php
namespace App\Models;

use App\Core\Database;

/**
 * Consolidado de Reportes (rediseño 2026-10-17): tabla cruzada de fichas no
 * anuladas por dos dimensiones (filas × columnas), dentro del alcance del
 * usuario (Caso::alcance) y de un rango de SE.
 */
class Consolidado
{
    /** Etapas de vida del MINSA. */
    public const ETAPAS = [
        'NINO'         => 'Niño (0–11 años)',
        'ADOLESCENTE'  => 'Adolescente (12–17)',
        'JOVEN'        => 'Joven (18–29)',
        'ADULTO'       => 'Adulto (30–59)',
        'ADULTO_MAYOR' => 'Adulto mayor (60 a más)',
    ];

    /**
     * Registro PNP y febriles no tienen clasificación (el formulario no la
     * pide y la base guarda SOSPECHOSO por defecto): van en su propia
     * columna para no inflar Sospechoso (2026-12-17).
     */
    public const SIN_CLASIFICACION = 'SIN_CLASIFICACION';

    /**
     * Dimensiones: etiqueta, expresión SQL del valor y, si tiene, la lista
     * fija de valores (que se muestran siempre, aunque estén en cero).
     * "columna" = se puede usar como columnas (pocos valores).
     */
    public static function dimensiones(): array
    {
        $edad = "COALESCE(TIMESTAMPDIFF(YEAR, p.fecha_nac, c.fecha_notif),
                          CASE WHEN c.edad_valor IS NULL THEN NULL WHEN c.edad_unidad = 'ANIOS' THEN c.edad_valor ELSE 0 END)";
        return [
            'se'              => ['etiqueta' => 'Semana epidemiológica', 'sql' => "CONCAT(c.anio_epi, '-', LPAD(c.semana_epi, 2, '0'))", 'columna' => false],
            'enfermedad'      => ['etiqueta' => 'Enfermedad', 'sql' => 'e.nombre', 'columna' => false],
            // Diagnóstico (2026-10-30): separa lo que una ficha agrupa (A97:
            // dengue, chikungunya, zika; B05: sarampión, rubéola). El código
            // sale del diagnóstico propio (registros PNP) o de la opción elegida
            // que lo trae ("Dengue grave (CIE-10: A97.2)", como en
            // FormatoPnp::filaIndividual); si no, "FICHA:<cie10>" = la ficha.
            'diagnostico'     => ['etiqueta' => 'Diagnóstico (CIE-10)', 'columna' => false,
                'sql' => "COALESCE(NULLIF(c.cie10_dx, ''),
                                      SUBSTRING_INDEX(SUBSTRING_INDEX(" . Caso::SQL_OPCION_CIE10 . ", '(CIE-10: ', -1), ')', 1),
                           CONCAT('FICHA:', e.cie10))"],
            'red'             => ['etiqueta' => 'Macrorregión / red', 'sql' => "COALESCE(r.nombre, 'Sin macrorregión / red')", 'columna' => false],
            'establecimiento' => ['etiqueta' => 'Establecimiento', 'sql' => 'est.nombre', 'columna' => false],
            // Mapa de Reportes (2026-12-15): el departamento donde está la IPRESS
            // que notifica, no el de su red (hay redes con IPRESS en otro departamento).
            'departamento'    => ['etiqueta' => 'Departamento de la IPRESS', 'sql' => "COALESCE(dep.nombre, 'Sin dato')", 'columna' => false],
            'distrito'        => ['etiqueta' => 'Distrito de residencia', 'sql' => "COALESCE(CONCAT(d.nombre, ' (', pr.nombre, ')'), 'Sin dato')", 'columna' => false],
            'etapa'           => ['etiqueta' => 'Etapa de vida', 'columna' => true,
                'sql' => "CASE WHEN $edad IS NULL THEN 'SIN_DATO' WHEN $edad < 12 THEN 'NINO' WHEN $edad < 18 THEN 'ADOLESCENTE'
                               WHEN $edad < 30 THEN 'JOVEN' WHEN $edad < 60 THEN 'ADULTO' ELSE 'ADULTO_MAYOR' END",
                'valores' => self::ETAPAS],
            'sexo'            => ['etiqueta' => 'Sexo', 'sql' => "COALESCE(p.sexo, 'SIN_DATO')", 'columna' => true,
                'valores' => ['M' => 'Masculino', 'F' => 'Femenino']],
            'condicion'       => ['etiqueta' => 'Condición del paciente', 'sql' => 'p.condicion', 'columna' => true,
                'valores' => ['EFECTIVO' => 'Efectivo PNP', 'EN_FORMACION' => 'Personal en formación', 'DERECHOHABIENTE' => 'Derechohabiente', 'PARTICULAR' => 'Particular']],
            'clasificacion'   => ['etiqueta' => 'Clasificación', 'sql' => "CASE WHEN e.modalidad = 'REGISTRO' THEN '" . self::SIN_CLASIFICACION . "' ELSE c.clasificacion END", 'columna' => true,
                'valores' => ['SOSPECHOSO' => 'Sospechoso', 'PROBABLE' => 'Probable', 'CONFIRMADO' => 'Confirmado', 'DESCARTADO' => 'Descartado']],
            'categoria_pnp'   => ['etiqueta' => 'Categoría PNP', 'sql' => "COALESCE(p.categoria_pnp, 'SIN_DATO')", 'columna' => true,
                'valores' => ['ARMAS' => 'Armas', 'SERVICIOS' => 'Servicios', 'ASIMILADO' => 'Asimilado']],
            'nivel'           => ['etiqueta' => 'Nivel de grado PNP', 'sql' => "COALESCE(g.nivel, 'SIN_DATO')", 'columna' => true,
                'valores' => ['OFICIAL_GENERAL' => 'Oficial general', 'OFICIAL_SUPERIOR' => 'Oficial superior', 'OFICIAL_SUBALTERNO' => 'Oficial subalterno',
                              'SUBOFICIAL' => 'Suboficial', 'CADETE' => 'Cadete', 'ALUMNO' => 'Alumno']],
        ];
    }

    /** Etiqueta para mostrar de un valor de una dimensión. */
    public static function etiqueta(string $dimension, string $valor, bool $variosAnios = false): string
    {
        if ($valor === 'SIN_DATO') {
            return 'Sin dato';
        }
        if ($dimension === 'se') {
            [$anio, $semana] = explode('-', $valor);
            return 'SE ' . (int) $semana . ($variosAnios ? ' · ' . $anio : '');
        }
        if ($dimension === 'clasificacion') {
            return $valor === self::SIN_CLASIFICACION ? 'Sin clasificación' : datosClasificacion($valor)['etiqueta'];
        }
        if ($dimension === 'establecimiento') {
            return nombreEnOracion($valor);
        }
        if ($dimension === 'diagnostico') {
            return self::etiquetaDiagnostico($valor);
        }
        return self::dimensiones()[$dimension]['valores'][$valor] ?? $valor;
    }

    /**
     * "A92.5 · Chikungunya grave": el texto de la opción de la ficha (el mismo
     * que eligió quien registró) o, si no viene de una opción, la descripción
     * del catálogo CIE-10. "FICHA:A97" = la ficha sin diagnóstico específico;
     * en las que sí lo piden (A97, B05) es la opción genérica ("Otras
     * arbovirosis"), que se muestra aparte para no sumarla al específico.
     */
    private static function etiquetaDiagnostico(string $valor): string
    {
        static $opciones = null, $fichas = null, $conOpcion = null, $idFicha = [];
        if ($opciones === null) {
            $opciones = $fichas = $conOpcion = [];
            $consulta = Database::conexion()->query(
                "SELECT DISTINCT e.cie10, ci.etiqueta FROM catalogo_item ci
                   JOIN campo_def cd ON cd.catalogo_id = ci.catalogo_id
                   JOIN seccion_def s ON s.id = cd.seccion_id
                   JOIN enfermedad e ON e.id = s.enfermedad_id
                  WHERE ci.etiqueta LIKE '%(CIE-10: %'"
            );
            foreach ($consulta->fetchAll() as $fila) {
                if (preg_match('/^(.*?)\s*\(CIE-10: ([A-Z0-9.]+)\)/', $fila['etiqueta'], $m)) {
                    $opciones[$m[2]] ??= $m[1];
                    $conOpcion[$fila['cie10']] = true;
                }
            }
            foreach (Database::conexion()->query('SELECT id, cie10, nombre FROM enfermedad')->fetchAll() as $fila) {
                $fichas[$fila['cie10']] = $fila['nombre'];
                $idFicha[$fila['cie10']] = (int) $fila['id'];
            }
        }

        if (str_starts_with($valor, 'FICHA:')) {
            $cie10 = substr($valor, 6);
            // En las que piden diagnóstico, el nombre de la opción sin código
            // ("Otras arbovirosis (sin código específico)"), como en el filtro.
            if (isset($conOpcion[$cie10], $idFicha[$cie10])) {
                $sinCodigo = self::nombreDiagnostico($idFicha[$cie10], $valor);
                if ($sinCodigo !== null) {
                    return $cie10 . ' · ' . $sinCodigo;
                }
            }
            return $cie10 . ' · ' . ($fichas[$cie10] ?? $cie10) . (isset($conOpcion[$cie10]) ? ' (otro, sin código específico)' : '');
        }
        // Cie10Vigilancia: los códigos de 3 caracteres del registro PNP (E11,
        // A15) no están en el catálogo CIE-10, sí en la lista de vigilancia.
        return $valor . ' · ' . ($opciones[$valor] ?? descripcionCie10($valor) ?? Cie10Vigilancia::nombreDiagnostico($valor) ?? $fichas[$valor] ?? 'Sin descripción');
    }

    /**
     * Grupos del filtro «Diagnóstico»: formas de una misma enfermedad que no
     * comparten el código de 3 caracteres (Zika: A92.5, U06.G, U06.E, P35.4;
     * en A92 hay chikungunya, zika y Mayaro). Códigos del Área de
     * Epidemiología PNP (2026-12-17). Un grupo se ofrece si la ficha tiene
     * al menos dos de sus códigos.
     */
    private const GRUPOS_DIAGNOSTICO = [
        'DENGUE'      => ['Dengue', ['A97.0', 'A97.1', 'A97.2']],
        'CHIKUNGUNYA' => ['Chikungunya', ['A92.0', 'A92.G']],
        'ZIKA'        => ['Zika', ['A92.5', 'U06.G', 'U06.E', 'P35.4']],
    ];

    /**
     * Filtro «Diagnóstico» (2026-12-17): las opciones con código CIE-10 de la
     * ficha (A97: dengue, chikungunya, zika, Mayaro, Oropouche; B05:
     * sarampión, rubéola), para pedir «dengue por departamento» en el mapa,
     * el gráfico o el Excel. Las de un grupo (GRUPOS_DIAGNOSTICO) van debajo
     * de «Dengue (todas las formas)»; "FICHA:A97" = la opción sin código
     * ("Otras arbovirosis"). Vacío si la ficha no las tiene.
     *
     * @return list<array{valor: string, etiqueta: string, nivel: int, codigos: string[]}>
     */
    public static function opcionesDiagnostico(int $enfermedadId): array
    {
        static $cache = [];
        if (isset($cache[$enfermedadId])) {
            return $cache[$enfermedadId];
        }
        $consulta = Database::conexion()->prepare(
            "SELECT e.cie10 AS ficha, ci.etiqueta FROM catalogo_item ci
               JOIN campo_def cd ON cd.catalogo_id = ci.catalogo_id
               JOIN seccion_def s ON s.id = cd.seccion_id
               JOIN enfermedad e ON e.id = s.enfermedad_id
              WHERE e.id = ? AND cd.id = (SELECT cd2.id FROM campo_def cd2
                                            JOIN catalogo_item ci2 ON ci2.catalogo_id = cd2.catalogo_id
                                            JOIN seccion_def s2 ON s2.id = cd2.seccion_id
                                           WHERE s2.enfermedad_id = e.id AND ci2.etiqueta LIKE '%(CIE-10: %'
                                        ORDER BY cd2.orden, cd2.id LIMIT 1)
           ORDER BY ci.orden, ci.id"
        );
        $consulta->execute([$enfermedadId]);
        $formas = [];
        $sinCodigo = null;
        foreach ($consulta->fetchAll() as $fila) {
            if (preg_match('/^(.*?)\s*\(CIE-10: ([A-Z0-9.]+)\)/', $fila['etiqueta'], $m)) {
                $formas[$m[2]] = $m[1];
            } else {
                $sinCodigo ??= ['valor' => 'FICHA:' . $fila['ficha'], 'etiqueta' => $fila['etiqueta'] . ' (sin código específico)', 'nivel' => 0,
                                'codigos' => ['FICHA:' . $fila['ficha']]];
            }
        }
        if (!$formas) {
            return $cache[$enfermedadId] = [];
        }

        $grupoDe = [];
        foreach (self::GRUPOS_DIAGNOSTICO as $clave => [, $codigos]) {
            $presentes = array_values(array_intersect($codigos, array_keys($formas)));
            if (count($presentes) >= 2) {
                foreach ($presentes as $codigo) {
                    $grupoDe[$codigo] = $clave;
                }
            }
        }

        // En el orden de la ficha; el grupo, donde aparece su primera forma.
        $opciones = [];
        $puestos = [];
        foreach ($formas as $codigo => $nombre) {
            $grupo = $grupoDe[$codigo] ?? null;
            if ($grupo === null) {
                $opciones[] = ['valor' => $codigo, 'etiqueta' => $nombre, 'nivel' => 0, 'codigos' => [$codigo]];
                continue;
            }
            if (!isset($puestos[$grupo])) {
                $puestos[$grupo] = true;
                $miembros = array_keys(array_filter($grupoDe, fn($g) => $g === $grupo));
                $opciones[] = ['valor' => $grupo, 'etiqueta' => self::GRUPOS_DIAGNOSTICO[$grupo][0] . ' (todas las formas)', 'nivel' => 0, 'codigos' => $miembros];
                foreach ($miembros as $miembro) {
                    $opciones[] = ['valor' => $miembro, 'etiqueta' => $formas[$miembro], 'nivel' => 1, 'codigos' => [$miembro]];
                }
            }
        }
        if ($sinCodigo) {
            $opciones[] = $sinCodigo;
        }

        return $cache[$enfermedadId] = $opciones;
    }

    /** Nombre de un valor de opcionesDiagnostico(), para el título y el Excel. */
    public static function nombreDiagnostico(int $enfermedadId, string $valor): ?string
    {
        foreach (self::opcionesDiagnostico($enfermedadId) as $opcion) {
            if ($opcion['valor'] === $valor) {
                return $opcion['etiqueta'];
            }
        }
        return null;
    }

    /**
     * Tabla cruzada. $columna null = solo totales por fila. $categorias:
     * qué se cuenta con «Todas» (Caso::CATEGORIAS); con una enfermedad
     * elegida no se usa. $diagnostico: un valor de opcionesDiagnostico()
     * (un código, o un grupo = todos sus códigos); si no es de la ficha, no filtra.
     *
     * @return array{filas: string[], columnas: string[], celdas: array<string, array<string, int>>, totalFila: array, totalColumna: array, total: int}
     */
    public static function cruzar(array $usuario, ?int $enfermedadId, array $desde, array $hasta, string $fila, ?string $columna, array $categorias = [], ?string $diagnostico = null): array
    {
        $dims = self::dimensiones();
        [$condiciones, $parametros] = Caso::alcance($usuario, ['enfermedad_id' => $enfermedadId ?: '', 'se_desde' => $desde, 'se_hasta' => $hasta,
            'categorias' => $enfermedadId ? [] : ($categorias ?: array_keys(Caso::CATEGORIAS))]);
        $condiciones[] = 'c.anulado = 0';
        $codigos = [];
        foreach ($enfermedadId && $diagnostico ? self::opcionesDiagnostico($enfermedadId) : [] as $opcion) {
            if ($opcion['valor'] === $diagnostico) {
                $codigos = $opcion['codigos'];
            }
        }
        if ($codigos) {
            $marcas = [];
            foreach ($codigos as $indice => $codigo) {
                $marcas[] = ':dx' . $indice;
                $parametros['dx' . $indice] = $codigo;
            }
            $condiciones[] = $dims['diagnostico']['sql'] . ' IN (' . implode(', ', $marcas) . ')';
        }
        $sqlColumna = $columna ? $dims[$columna]['sql'] : "''";
        $sql = 'SELECT ' . $dims[$fila]['sql'] . ' AS f, ' . $sqlColumna . ' AS k, COUNT(*) AS n ' . Caso::FROM_LISTADO . '
             LEFT JOIN distrito d   ON d.id = p.distrito_id
             LEFT JOIN provincia pr ON pr.id = d.provincia_id
             LEFT JOIN grado_pnp g  ON g.id = p.grado_id
             LEFT JOIN distrito de     ON de.id = est.distrito_id
             LEFT JOIN departamento dep ON dep.id = de.departamento_id
                 WHERE ' . implode(' AND ', $condiciones) . ' GROUP BY f, k';
        $consulta = Database::conexion()->prepare($sql);
        $consulta->execute($parametros);

        $celdas = [];
        $totalFila = [];
        $totalColumna = [];
        $total = 0;
        foreach ($consulta->fetchAll() as $r) {
            $f = (string) $r['f'];
            $k = (string) $r['k'];
            $n = (int) $r['n'];
            $celdas[$f][$k] = ($celdas[$f][$k] ?? 0) + $n;
            $totalFila[$f] = ($totalFila[$f] ?? 0) + $n;
            $totalColumna[$k] = ($totalColumna[$k] ?? 0) + $n;
            $total += $n;
        }

        // Columnas: las fijas de la dimensión siempre (estructura estable del
        // Excel), más las que traigan los datos (otras clasificaciones, "Sin dato").
        $columnas = [''];
        if ($columna) {
            $columnas = array_keys($dims[$columna]['valores'] ?? []);
            $extra = array_diff(array_keys($totalColumna), $columnas);
            if ($columna === 'clasificacion') {
                $extra = self::clasificacionesExtra($extra); // ya en su orden
            } else {
                sort($extra);
            }
            $columnas = array_merge($columnas, array_values(array_diff($extra, ['SIN_DATO'])), in_array('SIN_DATO', $extra, true) ? ['SIN_DATO'] : []);
        }

        // Filas: SE en orden y completas; dimensiones con valores fijos en su
        // orden (y en cero si no hay); el resto, de más a menos casos.
        if ($fila === 'se') {
            $filas = array_map(fn($s) => sprintf('%d-%02d', $s['anio'], $s['semana']), semanasEnRango($desde[0], $desde[1], $hasta[0], $hasta[1]));
        } elseif (isset($dims[$fila]['valores'])) {
            $filas = array_keys($dims[$fila]['valores']);
            $extra = array_diff(array_keys($totalFila), $filas);
            if ($fila === 'clasificacion') {
                $extra = self::clasificacionesExtra($extra);
            }
            $filas = array_merge($filas, array_values(array_diff($extra, ['SIN_DATO'])), in_array('SIN_DATO', $extra, true) ? ['SIN_DATO'] : []);
        } else {
            $filas = array_keys($totalFila);
            usort($filas, fn($a, $b) => [$a === 'SIN_DATO' || $a === 'Sin dato', -$totalFila[$a], $a] <=> [$b === 'SIN_DATO' || $b === 'Sin dato', -$totalFila[$b], $b]);
        }

        return compact('filas', 'columnas', 'celdas', 'totalFila', 'totalColumna', 'total');
    }

    /**
     * Clasificaciones con datos fuera de las 4 de siempre, en el orden del
     * catálogo, y «Sin clasificación» (registros) al final. Lo que no esté en
     * el catálogo (SIN_DATO) se descarta, como antes.
     */
    private static function clasificacionesExtra(array $extra): array
    {
        $resultado = array_values(array_intersect(array_keys(CATALOGO_CLASIFICACION), $extra));
        if (in_array(self::SIN_CLASIFICACION, $extra, true)) {
            $resultado[] = self::SIN_CLASIFICACION;
        }

        return $resultado;
    }

    /** Etapa de vida × sexo, para la pirámide del gráfico. */
    public static function piramide(array $usuario, ?int $enfermedadId, array $desde, array $hasta, array $categorias = [], ?string $diagnostico = null): array
    {
        $cruce = self::cruzar($usuario, $enfermedadId, $desde, $hasta, 'etapa', 'sexo', $categorias, $diagnostico);
        $resultado = [];
        foreach (array_keys(self::ETAPAS) as $etapa) {
            $resultado[] = ['etapa' => self::ETAPAS[$etapa], 'M' => $cruce['celdas'][$etapa]['M'] ?? 0, 'F' => $cruce['celdas'][$etapa]['F'] ?? 0];
        }
        return $resultado;
    }
}
