<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\LibroXlsx;
use App\Models\DengueSinCasos;
use App\Models\DescargaNominal;
use App\Models\Establecimiento;
use App\Models\EstadisticaDengue;
use App\Models\NotificacionSemanal;
use App\Models\RedSalud;

/**
 * Estadística de dengue (2026-12-19). La pantalla y sus descargas son de
 * Estadística DIRSAPOL (rol ESTADISTICA) y del ADMIN: cifras nacionales del
 * dengue con lo que ya registran las IPRESS. El botón «sin casos de dengue»
 * es del REGISTRADOR (recuadro del Panel). Ver EstadisticaDengue.
 *
 * Desde el 2026-12-24 también la ven el REGISTRADOR (solo su IPRESS, para su
 * control interno) y el JEFE_RED (solo su red), con las mismas pantallas y
 * descargas: alcance() fija el filtro y no se puede cambiar. El reporte
 * diario de un registrador suma a los pacientes que su IPRESS hospitalizó
 * aunque la ficha sea de otra (referidos).
 */
class EstadisticaDengueController extends Controller
{
    private const ROLES = ['ADMIN', 'ESTADISTICA', 'REGISTRADOR', 'JEFE_RED'];

    private const REPORTE_NOMINAL = 'estadistica-dengue';
    private const REPORTE_DIARIO = 'dengue-diario';
    private const REPORTE_CONFIRMADOS = 'dengue-confirmados';

    public function index(): void
    {
        Auth::exigirRol(...self::ROLES);
        $filtros = $this->filtros($_GET);
        $datos = EstadisticaDengue::resumen($filtros['desde'], $filtros['hasta'], $filtros, $filtros['agrupar']);
        unset($datos['casos']);

        $this->vista('estadistica-dengue/index', $datos + [
            'tituloVista' => 'Estadística de dengue',
            'rutaActual'  => 'estadistica-dengue',
            'vistaAncha'  => true,
            'filtros'     => $filtros,
            'alcance'     => $this->alcance(),
            'redes'       => RedSalud::ordenadas(),
            'establecimientos' => NotificacionSemanal::establecimientos($filtros['red_id']),
            'descargas'   => Auth::tieneRol('ADMIN') ? DescargaNominal::recientes(self::REPORTE_NOMINAL) : [],
        ]);
    }

