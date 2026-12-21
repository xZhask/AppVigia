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
 * Desde EdaIraDiario::SEMANAL_DESDE (2026-12-21) se guarda la semana completa;
 * ahí «día» es el domingo de la SE. Igual en las SE 48 a 50 que la IPRESS no
 * empezó por día (EdaIraDiario::esSemanalPara()).
 */
class EdaIraController extends Controller
{
    public const TITULO = 'EDAs e IRAs';

    public function index(): void
    {
        Auth::exigirRol('ADMIN', 'REGISTRADOR');
        [$establecimientoId, $dia] = $this->leerEstablecimientoYDia($_GET);
        $dia ??= $this->diaPorDefecto($establecimientoId);
        // Desde la semana de transición; si la IPRESS no la reporta con el
        // formulario, bloqueo() lo explica.
        $dia = max($dia, EdaIraDiario::primerDiaPosible());
        if (EdaIraDiario::esSemanalEnFecha($establecimientoId, $dia)) {
            $semana = $establecimientoId ? $this->semanaDe($establecimientoId, $dia) : null;
            $this->mostrar($establecimientoId, $dia, $semana['conteos'] ?? [], [], $semana['registro'] ?? null, $semana);
            return;
        }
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

        $semanal = EdaIraDiario::esSemanalEnFecha($establecimientoId, $dia);
        // Un formulario abierto antes del cambio trae un solo día: guardarlo
        // como semana borraría los demás.
        if ($semanal !== (($_POST['periodo'] ?? '') === 'SEMANA')) {
            Flash::set('No se guardó: el formulario de esta semana cambió desde que lo abriste. Revísalo (ahora aparece ' . ($semanal ? 'el total de la semana' : 'por día') . ') y vuelve a guardar.');
            header('Location: ' . $volver);
            exit;
        }

        [$conteos, $errores] = $this->leerConteos($_POST['n'] ?? [], $semanal);
        $errores = array_merge($errores, EdaIraDiario::errores($conteos));
        if ($errores) {
            $semana = $semanal ? $this->semanaDe($establecimientoId, $dia) : null;
            $this->mostrar($establecimientoId, $dia, $conteos, $errores, $semanal ? $semana['registro'] : EdaIraDiario::delDia($establecimientoId, $dia), $semana);
            return;
        }

        if ($semanal) {
            $se = semanaEpidemiologica($dia);
            EdaIraDiario::guardarSemana($establecimientoId, $se['anio'], $se['semana'], (int) Auth::usuario()['id'], $conteos);
            $casos = $this->semanaDe($establecimientoId, $dia)['casos'];
            Flash::set('EDAs e IRAs de la SE ' . $se['semana'] . ' guardadas: ' . ($casos ? $casos . ' caso(s).' : 'semana sin casos.'));
            header('Location: ' . $volver);
            exit;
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

    private function semanaDe(int $establecimientoId, string $dia): array
    {
        $se = semanaEpidemiologica($dia);

        return EdaIraDiario::semana($establecimientoId, $se['anio'], $se['semana']);
    }

    /**
     * Sin fecha pedida: hoy o, si la semana anterior es semanal, aún se cierra
     * a tiempo (domingo y lunes por la mañana) y no está guardada, esa.
     */
    private function diaPorDefecto(?int $establecimientoId): string
    {
        $objetivo = NotificacionSemanal::semanaObjetivo();
        if ($establecimientoId && EdaIraDiario::esSemanalPara($establecimientoId, $objetivo['anio'], $objetivo['semana'])
            && in_array(EdaIraDiario::semana($establecimientoId, $objetivo['anio'], $objetivo['semana'])['estado'], ['PEND', 'PARCIAL'], true)) {
            return inicioSemanaEpidemiologica($objetivo['anio'], $objetivo['semana'])->format('Y-m-d');
        }

        return date('Y-m-d');
    }

    /**
     * Semanas que se pueden abrir, de la más reciente a la más antigua: las
     * últimas 27 desde la de transición, más la pedida.
     *
     * @return array<string, string> domingo => texto
     */
    private function semanas(?int $establecimientoId, string $dia): array
    {
        $domingo = fn(string $fecha): \DateTimeImmutable => (new \DateTimeImmutable($fecha))->modify('-' . date('w', strtotime($fecha)) . ' days');
        $fechas = [];
        for ($d = $domingo(date('Y-m-d')), $i = 0; $i < 27 && $d->format('Y-m-d') >= EdaIraDiario::primerDiaPosible(); $d = $d->modify('-7 days'), $i++) {
            $fechas[] = $d->format('Y-m-d');
        }
        $fechas[] = $domingo($dia)->format('Y-m-d');
        rsort($fechas);
        $lista = [];
        foreach (array_unique($fechas) as $f) {
            $se = semanaEpidemiologica($f);
            $lista[$f] = 'SE ' . $se['semana'] . ' de ' . $se['anio'] . ' · ' . date('d/m', strtotime($f)) . ' al ' . date('d/m', strtotime($f . ' +6 days'))
                . match (true) {
                    !$establecimientoId, EdaIraDiario::esSemanalPara($establecimientoId, $se['anio'], $se['semana']) => '',
                    EdaIraDiario::diarioPara($establecimientoId, $se['anio'], $se['semana']) => ' (por día)',
                    default => ' (por paciente)',
                };
        }

        return $lista;
    }

    /** Por qué no se puede guardar ese día, o null si se puede. */
    private function bloqueo(int $establecimientoId, string $dia): ?string
    {
        if ($dia > date('Y-m-d')) {
            return 'Ese día o esa semana aún no empieza.';
        }
        if (!EdaIraDiario::diarioParaFecha($establecimientoId, $dia)) {
            $se = semanaEpidemiologica($dia);
            if (EdaIraDiario::esTransicion($se['anio'], $se['semana'])) {
                return 'La SE ' . $se['semana'] . ' de este establecimiento ya tiene EDAs o IRAs registradas por paciente: esa semana se cuenta con esos registros. '
                    . 'El formulario de la SE ' . $se['semana'] . ' es solo para las IPRESS que no las registraron.';
            }
            return 'El formulario de EDAs e IRAs rige desde el ' . fechaIsoADmy(EdaIraDiario::primerDia()) . ' (SE ' . EdaIraDiario::VIGENTE_DESDE[1] . '). Las semanas anteriores se registraron por paciente.';
        }
        $se = semanaEpidemiologica($dia);
        $cierre = NotificacionSemanal::deSemana($establecimientoId, $se['anio'], $se['semana']);
        if ($cierre && $cierre['anulada_en'] === null) {
            return 'La SE ' . $se['semana'] . ' ya está cerrada en Notificación semanal: para corregirla hay que reabrirla.';
        }

        return null;
    }

    private function mostrar(?int $establecimientoId, string $dia, array $conteos, array $errores, ?array $registro, ?array $datosSemana = null): void
    {
        $se = semanaEpidemiologica($dia);
        $rango = ListadoMuerteFetalNeonatal::rangoDeSemana($se['anio'], $se['semana']);
        $semanal = EdaIraDiario::esSemanalPara($establecimientoId, $se['anio'], $se['semana']);
        if ($semanal) {
            $dia = $rango[0];
        }

        $this->vista('eda-ira/index', [
            'tituloVista'      => self::TITULO,
            'rutaActual'       => 'eda-ira',
            'vistaAncha'       => true,
            'establecimientoId' => $establecimientoId,
            'dia'              => $dia,
            'semanal'          => $semanal,
            'datosSemana'      => $datosSemana,
            'semanas'          => $this->semanas($establecimientoId, $dia),
            'semana'           => $se,
            'rangoSemana'      => $rango,
            'establecimientos' => Establecimiento::todos('nombre'),
            'puedeElegirEstablecimiento' => !Auth::tieneRol('REGISTRADOR'),
            'encabezado'       => FormatoPnp::encabezado($establecimientoId),
            'estadoDias'       => $establecimientoId && !$semanal ? EdaIraDiario::estadoDias($establecimientoId, $rango[0], $rango[1]) : [],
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
    private function leerConteos(mixed $entrada, bool $semanal): array
    {
        $conteos = [];
        $invalidos = 0;
        $menores = [];
        $casillas = EdaIraDiario::casillas();
        $tipos = $semanal ? EdaIraDiario::BENEFICIARIOS_SEMANAL + EdaIraDiario::BENEFICIARIOS_ANTERIORES : EdaIraDiario::todosLosBeneficiarios();
        foreach (array_keys($tipos) as $beneficiario) {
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
                . ($semanal ? '; los demás casos van en Familiar.' : '; los demás casos van en Familiar o Particular.');
        }

        return [$conteos, $errores];
    }
}
