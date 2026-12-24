<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\LibroXlsx;
use App\Models\BaseLaboratorio;
use App\Models\Caso;
use App\Models\Consolidado;
use App\Models\ConsolidadoPnp;
use App\Models\EdaIraDiario;
use App\Models\Enfermedad;
use App\Models\Establecimiento;
use App\Models\FebrilesSinCasos;
use App\Models\FormatoPnp;
use App\Models\ListadoMuerteFetalNeonatal;
use App\Models\NotificacionNegativa;
use App\Models\RedSalud;
use App\Models\RegistroBusquedaActivaVih;

class ReportesController extends Controller
{
    /** Membrete de las descargas en Excel (2026-10-30). */
    private const MEMBRETE = 'VIGÍA SPNP · ÁREA DE EPIDEMIOLOGÍA · DIRSAPOL';
    /** Membrete de los formatos del Área de Epidemiología PNP (individual, consolidado, febriles). */
    private const MEMBRETE_PNP = ['POLICÍA NACIONAL DEL PERÚ · DIRECCIÓN DE SALUD POLICIAL', 'ÁREA DE EPIDEMIOLOGÍA'];

    /**
     * Consolidado (rediseño 2026-10-17): tabla cruzada filas × columnas con
     * totales, vista Tabla | Gráfico y título armado con los filtros. Los
     * formatos del PDF (Z21, P96) van en su propia pestaña.
     */
    public function index(): void
    {
        $usuario = Auth::usuario();
        $f = $this->leerFiltros();
        $enfermedad = $f['enfermedad_id'] ? Enfermedad::buscar($f['enfermedad_id']) : null;
        $cruce = Consolidado::cruzar($usuario, $f['enfermedad_id'], $f['desde'], $f['hasta'], $f['filas'], $f['columnas'], $f['categorias'], $f['diagnostico']);

        $this->vista('reportes/index', [
            'tituloVista'  => 'Reportes',
            'rutaActual'   => 'reportes',
            'vistaAncha'   => true,
            'pestana'      => ($_GET['vista'] ?? '') === 'formatos' && $usuario['rol'] !== 'JEFE_RED' ? 'formatos' : 'consolidado',
            'enfermedades' => Enfermedad::deVigilancia(),
            'enfermedad'   => $enfermedad,
            'opcionesDiagnostico' => $f['enfermedad_id'] ? Consolidado::opcionesDiagnostico($f['enfermedad_id']) : [],
            'filtros'      => $f,
            'dimensiones'  => Consolidado::dimensiones(),
            'cruce'        => $cruce,
            'piramide'     => $f['filas'] === 'etapa' && in_array($f['columnas'], [null, 'sexo'], true)
                ? Consolidado::piramide($usuario, $f['enfermedad_id'], $f['desde'], $f['hasta'], $f['categorias'], $f['diagnostico']) : null,
            'titulo'       => $this->tituloReporte($f, $enfermedad),
            'esRegistrador' => $usuario['rol'] === 'REGISTRADOR',
            // Mapa: casos por departamento y, dentro de cada uno, por IPRESS (para el detalle).
            'mapaIpress'   => $f['modo'] === 'mapa'
                ? Consolidado::cruzar($usuario, $f['enfermedad_id'], $f['desde'], $f['hasta'], 'departamento', 'establecimiento', $f['categorias'], $f['diagnostico']) : null,
            // Badges de «Todas» (2026-12-17): cuántos hay de cada categoría.
            'conteoCategorias' => $f['enfermedad_id'] ? null : Caso::conteoPorCategoria($usuario, ['se_desde' => $f['desde'], 'se_hasta' => $f['hasta']]),
        ]);
    }

    /**
     * La misma tabla cruzada de la pantalla, en .xlsx con diseño (2026-10-30;
     * antes CSV): la dimensión de columnas va como encabezado agrupado.
     */
    public function exportarExcel(): void
    {
        $usuario = Auth::usuario();
        $f = $this->leerFiltros();
        $enfermedad = $f['enfermedad_id'] ? Enfermedad::buscar($f['enfermedad_id']) : null;
        $cruce = Consolidado::cruzar($usuario, $f['enfermedad_id'], $f['desde'], $f['hasta'], $f['filas'], $f['columnas'], $f['categorias'], $f['diagnostico']);
        $dims = Consolidado::dimensiones();
        $variosAnios = $f['desde'][0] !== $f['hasta'][0];
        $total = (int) $cruce['total'];

        $columnas = [['titulo' => $dims[$f['filas']]['etiqueta'], 'anchoMax' => 40]];
        foreach ($f['columnas'] ? $cruce['columnas'] : [] as $k) {
            $columnas[] = ['titulo' => Consolidado::etiqueta($f['columnas'], $k), 'grupo' => $dims[$f['columnas']]['etiqueta'], 'tipo' => 'entero', 'anchoMax' => 18];
        }
        $columnas[] = ['titulo' => 'Total', 'tipo' => 'entero'];
        $columnas[] = ['titulo' => '%', 'tipo' => 'porcentaje'];

        $filas = [];
        foreach ($cruce['filas'] as $fila) {
            $celdas = [Consolidado::etiqueta($f['filas'], $fila, $variosAnios)];
            foreach ($f['columnas'] ? $cruce['columnas'] : [] as $k) {
                $celdas[] = $cruce['celdas'][$fila][$k] ?? 0;
            }
            $totalFila = $cruce['totalFila'][$fila] ?? 0;
            $filas[] = array_merge($celdas, [$totalFila, $total ? $totalFila / $total : 0]);
        }
        $pie = ['Total'];
        foreach ($f['columnas'] ? $cruce['columnas'] : [] as $k) {
            $pie[] = $cruce['totalColumna'][$k] ?? 0;
        }

        $this->libro('Reporte de casos')
            ->membrete([self::MEMBRETE])
            ->titulo($this->tituloReporte($f, $enfermedad))
            ->datos([
                'Enfermedad' => $enfermedad ? $enfermedad['nombre'] : 'Todas',
            ] + ($enfermedad ? [] : ['Incluye' => Caso::textoCategorias($f['categorias'])])
              + ($f['diagnostico'] ? ['Diagnóstico' => Consolidado::nombreDiagnostico($f['enfermedad_id'], $f['diagnostico'])] : []) + [
                'Periodo'    => $f['etiquetaPeriodo'],
                'Ámbito'     => match ($usuario['rol']) {
                    'REGISTRADOR' => $usuario['establecimiento_nombre'] ?? '',
                    'JEFE_RED'    => $usuario['red_nombre'] ?? '',
                    default       => 'Nacional',
                },
                'Total'      => $total,
            ], 4)
            ->tabla($columnas, $filas, ['totales' => array_merge($pie, [$total, $total ? 1 : 0]), 'congelar' => true, 'vacio' => 'Sin casos en el periodo'])
            ->descargar('reporte_' . $f['filas'] . ($f['columnas'] ? '_' . $f['columnas'] : '') . '_' . date('Y-m-d'));
        exit;
    }

    /** "Difteria · casos por red y clasificación · SE 15–41 · 2026". */
    private function tituloReporte(array $f, ?array $enfermedad): string
    {
        $dims = Consolidado::dimensiones();
        // Solo la inicial en minúscula: "Categoría PNP" -> "categoría PNP".
        $minuscula = fn(string $t): string => mb_strtolower(mb_substr($t, 0, 1)) . mb_substr($t, 1);
        $todas = count($f['categorias']) === count(Caso::CATEGORIAS) ? 'Todas las enfermedades' : Caso::textoCategorias($f['categorias']);
        // Con un diagnóstico elegido, ese es el título: "Dengue (todas las formas) · …".
        $nombre = $f['diagnostico'] ? Consolidado::nombreDiagnostico($f['enfermedad_id'], $f['diagnostico']) : null;
        return ($nombre ?? ($enfermedad ? $enfermedad['nombre'] : $todas))
            . ' · casos por ' . $minuscula($dims[$f['filas']]['etiqueta'])
            . ($f['columnas'] ? ' y ' . $minuscula($dims[$f['columnas']]['etiqueta']) : '')
            . ' · ' . $f['etiquetaPeriodo'];
    }

    /**
     * "Formulario de registro de casos de gestantes con VIH y niños nacidos
     * expuestos al VIH identificados por búsqueda activa institucional" (pág.
     * 15 del PDF), armado con las fichas Z21 del periodo. Ver
     * RegistroBusquedaActivaVih.
     */
    public function busquedaActivaVih(): void
    {
        $filtros = $this->leerFiltrosBusquedaActivaVih();
        $casos = RegistroBusquedaActivaVih::casos($filtros);

        $this->vista('reportes/busqueda-activa-vih', [
            'tituloVista'      => RegistroBusquedaActivaVih::NOMBRE,
            'rutaActual'       => 'reportes',
            'filtros'          => $filtros,
            'establecimientos' => Establecimiento::todos('nombre'),
            'puedeElegirEstablecimiento' => !Auth::tieneRol('REGISTRADOR'),
            'encabezado'       => RegistroBusquedaActivaVih::encabezado($filtros['establecimiento_id']),
            'casos'            => $casos,
            'resumen'          => RegistroBusquedaActivaVih::resumen($casos),
        ]);
    }