    /** Excel con las cifras: indicadores, por IPRESS, IPRESS × día, tendencia y febriles sin ficha. Sin datos de pacientes. */
    public function exportar(): void
    {
        Auth::exigirRol(...self::ROLES);
        $filtros = $this->filtros($_GET);
        $r = EstadisticaDengue::resumen($filtros['desde'], $filtros['hasta'], $filtros, $filtros['agrupar']);
        $i = $r['indicadores'];
        $tipos = EstadisticaDengue::TIPOS;

        $libro = (new LibroXlsx('Estadística de dengue', (string) (Auth::usuario()['nombre'] ?? '')))
            ->hoja('Resumen')
            ->titulo('ESTADÍSTICA DE DENGUE')
            ->datos($this->encabezado($filtros), 3)
            ->seccion('Indicadores del periodo')
            ->tabla(
                [['titulo' => 'Indicador', 'anchoMax' => 40], ['titulo' => 'Valor', 'tipo' => 'entero']],
                array_merge(
                    [['Casos (fichas, sin descartados)', $i['casos']], ['Personas', $i['personas']]],
                    array_map(fn($codigo, $nombre) => [$nombre . ' (' . $codigo . ')', $i['por_tipo'][$codigo]], array_keys($tipos), $tipos),
                    [['Probables', $i['probables']], ['Confirmados', $i['confirmados']], ['Descartados (aparte, no suman)', $i['descartados']],
                     ['Hospitalizados', $i['hospitalizados']], ['Referidos', $i['referidos']], ['Fallecidos', $i['fallecidos']],
                     ['IPRESS con casos', $i['ipress_con_casos']]]
                )
            )
            ->nota('Letalidad: ' . ($i['letalidad'] === null ? '—' : number_format($i['letalidad'] * 100, 2, ',', ' ') . ' %')
                . '. Casos = fichas de dengue (A97.0, A97.1, A97.2) no anuladas, por fecha de notificación; personas = pacientes distintos.');

        $columnasIpress = [['titulo' => 'Macrorregión / red', 'anchoMax' => 24], ['titulo' => 'Establecimiento', 'anchoMax' => 40],
            ['titulo' => 'Casos', 'tipo' => 'entero'], ['titulo' => 'Personas', 'tipo' => 'entero']];
        foreach ($tipos as $codigo => $nombre) {
            $columnasIpress[] = ['titulo' => $codigo, 'grupo' => 'Tipo', 'tipo' => 'entero'];
        }
        foreach (['Probables', 'Confirmados', 'Descartados', 'Hospitalizados', 'Referidos', 'Fallecidos'] as $titulo) {
            $columnasIpress[] = ['titulo' => $titulo, 'tipo' => 'entero'];
        }
        $columnasIpress[] = ['titulo' => 'Última ficha de dengue', 'tipo' => 'fecha'];
        $filasIpress = array_map(fn($f) => array_merge(
            [$f['red_nombre'] ?? '', nombreEnOracion($f['nombre']), $f['casos'], $f['personas']],
            array_values($f['por_tipo']),
            [$f['probables'], $f['confirmados'], $f['descartados'], $f['hospitalizados'], $f['referidos'], $f['fallecidos'], $f['ultima']]
        ), $r['porIpress']);
        $libro->hoja('Por IPRESS')->titulo('CASOS DE DENGUE POR IPRESS')->datos($this->encabezado($filtros), 3)
            ->tabla($columnasIpress, $filasIpress, ['congelar' => true, 'filtro' => true, 'vacio' => 'Sin fichas de dengue en el periodo']);

        $g = $r['grilla'];
        $nombresDia = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
        $columnasDia = [['titulo' => 'Macrorregión / red', 'anchoMax' => 24], ['titulo' => 'Establecimiento', 'anchoMax' => 40]];
        foreach ($g['dias'] as $d) {
            $columnasDia[] = ['titulo' => $nombresDia[(int) date('w', strtotime($d))] . ' ' . date('d/m', strtotime($d)), 'grupo' => 'Día', 'tipo' => 'centro', 'ancho' => 12];
        }
        $columnasDia[] = ['titulo' => 'Días con casos', 'tipo' => 'entero'];
        $columnasDia[] = ['titulo' => 'Días sin casos', 'tipo' => 'entero'];
        $columnasDia[] = ['titulo' => 'Días sin atención', 'tipo' => 'entero'];
        $columnasDia[] = ['titulo' => 'Días sin reporte', 'tipo' => 'entero'];
        $filasDia = [];
        foreach ($g['filas'] as $fila) {
            $celdas = array_map(fn($c) => match ($c['estado']) {
                'CON'   => (string) $c['n'],
                'SIN'   => 'Sin casos' . ($c['tardia'] ? ' (tarde)' : ''),
                'ATN'   => 'Sin atención',
                'NR'    => 'Sin reporte',
                default => '',
            }, array_values($fila['celdas']));
            $filasDia[] = array_merge([$fila['red_nombre'] ?? '', nombreEnOracion($fila['nombre'])], $celdas, array_values($fila['resumen']));
        }
        $libro->hoja('IPRESS por día')->titulo('REPORTE DIARIO DE DENGUE POR IPRESS')->datos($this->encabezado($filtros), 3)
            ->nota('Número = fichas de dengue registradas ese día (cualquier clasificación). «Sin casos» = la IPRESS marcó que no tuvo casos. «Sin atención» = domingo o feriado nacional de una IPRESS de nivel I, o día que ella avisó sin atención en el registro de febriles.'
                . ($g['recortada'] ? ' Se muestran los últimos ' . EstadisticaDengue::DIAS_GRILLA . ' días del periodo.' : ''))
            ->tabla($columnasDia, $filasDia, ['congelar' => true, 'filtro' => true, 'vacio' => 'Sin establecimientos con este filtro']);

        $columnasTend = [['titulo' => $r['tendencia']['agrupar'] === 'dia' ? 'Día' : 'Semana epidemiológica', 'tipo' => 'centro']];
        foreach ($tipos as $codigo => $nombre) {
            $columnasTend[] = ['titulo' => $nombre . ' (' . $codigo . ')', 'tipo' => 'entero'];
        }
        $columnasTend[] = ['titulo' => 'Total', 'tipo' => 'entero'];
        $libro->hoja('Tendencia')->titulo('TENDENCIA DE CASOS DE DENGUE')->datos($this->encabezado($filtros), 3)
            ->tabla($columnasTend, array_map(fn($p) => array_merge([$p['etiqueta']], array_values($p['por_tipo']), [$p['total']]), $r['tendencia']['puntos']));

        $libro->hoja('Febriles sin ficha')->titulo('FEBRILES CON DIAGNÓSTICO DE DENGUE SIN FICHA')->datos($this->encabezado($filtros), 3)
            ->nota('Registros de febriles con diagnóstico A97.0, A97.1 o A97.2 que aún no pasaron a ficha MINSA. No suman en los casos.')
            ->tabla([['titulo' => 'Macrorregión / red', 'anchoMax' => 24], ['titulo' => 'Establecimiento', 'anchoMax' => 40], ['titulo' => 'Febriles sin ficha', 'tipo' => 'entero']],
                array_map(fn($f) => [$f['red_nombre'] ?? '', nombreEnOracion($f['nombre']), $f['n']], $r['febrilesSinFicha']),
                ['vacio' => 'Ninguno: todos los febriles con dengue tienen su ficha']);

        $libro->descargar('estadistica_dengue_' . $filtros['desde'] . '_' . $filtros['hasta']);
        exit;
    }

