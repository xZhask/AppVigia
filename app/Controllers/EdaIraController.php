<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Flash;
use App\Models\EdaIraDiario;
use App\Models\Establecimiento;
use App\Models\FormatoPnp;
use App\Models\ListadoMuerteFetalNeonatal;
use App\Models\NotificacionSemanal;

/**
 * Formulario diario de EDAs e IRAs (2026-12-15, ver EdaIraDiario): cada
 * establecimiento reporta cada día los conteos por tipo de beneficiario. El
 * REGISTRADOR, el de su establecimiento; el ADMIN, el de cualquiera. Se
 * corrige el día mientras su semana no esté cerrada en Notificación semanal.
 */
class EdaIraController extends Controller
{
    public const TITULO = 'EDAs e IRAs';

    public function index(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR');
        [$establecimientoId, $dia] = $this->leerEstablecimientoYDia($_GET);
        $dia ??= date('Y-m-d');
        // Desde la semana de transición; si la IPRESS no la reporta con el
        // formulario, bloqueo() lo explica.
        $dia = max($dia, EdaIraDiario::primerDiaPosible());
        $registro = $establecimientoId ? EdaIraDiario::delDia($establecimientoId, $dia) : null;

        $this->mostrar($establecimientoId, $dia, $registro ? EdaIraDiario::conteos((int) $registro['id']) : [], [], $registro);
    }

    /** POST: guarda el día completo (todas las pestañas). */
    public function guardar(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR');
        [$establecimientoId, $dia] = $this->leerEstablecimientoYDia($_POST);
        $volver = '/eda-ira?' . http_build_query(['establecimiento_id' => $establecimientoId ?? '', 'dia' => $dia ?? '']);
        if (!Csrf::valido($_POST['csrf_token'] ?? null)) {
            Flash::set('La sesión del formulario expiró. Vuelve a intentarlo.');
            header('Location: ' . $volver);
            exit;
        }
        if (!$establecimientoId || $dia === null) {
            Flash::set('Elige el establecimiento y el día.');
            header('Location: ' . $volver);
            exit;
        }
        $bloqueo = $this->bloqueo($establecimientoId, $dia);
        if ($bloqueo !== null) {
            Flash::set($bloqueo);
            header('Location: ' . $volver);
            exit;
        }

        [$conteos, $errores] = $this->leerConteos($_POST['n'] ?? []);
        $errores = array_merge($errores, EdaIraDiario::errores($conteos));
        if ($errores) {
            $this->mostrar($establecimientoId, $dia, $conteos, $errores, EdaIraDiario::delDia($establecimientoId, $dia));
            return;
        }

        EdaIraDiario::guardar($establecimientoId, $dia, (int) Auth::usuario()['id'], $conteos);
        $casos = 0;
        foreach (EdaIraDiario::estadoDias($establecimientoId, $dia, $dia) as $estado) {
            $casos = $estado['casos'];
        }
        Flash::set('EDAs e IRAs del ' . fechaIsoADmy($dia) . ' guardadas: ' . ($casos ? $casos . ' caso(s).' : 'día sin casos.'));
        header('Location: ' . $volver);
        exit;
    }

    /** Por qué no se puede guardar ese día, o null si se puede. */
    private function bloqueo(int $establecimientoId, string $dia): ?string
    {
        if ($dia > date('Y-m-d')) {
            return 'No se reporta un día futuro.';
        }
        if (!EdaIraDiario::diarioParaFecha($establecimientoId, $dia)) {
            $se = semanaEpidemiologica($dia);
            if (EdaIraDiario::esTransicion($se['anio'], $se['semana'])) {
                return 'La SE ' . $se['semana'] . ' de este establecimiento ya tiene EDAs o IRAs registradas por paciente: esa semana se cuenta con esos registros. '
                    . 'El formulario diario de la SE ' . $se['semana'] . ' es solo para las IPRESS que no las registraron.';
            }
            return 'El formulario diario rige desde el ' . fechaIsoADmy(EdaIraDiario::primerDia()) . ' (SE ' . EdaIraDiario::VIGENTE_DESDE[1] . '). Las semanas anteriores se registraron por paciente.';
        }
        $se = semanaEpidemiologica($dia);
        $cierre = NotificacionSemanal::deSemana($establecimientoId, $se['anio'], $se['semana']);
        if ($cierre && $cierre['anulada_en'] === null) {
            return 'La SE ' . $se['semana'] . ' ya está cerrada en Notificación semanal: para corregir este día hay que reabrirla.';
        }

        return null;
    }