    /**
     * El mismo formato en .xlsx (2026-10-30; antes CSV): encabezado, resumen y
     * tabla de casos. Solo lo que trae el formato en papel: código del
     * paciente e historia clínica, sin nombres ni documento.
     */
    public function exportarBusquedaActivaVih(): void
    {
        $filtros = $this->leerFiltrosBusquedaActivaVih();
        $casos = RegistroBusquedaActivaVih::casos($filtros);
        $resumen = RegistroBusquedaActivaVih::resumen($casos);
        $encabezado = RegistroBusquedaActivaVih::encabezado($filtros['establecimiento_id']);
        $servicios = RegistroBusquedaActivaVih::SERVICIOS;
        $institucion = ['MINSA' => 'MINSA', 'ESSALUD' => 'EsSalud', 'FFAA_SANIDAD' => 'FFAA/FFPP', 'PRIVADO' => 'Privado'];

        $columnasResumen = [['titulo' => 'Casos'], ['titulo' => 'Total', 'tipo' => 'entero']];
        foreach (RegistroBusquedaActivaVih::ORDEN_SERVICIOS_RESUMEN as $codigo) {
            $columnasResumen[] = ['titulo' => $servicios[$codigo]['larga'], 'grupo' => 'Servicio', 'tipo' => 'entero', 'anchoMax' => 16];
        }
        $columnasResumen[] = ['titulo' => 'Sin dato', 'grupo' => 'Servicio', 'tipo' => 'entero'];
        foreach (['Notificados', 'No notificados', 'Sin dato'] as $titulo) {
            $columnasResumen[] = ['titulo' => $titulo, 'grupo' => 'Notificación', 'tipo' => 'entero', 'anchoMax' => 14];
        }
        $filasResumen = [];
        foreach (['GESTANTE' => 'Gestantes con VIH', 'NINO' => 'Niños nacidos expuestos'] as $tipo => $etiqueta) {
            $fila = $resumen[$tipo];
            $filasResumen[] = array_merge([$etiqueta, $fila['total']], array_values($fila['servicio']),
                [$fila['notificado']['SI'], $fila['notificado']['NO'], $fila['notificado']['SIN_DATO']]);
        }

        $filas = [];
        foreach ($casos as $indice => $caso) {
            $filas[] = [
                $indice + 1, $caso['codigo'], $caso['historia_clinica'], $caso['edad'], $caso['tipo_edad'], $caso['sexo'],
                $servicios[$caso['servicio']]['corta'] ?? '', $caso['clasificacion'], $caso['fecha_defuncion'],
                ['SI' => 'Sí', 'NO' => 'No'][$caso['notificado']] ?? '', $caso['observaciones'], $caso['codigo_ficha'],
            ];
        }

        $this->libro(RegistroBusquedaActivaVih::NOMBRE)
            ->membrete([self::MEMBRETE])
            ->titulo(RegistroBusquedaActivaVih::NOMBRE)
            ->datos([
                'DISA/DIRESA/GERESA' => $encabezado['diresa'], 'Red' => $encabezado['red'], 'Microrred' => '',
                'Establecimiento de salud' => $encabezado['establecimiento'] ?: 'Todos', 'Institución' => $institucion[$encabezado['institucion']] ?? $encabezado['institucion'],
                'Departamento' => $encabezado['departamento'], 'Provincia' => $encabezado['provincia'], 'Distrito' => $encabezado['distrito'],
                'Periodo de búsqueda activa' => 'del ' . fechaIsoADmy($filtros['desde']) . ' al ' . fechaIsoADmy($filtros['hasta']),
            ], 3)
            ->seccion('Resumen')
            ->tabla($columnasResumen, $filasResumen)
            ->seccion('Casos')
            ->tabla([
                ['titulo' => 'N.°', 'tipo' => 'centro'],
                ['titulo' => 'Código del paciente'],
                ['titulo' => 'N.° de historia clínica'],
                ['titulo' => 'Edad', 'tipo' => 'entero'],
                ['titulo' => 'Tipo de edad (1)', 'tipo' => 'centro'],
                ['titulo' => 'Sexo', 'tipo' => 'centro'],
                ['titulo' => 'Servicio'],
                ['titulo' => 'Clasificación de caso (2)', 'tipo' => 'centro'],
                ['titulo' => 'Fecha de defunción (3)', 'tipo' => 'fecha'],
                ['titulo' => 'Notificado', 'tipo' => 'centro'],
                ['titulo' => 'Observaciones', 'anchoMax' => 40],
                ['titulo' => 'Ficha VIGÍA SPNP'],
            ], $filas, ['vacio' => 'Sin casos en el periodo'])
            ->nota('(1) Tipo de edad: días (d), meses (m), años (a).')
            ->nota('(2) Clasificación de caso: Gestante con VIH (1), Aborto (2), Mortinato (3), Niño nacido expuesto al VIH (4).')
            ->nota('(3) Fecha de defunción de gestante, niño expuesto, de aborto o mortinato.')
            ->descargar('formulario_registro_gestantes_vih_ninos_expuestos_busqueda_activa_' . $filtros['desde'] . '_' . $filtros['hasta']);
        exit;
    }

    /**
     * "Ficha de notificación de muerte fetal y neonatal" (pág. 28 del PDF,
     * Anexo 1 de la R.M. 279-2009/MINSA): el listado semanal de un
     * establecimiento, armado con sus fichas P96 (ver
     * ListadoMuerteFetalNeonatal). Con un establecimiento elegido y ningún
     * caso en la semana, deja notificar la semana sin casos.
     */
    public function muerteFetalNeonatal(): void
    {
        $filtros = ListadoMuerteFetalNeonatal::filtros($_GET, Auth::usuario());
        $casos = ListadoMuerteFetalNeonatal::casos($filtros);
        $enfermedad = Enfermedad::buscarPorCie10(ListadoMuerteFetalNeonatal::CIE10);
        $negativa = ($enfermedad && $filtros['establecimiento_id'])
            ? NotificacionNegativa::buscar((int) $enfermedad['id'], $filtros['establecimiento_id'], $filtros['anio'], $filtros['semana'])
            : null;

        $this->vista('reportes/muerte-fetal-neonatal', [
            'tituloVista'      => ListadoMuerteFetalNeonatal::NOMBRE,
            'rutaActual'       => 'reportes',
            'filtros'          => $filtros,
            'establecimientos' => Establecimiento::todos('nombre'),
            'puedeElegirEstablecimiento' => !Auth::tieneRol('REGISTRADOR'),
            'encabezado'       => Establecimiento::encabezadoFormulario($filtros['establecimiento_id']),
            'responsable'      => (string) (Auth::usuario()['nombre'] ?? ''),
            'rangoSemana'      => ListadoMuerteFetalNeonatal::rangoDeSemana($filtros['anio'], $filtros['semana']),
            'casos'            => $casos,
            'negativa'         => $negativa && $negativa['anulada_en'] === null ? $negativa : null,
            'puedeNotificarNegativa' => $enfermedad && $filtros['establecimiento_id'] && !$casos && Auth::tieneRol('ADMIN', 'REGISTRADOR'),
            'puedeAnularNegativa'    => $negativa && $negativa['anulada_en'] === null
                && (Auth::tieneRol('ADMIN') || (int) $negativa['usuario_id'] === (int) Auth::usuario()['id']),
        ]);
    }

    /**
     * El mismo listado en .xlsx (2026-10-30; antes CSV), con las columnas
     * agrupadas y las notas del Anexo 1.
     */
    public function exportarMuerteFetalNeonatal(): void
    {
        $filtros = ListadoMuerteFetalNeonatal::filtros($_GET, Auth::usuario());
        $casos = ListadoMuerteFetalNeonatal::casos($filtros);
        $encabezado = Establecimiento::encabezadoFormulario($filtros['establecimiento_id']);
        $enfermedad = Enfermedad::buscarPorCie10(ListadoMuerteFetalNeonatal::CIE10);
        $negativa = ($enfermedad && $filtros['establecimiento_id'])
            ? NotificacionNegativa::buscar((int) $enfermedad['id'], $filtros['establecimiento_id'], $filtros['anio'], $filtros['semana'])
            : null;

        $filas = [];
        foreach ($casos as $indice => $caso) {
            $filas[] = [
                $indice + 1, $caso['apellidos_nombres'], $caso['sexo'], $caso['edad_gestacional'],
                $caso['fecha_nacimiento'], $caso['hora_nacimiento'], $caso['fecha_muerte'], $caso['hora_muerte'], $caso['peso'],
                $caso['tipo'] === 'FETAL', $caso['tipo'] === 'NEONATAL',
                $caso['causa_basica'], $caso['cie10'], $caso['dias_estancia'], $caso['lugar_parto'],
                $caso['momento'] === 'ANTEPARTO', $caso['momento'] === 'INTRAPARTO', $caso['momento'] === 'POSTPARTO',
                $caso['lugar_muerte'], $caso['departamento'], $caso['provincia'], $caso['distrito'], $caso['establecimiento'], $caso['codigo_ficha'],
            ];
        }
        $vacio = $negativa && $negativa['anulada_en'] === null
            ? 'SIN CASOS: notificación negativa registrada el ' . fechaIsoADmy($negativa['creado_en']) . ' por ' . $negativa['usuario_nombre']
            : 'Sin casos en la semana';

        $this->libro(ListadoMuerteFetalNeonatal::NOMBRE)
            ->membrete([self::MEMBRETE])
            ->titulo(ListadoMuerteFetalNeonatal::NOMBRE)
            ->subtitulo(ListadoMuerteFetalNeonatal::SUBSISTEMA)
            ->datos([
                'DISA / DIRESA / GERESA' => $encabezado['diresa'], 'Distrito' => $encabezado['distrito'],
                'Semana epidemiológica' => $this->textoSemana($filtros),
                'Establecimiento notificante' => $encabezado['establecimiento'] ?: 'Todos', 'Responsable' => (string) (Auth::usuario()['nombre'] ?? ''),
            ], 3)
            ->tabla([
                ['titulo' => 'N.°', 'tipo' => 'centro'],
                ['titulo' => 'Apellidos y nombres', 'anchoMax' => 32],
                ['titulo' => 'Sexo (1)', 'tipo' => 'centro'],
                ['titulo' => 'Edad gestacional (semanas)', 'tipo' => 'entero'],
                ['titulo' => 'Fecha', 'grupo' => 'Nacimiento', 'tipo' => 'fecha'],
                ['titulo' => 'Hora', 'grupo' => 'Nacimiento', 'tipo' => 'centro'],
                ['titulo' => 'Fecha', 'grupo' => 'Muerte', 'tipo' => 'fecha'],
                ['titulo' => 'Hora', 'grupo' => 'Muerte', 'tipo' => 'centro'],
                ['titulo' => 'Peso al nacer (gramos)', 'tipo' => 'entero'],
                ['titulo' => 'Fetal', 'grupo' => 'Tipo de muerte', 'tipo' => 'marca'],
                ['titulo' => 'Neonatal', 'grupo' => 'Tipo de muerte', 'tipo' => 'marca'],
                ['titulo' => 'Causa básica de muerte (2)', 'anchoMax' => 32],
                ['titulo' => 'Diagnóstico CIE-10', 'tipo' => 'centro'],
                ['titulo' => 'N.° días de estancia hospitalaria *', 'tipo' => 'entero'],
                ['titulo' => 'Lugar del parto (3)', 'tipo' => 'centro'],
                ['titulo' => 'Anteparto', 'grupo' => 'Momento', 'tipo' => 'marca'],
                ['titulo' => 'Intraparto', 'grupo' => 'Momento', 'tipo' => 'marca'],
                ['titulo' => 'Postparto', 'grupo' => 'Momento', 'tipo' => 'marca'],
                ['titulo' => 'Lugar de la muerte (4)', 'tipo' => 'centro'],
                ['titulo' => 'Dpto.', 'grupo' => 'Residencia habitual de la madre'],
                ['titulo' => 'Prov.', 'grupo' => 'Residencia habitual de la madre'],
                ['titulo' => 'Distrito', 'grupo' => 'Residencia habitual de la madre'],
                ['titulo' => 'Establecimiento', 'anchoMax' => 30],
                ['titulo' => 'Ficha VIGÍA SPNP'],
            ], $filas, ['congelar' => true, 'filtro' => true, 'vacio' => $vacio])
            ->nota('Anexo 1 de la R.M. 279-2009/MINSA.')
            ->nota('* Número de días de estancia hospitalaria: consignar solo para los casos de muerte neonatal.')
            ->nota('(1) SEXO: F = femenino, M = masculino.')
            ->nota('(2) CAUSA BÁSICA DE MUERTE: es la entidad que inicia la cadena de acontecimientos que conducen a la muerte fetal o neonatal (CIE X). Solo se anotará una causa que aparece como causa básica en el certificado de defunción.')
            ->nota('(3) LUGAR DEL PARTO: colocar PI cuando es parto institucional y PD cuando sea parto domiciliario.')
            ->nota('(4) LUGAR DE LA MUERTE: consignar ES cuando la muerte ocurrió en un establecimiento de salud o CC cuando la muerte ocurrió en la comunidad.')
            ->descargar('ficha_notificacion_muerte_fetal_neonatal_' . $filtros['anio'] . '_SE' . str_pad((string) $filtros['semana'], 2, '0', STR_PAD_LEFT));
        exit;
    }