    /** Base nominal: una fila por ficha de dengue, con los datos del paciente. Queda registrado quién la descarga. */
    public function exportarCasos(): void
    {
        Auth::exigirRol(...self::ROLES);
        $filtros = $this->filtros($_GET);
        $filas = EstadisticaDengue::nominal($filtros['desde'], $filtros['hasta'], $filtros);

        $si = fn(bool $v): string => $v ? 'SI' : 'NO';
        $columnas = [
            ['titulo' => 'Código'], ['titulo' => 'Fecha de notificación', 'tipo' => 'fecha'], ['titulo' => 'Año', 'tipo' => 'centro'], ['titulo' => 'SE', 'tipo' => 'centro'],
            ['titulo' => 'Macrorregión / red', 'anchoMax' => 24], ['titulo' => 'Establecimiento', 'anchoMax' => 40],
            ['titulo' => 'Apellidos y nombres', 'grupo' => 'Paciente', 'anchoMax' => 38], ['titulo' => 'DNI', 'grupo' => 'Paciente'], ['titulo' => 'CIP', 'grupo' => 'Paciente'],
            ['titulo' => 'Sexo', 'grupo' => 'Paciente'], ['titulo' => 'Edad', 'grupo' => 'Paciente', 'tipo' => 'centro'], ['titulo' => 'Condición', 'grupo' => 'Paciente'],
            ['titulo' => 'Grado', 'grupo' => 'Paciente'], ['titulo' => 'Unidad', 'grupo' => 'Paciente', 'anchoMax' => 30],
            ['titulo' => 'Inicio de síntomas', 'tipo' => 'fecha'], ['titulo' => 'CIE-10', 'tipo' => 'centro'], ['titulo' => 'Tipo de dengue', 'anchoMax' => 26], ['titulo' => 'Clasificación'], ['titulo' => 'Autóctono / importado'],
            ['titulo' => 'Vacunado', 'grupo' => 'Vacuna contra el dengue', 'tipo' => 'centro'], ['titulo' => 'Dosis', 'grupo' => 'Vacuna contra el dengue', 'tipo' => 'centro'],
            ['titulo' => 'Año', 'grupo' => 'Vacuna contra el dengue', 'tipo' => 'centro'],
            ['titulo' => 'Hospitalizado', 'grupo' => 'Evolución', 'tipo' => 'centro'], ['titulo' => 'Fecha de hospitalización', 'grupo' => 'Evolución', 'tipo' => 'fecha'],
            ['titulo' => 'Referido', 'grupo' => 'Evolución', 'tipo' => 'centro'], ['titulo' => 'Fecha de referencia', 'grupo' => 'Evolución', 'tipo' => 'fecha'],
            ['titulo' => 'Hospital / C.S. de destino', 'grupo' => 'Evolución', 'anchoMax' => 30],
            ['titulo' => 'Fallecido', 'grupo' => 'Evolución', 'tipo' => 'centro'], ['titulo' => 'Fecha de defunción', 'grupo' => 'Evolución', 'tipo' => 'fecha'],
        ];
        $datos = array_map(fn($f) => [
            $f['codigo'], $f['notificacion'], $f['anio'], $f['semana'], $f['red'], nombreEnOracion($f['establecimiento']),
            $f['nombre'], $f['dni'], $f['cip'], $f['sexo_texto'], $f['edad'], $f['condicion_texto'], $f['grado'], $f['unidad'],
            $f['inicio_sintomas'] ?: null, $f['cie10'], $f['tipo'], $f['clasificacion_txt'], $f['autoctono'],
            $f['vacuna'], $f['vacuna_dosis'], $f['vacuna_anio'],
            $si($f['es_hospitalizado']), $f['fecha_hosp'] ?: null, $si($f['es_referido']), $f['fecha_referencia'] ?: null, $f['destino'],
            $si($f['es_fallecido']), $f['fecha_defuncion'] ?: null,
        ], $filas);

        DescargaNominal::registrar((int) Auth::usuario()['id'], self::REPORTE_NOMINAL, implode(' · ', array_map(
            fn($k, $v) => $k . ': ' . $v, array_keys($this->encabezado($filtros)), $this->encabezado($filtros)
        )), count($filas));

        (new LibroXlsx('Base nominal de dengue', (string) (Auth::usuario()['nombre'] ?? '')))
            ->titulo('BASE NOMINAL DE CASOS DE DENGUE')
            ->datos($this->encabezado($filtros), 3)
            ->nota('Contiene datos personales y de salud (Ley 29733): uso exclusivo de la función estadística, no compartir. Incluye los descartados (columna Clasificación).')
            ->tabla($columnas, $datos, ['congelar' => true, 'filtro' => true, 'vacio' => 'Sin fichas de dengue en el periodo'])
            ->descargar('base_dengue_' . $filtros['desde'] . '_' . $filtros['hasta']);
        exit;
    }

    /**
     * Reporte diario de dengue para la Comandancia General (2026-12-23):
     * hospitalizados, en tratamiento ambulatorio y fallecidos a una fecha de
     * corte, con nombres. ?imprimir=1 es la versión para imprimir o guardar en
     * PDF: queda registrada como descarga. Ver EstadisticaDengue::diario().
     */
    public function diario(): void
    {
        Auth::exigirRol(...self::ROLES);
        $filtros = $this->filtrosDiario($_GET);
        $imprimir = ($_GET['imprimir'] ?? '') === '1';
        $listas = EstadisticaDengue::diario($filtros['corte'], $filtros);
        if ($imprimir) {
            DescargaNominal::registrar((int) Auth::usuario()['id'], self::REPORTE_DIARIO, 'PDF · ' . $this->detalleDiario($filtros), array_sum(array_map('count', $listas)));
        }

        $this->vista('estadistica-dengue/diario', [
            'tituloVista' => 'Reporte diario de dengue',
            'rutaActual'  => 'estadistica-dengue',
            'vistaAncha'  => true,
            'filtros'     => $filtros,
            'alcance'     => $this->alcance(),
            'listas'      => $listas,
            'imprimir'    => $imprimir,
            'encabezado'  => $this->encabezadoDiario($filtros),
            'redes'       => RedSalud::ordenadas(),
            'descargas'   => Auth::tieneRol('ADMIN') ? DescargaNominal::recientes(self::REPORTE_DIARIO, 10) : [],
        ]);
    }

