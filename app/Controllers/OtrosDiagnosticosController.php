<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\LibroXlsx;
use App\Models\Caso;
use App\Models\Cie10Vigilancia;
use App\Models\DiagnosticoSinVigilancia;
use App\Models\Establecimiento;
use App\Models\Persona;

/**
 * Diagnósticos no sujetos a vigilancia (2026-12-10,
 * PLAN_DIAGNOSTICOS_NO_VIGILANCIA.md): la lista de registros de hipertensión
 * y obesidad por establecimiento y periodo, el resumen por mes, sexo y grupo
 * de edad, y el historial de un paciente. Sin plazos ni "día sin casos": el
 * registro es voluntario.
 *
 * Alcance como febriles: el REGISTRADOR ve su establecimiento; el ADMIN,
 * todos; el JEFE_RED, solo lectura de su red (rutas en Auth::RUTAS_JEFE_RED).
 */
class OtrosDiagnosticosController extends Controller
{
    public const TITULO = 'Diagnósticos no sujetos a vigilancia';
    private const CONDICIONES = [
        'EFECTIVO' => 'Efectivo PNP', 'DERECHOHABIENTE' => 'Derechohabiente',
        'PARTICULAR' => 'Particular', 'EN_FORMACION' => 'En formación',
    ];

    public function index(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR', 'JEFE_RED');
        $filtros = $this->filtros();
        $registros = DiagnosticoSinVigilancia::registros($filtros);
        $enfermedad = DiagnosticoSinVigilancia::enfermedad();
        $persona = $filtros['persona_id'] ? Persona::buscar($filtros['persona_id']) : null;

        $this->vista('otros-diagnosticos/index', [
            'tituloVista'      => self::TITULO,
            'rutaActual'       => 'otros-diagnosticos',
            'vistaAncha'       => true,
            'filtros'          => $filtros,
            'pestana'          => ($_GET['vista'] ?? '') === 'resumen' && !$persona ? 'resumen' : 'lista',
            'registros'        => $registros,
            'resumen'          => DiagnosticoSinVigilancia::resumen($registros),
            'persona'          => $persona,
            'establecimientos' => $this->establecimientosVisibles(),
            'puedeElegirEstablecimiento' => !Auth::tieneRol('REGISTRADOR'),
            'puedeRegistrar'   => $enfermedad && Auth::tieneRol('ADMIN', 'REGISTRADOR'),
            'enfermedadId'     => $enfermedad ? (int) $enfermedad['id'] : null,
            'condiciones'      => self::CONDICIONES,
        ]);
    }