    /**
     * Registro semanal de notificación epidemiológica individual del Área de
     * Epidemiología PNP (2026-10-21), o el de VIH/SIDA con $vih: fichas y
     * registros de la semana de un establecimiento (ver FormatoPnp).
     */
    public function registroIndividual(bool $vih): void
    {
        $filtros = ListadoMuerteFetalNeonatal::filtros($_GET, Auth::usuario());

        $this->vista('reportes/registro-individual', [
            'tituloVista'      => $vih ? 'Registro individual VIH/SIDA' : 'Registro individual',
            'rutaActual'       => 'reportes',
            'vistaAncha'       => true,
            'vih'              => $vih,
            'filtros'          => $filtros,
            'establecimientos' => Establecimiento::todos('nombre'),
            'puedeElegirEstablecimiento' => !Auth::tieneRol('REGISTRADOR'),
            'encabezado'       => FormatoPnp::encabezado($filtros['establecimiento_id']),
            'rangoSemana'      => ListadoMuerteFetalNeonatal::rangoDeSemana($filtros['anio'], $filtros['semana']),
            'casos'            => FormatoPnp::individual($filtros, $vih),
        ]);
    }

    /**
     * El mismo registro en .xlsx (2026-10-30; antes CSV), con los encabezados
     * agrupados del formato del Área de Epidemiología PNP.
     */
    public function exportarRegistroIndividual(bool $vih): void
    {
        $filtros = ListadoMuerteFetalNeonatal::filtros($_GET, Auth::usuario());
        $casos = FormatoPnp::individual($filtros, $vih);
        $titulo = $vih ? FormatoPnp::VIH : FormatoPnp::INDIVIDUAL;

        $filas = [];
        foreach ($casos as $i => $c) {
            $filas[] = [
                $i + 1, $c['grado'], $c['act_ret'], (bool) $c['familiar'], $c['nombre'],
                $c['sexo'] === 'M' ? $c['edad'] : '', $c['sexo'] === 'F' ? $c['edad'] : '', $c['cip'], $c['dni'],
                $c['lugar_provincia'], $c['lugar_distrito'], $c['lugar_localidad'], $c['direccion'], $c['cie10'],
                $c['tipo_dx'] === 'P', $c['tipo_dx'] === 'C', $c['tipo_dx'] === 'D',
                $c['protegido'] === 'SI', $c['protegido'] === 'NO', $c['protegido'] === 'IG',
                $c['inicio_sintomas'], $c['difusion'], $c['notificacion'],
                $c['investigacion'] === 'SI', $c['investigacion'] === 'NO',
                $c['vigilancia'] === 'PAS', $c['vigilancia'] === 'ACT',
                $c['unidad'], $c['situacion'],
                $c['descanso1_inicio'], $c['descanso1_fin'], $c['descanso2_inicio'], $c['descanso2_fin'], $c['fecha_alta'],
                $c['observaciones'], $c['codigo'],
            ];
        }
        $marca = fn(string $titulo, string $grupo) => ['titulo' => $titulo, 'grupo' => $grupo, 'tipo' => 'marca'];
        $fecha = fn(string $titulo, ?string $grupo = null) => ['titulo' => $titulo, 'grupo' => $grupo, 'tipo' => 'fecha'];

        $this->cabeceraPnp($this->libro($titulo), $titulo, FormatoPnp::encabezado($filtros['establecimiento_id']), $filtros)
            ->tabla([
                ['titulo' => 'N.°', 'tipo' => 'centro'],
                ['titulo' => 'Grado', 'grupo' => 'Situación'],
                ['titulo' => 'ACT/RET', 'grupo' => 'Situación', 'tipo' => 'centro'],
                $marca('F', 'Situación'),
                ['titulo' => $vih ? 'Iniciales del paciente' : 'Apellidos y nombres', 'anchoMax' => 32],
                ['titulo' => 'M', 'grupo' => 'Edad', 'tipo' => 'entero'],
                ['titulo' => 'F', 'grupo' => 'Edad', 'tipo' => 'entero'],
                ['titulo' => 'N.° CIP'],
                ['titulo' => 'N.° DNI'],
                ['titulo' => 'Provincia', 'grupo' => 'Lugar probable de infección'],
                ['titulo' => 'Distrito', 'grupo' => 'Lugar probable de infección'],
                ['titulo' => 'Localidad', 'grupo' => 'Lugar probable de infección'],
                ['titulo' => 'Dirección de residencia', 'anchoMax' => 32],
                ['titulo' => 'Diagnóstico CIE-10', 'tipo' => 'centro'],
                $marca('P', 'Tipo de Dx.'), $marca('C', 'Tipo de Dx.'), $marca('D', 'Tipo de Dx.'),
                $marca('SI', 'Protegido (vacuna)'), $marca('NO', 'Protegido (vacuna)'), $marca('IG', 'Protegido (vacuna)'),
                $fecha('Inicio de síntomas', 'Fecha de'), $fecha('Difusión', 'Fecha de'), $fecha('Notificación', 'Fecha de'),
                $marca('SI', 'Ficha de investig.'), $marca('NO', 'Ficha de investig.'),
                $marca('Vig. pas.', 'Tipo de vigilancia'), $marca('Bús. act.', 'Tipo de vigilancia'),
                ['titulo' => 'Unidad de origen', 'anchoMax' => 24],
                ['titulo' => 'Situación del paciente', 'anchoMax' => 24],
                $fecha('Inicio', 'Descanso médico 1'), $fecha('Término', 'Descanso médico 1'),
                $fecha('Inicio', 'Descanso médico 2'), $fecha('Término', 'Descanso médico 2'),
                $fecha('Fecha de alta'),
                ['titulo' => 'Observaciones', 'anchoMax' => 36],
                ['titulo' => 'Ficha VIGÍA SPNP'],
            ], $filas, ['congelar' => true, 'filtro' => true, 'vacio' => 'Sin casos en la semana'])
            ->nota('Tipo de diagnóstico: P = probable, C = confirmado, D = descartado. Situación: F = familiar.')
            ->descargar(($vih ? 'registro_individual_vih_' : 'registro_individual_') . $filtros['anio'] . '_SE' . str_pad((string) $filtros['semana'], 2, '0', STR_PAD_LEFT));
        exit;
    }

    /**
     * Sábana individual de Epidemiología DIRSAPOL (2026-11-24): un caso por
     * fila, de todo el país y de un periodo (ver FormatoPnp::sabana). Solo
     * ADMIN: trae datos personales de todas las IPRESS.
     */
    public function sabanaIndividual(): void
    {
        Auth::exigirRol('ADMIN');
        $filtros = $this->leerFiltrosSabana();
        $casos = FormatoPnp::sabana($filtros);

        $this->vista('reportes/sabana-individual', [
            'tituloVista'      => 'Sábana individual DIRSAPOL',
            'rutaActual'       => 'reportes',
            'vistaAncha'       => true,
            'filtros'          => $filtros,
            'redes'            => RedSalud::ordenadas(),
            'establecimientos' => Establecimiento::todos('nombre'),
            'casos'            => $casos,
        ]);
    }