    /** Excel del reporte diario: resumen y una hoja por bloque. Queda registrado. */
    public function exportarDiario(): void
    {
        Auth::exigirRol(...self::ROLES);
        $filtros = $this->filtrosDiario($_GET);
        $listas = EstadisticaDengue::diario($filtros['corte'], $filtros);
        DescargaNominal::registrar((int) Auth::usuario()['id'], self::REPORTE_DIARIO, 'Excel · ' . $this->detalleDiario($filtros), array_sum(array_map('count', $listas)));

        $encabezado = $this->encabezadoDiario($filtros);
        $libro = (new LibroXlsx('Reporte diario de dengue', (string) (Auth::usuario()['nombre'] ?? '')))
            ->hoja('Resumen')
            ->titulo('REPORTE DIARIO DE DENGUE: HOSPITALIZADOS Y TRATAMIENTO AMBULATORIO')
            ->datos($encabezado, 3)
            ->nota(self::NOTA_DIARIO)
            ->tabla(
                [['titulo' => 'Situación', 'anchoMax' => 40], ['titulo' => 'Personas', 'tipo' => 'entero']],
                [['Hospitalizados', count($listas['hospitalizados'])], ['En tratamiento ambulatorio', count($listas['ambulatorios'])],
                 ['  de ellos, sin dato de tratamiento (completar la ficha)', count(array_filter($listas['ambulatorios'], fn($f) => $f['sin_dato']))],
                 ['Fallecidos en ' . substr($filtros['corte'], 0, 4) . ' (aparte)', count($listas['fallecidos'])]]
            )
            ->seccion('Por macrorregión / red')
            ->tabla(
                [['titulo' => 'Macrorregión / red', 'anchoMax' => 30], ['titulo' => 'Hospitalizados', 'tipo' => 'entero'], ['titulo' => 'Ambulatorios', 'tipo' => 'entero'], ['titulo' => 'Fallecidos', 'tipo' => 'entero']],
                array_map(fn($r) => [$r['red'], $r['hospitalizados'], $r['ambulatorios'], $r['fallecidos']], self::porRed($listas)),
                ['vacio' => 'Sin casos a la fecha de corte']
            );

        $comunes = [
            ['titulo' => 'N.°', 'tipo' => 'entero'], ['titulo' => 'Macrorregión / red', 'anchoMax' => 24], ['titulo' => 'Establecimiento', 'anchoMax' => 36],
            ['titulo' => 'Apellidos y nombres', 'grupo' => 'Paciente', 'anchoMax' => 38], ['titulo' => 'DNI', 'grupo' => 'Paciente'], ['titulo' => 'CIP', 'grupo' => 'Paciente'],
            ['titulo' => 'Grado', 'grupo' => 'Paciente'], ['titulo' => 'Condición', 'grupo' => 'Paciente', 'anchoMax' => 24], ['titulo' => 'Edad', 'grupo' => 'Paciente', 'tipo' => 'centro'],
            ['titulo' => 'Sexo', 'grupo' => 'Paciente'], ['titulo' => 'Unidad', 'grupo' => 'Paciente', 'anchoMax' => 30],
            ['titulo' => 'CIE-10', 'tipo' => 'centro'], ['titulo' => 'Tipo de dengue', 'anchoMax' => 26], ['titulo' => 'Clasificación'],
            ['titulo' => 'Inicio de síntomas', 'tipo' => 'fecha'], ['titulo' => 'Notificación', 'tipo' => 'fecha'],
        ];
        $comun = fn(array $f, int $i): array => [
            $i + 1, $f['red'], nombreEnOracion($f['establecimiento']), $f['nombre'], $f['dni'], $f['cip'], $f['grado'], self::condicionDiario($f),
            $f['edad'], $f['sexo_texto'], $f['unidad'], $f['cie10'], $f['tipo'], $f['clasificacion_txt'], $f['inicio_sintomas'] ?: null, $f['notificacion'] ?: null,
        ];
        $libro->hoja('Hospitalizados')->titulo('HOSPITALIZADOS POR DENGUE')->datos($encabezado, 3)
            ->tabla(array_merge($comunes, [
                ['titulo' => 'Fecha de hospitalización', 'grupo' => 'Hospitalización', 'tipo' => 'fecha'], ['titulo' => 'Días', 'grupo' => 'Hospitalización', 'tipo' => 'entero'],
                ['titulo' => 'Lugar', 'grupo' => 'Hospitalización', 'anchoMax' => 30], ['titulo' => 'Servicio', 'grupo' => 'Hospitalización', 'anchoMax' => 24],
                ['titulo' => 'Cama', 'grupo' => 'Hospitalización'], ['titulo' => 'UCI', 'grupo' => 'Hospitalización', 'tipo' => 'centro'],
                ['titulo' => 'Ingreso a UCI', 'grupo' => 'Hospitalización', 'tipo' => 'fecha'], ['titulo' => 'Situación', 'grupo' => 'Hospitalización'],
                ['titulo' => 'Fecha de alta', 'grupo' => 'Hospitalización', 'anchoMax' => 30],
            ]), array_map(fn($f, $i) => array_merge($comun($f, $i), [
                $f['fecha_hosp'] ?: null, $f['dias'], $f['lugar'], $f['servicio'], $f['cama'], $f['uci'] ? 'SI' : 'NO', $f['fecha_uci'] ?: null, $f['situacion_txt'], $f['alta_txt'],
            ]), $listas['hospitalizados'], array_keys($listas['hospitalizados'])), ['congelar' => true, 'filtro' => true, 'vacio' => 'Ningún hospitalizado a la fecha de corte']);
        $libro->hoja('Ambulatorios')->titulo('EN TRATAMIENTO AMBULATORIO POR DENGUE')->datos($encabezado, 3)
            ->tabla(array_merge($comunes, [['titulo' => 'Días desde el inicio de síntomas', 'tipo' => 'entero'], ['titulo' => 'Fecha de alta del tratamiento', 'anchoMax' => 40]]),
                array_map(fn($f, $i) => array_merge($comun($f, $i), [$f['dias'], $f['alta_txt']]), $listas['ambulatorios'], array_keys($listas['ambulatorios'])),
                ['congelar' => true, 'filtro' => true, 'vacio' => 'Ninguno en tratamiento ambulatorio a la fecha de corte']);
        $libro->hoja('Fallecidos')->titulo('FALLECIDOS POR DENGUE EN ' . substr($filtros['corte'], 0, 4))->datos($encabezado, 3)
            ->tabla(array_merge($comunes, [['titulo' => 'Fecha de defunción', 'tipo' => 'fecha'], ['titulo' => 'Relacionado a la arbovirosis', 'tipo' => 'centro'], ['titulo' => 'Lugar', 'anchoMax' => 30]]),
                array_map(fn($f, $i) => array_merge($comun($f, $i), [$f['fecha_defuncion'] ?: null, $f['fallecido_relacionado'], $f['lugar']]), $listas['fallecidos'], array_keys($listas['fallecidos'])),
                ['congelar' => true, 'filtro' => true, 'vacio' => 'Ningún fallecido en el año']);

        $libro->descargar('dengue_diario_' . $filtros['corte']);
        exit;
    }