    /** Excel de la lista (o del historial) y, en otra hoja, el resumen. */
    public function exportar(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR', 'JEFE_RED');
        $filtros = $this->filtros();
        $registros = DiagnosticoSinVigilancia::registros($filtros);
        $resumen = DiagnosticoSinVigilancia::resumen($registros);
        $persona = $filtros['persona_id'] ? Persona::buscar($filtros['persona_id']) : null;
        $establecimiento = $filtros['establecimiento_id'] ? Establecimiento::buscar($filtros['establecimiento_id']) : null;

        $datos = [
            'Establecimiento' => $establecimiento['nombre'] ?? (Caso::redDelJefe(Auth::usuario()) !== null ? 'Todos los de la red' : 'Todos'),
            'Periodo'         => $persona ? 'Todos los registros del paciente' : fechaIsoADmy($filtros['desde']) . ' al ' . fechaIsoADmy($filtros['hasta']),
            'Diagnóstico'     => DiagnosticoSinVigilancia::GRUPOS[$filtros['grupo']]['nombre'] ?? 'Todos',
        ];
        if ($persona) {
            $datos['Paciente'] = trim($persona['apellido_paterno'] . ' ' . $persona['apellido_materno'] . ', ' . $persona['nombres']);
        }

        $filas = [];
        foreach ($registros as $i => $r) {
            $v = $r['valores'];
            $filas[] = [
                $i + 1, $r['fecha_notif'], $r['establecimiento'], (string) $r['n_historia_clinica'],
                $this->nombre($r), (string) $r['num_doc'], $r['edad_anios'], (string) $r['sexo'],
                self::CONDICIONES[$r['condicion']] ?? (string) $r['condicion'],
                $r['cie10_dx'], Cie10Vigilancia::nombreDiagnostico((string) $r['cie10_dx']) ?? '',
                $this->numero($v['nov_pa_sistolica'] ?? null), $this->numero($v['nov_pa_diastolica'] ?? null),
                $v['nov_hta_tipo_caso'] ?? '', $v['nov_hta_tratamiento'] ?? '',
                $this->numero($v['nov_peso'] ?? null), $this->numero($v['nov_talla'] ?? null), $this->numero($v['nov_imc'] ?? null),
                $v['nov_imc_clasificacion'] ?? '', $this->numero($v['nov_perimetro_abdominal'] ?? null), $r['codigo'],
            ];
        }

        $libro = (new LibroXlsx(self::TITULO, (string) (Auth::usuario()['nombre'] ?? '')))
            ->hoja($persona ? 'Historial' : 'Registros')
            ->titulo(mb_strtoupper(self::TITULO))
            ->datos($datos, 2)
            ->tabla([
                ['titulo' => 'N.°', 'tipo' => 'centro'],
                ['titulo' => 'Fecha de atención', 'tipo' => 'fecha'],
                ['titulo' => 'Establecimiento', 'anchoMax' => 28],
                ['titulo' => 'H. C.'],
                ['titulo' => 'Apellidos y nombres', 'anchoMax' => 32],
                ['titulo' => 'Documento'],
                ['titulo' => 'Edad (años)', 'tipo' => 'entero'],
                ['titulo' => 'Sexo', 'tipo' => 'centro'],
                ['titulo' => 'Condición'],
                ['titulo' => 'CIE-10', 'tipo' => 'centro'],
                ['titulo' => 'Diagnóstico', 'anchoMax' => 32],
                ['titulo' => 'PA sistólica', 'grupo' => 'Hipertensión arterial', 'tipo' => 'entero'],
                ['titulo' => 'PA diastólica', 'grupo' => 'Hipertensión arterial', 'tipo' => 'entero'],
                ['titulo' => 'Tipo de caso', 'grupo' => 'Hipertensión arterial'],
                ['titulo' => 'Con tratamiento', 'grupo' => 'Hipertensión arterial', 'tipo' => 'centro'],
                ['titulo' => 'Peso (kg)', 'grupo' => 'Obesidad', 'tipo' => 'decimal'],
                ['titulo' => 'Talla (cm)', 'grupo' => 'Obesidad', 'tipo' => 'decimal'],
                ['titulo' => 'IMC', 'grupo' => 'Obesidad', 'tipo' => 'decimal'],
                ['titulo' => 'Clasificación', 'grupo' => 'Obesidad'],
                ['titulo' => 'Perímetro abdominal (cm)', 'grupo' => 'Obesidad', 'tipo' => 'decimal'],
                ['titulo' => 'Registro VIGÍA SPNP'],
            ], $filas, ['congelar' => true, 'filtro' => true, 'vacio' => 'Sin registros para este filtro']);

        if (!$persona) {
            $libro->hoja('Resumen')->titulo('RESUMEN · ' . mb_strtoupper(self::TITULO))->datos($datos, 2);
            foreach ($this->gruposDelResumen($resumen) as $grupo => $nombre) {
                $libro->seccion($nombre . ': ' . ($resumen['total'][$grupo] ?? 0) . ' atenciones, ' . ($resumen['personas'][$grupo] ?? 0) . ' personas')
                    ->tabla(
                        [['titulo' => 'Grupo de edad'], ['titulo' => 'Hombres', 'tipo' => 'entero'], ['titulo' => 'Mujeres', 'tipo' => 'entero'], ['titulo' => 'Total', 'tipo' => 'entero']],
                        array_map(fn(array $f) => [$f[0], $f[1], $f[2], $f[3]], $this->filasSexoEdad($resumen, $grupo))
                    )
                    ->espacio();
            }
            $libro->seccion('Atenciones por mes')->tabla(
                array_merge([['titulo' => 'Mes']], array_map(fn($n) => ['titulo' => $n, 'tipo' => 'entero'], array_values($this->gruposDelResumen($resumen)))),
                array_map(fn($mes) => array_merge([$mes], array_map(fn($g) => $resumen['meses'][$mes][$g] ?? 0, array_keys($this->gruposDelResumen($resumen)))), array_keys($resumen['meses'])),
                ['vacio' => 'Sin registros']
            );
        }

        $libro->descargar('otros_diagnosticos_' . ($persona ? 'historial_' . (int) $persona['id'] : $filtros['desde'] . '_' . $filtros['hasta']));
        exit;
    }