    /**
     * La sábana en .xlsx (decisión del 24/11: mismos datos que el Excel del
     * Área, con formato limpio): encabezado de una sola fila en A1, para que
     * funcionen filtros y tablas dinámicas, y el periodo en la hoja
     * "Información".
     */
    public function exportarSabanaIndividual(): void
    {
        Auth::exigirRol('ADMIN');
        $filtros = $this->leerFiltrosSabana();
        $casos = FormatoPnp::sabana($filtros);

        $filas = [];
        foreach ($casos as $i => $c) {
            $filas[] = [
                $i + 1, $c['condicion_texto'], $c['grado'], $c['situacion_pnp'], $c['nombre'], $c['edad'], $c['sexo_texto'],
                $c['cip'], $c['dni'], $c['red'], $c['establecimiento'], $c['categoria'], $c['localidad'], $c['direccion'],
                $c['cie10'], $c['diagnostico'], $c['tipo_dx'], $c['protegido'],
                $c['inicio_sintomas'], $c['difusion'], $c['notificacion'], $c['investigacion'], $c['vigilancia'],
                $c['semana'], $c['mes'], $c['grupo_etario'], $c['anio'],
                $c['lugar_provincia'], $c['lugar_distrito'], $c['lugar_localidad'], $c['autoctono'],
                $c['observaciones'], $c['hospitalizado'], $c['situacion'], $c['unidad'],
                $c['descanso'], $c['descanso1_inicio'], $c['descanso1_fin'], $c['descanso2_inicio'], $c['descanso2_fin'], $c['dias_descanso'],
                $c['fecha_alta'], $c['codigo'],
            ];
        }
        $texto = fn(string $titulo, int $anchoMax = 45) => ['titulo' => $titulo, 'anchoMax' => $anchoMax];
        $centro = fn(string $titulo) => ['titulo' => $titulo, 'tipo' => 'centro'];
        $fecha = fn(string $titulo) => ['titulo' => $titulo, 'tipo' => 'fecha'];
        $entero = fn(string $titulo) => ['titulo' => $titulo, 'tipo' => 'entero'];

        $libro = $this->libro('Sábana individual DIRSAPOL');
        $libro->hoja('Individual')
            ->tabla([
                $entero('N.°'), $centro('Condición'), $centro('Grado'), $centro('Situación'), $texto('Apellidos y nombres', 36),
                $centro('Edad'), $centro('Sexo'), $texto('CIP'), $texto('Documento de identidad'),
                $texto('Macrorregión / red', 30), $texto('Establecimiento', 36), $centro('Categoría'), $texto('Localidad', 24), $texto('Dirección', 40),
                $centro('CIE-10'), $texto('Diagnóstico', 40), $centro('Tipo de Dx (P, C, D)'), $centro('Vacuna (protegido)'),
                $fecha('Inicio de síntomas'), $fecha('Difusión'), $fecha('Notificación'), $centro('Ficha de investigación'), $centro('Vigilancia (PAS, ACT)'),
                $entero('SE'), $centro('Mes'), $centro('Grupo etario'), $entero('Año'),
                $texto('Lugar prob. de infección: provincia', 24), $texto('Lugar prob. de infección: distrito', 24), $texto('Lugar prob. de infección: localidad', 24), $centro('Autóctono / importado'),
                $texto('Observaciones', 40), $centro('Hospitalizado'), $centro('Situación del paciente'), $texto('Unidad', 30),
                $centro('Descanso médico'), $fecha('Descanso 1: inicio'), $fecha('Descanso 1: término'), $fecha('Descanso 2: inicio'), $fecha('Descanso 2: término'),
                $entero('Días de descanso'), $fecha('Alta médica'), $texto('Ficha VIGÍA SPNP'),
            ], $filas, ['congelar' => true, 'filtro' => true, 'vacio' => 'Sin casos en el periodo']);

        $redNombre = $filtros['red_id'] ? (RedSalud::buscar($filtros['red_id'])['nombre'] ?? '') : '';
        $establecimiento = $filtros['establecimiento_id'] ? Establecimiento::buscar($filtros['establecimiento_id']) : null;
        $libro->hoja('Información')
            ->membrete(self::MEMBRETE_PNP)
            ->titulo('SÁBANA INDIVIDUAL DE NOTIFICACIÓN EPIDEMIOLÓGICA')
            ->datos([
                'Periodo'         => $filtros['etiqueta'] . ' (del ' . fechaIsoADmy($filtros['rango'][0]) . ' al ' . fechaIsoADmy($filtros['rango'][1]) . ')',
                'Macrorregión / red' => $redNombre ?: 'Todas',
                'Establecimiento' => $establecimiento['nombre'] ?? 'Todos',
                'Casos'           => count($casos),
            ], 1)
            ->nota('Fichas MINSA y registros de otras enfermedades sujetas a vigilancia, no anulados, por semana epidemiológica de notificación. '
                . 'EDA, IRA, neumonía, SOB y asma no van uno por uno: se cuentan en el consolidado. VIH/SIDA y gestante con VIH / niño expuesto van con las iniciales del paciente.')
            ->nota('Tipo de Dx: P = probable (incluye sospechoso), C = confirmado, D = descartado. Mes: el del sábado que cierra la SE. '
                . 'Grupo etario: por quinquenios, con la edad en años a la fecha de notificación (los menores de un año van en 0-4). '
                . 'Situación: NO APLICA para quien no es efectivo PNP. '
                . 'Autóctono / importado: de la ficha de dengue y arbovirosis (caso autóctono; si no, importado nacional o internacional) y de sarampión/rubéola (fuente de infección); vacío en las demás.');
        $libro->descargar('sabana_individual_' . preg_replace('/[^0-9A-Za-z]+/', '_', $filtros['etiqueta']));
        exit;
    }

    /**
     * Sábana consolidada de EDA/IRA de Epidemiología DIRSAPOL (2026-11-25):
     * los registros de VIGÍA contados en el formato largo del Área (ver
     * ConsolidadoPnp::sabana). Solo ADMIN, como la individual.
     */
    public function sabanaConsolidada(): void
    {
        Auth::exigirRol('ADMIN');
        $filtros = $this->leerFiltrosSabana();

        $this->vista('reportes/sabana-consolidada', [
            'tituloVista'      => 'Sábana consolidada DIRSAPOL',
            'rutaActual'       => 'reportes',
            'vistaAncha'       => true,
            'filtros'          => $filtros,
            'redes'            => RedSalud::ordenadas(),
            'establecimientos' => Establecimiento::todos('nombre'),
            'filas'            => ConsolidadoPnp::sabana($filtros),
        ]);
    }

    /** La sábana consolidada en .xlsx: encabezado de una fila en A1 y la hoja "Información". */
    public function exportarSabanaConsolidada(): void
    {
        Auth::exigirRol('ADMIN');
        $filtros = $this->leerFiltrosSabana();
        $filas = ConsolidadoPnp::sabana($filtros);

        $datos = [];
        foreach ($filas as $i => $f) {
            $datos[] = [
                $i + 1, $f['condicion'], $f['situacion'], $f['dx'], $f['edad'], $f['casos'], $f['hosp'], $f['def'],
                $f['red'], $f['establecimiento'], $f['semana'], $f['mes'], $f['etareo'], $f['anio'], $f['cierre'],
            ];
        }
        $centro = fn(string $titulo) => ['titulo' => $titulo, 'tipo' => 'centro'];
        $entero = fn(string $titulo) => ['titulo' => $titulo, 'tipo' => 'entero'];
        $casos = array_sum(array_column($filas, 'casos'));

        $libro = $this->libro('Sábana consolidada DIRSAPOL');
        $libro->hoja('EDA IRA')
            ->tabla([
                $entero('N.°'), $centro('Condición'), $centro('Situación'), $centro('Dx'), $centro('Edad'),
                $entero('N.° de casos'), $entero('Hospitalizados'), $entero('Defunciones'),
                ['titulo' => 'Macrorregión / red', 'anchoMax' => 30], ['titulo' => 'Establecimiento', 'anchoMax' => 40],
                $entero('SE'), $centro('Mes'), $centro('Etáreo'), $entero('Año'),
                ['titulo' => 'Cierre de la SE', 'tipo' => 'fecha'],
            ], $datos, ['congelar' => true, 'filtro' => true, 'vacio' => 'Sin casos en el periodo']);

        $redNombre = $filtros['red_id'] ? (RedSalud::buscar($filtros['red_id'])['nombre'] ?? '') : '';
        $establecimiento = $filtros['establecimiento_id'] ? Establecimiento::buscar($filtros['establecimiento_id']) : null;
        $libro->hoja('Información')
            ->membrete(self::MEMBRETE_PNP)
            ->titulo('SÁBANA CONSOLIDADA DE EDA E IRA')
            ->datos([
                'Periodo'         => $filtros['etiqueta'] . ' (del ' . fechaIsoADmy($filtros['rango'][0]) . ' al ' . fechaIsoADmy($filtros['rango'][1]) . ')',
                'Macrorregión / red' => $redNombre ?: 'Todas',
                'Establecimiento' => $establecimiento['nombre'] ?? 'Todos',
                'Casos'           => $casos,
            ], 1)
            ->nota('Desde la SE ' . EdaIraDiario::VIGENTE_DESDE[1] . ' de ' . EdaIraDiario::VIGENTE_DESDE[0] . ', EDA, disentería, IRA, neumonía, SOB y asma salen del formulario de EDAs e IRAs (conteos por tipo de beneficiario; por semana desde la ' . EdaIraDiario::textoSemanalDesde() . '). '
                . 'Situación: la del titular (actividad, retiro o disponibilidad); NO APLICA para los demás. Desde la ' . EdaIraDiario::textoSemanalDesde() . ', disponibilidad cuenta en actividad y no se reportan particulares de EDA e IRA.')
            ->nota('Antes de esa semana se cuentan los registros de otras enfermedades sujetas a vigilancia (registro PNP) con diagnóstico de EDA, disentería, IRA, neumonía, SOB o asma, '
                . 'y las fichas de cólera, no anulados ni descartados, por semana epidemiológica de notificación. Cada fila es una combinación de SE, establecimiento, condición, diagnóstico y grupo de edad.')
            ->nota('Grupos de edad, como en el consolidado semanal: diarrea, disentería y cólera <1A, 1-4A, 5A+; IRA <2M, 2-11M, 1-4A, 5A+; '
                . 'SOB y asma <2A, 2-4A, 5A+; neumonía <2M, 2-11M, 1-4A, 5-9A, 10-19A, 20-59A, 60A+. Mes: el del sábado que cierra la SE. '
                . 'Hospitalizados incluye las defunciones intrahospitalarias. Cierre de la SE: la fecha en que la IPRESS cerró la semana en Notificación semanal (vacía si no la cerró).');
        $libro->descargar('sabana_consolidada_' . preg_replace('/[^0-9A-Za-z]+/', '_', $filtros['etiqueta']));
        exit;
    }

    /**
     * Base de laboratorio (2026-12-17): la base de seguimiento de
     * laboratorio del Hospital Central LNS, una fila por muestra (ver
     * BaseLaboratorio). ADMIN ve todas las IPRESS; un REGISTRADOR, la suya.
     */
    public function baseLaboratorio(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR');
        $filtros = $this->filtrosBaseLaboratorio();

        $this->vista('reportes/base-laboratorio', [
            'tituloVista'      => 'Base de laboratorio',
            'rutaActual'       => 'reportes',
            'vistaAncha'       => true,
            'filtros'          => $filtros,
            'esAdmin'          => Auth::tieneRol('ADMIN'),
            'redes'            => RedSalud::ordenadas(),
            'establecimientos' => Establecimiento::todos('nombre'),
            'filas'            => BaseLaboratorio::filas($filtros),
        ]);
    }