    public const NOTA_DIARIO = 'Efectivos y derechohabientes con dengue (A97.0, A97.1, A97.2) de todas las IPRESS; sin particulares ni descartados. '
        . 'Hospitalizados: con ingreso y sin alta a la fecha de corte (los referidos siguen en la lista). '
        . 'Ambulatorios: la IPRESS marcó tratamiento ambulatorio y no registró su alta; también, como «sin dato», los no hospitalizados '
        . 'con inicio de síntomas en los últimos ' . EstadisticaDengue::DIAS_SIN_DATO . ' días cuya ficha no responde la pregunta. '
        . 'Datos personales y de salud (Ley 29733): uso exclusivo del reporte a la Comandancia General PNP.';

    /** «TITULAR · ACTIVIDAD», «FAMILIAR», «ALUMNO», «CADETE»… */
    public static function condicionDiario(array $f): string
    {
        $situacion = (string) ($f['situacion_pnp'] ?? '');

        return $f['condicion_texto'] . ($situacion !== '' && $situacion !== 'NO APLICA' ? ' · ' . $situacion : '');
    }

    /** Totales por macrorregión / red de los tres bloques. */
    public static function porRed(array $listas): array
    {
        $redes = [];
        foreach (['hospitalizados', 'ambulatorios', 'fallecidos'] as $bloque) {
            foreach ($listas[$bloque] as $f) {
                $red = $f['red'] !== '' ? $f['red'] : 'Sin macrorregión / red';
                $redes[$red] ??= ['red' => $red, 'hospitalizados' => 0, 'ambulatorios' => 0, 'fallecidos' => 0];
                $redes[$red][$bloque]++;
            }
        }
        ksort($redes);

        return array_values($redes);
    }

    /**
     * Seguimiento de pacientes con dengue (2026-12-23): una fila por persona
     * con su situación de hoy y su línea de tiempo. Ver
     * EstadisticaDengue::seguimiento().
     */
    public function seguimiento(): void
    {
        Auth::exigirRol(...self::ROLES);
        $hoy = date('Y-m-d');
        $texto = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
        $hasta = min(fechaIsoValida($texto('hasta')) ?? $hoy, $hoy);
        $desde = fechaIsoValida($texto('desde'))
            ?? (new \DateTimeImmutable($hasta))->modify('-' . EstadisticaDengue::DIAS_SEGUIMIENTO . ' days')->format('Y-m-d');
        $filtros = $this->conAlcance([
            'desde'              => min($desde, $hasta),
            'hasta'              => $hasta,
            'red_id'             => ctype_digit($texto('red')) ? (int) $texto('red') : null,
            'establecimiento_id' => null,
            'q'                  => mb_substr($texto('q'), 0, 80),
            'estado'             => isset(EstadisticaDengue::ESTADOS_SEGUIMIENTO[$texto('estado')]) ? $texto('estado') : '',
            'clasificacion'      => in_array($texto('clasificacion'), ['PROBABLE', 'CONFIRMADO', 'DESCARTADO', 'TODAS'], true) ? $texto('clasificacion') : '',
            'varias'             => $texto('varias') === '1',
        ]);

        $this->vista('estadistica-dengue/seguimiento', [
            'tituloVista' => 'Seguimiento de pacientes con dengue',
            'rutaActual'  => 'estadistica-dengue',
            'vistaAncha'  => true,
            'filtros'     => $filtros,
            'alcance'     => $this->alcance(),
            'pacientes'   => EstadisticaDengue::seguimiento($filtros),
            'redes'       => RedSalud::ordenadas(),
        ]);
    }