    /**
     * Filas del resumen por grupo de edad de un diagnóstico:
     * [etiqueta, hombres, mujeres, total], con la fila de totales al final.
     */
    public static function filasSexoEdad(array $resumen, string $grupo): array
    {
        $filas = [];
        $totales = ['M' => 0, 'F' => 0, 'T' => 0];
        $etiquetas = array_merge(array_column(DiagnosticoSinVigilancia::GRUPOS_EDAD, 0), ['Sin edad']);
        foreach ($etiquetas as $etiqueta) {
            $celda = $resumen['sexo_edad'][$grupo][$etiqueta] ?? [];
            $total = array_sum($celda);
            if ($etiqueta === 'Sin edad' && $total === 0) {
                continue;
            }
            $filas[] = [$etiqueta, $celda['M'] ?? 0, $celda['F'] ?? 0, $total];
            $totales['M'] += $celda['M'] ?? 0;
            $totales['F'] += $celda['F'] ?? 0;
            $totales['T'] += $total;
        }
        $filas[] = ['Total', $totales['M'], $totales['F'], $totales['T']];

        return $filas;
    }

    /** Los grupos de GRUPOS (nombre por clave); si el filtro eligió uno, solo ese. */
    public function gruposDelResumen(array $resumen): array
    {
        $grupo = $this->filtros()['grupo'];
        $nombres = array_map(fn($g) => $g['nombre'], DiagnosticoSinVigilancia::GRUPOS);

        return $grupo !== '' ? array_intersect_key($nombres, [$grupo => true]) : $nombres;
    }

    /**
     * Filtros con el alcance del rol: el REGISTRADOR, su establecimiento; el
     * JEFE_RED, su red (y un establecimiento solo si es de ella). Periodo por
     * defecto: el mes en curso. Con ?persona_id= (historial), todas las
     * fechas.
     *
     * @return array{establecimiento_id: ?int, red_id: ?int, desde: string, hasta: string, grupo: string, persona_id: ?int}
     */
    private function filtros(): array
    {
        $usuario = Auth::usuario();
        $hoy = date('Y-m-d');
        $desde = fechaIsoValida((string) ($_GET['desde'] ?? '')) ?? date('Y-m-01');
        $hasta = fechaIsoValida((string) ($_GET['hasta'] ?? '')) ?? $hoy;
        if ($hasta > $hoy) {
            $hasta = $hoy;
        }
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        $grupo = (string) ($_GET['grupo'] ?? '');
        if (!isset(DiagnosticoSinVigilancia::GRUPOS[$grupo])) {
            $grupo = '';
        }

        $establecimientoId = !empty($_GET['establecimiento_id']) ? (int) $_GET['establecimiento_id'] : null;
        $redId = Caso::redDelJefe($usuario);
        if ($usuario['rol'] === 'REGISTRADOR') {
            $establecimientoId = (int) $usuario['establecimiento_id'] ?: -1;
        } elseif ($redId !== null && $establecimientoId !== null
            && !in_array($establecimientoId, array_map('intval', array_column($this->establecimientosVisibles(), 'id')), true)) {
            $establecimientoId = null;
        }
        $personaId = !empty($_GET['persona_id']) ? (int) $_GET['persona_id'] : null;

        return [
            'establecimiento_id' => $establecimientoId,
            'red_id'             => $redId,
            'desde'              => $personaId ? '' : $desde,
            'hasta'              => $personaId ? '' : $hasta,
            'desde_form'         => $desde,
            'hasta_form'         => $hasta,
            'grupo'              => $grupo,
            'persona_id'         => $personaId,
        ];
    }

    /** Establecimientos del selector: todos para el ADMIN, los de su red para el JEFE_RED. */
    private function establecimientosVisibles(): array
    {
        static $lista = null;
        if ($lista === null) {
            $redId = Caso::redDelJefe(Auth::usuario());
            $lista = array_values(array_filter(
                Establecimiento::todos('nombre'),
                fn(array $e) => $redId === null || (int) $e['red_id'] === $redId
            ));
        }

        return $lista;
    }

    private function nombre(array $r): string
    {
        return trim(trim($r['apellido_paterno'] . ' ' . $r['apellido_materno']) . ', ' . $r['nombres'], ' ,');
    }

    private function numero(mixed $valor): float|string
    {
        return is_numeric($valor) ? (float) $valor : '';
    }
}