    /** La base de laboratorio en .xlsx: encabezado de una fila en A1 y la hoja "Información". */
    public function exportarBaseLaboratorio(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR');
        $filtros = $this->filtrosBaseLaboratorio();
        $filas = BaseLaboratorio::filas($filtros);

        $datos = [];
        foreach ($filas as $i => $f) {
            $datos[] = [
                $i + 1, $f['codigo'], $f['establecimiento'], $f['anio'], $f['mes'], $f['semana'], $f['historia'],
                $f['nombre'], $f['dni'], $f['sexo'], $f['edad'], $f['condicion'], $f['grado'], $f['situacion_pnp'], $f['unidad'],
                $f['telefono'], $f['direccion'], $f['distrito'], $f['departamento'], $f['lugar_infeccion'],
                $f['cie10'], $f['diagnostico'], $f['tipo_dx'], $f['inicio_sintomas'], $f['notificacion'],
                $f['hospitalizado'], $f['fecha_ingreso'], $f['servicio'], $f['cama'], $f['fecha_egreso'], $f['condicion_egreso'],
                $f['numero'], $f['tipo_muestra'], $f['prueba'], $f['fecha_toma'], $f['resultado'], $f['fecha_resultado'], $f['detalle'],
                $f['entrega'], $f['fecha_entrega'],
            ];
        }
        $texto = fn(string $titulo, int $anchoMax = 30) => ['titulo' => $titulo, 'anchoMax' => $anchoMax];
        $centro = fn(string $titulo) => ['titulo' => $titulo, 'tipo' => 'centro'];
        $fecha = fn(string $titulo) => ['titulo' => $titulo, 'tipo' => 'fecha'];
        $entero = fn(string $titulo) => ['titulo' => $titulo, 'tipo' => 'entero'];

        $libro = $this->libro('Base de laboratorio');
        $libro->hoja('Laboratorio')
            ->tabla([
                $entero('N.°'), $texto('Ficha VIGÍA SPNP'), $texto('Establecimiento', 36), $entero('Año'), $centro('Mes'), $entero('SE'), $texto('H.C.'),
                $texto('Apellidos y nombres', 36), $texto('DNI'), $centro('Sexo'), $centro('Edad'), $centro('Condición'), $centro('Grado'), $centro('Situación'), $texto('Unidad', 30),
                $texto('Teléfono'), $texto('Dirección', 40), $texto('Distrito (domicilio)', 24), $texto('Departamento (domicilio)', 20), $texto('Lugar probable de infección', 36),
                $centro('CIE-10'), $texto('Enfermedad', 40), $centro('Tipo de diagnóstico'), $fecha('Inicio de síntomas'), $fecha('Notificación'),
                $centro('Hospitalizado'), $fecha('Fecha de ingreso'), $texto('Servicio', 26), $centro('N.° de cama'), $fecha('Fecha de egreso'), $centro('Condición de egreso'),
                $entero('N.° de muestra'), $texto('Tipo de muestra', 26), $texto('Prueba', 30), $fecha('Toma de muestra'), $texto('Resultado', 26), $fecha('Fecha de resultado'), $texto('Detalle del resultado', 40),
                $centro('Entrega del resultado'), $fecha('Fecha de entrega'),
            ], $datos, ['congelar' => true, 'filtro' => true, 'vacio' => 'Sin casos en el periodo']);

        $establecimiento = $filtros['establecimiento_id'] ? Establecimiento::buscar($filtros['establecimiento_id']) : null;
        $redNombre = $filtros['red_id'] ? (RedSalud::buscar($filtros['red_id'])['nombre'] ?? '') : '';
        $libro->hoja('Información')
            ->membrete(self::MEMBRETE_PNP)
            ->titulo(mb_strtoupper(BaseLaboratorio::NOMBRE))
            ->datos([
                'Periodo'         => $filtros['etiqueta'] . ' (del ' . fechaIsoADmy($filtros['rango'][0]) . ' al ' . fechaIsoADmy($filtros['rango'][1]) . ')',
                'Macrorregión / red' => $redNombre ?: 'Todas',
                'Establecimiento' => $establecimiento['nombre'] ?? 'Todos',
                'Casos'           => count(array_unique(array_column($filas, 'id'))),
                'Filas (muestras)' => count($filas),
            ], 1)
            ->nota('Fichas MINSA de enfermedades transmisibles y registros de otras enfermedades, no anulados, incluidos los descartados, por semana epidemiológica de notificación. '
                . 'EDA, IRA, neumonía, SOB y asma no van uno por uno. VIH/SIDA y gestante con VIH / niño expuesto van con las iniciales del paciente.')
            ->nota('Una fila por muestra o prueba; el caso sin muestras registradas va en una fila con esas columnas vacías. Del dengue se toman las pruebas marcadas del panel de laboratorio de la ficha. '
                . 'Fecha de ingreso, fecha y condición de egreso: las de la ficha cuando las trae; si no, las del bloque de hospitalización y la fecha de alta de «Observaciones adicionales (PNP)». '
                . 'Condición de egreso «Fallecido» cuando la ficha marca la defunción.');
        $libro->descargar('base_laboratorio_' . preg_replace('/[^0-9A-Za-z]+/', '_', $filtros['etiqueta']));
        exit;
    }

    /** Filtros de la sábana; un REGISTRADOR solo ve su establecimiento. */
    private function filtrosBaseLaboratorio(): array
    {
        $filtros = $this->leerFiltrosSabana();
        if (Auth::tieneRol('REGISTRADOR')) {
            $filtros['red_id'] = null;
            $filtros['establecimiento_id'] = (int) (Auth::usuario()['establecimiento_id'] ?? 0) ?: null;
        }

        return $filtros;
    }

    /**
     * Filtros de la sábana: un año completo (hasta la SE actual si es el año
     * en curso) o un rango de SE que puede cruzar de año, más red y
     * establecimiento opcionales.
     *
     * @return array{periodo: string, desde: int[], hasta: int[], rango: string[], etiqueta: string, red_id: ?int, establecimiento_id: ?int, usuario: array}
     */
    private function leerFiltrosSabana(): array
    {
        $texto = fn(string $clave): string => is_string($_GET[$clave] ?? null) ? trim($_GET[$clave]) : '';
        $entero = fn(string $clave, int $defecto): int => ctype_digit($texto($clave)) ? (int) $texto($clave) : $defecto;
        $actual = semanaEpidemiologica(date('Y-m-d'));
        $tope = fn(array $se): array => $se[0] * 100 + $se[1] > $actual['anio'] * 100 + $actual['semana'] ? [$actual['anio'], $actual['semana']] : $se;
        $anioValido = fn(int $anio): int => $anio >= 2000 && $anio <= $actual['anio'] ? $anio : $actual['anio'];

        $periodo = $texto('periodo') === 'rango' ? 'rango' : 'anio';
        if ($periodo === 'rango') {
            $anioDesde = $anioValido($entero('anio_desde', $actual['anio']));
            $anioHasta = $anioValido($entero('anio_hasta', $actual['anio']));
            $desde = [$anioDesde, max(1, min(semanasEpidemiologicasDelAnio($anioDesde), $entero('se_desde', 1)))];
            $hasta = [$anioHasta, max(1, min(semanasEpidemiologicasDelAnio($anioHasta), $entero('se_hasta', $actual['semana'])))];
            if ($desde > $hasta) {
                [$desde, $hasta] = [$hasta, $desde];
            }
            $desde = $tope($desde);
            $hasta = $tope($hasta);
        } else {
            $anio = $anioValido($entero('anio', $actual['anio']));
            $desde = [$anio, 1];
            $hasta = $tope([$anio, semanasEpidemiologicasDelAnio($anio)]);
        }
        $etiqueta = $desde[0] === $hasta[0]
            ? 'SE ' . $desde[1] . '-' . $hasta[1] . ' ' . $hasta[0]
            : 'SE ' . $desde[1] . ' ' . $desde[0] . ' a SE ' . $hasta[1] . ' ' . $hasta[0];

        return [
            'periodo'            => $periodo,
            'desde'              => $desde,
            'hasta'              => $hasta,
            'rango'              => [ListadoMuerteFetalNeonatal::rangoDeSemana(...$desde)[0], ListadoMuerteFetalNeonatal::rangoDeSemana(...$hasta)[1]],
            'etiqueta'           => $etiqueta,
            'red_id'             => $entero('red_id', 0) ?: null,
            'establecimiento_id' => $entero('establecimiento_id', 0) ?: null,
            'usuario'            => Auth::usuario(),
        ];
    }

    /**
     * EDAs e IRAs para NOTI (CDC-MINSA), 2026-11-26: las casillas de los
     * formularios semanales de NOTI ya calculadas desde los registros de la
     * semana de un establecimiento, para copiarlas (ver ConsolidadoPnp::noti).
     */
    public function notiPnp(): void
    {
        $filtros = ListadoMuerteFetalNeonatal::filtros($_GET, Auth::usuario());

        $this->vista('reportes/noti', [
            'tituloVista'      => 'EDAs e IRAs para NOTI',
            'rutaActual'       => 'reportes',
            'vistaAncha'       => true,
            'filtros'          => $filtros,
            'establecimientos' => Establecimiento::todos('nombre'),
            'puedeElegirEstablecimiento' => !Auth::tieneRol('REGISTRADOR'),
            'encabezado'       => FormatoPnp::encabezado($filtros['establecimiento_id']),
            'rangoSemana'      => ListadoMuerteFetalNeonatal::rangoDeSemana($filtros['anio'], $filtros['semana']),
            'datos'            => ConsolidadoPnp::noti($filtros),
        ]);
    }

