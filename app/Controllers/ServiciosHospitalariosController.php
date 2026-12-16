<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Flash;
use App\Models\ServicioHospitalario;

/**
 * Catálogos › Establecimientos › Servicios de hospitalización (2026-12-16):
 * la lista de "Servicio" que piden las fichas cuando el paciente está
 * hospitalizado. Se desactiva en vez de borrarse (las fichas la referencian).
 */
class ServiciosHospitalariosController extends Controller
{
    private const RUTA = 'catalogos/servicios';

    public function index(): void
    {
        Auth::exigirRol('ADMIN');

        $this->vista('catalogos/servicios/index', [
            'tituloVista' => 'Servicios de hospitalización',
            'rutaActual'  => self::RUTA,
            'servicios'   => ServicioHospitalario::ordenados(),
        ]);
    }

    public function nuevo(): void
    {
        Auth::exigirRol('ADMIN');

        $this->formulario(['id' => null, 'nombre' => '', 'activo' => 1], []);
    }

    public function crear(): void
    {
        Auth::exigirRol('ADMIN');
        $this->exigirCsrf();

        [$datos, $errores] = $this->validar($_POST, null);
        if (!empty($errores)) {
            $this->formulario($datos + ['id' => null], $errores);
            return;
        }

        ServicioHospitalario::crear($datos);
        Flash::set('Servicio registrado: ' . $datos['nombre']);
        header('Location: /catalogos/servicios');
        exit;
    }

    public function editar(string $id): void
    {
        Auth::exigirRol('ADMIN');

        $servicio = ServicioHospitalario::buscar((int) $id);
        if (!$servicio) {
            Flash::set('El servicio solicitado no existe.');
            header('Location: /catalogos/servicios');
            exit;
        }

        $this->formulario($servicio, []);
    }

    public function actualizar(string $id): void
    {
        Auth::exigirRol('ADMIN');
        $this->exigirCsrf();

        [$datos, $errores] = $this->validar($_POST, (int) $id);
        if (!empty($errores)) {
            $this->formulario($datos + ['id' => $id], $errores);
            return;
        }

        ServicioHospitalario::actualizar((int) $id, $datos);
        Flash::set('Servicio actualizado: ' . $datos['nombre']);
        header('Location: /catalogos/servicios');
        exit;
    }

    public function alternarActivo(string $id): void
    {
        Auth::exigirRol('ADMIN');
        $this->exigirCsrf();

        $servicio = ServicioHospitalario::buscar((int) $id);
        if ($servicio) {
            ServicioHospitalario::actualizar((int) $id, ['activo' => $servicio['activo'] ? 0 : 1]);
            Flash::set($servicio['activo'] ? 'Servicio desactivado.' : 'Servicio activado.');
        }

        header('Location: /catalogos/servicios');
        exit;
    }

    private function formulario(array $servicio, array $errores): void
    {
        $this->vista('catalogos/servicios/formulario', [
            'tituloVista' => empty($servicio['id']) ? 'Nuevo servicio de hospitalización' : 'Editar servicio de hospitalización',
            'rutaActual'  => self::RUTA,
            'servicio'    => $servicio,
            'errores'     => $errores,
        ]);
    }

    private function validar(array $entrada, ?int $id): array
    {
        $datos = [
            'nombre' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($entrada['nombre'] ?? ''))), 0, 80),
            'activo' => isset($entrada['activo']) ? 1 : 0,
        ];

        $errores = [];
        if ($datos['nombre'] === '') {
            $errores['nombre'] = 'El nombre es obligatorio.';
        } elseif (mb_strtolower($datos['nombre']) === 'otro' || mb_strtolower($datos['nombre']) === 'otros') {
            $errores['nombre'] = '"Otro" ya aparece siempre al final de la lista, con un campo para especificarlo.';
        } else {
            $existente = ServicioHospitalario::buscarPorNombre($datos['nombre']);
            if ($existente && (int) $existente['id'] !== $id) {
                $errores['nombre'] = 'Ya existe un servicio con ese nombre.';
            }
        }

        return [$datos, $errores];
    }

    private function exigirCsrf(): void
    {
        if (!Csrf::valido($_POST['csrf_token'] ?? null)) {
            Flash::set('La sesión del formulario expiró. Vuelve a intentarlo.');
            header('Location: /catalogos/servicios');
            exit;
        }
    }
}