    /**
     * Confirmados recientes (2026-12-24): fichas de dengue confirmadas en un
     * rango de fechas de confirmación, la más reciente primero. Ver
     * EstadisticaDengue::confirmados().
     */
    public function confirmados(): void
    {
        Auth::exigirRol(...self::ROLES);
        $filtros = $this->filtrosConfirmados();

        $this->vista('estadistica-dengue/confirmados', [
            'tituloVista' => 'Confirmados recientes de dengue',
            'rutaActual'  => 'estadistica-dengue',
            'vistaAncha'  => true,
            'filtros'     => $filtros,
            'alcance'     => $this->alcance(),
            'filas'       => EstadisticaDengue::confirmados($filtros),
            'redes'       => RedSalud::ordenadas(),
            'descargas'   => Auth::tieneRol('ADMIN') ? DescargaNominal::recientes(self::REPORTE_CONFIRMADOS, 10) : [],
        ]);
    }

    /** Los confirmados recientes en Excel, con nombres: la descarga queda registrada. */
    public function exportarConfirmados(): void
    {
        Auth::exigirRol(...self::ROLES);
        $filtros = $this->filtrosConfirmados();
        $filas = EstadisticaDengue::confirmados($filtros);
        $establecimiento = !empty($filtros['establecimiento_id']) ? Establecimiento::buscar($filtros['establecimiento_id']) : null;
        $redId = $filtros['red_id'] ?: ($establecimiento['red_id'] ?? null);
        $red = $redId ? RedSalud::buscar((int) $redId) : null;
        $encabezado = [
            'Confirmados del' => fechaIsoADmy($filtros['desde']) . ' al ' . fechaIsoADmy($filtros['hasta']),
            'Macrorregión / red' => $red['nombre'] ?? 'Todas',
        ];
        if ($establecimiento) {
            $encabezado['Establecimiento'] = nombreEnOracion($establecimiento['nombre']);
        }
        if ($filtros['q'] !== '') {
            $encabezado['Búsqueda'] = $filtros['q'];
        }
        DescargaNominal::registrar((int) Auth::usuario()['id'], self::REPORTE_CONFIRMADOS, implode(' · ', array_map(
            fn($k, $v) => $k . ': ' . $v, array_keys($encabezado), $encabezado
        )), count($filas));

        $columnas = [
            ['titulo' => 'Fecha de confirmación', 'tipo' => 'fecha'], ['titulo' => 'Hora', 'tipo' => 'centro'],
            ['titulo' => 'Cómo se confirmó', 'anchoMax' => 28], ['titulo' => 'Usuario', 'anchoMax' => 30],
            ['titulo' => 'Código'], ['titulo' => 'Apellidos y nombres', 'grupo' => 'Paciente', 'anchoMax' => 38],
            ['titulo' => 'DNI', 'grupo' => 'Paciente'], ['titulo' => 'CIP', 'grupo' => 'Paciente'],
            ['titulo' => 'Edad', 'grupo' => 'Paciente', 'tipo' => 'centro'], ['titulo' => 'Condición', 'grupo' => 'Paciente', 'anchoMax' => 30],
            ['titulo' => 'Grado', 'grupo' => 'Paciente'],
            ['titulo' => 'Macrorregión / red', 'anchoMax' => 24], ['titulo' => 'Establecimiento que notificó', 'anchoMax' => 40],
            ['titulo' => 'Tipo de dengue', 'anchoMax' => 26], ['titulo' => 'CIE-10', 'tipo' => 'centro'], ['titulo' => 'Autóctono / importado'],
            ['titulo' => 'Inicio de síntomas', 'tipo' => 'fecha'], ['titulo' => 'Fecha de notificación', 'tipo' => 'fecha'],
            ['titulo' => 'Situación hoy', 'anchoMax' => 28],
        ];
        $datos = array_map(fn($f) => [
            substr($f['fecha_confirmacion'], 0, 10), substr($f['fecha_confirmacion'], 11, 5), $f['origen_confirmacion'], $f['confirmado_por'],
            $f['codigo'], $f['nombre'], $f['dni'], $f['cip'], $f['edad'], self::condicionDiario($f), $f['grado'],
            $f['red'], nombreEnOracion($f['establecimiento']), $f['tipo'], $f['cie10'], $f['autoctono'],
            $f['inicio_sintomas'] ?: null, $f['notificacion'] ?: null, $f['situacion_txt'],
        ], $filas);

        (new LibroXlsx('Confirmados recientes de dengue', (string) (Auth::usuario()['nombre'] ?? '')))
            ->titulo('CONFIRMADOS RECIENTES DE DENGUE')
            ->datos($encabezado, 3)
            ->nota('Fecha de confirmación: la del último cambio de la ficha a «Confirmado» o, si se registró ya confirmada, la de su registro. Solo fichas que hoy siguen confirmadas.')
            ->nota('Contiene datos personales y de salud (Ley 29733): uso exclusivo de la función estadística, no compartir.')
            ->tabla($columnas, $datos, ['congelar' => true, 'filtro' => true, 'vacio' => 'Sin confirmados en el periodo'])
            ->descargar('dengue_confirmados_' . $filtros['desde'] . '_' . $filtros['hasta']);
        exit;
    }