    /** Las mismas tablas en .xlsx: por cada lugar probable de infección, EDAs y luego IRAs. */
    public function exportarNotiPnp(): void
    {
        $filtros = ListadoMuerteFetalNeonatal::filtros($_GET, Auth::usuario());
        $datos = ConsolidadoPnp::noti($filtros);
        $libro = $this->cabeceraPnp($this->libro('EDAs e IRAs para NOTI'), ConsolidadoPnp::NOTI, FormatoPnp::encabezado($filtros['establecimiento_id']), $filtros);
        $celda = fn(array $tabla, string $fila, string $columna) => $tabla[$fila][$columna] ?? 0;

        if (!$datos['lugares']) {
            $libro->nota('Sin EDAs ni IRAs registradas en la semana.');
        }
        foreach ($datos['lugares'] as $lugar) {
            $libro->seccion(mb_strtoupper('Lugar probable de infección: ' . ($lugar['nombre'] ?: 'no registrado')));
            $columnasEda = [['titulo' => 'Edad']];
            foreach (['acuosa' => 'Diarrea acuosa', 'disenterica' => 'Diarrea disentérica'] as $tipo => $grupo) {
                foreach (['casos' => 'N.º de casos', 'hosp' => 'N.º de hospitalizaciones', 'def' => 'N.º de defunciones'] as $medida => $titulo) {
                    $columnasEda[] = ['titulo' => $titulo, 'grupo' => $grupo, 'tipo' => 'entero', 'ancho' => 14];
                }
            }
            $filasEda = [];
            foreach (ConsolidadoPnp::NOTI_EDADES_EDA as $clave => $etiqueta) {
                $fila = [$etiqueta];
                foreach (['acuosa', 'disenterica'] as $tipo) {
                    foreach (['casos', 'hosp', 'def'] as $medida) {
                        $fila[] = $celda($lugar['eda'], $clave, "$tipo.$medida");
                    }
                }
                $filasEda[] = $fila;
            }
            $libro->tabla($columnasEda, $filasEda);

            $columnasIra = [['titulo' => 'Edad']];
            foreach (ConsolidadoPnp::NOTI_COLUMNAS_IRA as $clave => $titulo) {
                $columnasIra[] = ['titulo' => $titulo, 'grupo' => in_array($clave, ['iras', 'sob_asma'], true) ? null : 'Neumonías', 'tipo' => 'entero', 'ancho' => 13];
            }
            $filasIra = [];
            foreach (ConsolidadoPnp::notiFilasIra(!empty($lugar['ampliada']) || !empty($lugar['extra'])) as $clave => [$etiqueta, $columnas]) {
                $fila = [$etiqueta];
                foreach (array_keys(ConsolidadoPnp::NOTI_COLUMNAS_IRA) as $columna) {
                    $fila[] = in_array($columna, $columnas, true) ? $celda($lugar['ira'], $clave, $columna) : '';
                }
                $filasIra[] = $fila;
            }
            $libro->tabla($columnasIra, $filasIra);
            if (!empty($lugar['extra']) && empty($lugar['ampliada'])) {
                $libro->nota('IRAS de 5 años a más y SOB/ASMA de 05 años a más aparecen porque se registraron casos: si su NOTI tiene esas casillas, cópielas; si no, van solo en el consolidado del Área.');
            }
        }
        $libro->nota('Etnia, grupo étnico y procedencia: completarlos en NOTI. Las fichas de cólera no van aquí: se notifican en la notificación individual.');
        if ($datos['sin_gravedad']) {
            $libro->nota('Faltan en las tablas ' . count($datos['sin_gravedad']) . ' neumonía(s) de menores de 5 años sin indicar si es grave: '
                . implode(', ', array_column($datos['sin_gravedad'], 'codigo')) . '. Corrígelas y vuelve a descargar.');
        }
        if ($datos['sin_edad']) {
            $libro->nota('Faltan ' . count($datos['sin_edad']) . ' registro(s) sin edad: ' . implode(', ', array_column($datos['sin_edad'], 'codigo')) . '.');
        }
        $libro->descargar('noti_edas_iras_' . $filtros['anio'] . '_SE' . str_pad((string) $filtros['semana'], 2, '0', STR_PAD_LEFT));
        exit;
    }

    /**
     * Registro semanal consolidado del Área de Epidemiología PNP (2026-10-21):
     * EDA, cólera, IRA, neumonía, SOB y asma contados de los casos de la
     * semana (ver ConsolidadoPnp).
     */
    public function consolidadoPnp(): void
    {
        $filtros = ListadoMuerteFetalNeonatal::filtros($_GET, Auth::usuario());

        $this->vista('reportes/consolidado-pnp', [
            'tituloVista'      => 'Registro consolidado',
            'rutaActual'       => 'reportes',
            'vistaAncha'       => true,
            'filtros'          => $filtros,
            'establecimientos' => Establecimiento::todos('nombre'),
            'puedeElegirEstablecimiento' => !Auth::tieneRol('REGISTRADOR'),
            'encabezado'       => FormatoPnp::encabezado($filtros['establecimiento_id']),
            'rangoSemana'      => ListadoMuerteFetalNeonatal::rangoDeSemana($filtros['anio'], $filtros['semana']),
            'datos'            => ConsolidadoPnp::semana($filtros),
        ]);
    }

    /**
     * El consolidado en .xlsx (2026-10-30; antes CSV): las tres tablas, una
     * debajo de otra como en el formato, con los encabezados de tres niveles
     * (grupo, medida y edad) combinados y una fila de totales.
     */
    public function exportarConsolidadoPnp(): void
    {
        $filtros = ListadoMuerteFetalNeonatal::filtros($_GET, Auth::usuario());
        $datos = ConsolidadoPnp::semana($filtros);
        $libro = $this->cabeceraPnp($this->libro(ConsolidadoPnp::NOMBRE), ConsolidadoPnp::NOMBRE, FormatoPnp::encabezado($filtros['establecimiento_id']), $filtros);
        $titulos = ['eda' => 'Consolidado semanal de casos de EDA y cólera', 'ira' => 'Consolidado semanal de IRA, asma y SOB', 'neumonia' => 'Neumonía (5 años a más)'];

        foreach (ConsolidadoPnp::columnas() as $nombre => $grupos) {
            $columnas = [
                ['titulo' => 'T', 'grupo' => 'Situación', 'tipo' => 'centro', 'ancho' => 6],
                ['titulo' => 'F', 'grupo' => 'Situación', 'tipo' => 'marca'],
                ['titulo' => 'A/C', 'grupo' => 'Situación', 'tipo' => 'marca'],
                ['titulo' => 'P', 'grupo' => 'Situación', 'tipo' => 'marca'],
                ['titulo' => 'Provincia', 'anchoMax' => 18],
                ['titulo' => 'Distrito', 'anchoMax' => 18],
            ];
            foreach ($grupos as $grupo => $contenido) {
                foreach ($contenido as $etiqueta => $valor) {
                    foreach (is_array($valor) ? array_keys($valor) : [null] as $edad) {
                        $columnas[] = $edad === null
                            ? ['titulo' => $etiqueta, 'grupo' => $grupo, 'tipo' => 'entero', 'ancho' => 7]
                            : ['titulo' => $edad, 'grupo' => [$grupo, $etiqueta], 'tipo' => 'entero', 'ancho' => 6];
                    }
                }
            }
            $claves = ConsolidadoPnp::clavesDe($grupos);
            $filas = [];
            $totales = array_fill_keys($claves, 0);
            foreach ($datos[$nombre] as $fila) {
                $filas[] = array_merge(
                    [ConsolidadoPnp::marcaTitular($fila['situacion']), $fila['situacion'] === 'F', $fila['situacion'] === 'AC', $fila['situacion'] === 'P', $fila['provincia'], $fila['distrito']],
                    array_map(fn($clave) => $fila['n'][$clave] ?? '', $claves)
                );
                foreach ($claves as $clave) {
                    $totales[$clave] += (int) ($fila['n'][$clave] ?? 0);
                }
            }
            $libro->seccion(mb_strtoupper($titulos[$nombre]))
                ->tabla($columnas, $filas, [
                    'totales' => $filas ? array_merge(['Total', '', '', '', '', ''], array_values($totales)) : null,
                    'vacio'   => 'Sin casos en la semana',
                ]);
        }
        $libro->nota('Situación: T titular (ACT actividad, RET retiro, DISP disponibilidad; X si no se registró), F familiar, A/C alumno o cadete, P particular. '
            . 'Desde la SE ' . EdaIraDiario::VIGENTE_DESDE[1] . ' de ' . EdaIraDiario::VIGENTE_DESDE[0] . ', EDA, disentería, IRA, neumonía, SOB y asma salen del formulario de EDAs e IRAs (desde la ' . EdaIraDiario::textoSemanalDesde() . ', disponibilidad va en ACT y no se reportan particulares) '
            . '(provincia y distrito del establecimiento); antes, de los registros por paciente. El cólera sale de la ficha A00.');
        $libro->descargar('registro_consolidado_' . $filtros['anio'] . '_SE' . str_pad((string) $filtros['semana'], 2, '0', STR_PAD_LEFT));
        exit;
    }

    /** Formato de registro diario para la vigilancia de febriles (2026-10-21). */
    /**
     * $delDia (menú "Registro de febriles", 2026-10-21): la misma hoja en
     * /febriles, abierta en el día de hoy si no se pide otra semana o día.
     */
    public function febriles(bool $delDia = false): void
    {
        if ($delDia && !isset($_GET['anio']) && !isset($_GET['semana']) && !isset($_GET['dia'])) {
            $_GET['dia'] = date('Y-m-d');
        }
        $filtros = ListadoMuerteFetalNeonatal::filtros($_GET, Auth::usuario());
        $rango = ListadoMuerteFetalNeonatal::rangoDeSemana($filtros['anio'], $filtros['semana']);
        $dia = $this->diaDeLaSemana($rango);
        $febriles = Enfermedad::buscarPorCie10(\App\Models\Cie10Vigilancia::REGISTRO_FEBRILES);

        $this->vista('reportes/febriles', [
            'tituloVista'      => $delDia ? 'Registro de febriles' : 'Registro diario de febriles',
            'rutaActual'       => $delDia ? 'febriles' : 'reportes',
            'base'             => $delDia ? '/febriles' : '/reportes/febriles',
            'vistaAncha'       => true,
            'filtros'          => $filtros,
            'dia'              => $dia,
            'establecimientos' => Establecimiento::todos('nombre'),
            'puedeElegirEstablecimiento' => !Auth::tieneRol('REGISTRADOR'),
            'encabezado'       => FormatoPnp::encabezado($filtros['establecimiento_id']),
            'rangoSemana'      => $rango,
            'casos'            => FormatoPnp::febriles($filtros, $dia),
            'febrilesId'       => $febriles ? (int) $febriles['id'] : null,
            // Negativa diaria (2026-11-09): solo con un establecimiento elegido.
            'estadoDias'       => $filtros['establecimiento_id'] ? FebrilesSinCasos::estadoDias($filtros['establecimiento_id'], $rango[0], $rango[1]) : [],
            'negativaDia'      => $filtros['establecimiento_id'] && $dia ? FebrilesSinCasos::buscar($filtros['establecimiento_id'], $dia) : null,
            'puedeNotificarSinFebriles' => Auth::tieneRol('ADMIN', 'REGISTRADOR'),
            // Sin atención (2026-11-11): solo IPRESS de nivel I.
            'puedeSinAtencion' => $filtros['establecimiento_id'] && FebrilesSinCasos::esNivelI(Establecimiento::buscar((int) $filtros['establecimiento_id'])['categoria'] ?? null),
        ]);
    }