    private function mostrar(?int $establecimientoId, string $dia, array $conteos, array $errores, ?array $registro): void
    {
        $se = semanaEpidemiologica($dia);
        $rango = ListadoMuerteFetalNeonatal::rangoDeSemana($se['anio'], $se['semana']);

        $this->vista('eda-ira/index', [
            'tituloVista'      => self::TITULO,
            'rutaActual'       => 'eda-ira',
            'vistaAncha'       => true,
            'establecimientoId' => $establecimientoId,
            'dia'              => $dia,
            'semana'           => $se,
            'rangoSemana'      => $rango,
            'establecimientos' => Establecimiento::todos('nombre'),
            'puedeElegirEstablecimiento' => !Auth::tieneRol('REGISTRADOR'),
            'encabezado'       => FormatoPnp::encabezado($establecimientoId),
            'estadoDias'       => $establecimientoId ? EdaIraDiario::estadoDias($establecimientoId, $rango[0], $rango[1]) : [],
            'registro'         => $registro,
            'conteos'          => $conteos,
            'iraAmpliada'      => EdaIraDiario::ampliada($establecimientoId),
            'errores'          => $errores,
            'bloqueo'          => $establecimientoId ? $this->bloqueo($establecimientoId, $dia) : null,
        ]);
    }

    /**
     * Establecimiento (el suyo, para un REGISTRADOR) y día válido de la
     * petición.
     *
     * @return array{0: ?int, 1: ?string}
     */
    private function leerEstablecimientoYDia(array $origen): array
    {
        $usuario = Auth::usuario();
        $establecimientoId = ($usuario['rol'] ?? '') === 'REGISTRADOR'
            ? (int) $usuario['establecimiento_id']
            : (int) ($origen['establecimiento_id'] ?? 0);
        if ($establecimientoId && !Establecimiento::buscar($establecimientoId)) {
            $establecimientoId = 0;
        }

        return [$establecimientoId ?: null, fechaIsoValida(is_string($origen['dia'] ?? null) ? $origen['dia'] : '')];
    }

    /**
     * n[beneficiario][formulario][fila][columna] del POST: enteros de 0 a
     * 9999; vacío es 0. Solo las casillas que existen.
     *
     * @return array{0: array, 1: string[]}
     */
    private function leerConteos(mixed $entrada): array
    {
        $conteos = [];
        $invalidos = 0;
        $menores = [];
        $casillas = EdaIraDiario::casillas();
        foreach (array_keys(EdaIraDiario::todosLosBeneficiarios()) as $beneficiario) {
            foreach ((array) (is_array($entrada) ? ($entrada[$beneficiario] ?? []) : []) as $formulario => $filas) {
                foreach ((array) $filas as $fila => $columnas) {
                    foreach ((array) $columnas as $columna => $valor) {
                        if (!isset($casillas["$formulario|$fila|$columna"]) || !is_string($valor)) {
                            continue;
                        }
                        $valor = trim($valor);
                        if ($valor === '') {
                            continue;
                        }
                        if (!ctype_digit($valor) || (int) $valor > 9999) {
                            $invalidos++;
                            continue;
                        }
                        if ((int) $valor > 0 && !EdaIraDiario::filaAplica($beneficiario, $formulario, $fila)) {
                            $menores[] = $beneficiario;
                            continue;
                        }
                        $conteos[$beneficiario][$formulario][$fila][$columna] = (int) $valor;
                    }
                }
            }
        }

        $errores = $invalidos ? ["$invalidos casilla(s) con un valor que no es un número entero de 0 a 9999."] : [];
        foreach (array_unique($menores) as $beneficiario) {
            $errores[] = EdaIraDiario::todosLosBeneficiarios()[$beneficiario] . ': solo ' . EdaIraDiario::edadesPosibles($beneficiario)
                . '; los demás casos van en Familiar o Particular.';
        }

        return [$conteos, $errores];
    }
}
