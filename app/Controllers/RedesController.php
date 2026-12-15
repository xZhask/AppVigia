<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Flash;
use App\Models\RedSalud;
use PDOException;

class RedesController extends Controller
{
    private const RUTA = 'catalogos/redes';

    public function index(): void
    {
        Auth::exigirRol('ADMIN');

        $this->vista('catalogos/redes/index', [
            'tituloVista' => 'Macrorregiones / redes',
            'rutaActual'  => self::RUTA,
            'redes'       => RedSalud::ordenadas(),
        ]);
    }

    public function nuevo(): void
    {
        Auth::exigirRol('ADMIN');

        $this->vista('catalogos/redes/formulario', [
            'tituloVista' => 'Nueva macrorregión / red',
            'rutaActual'  => self::RUTA,
            'red'         => ['id' => null, 'nombre' => '', 'diresa' => 'DIRSAPOL'],
            'errores'     => [],
        ]);
    }

    public function crear(): void
    {
        Auth::exigirRol('ADMIN');
        $this->exigirCsrf();

        [$datos, $errores] = $this->validar($_POST);

        if (!empty($errores)) {
            $this->vista('catalogos/redes/formulario', [
                'tituloVista' => 'Nueva macrorregión / red',
                'rutaActual'  => self::RUTA,
                'red'         => $datos + ['id' => null],
                'errores'     => $errores,
            ]);
            return;
        }

        RedSalud::crear($datos);
        Flash::set('Macrorregión / red registrada: ' . $datos['nombre']);
        header('Location: /catalogos/redes');
        exit;
    }

    public function editar(string $id): void
    {
        Auth::exigirRol('ADMIN');

        $red = RedSalud::buscar((int) $id);
        if (!$red) {
            Flash::set('La macrorregión / red solicitada no existe.');
            header('Location: /catalogos/redes');
            exit;
        }

        $this->vista('catalogos/redes/formulario', [
            'tituloVista' => 'Editar macrorregión / red',
            'rutaActual'  => self::RUTA,
            'red'         => $red,
            'errores'     => [],
        ]);
    }

    public function actualizar(string $id): void
    {
        Auth::exigirRol('ADMIN');
        $this->exigirCsrf();

        [$datos, $errores] = $this->validar($_POST);

        if (!empty($errores)) {
            $this->vista('catalogos/redes/formulario', [
                'tituloVista' => 'Editar macrorregión / red',
                'rutaActual'  => self::RUTA,
                'red'         => $datos + ['id' => $id],
                'errores'     => $errores,
            ]);
            return;
        }

        RedSalud::actualizar((int) $id, $datos);
        Flash::set('Macrorregión / red actualizada: ' . $datos['nombre']);
        header('Location: /catalogos/redes');
        exit;
    }

    public function eliminar(string $id): void
    {
        Auth::exigirRol('ADMIN');
        $this->exigirCsrf();

        try {
            RedSalud::eliminar((int) $id);
            Flash::set('Macrorregión / red eliminada.');
        } catch (PDOException $e) {
            Flash::set('No se puede eliminar: hay establecimientos o usuarios que la usan.');
        }

        header('Location: /catalogos/redes');
        exit;
    }

    private function validar(array $entrada): array
    {
        $datos = [
            'nombre' => trim($entrada['nombre'] ?? ''),
            'diresa' => trim($entrada['diresa'] ?? '') ?: 'DIRSAPOL',
        ];

        $errores = [];
        if ($datos['nombre'] === '') {
            $errores['nombre'] = 'El nombre es obligatorio.';
        }

        return [$datos, $errores];
    }

    private function exigirCsrf(): void
    {
        if (!Csrf::valido($_POST['csrf_token'] ?? null)) {
            Flash::set('La sesión del formulario expiró. Vuelve a intentarlo.');
            header('Location: /catalogos/redes');
            exit;
        }
    }
}