    /**
     * "Hoy no hubo febriles" (POST, 2026-11-09): negativa diaria del registro
     * de febriles. Solo con un establecimiento, un día de la semana elegida
     * que no sea futuro y sin febriles registrados: se vuelve a contar acá,
     * no se confía en lo que mostraba la pantalla. tipo=SIN_ATENCION (día
     * sin atención, 2026-11-11) solo para IPRESS de nivel I. Pasado el día
     * siguiente se acepta igual, como tardía.
     */
    public function notificarSinFebriles(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR');
        [$filtros, $dia, $volver] = $this->leerDiaFebriles();
        $tipo = ($_POST['tipo'] ?? '') === 'SIN_ATENCION' ? 'SIN_ATENCION' : 'SIN_FEBRILES';
        $establecimiento = $filtros['establecimiento_id'] ? Establecimiento::buscar($filtros['establecimiento_id']) : null;

        if (!$establecimiento) {
            Flash::set('Elige un establecimiento para notificar el día sin febriles.');
        } elseif ($dia === null || $dia > date('Y-m-d')) {
            Flash::set('Elige un día de la semana que no sea futuro.');
        } elseif ($tipo === 'SIN_ATENCION' && !FebrilesSinCasos::esNivelI($establecimiento['categoria'] ?? null)) {
            Flash::set('Solo las IPRESS de nivel I notifican días sin atención: las de nivel II y III reportan todos los días.');
        } elseif (FormatoPnp::febriles(array_merge($filtros, ['usuario' => ['rol' => 'ADMIN']]), $dia)) {
            Flash::set('Ese día ya tiene febriles registrados: no puede notificarse ' . FebrilesSinCasos::TIPOS[$tipo] . '.');
        } else {
            FebrilesSinCasos::registrar($filtros['establecimiento_id'], $dia, (int) Auth::usuario()['id'], $tipo);
            Flash::set('Día ' . fechaIsoADmy($dia) . ' notificado ' . FebrilesSinCasos::TIPOS[$tipo]
                . (FebrilesSinCasos::esTardia($dia, date('Y-m-d H:i:s')) ? ', fuera de plazo (vencía el ' . fechaIsoADmy(FebrilesSinCasos::plazo($dia)) . ').' : '.'));
        }
        header('Location: ' . $volver);
        exit;
    }

    /** Deja sin efecto la negativa del día (POST): su autor o un ADMIN. */
    public function anularSinFebriles(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR');
        [$filtros, $dia, $volver] = $this->leerDiaFebriles();

        $negativa = $filtros['establecimiento_id'] && $dia ? FebrilesSinCasos::buscar($filtros['establecimiento_id'], $dia) : null;
        $usuario = Auth::usuario();
        if (!$negativa || $negativa['anulada_en'] !== null) {
            Flash::set('No hay una notificación sin febriles activa para ese día.');
        } elseif (!Auth::tieneRol('ADMIN') && (int) $negativa['usuario_id'] !== (int) $usuario['id']) {
            Flash::set('Solo quien notificó el día sin febriles, o un administrador, puede anularlo.');
        } else {
            FebrilesSinCasos::anular((int) $negativa['id'], (int) $usuario['id']);
            Flash::set('Notificación ' . (FebrilesSinCasos::TIPOS[$negativa['tipo']] ?? 'sin febriles') . ' del ' . fechaIsoADmy($dia) . ' anulada.');
        }
        header('Location: ' . $volver);
        exit;
    }

    /**
     * Filtros, día y URL de regreso de los POST del día sin febriles. Con el
     * CSRF vencido redirige ahí y termina.
     *
     * @return array{0: array, 1: ?string, 2: string}
     */
    private function leerDiaFebriles(): array
    {
        $filtros = ListadoMuerteFetalNeonatal::filtros($_POST, Auth::usuario());
        $dia = $this->diaDeLaSemana(ListadoMuerteFetalNeonatal::rangoDeSemana($filtros['anio'], $filtros['semana']), $_POST);
        $base = ($_POST['base'] ?? '') === '/reportes/febriles' ? '/reportes/febriles' : '/febriles';
        $volver = $base . '?' . http_build_query(['anio' => $filtros['anio'], 'semana' => $filtros['semana'], 'establecimiento_id' => $filtros['establecimiento_id'] ?? '', 'dia' => $dia ?? '']);
        if (!Csrf::valido($_POST['csrf_token'] ?? null)) {
            Flash::set('La sesión del formulario expiró. Vuelve a intentarlo.');
            header('Location: ' . $volver);
            exit;
        }

        return [$filtros, $dia, $volver];
    }

    public function exportarFebriles(): void
    {
        $filtros = ListadoMuerteFetalNeonatal::filtros($_GET, Auth::usuario());
        $dia = $this->diaDeLaSemana(ListadoMuerteFetalNeonatal::rangoDeSemana($filtros['anio'], $filtros['semana']));
        $casos = FormatoPnp::febriles($filtros, $dia);
        $encabezado = FormatoPnp::encabezado($filtros['establecimiento_id']);
        $estadoDia = $filtros['establecimiento_id'] && $dia ? (FebrilesSinCasos::estadoDias($filtros['establecimiento_id'], $dia, $dia)[$dia] ?? null) : null;
        $vacio = $dia ? 'Sin febriles registrados ese día' : 'Sin febriles registrados en la semana';
        if ($estadoDia && $estadoDia['negativa']) {
            $negativa = $estadoDia['negativa'];
            $vacio = mb_strtoupper(FebrilesSinCasos::TIPOS[$negativa['tipo']]) . ': notificado el ' . fechaIsoADmy(substr((string) $negativa['creado_en'], 0, 10))
                . ' por ' . $negativa['usuario_nombre'] . ($estadoDia['tardia'] ? ' (fuera de plazo)' : '');
        } elseif ($estadoDia && $estadoDia['auto']) {
            $vacio = 'SIN ATENCIÓN: ' . $estadoDia['auto'];
        }

        $filas = [];
        foreach ($casos as $i => $c) {
            $filas[] = [
                $i + 1, $c['grado'], $c['act_ret'], (bool) $c['familiar'], $c['historia'], $c['fecha'], $c['nombre'], $c['dni'],
                $c['sexo'] === 'M' ? $c['edad'] : '', $c['sexo'] === 'F' ? $c['edad'] : '', $c['direccion'], $c['distrito'],
                $c['temperatura'], $c['cie10'], $c['diagnostico'], $c['servicio'], $c['codigo'],
            ];
        }

        $this->libro(FormatoPnp::FEBRILES)
            ->membrete(self::MEMBRETE_PNP)
            ->titulo(mb_strtoupper(FormatoPnp::FEBRILES))
            ->datos([
                'Dirección de salud' => 'DIRSAPOL', 'Red de salud' => $encabezado['red'], 'Establecimiento' => $encabezado['establecimiento'] ?: 'Todos',
                'Semana N.°' => $this->textoSemana($filtros), 'Día' => $dia ? fechaIsoADmy($dia) : 'Toda la semana',
            ], 3)
            ->tabla([
                ['titulo' => 'N.°', 'tipo' => 'centro'],
                ['titulo' => 'Grado', 'grupo' => 'Condición del usuario'],
                ['titulo' => 'ACT/RET', 'grupo' => 'Condición del usuario', 'tipo' => 'centro'],
                ['titulo' => 'F', 'grupo' => 'Condición del usuario', 'tipo' => 'marca'],
                ['titulo' => 'H.CL'],
                ['titulo' => 'Fecha', 'tipo' => 'fecha'],
                ['titulo' => 'Apellidos y nombres', 'anchoMax' => 32],
                ['titulo' => 'DNI'],
                ['titulo' => 'M', 'grupo' => 'Edad', 'tipo' => 'entero'],
                ['titulo' => 'F', 'grupo' => 'Edad', 'tipo' => 'entero'],
                ['titulo' => 'Dirección', 'anchoMax' => 32],
                ['titulo' => 'Distrito de residencia', 'anchoMax' => 20],
                ['titulo' => 'Temperatura', 'tipo' => 'decimal'],
                ['titulo' => 'Dx CIE-10', 'tipo' => 'centro'],
                ['titulo' => 'Diagnóstico', 'anchoMax' => 32],
                ['titulo' => 'Servicio', 'anchoMax' => 20],
                ['titulo' => 'Registro VIGÍA SPNP'],
            ], $filas, ['congelar' => true, 'filtro' => true, 'vacio' => $vacio])
            ->descargar('registro_febriles_' . $filtros['anio'] . '_SE' . str_pad((string) $filtros['semana'], 2, '0', STR_PAD_LEFT) . ($dia ? '_' . $dia : ''));
        exit;
    }

    /** ?dia= dentro de la semana elegida, o null (toda la semana). */
    private function diaDeLaSemana(array $rango, ?array $origen = null): ?string
    {
        $dia = fechaIsoValida((string) (($origen ?? $_GET)['dia'] ?? ''));

        return $dia !== null && $dia >= $rango[0] && $dia <= $rango[1] ? $dia : null;
    }

    /** Libro .xlsx de un reporte, firmado con el usuario que lo descarga. */
    private function libro(string $titulo): LibroXlsx
    {
        return new LibroXlsx($titulo, (string) (Auth::usuario()['nombre'] ?? ''));
    }