    /** Filtros de los confirmados recientes: desde y hasta (fecha de confirmación), red y búsqueda. */
    private function filtrosConfirmados(): array
    {
        $hoy = date('Y-m-d');
        $texto = fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
        $hasta = min(fechaIsoValida($texto('hasta')) ?? $hoy, $hoy);
        $desde = fechaIsoValida($texto('desde'))
            ?? (new \DateTimeImmutable($hasta))->modify('-' . (EstadisticaDengue::DIAS_CONFIRMADOS - 1) . ' days')->format('Y-m-d');
        $desde = min($desde, $hasta);
        // Un rango de más de un año no se pide en la práctica y haría lenta la página.
        $desde = max($desde, (new \DateTimeImmutable($hasta))->modify('-1 year')->format('Y-m-d'));

        return $this->conAlcance([
            'desde'  => $desde,
            'hasta'  => $hasta,
            'red_id' => ctype_digit($texto('red')) ? (int) $texto('red') : null,
            'establecimiento_id' => null,
            'q'      => mb_substr($texto('q'), 0, 80),
        ]);
    }

    private function filtrosDiario(array $get): array
    {
        $hoy = date('Y-m-d');
        $corte = fechaIsoValida(is_string($get['corte'] ?? null) ? $get['corte'] : '') ?? $hoy;
        $redId = is_string($get['red'] ?? null) && ctype_digit($get['red']) ? (int) $get['red'] : null;

        $filtros = $this->conAlcance(['corte' => min($corte, $hoy), 'red_id' => $redId, 'establecimiento_id' => null]);
        // La IPRESS también ve a quienes hospitalizó aunque la ficha sea de otra.
        $filtros['recibidos'] = $this->alcance()['fijo'] === 'IPRESS';

        return $filtros;
    }

    private function encabezadoDiario(array $filtros): array
    {
        $red = $filtros['red_id'] ? RedSalud::buscar($filtros['red_id']) : null;
        $establecimiento = !empty($filtros['establecimiento_id']) ? Establecimiento::buscar($filtros['establecimiento_id']) : null;
        $encabezado = [
            'Fecha de corte' => fechaIsoADmy($filtros['corte']),
            'Macrorregión / red' => $red['nombre'] ?? ($establecimiento ? (string) (RedSalud::buscar((int) $establecimiento['red_id'])['nombre'] ?? '—') : 'Todas'),
        ];
        if ($establecimiento) {
            $encabezado['Establecimiento'] = nombreEnOracion($establecimiento['nombre']);
        }

        return $encabezado + ['Generado' => date('d/m/Y H:i')];
    }

    private function detalleDiario(array $filtros): string
    {
        $e = $this->encabezadoDiario($filtros);

        return 'Corte: ' . $e['Fecha de corte'] . ' · Macrorregión / red: ' . $e['Macrorregión / red']
            . (isset($e['Establecimiento']) ? ' · Establecimiento: ' . $e['Establecimiento'] : '');
    }

    /**
     * Lo que puede ver el usuario (2026-12-24): el registrador, solo su
     * IPRESS; el jefe de red, solo su red; ADMIN y Estadística, todo.
     *
     * @return array{fijo: ?string, red_id: ?int, establecimiento_id: ?int, texto: string}
     */
    private function alcance(): array
    {
        $usuario = Auth::usuario();
        if (Auth::tieneRol('REGISTRADOR') || Auth::tieneRol('JEFE_RED')) {
            $esIpress = Auth::tieneRol('REGISTRADOR');
            $id = (int) ($esIpress ? $usuario['establecimiento_id'] : $usuario['red_id']);
            $fila = $id > 0 ? ($esIpress ? Establecimiento::buscar($id) : RedSalud::buscar($id)) : null;
            if (!$fila) {
                // Sin establecimiento o red asignados no hay nada que mostrarle.
                Flash::set('Su usuario no tiene ' . ($esIpress ? 'establecimiento' : 'red') . ' asignado: pida al administrador que lo complete.');
                header('Location: /');
                exit;
            }

            return [
                'fijo'               => $esIpress ? 'IPRESS' : 'RED',
                'red_id'             => $esIpress ? null : $id,
                'establecimiento_id' => $esIpress ? $id : null,
                'texto'              => $esIpress ? nombreEnOracion($fila['nombre']) : (string) $fila['nombre'],
            ];
        }

        return ['fijo' => null, 'red_id' => null, 'establecimiento_id' => null, 'texto' => ''];
    }

    /** Fija en los filtros la IPRESS o la red del usuario (alcance()). */
    private function conAlcance(array $filtros): array
    {
        $alcance = $this->alcance();
        if ($alcance['fijo'] === 'IPRESS') {
            $filtros['red_id'] = null;
            $filtros['establecimiento_id'] = $alcance['establecimiento_id'];
        } elseif ($alcance['fijo'] === 'RED') {
            $filtros['red_id'] = $alcance['red_id'];
            if (!empty($filtros['establecimiento_id'])) {
                $establecimiento = Establecimiento::buscar((int) $filtros['establecimiento_id']);
                if (!$establecimiento || (int) $establecimiento['red_id'] !== $alcance['red_id']) {
                    $filtros['establecimiento_id'] = null;
                }
            }
        }

        return $filtros;
    }