    /** Cabecera de los formatos del Área de Epidemiología PNP. */
    private function cabeceraPnp(LibroXlsx $libro, string $titulo, array $encabezado, array $filtros): LibroXlsx
    {
        return $libro->membrete(self::MEMBRETE_PNP)
            ->titulo(mb_strtoupper($titulo))
            ->datos([
                'Código de establecimiento' => $encabezado['codigo'],
                'Semana de notificación'    => $this->textoSemana($filtros),
                'Cabecera de red'           => $encabezado['red'],
                'Establecimiento'           => $encabezado['establecimiento'] ?: 'Todos',
                'Tipo de establecimiento'   => $encabezado['categoria'],
            ], 3);
    }

    /** "SE 43 - 2026 (del 25/10 al 31/10)". */
    private function textoSemana(array $filtros): string
    {
        [$desde, $hasta] = ListadoMuerteFetalNeonatal::rangoDeSemana($filtros['anio'], $filtros['semana']);
        return 'SE ' . $filtros['semana'] . ' - ' . $filtros['anio'] . ' (del ' . date('d/m', strtotime($desde)) . ' al ' . date('d/m', strtotime($hasta)) . ')';
    }

    /**
     * Notifica la semana sin casos (POST). Solo con un establecimiento, una
     * semana existente y no futura, y ningún caso P96 no anulado en ella: se
     * vuelve a contar acá, no se confía en lo que mostraba la pantalla.
     */
    public function notificarSinCasosMuerteFetalNeonatal(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR');
        $filtros = ListadoMuerteFetalNeonatal::filtros($_POST, Auth::usuario());
        $volver = '/reportes/muerte-fetal-neonatal?' . http_build_query(['anio' => $filtros['anio'], 'semana' => $filtros['semana'], 'establecimiento_id' => $filtros['establecimiento_id'] ?? '']);
        if (!Csrf::valido($_POST['csrf_token'] ?? null)) {
            Flash::set('La sesión del formulario expiró. Vuelve a intentarlo.');
            header('Location: ' . $volver);
            exit;
        }

        $enfermedad = Enfermedad::buscarPorCie10(ListadoMuerteFetalNeonatal::CIE10);
        $semanaPedida = [(int) ($_POST['anio'] ?? 0), (int) ($_POST['semana'] ?? 0)];
        if (!$enfermedad || !$filtros['establecimiento_id'] || !Establecimiento::buscar($filtros['establecimiento_id'])) {
            Flash::set('Elige un establecimiento para notificar la semana sin casos.');
        } elseif ($semanaPedida !== [$filtros['anio'], $filtros['semana']]) {
            Flash::set('No se puede notificar una semana epidemiológica inexistente o futura.');
        } elseif (ListadoMuerteFetalNeonatal::casos(array_merge($filtros, ['usuario' => ['rol' => 'ADMIN']]))) {
            Flash::set('Esta semana ya tiene muertes fetales o neonatales notificadas: no puede notificarse sin casos.');
        } else {
            NotificacionNegativa::registrar((int) $enfermedad['id'], $filtros['establecimiento_id'], $filtros['anio'], $filtros['semana'], (int) Auth::usuario()['id']);
            Flash::set('Semana ' . $filtros['semana'] . ' de ' . $filtros['anio'] . ' notificada sin casos.');
        }
        header('Location: ' . $volver);
        exit;
    }

    /** Deja sin efecto la notificación sin casos (POST): su autor o un ADMIN. */
    public function anularSinCasosMuerteFetalNeonatal(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR');
        $filtros = ListadoMuerteFetalNeonatal::filtros($_POST, Auth::usuario());
        $volver = '/reportes/muerte-fetal-neonatal?' . http_build_query(['anio' => $filtros['anio'], 'semana' => $filtros['semana'], 'establecimiento_id' => $filtros['establecimiento_id'] ?? '']);
        if (!Csrf::valido($_POST['csrf_token'] ?? null)) {
            Flash::set('La sesión del formulario expiró. Vuelve a intentarlo.');
            header('Location: ' . $volver);
            exit;
        }

        $enfermedad = Enfermedad::buscarPorCie10(ListadoMuerteFetalNeonatal::CIE10);
        $negativa = ($enfermedad && $filtros['establecimiento_id'])
            ? NotificacionNegativa::buscar((int) $enfermedad['id'], $filtros['establecimiento_id'], $filtros['anio'], $filtros['semana'])
            : null;
        $usuario = Auth::usuario();
        if (!$negativa || $negativa['anulada_en'] !== null) {
            Flash::set('No hay una notificación sin casos activa para esa semana.');
        } elseif (!Auth::tieneRol('ADMIN') && (int) $negativa['usuario_id'] !== (int) $usuario['id']) {
            Flash::set('Solo quien notificó la semana sin casos, o un administrador, puede anularla.');
        } else {
            NotificacionNegativa::anular((int) $negativa['id'], (int) $usuario['id']);
            Flash::set('Notificación sin casos anulada.');
        }
        header('Location: ' . $volver);
        exit;
    }

    /**
     * Periodo (por fecha de notificación; por defecto, del 1 del mes a hoy) y
     * establecimiento. Un REGISTRADOR queda fijo en el suyo.
     *
     * @return array{desde: string, hasta: string, establecimiento_id: ?int, usuario: array}
     */
    private function leerFiltrosBusquedaActivaVih(): array
    {
        $usuario = Auth::usuario();
        $desde = fechaIsoValida((string) ($_GET['desde'] ?? '')) ?: date('Y-m-01');
        $hasta = fechaIsoValida((string) ($_GET['hasta'] ?? '')) ?: date('Y-m-d');
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        $establecimientoId = Auth::tieneRol('REGISTRADOR')
            ? (int) $usuario['establecimiento_id']
            : (!empty($_GET['establecimiento_id']) ? (int) $_GET['establecimiento_id'] : null);

        return ['desde' => $desde, 'hasta' => $hasta, 'establecimiento_id' => $establecimientoId ?: null, 'usuario' => $usuario];
    }

    /**
     * Filtros del consolidado: enfermedad, filas, columnas y periodo por SE
     * (4 SE, 12 SE, año o un rango, que puede cruzar de año). Acepta los
     * parámetros viejos (agrupar_por) de enlaces guardados.
     */
    private function leerFiltros(): array
    {
        $dims = Consolidado::dimensiones();
        $texto = fn(string $clave): string => is_string($_GET[$clave] ?? null) ? trim($_GET[$clave]) : '';
        $compat = ['semana' => 'se', 'establecimiento' => 'establecimiento', 'red' => 'red', 'clasificacion' => 'clasificacion', 'categoria_pnp' => 'categoria_pnp', 'nivel' => 'nivel'];

        $filas = $texto('filas') ?: ($compat[$texto('agrupar_por')] ?? 'establecimiento');
        $filas = isset($dims[$filas]) ? $filas : 'establecimiento';
        $columnas = $texto('columnas') === '' && $texto('agrupar_por') === '' ? 'clasificacion' : $texto('columnas');
        $columnas = isset($dims[$columnas]) && $dims[$columnas]['columna'] && $columnas !== $filas ? $columnas : null;

        $actual = semanaEpidemiologica(date('Y-m-d'));
        $periodo = in_array($texto('periodo'), ['4', '12', 'anio', 'rango'], true) ? $texto('periodo') : ($texto('se_desde') !== '' ? 'rango' : 'anio');
        if ($periodo === 'rango') {
            $desde = [(int) $texto('anio_desde') ?: $actual['anio'], max(1, min(53, (int) $texto('se_desde') ?: 1))];
            $hasta = [(int) $texto('anio_hasta') ?: $actual['anio'], max(1, min(53, (int) $texto('se_hasta') ?: $actual['semana']))];
            $desde[1] = min($desde[1], semanasEpidemiologicasDelAnio($desde[0]));
            $hasta[1] = min($hasta[1], semanasEpidemiologicasDelAnio($hasta[0]));
            if ($desde > $hasta) {
                [$desde, $hasta] = [$hasta, $desde];
            }
        } elseif ($periodo === 'anio') {
            $desde = [$actual['anio'], 1];
            $hasta = [$actual['anio'], $actual['semana']];
        } else {
            $inicio = semanaEpidemiologica(date('Y-m-d', strtotime('-' . (7 * ((int) $periodo - 1)) . ' days')));
            $desde = [$inicio['anio'], $inicio['semana']];
            $hasta = [$actual['anio'], $actual['semana']];
        }
        // Mapa (2026-12-15): siempre por departamento de la IPRESS y sin columnas;
        // así la descarga en Excel del mapa es la misma tabla que se ve al costado.
        $modo = in_array($texto('modo'), ['grafico', 'mapa'], true) ? $texto('modo') : 'tabla';
        if ($modo === 'mapa') {
            $filas = 'departamento';
            $columnas = null;
        }
        $etiquetaPeriodo = 'SE ' . $desde[1] . ($desde[0] !== $hasta[0] ? ' · ' . $desde[0] : '') . '–' . $hasta[1] . ' · ' . $hasta[0];

        $enfermedadId = ctype_digit($texto('enfermedad_id')) ? (int) $texto('enfermedad_id') : null;
        // Diagnóstico (2026-12-17): solo si es una opción de la ficha elegida;
        // al cambiar de enfermedad el valor viejo se descarta.
        $diagnostico = $enfermedadId && $texto('dx') !== ''
            && in_array($texto('dx'), array_column(Consolidado::opcionesDiagnostico($enfermedadId), 'valor'), true) ? $texto('dx') : null;

        return [
            'enfermedad_id'   => $enfermedadId,
            'diagnostico'     => $diagnostico,
            'categorias'      => Caso::leerCategorias($_GET['cat'] ?? null),
            'filas'           => $filas,
            'columnas'        => $columnas,
            'periodo'         => $periodo,
            'desde'           => $desde,
            'hasta'           => $hasta,
            'etiquetaPeriodo' => $etiquetaPeriodo,
            'modo'            => $modo,
            // Tipo de gráfico pedido; la vista lo valida contra los que tienen
            // sentido para la agrupación (barras, líneas, dona, pirámide).
            'grafico'         => in_array($texto('grafico'), ['barras', 'lineas', 'dona', 'piramide'], true) ? $texto('grafico') : '',
        ];
    }
}