    /** «Sin casos de dengue» (POST, recuadro del Panel): un día en plazo, con atención y sin fichas de dengue. */
    public function notificarSinCasos(): void
    {
        Auth::exigirRol('REGISTRADOR');
        $fecha = $this->leerDia();
        $usuario = Auth::usuario();
        $establecimientoId = (int) $usuario['establecimiento_id'];
        $marca = DengueSinCasos::buscar($establecimientoId, $fecha);

        if (EstadisticaDengue::fichasDelDia($establecimientoId, $fecha) > 0) {
            Flash::set('Ese día ya tiene fichas de dengue registradas: no puede marcarse sin casos.');
        } elseif ($marca && $marca['anulada_en'] === null) {
            Flash::set('Ese día ya estaba marcado sin casos de dengue.');
        } elseif ($motivo = DengueSinCasos::diasDelRecuadro($establecimientoId)[$fecha]) {
            Flash::set('El ' . fechaIsoADmy($fecha) . ' figura sin atención (' . $motivo . '): no hace falta marcarlo.');
        } else {
            DengueSinCasos::registrar($establecimientoId, $fecha, (int) $usuario['id']);
            Flash::set('Día ' . fechaIsoADmy($fecha) . ' marcado sin casos de dengue.');
        }
        header('Location: /');
        exit;
    }

    /** Deshace la marca «sin casos de dengue» del día (POST). */
    public function anularSinCasos(): void
    {
        Auth::exigirRol('REGISTRADOR');
        $fecha = $this->leerDia();
        $usuario = Auth::usuario();
        $marca = DengueSinCasos::buscar((int) $usuario['establecimiento_id'], $fecha);
        if (!$marca || $marca['anulada_en'] !== null) {
            Flash::set('Ese día no estaba marcado sin casos de dengue.');
        } else {
            DengueSinCasos::anular((int) $marca['id'], (int) $usuario['id']);
            Flash::set('Se deshizo la marca «sin casos de dengue» del ' . fechaIsoADmy($fecha) . '.');
        }
        header('Location: /');
        exit;
    }

    /** Fecha del POST, validada: CSRF y dentro del plazo (DengueSinCasos::diasDelRecuadro()). */
    private function leerDia(): string
    {
        $fecha = is_string($_POST['fecha'] ?? null) ? $_POST['fecha'] : '';
        if (!Csrf::valido($_POST['csrf_token'] ?? null)) {
            Flash::set('La sesión del formulario expiró. Vuelve a intentarlo.');
        } elseif (!array_key_exists($fecha, DengueSinCasos::diasDelRecuadro((int) Auth::usuario()['establecimiento_id']))) {
            Flash::set('Ese día ya está fuera de plazo: solo se puede marcar hoy o el último día con atención.');
        } else {
            return $fecha;
        }
        header('Location: /');
        exit;
    }

    /**
     * Filtros de ?desde=&hasta=&red=&establecimiento=&agrupar=. Por defecto,
     * los últimos 7 días; ?rapido=hoy|7|30|mes|anio fija el rango.
     *
     * @return array{desde: string, hasta: string, red_id: ?int, establecimiento_id: ?int, agrupar: string, rapido: string}
     */
    private function filtros(array $get): array
    {
        $texto = fn(string $clave): string => is_string($get[$clave] ?? null) ? trim($get[$clave]) : '';
        $hoy = date('Y-m-d');
        $rapido = $texto('rapido');
        $desde = fechaIsoValida($texto('desde'));
        $hasta = fechaIsoValida($texto('hasta'));
        if ($rapido !== '' || !$desde || !$hasta) {
            $rapido = in_array($rapido, ['hoy', '7', '30', 'mes', 'anio'], true) ? $rapido : '7';
            $hasta = $hoy;
            $desde = match ($rapido) {
                'hoy'  => $hoy,
                '30'   => date('Y-m-d', strtotime('-29 days')),
                'mes'  => date('Y-m-01'),
                'anio' => date('Y-01-01'),
                default => date('Y-m-d', strtotime('-6 days')),
            };
        }
        $hasta = min($hasta, $hoy);
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        // Un rango de más de 2 años no se pide en la práctica y haría lenta la página.
        $desde = max($desde, (new \DateTimeImmutable($hasta))->modify('-2 years')->format('Y-m-d'));

        $redId = ctype_digit($texto('red')) ? (int) $texto('red') : null;
        $establecimientoId = ctype_digit($texto('establecimiento')) ? (int) $texto('establecimiento') : null;
        if ($establecimientoId) {
            $establecimiento = Establecimiento::buscar($establecimientoId);
            if (!$establecimiento || ($redId && (int) $establecimiento['red_id'] !== $redId)) {
                $establecimientoId = null;
            }
        }

        return $this->conAlcance([
            'desde'  => $desde,
            'hasta'  => $hasta,
            'red_id' => $redId,
            'establecimiento_id' => $establecimientoId,
            'agrupar' => in_array($texto('agrupar'), ['dia', 'se'], true) ? $texto('agrupar') : '',
            'rapido' => $rapido,
        ]);
    }

    /** "Periodo", "Macrorregión / red" y "Establecimiento" para los encabezados de los Excel. */
    private function encabezado(array $filtros): array
    {
        $establecimiento = $filtros['establecimiento_id'] ? Establecimiento::buscar($filtros['establecimiento_id']) : null;
        // Con la IPRESS fija (registrador), la red es la de su establecimiento.
        $redId = $filtros['red_id'] ?: ($establecimiento['red_id'] ?? null);
        $red = $redId ? RedSalud::buscar((int) $redId) : null;

        return [
            'Periodo (fecha de notificación)' => fechaIsoADmy($filtros['desde']) . ' al ' . fechaIsoADmy($filtros['hasta']),
            'Macrorregión / red' => $red['nombre'] ?? 'Todas',
            'Establecimiento' => $establecimiento ? nombreEnOracion($establecimiento['nombre']) : 'Todos',
        ];
    }
}
