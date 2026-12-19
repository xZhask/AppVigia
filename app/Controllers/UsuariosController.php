<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Flash;
use App\Models\Establecimiento;
use App\Models\ResumenCatalogo;
use App\Models\Usuario;

class UsuariosController extends Controller
{
    private const ROLES = ['ADMIN', 'REGISTRADOR', 'JEFE_RED', 'ESTADISTICA'];
    private const RUTA = 'catalogos/usuarios';

    public function index(): void
    {
        Auth::exigirRol('ADMIN');

        // Rediseño 2026-10-19: último acceso, fichas del año y actividad reciente.
        $anio = semanaEpidemiologica(date('Y-m-d'))['anio'];
        $usuarios = Usuario::conEstablecimiento();
        $registradoresPorEst = [];
        foreach ($usuarios as $u) {
            if ($u['rol'] === 'REGISTRADOR' && $u['activo'] && $u['establecimiento_id']) {
                $registradoresPorEst[(int) $u['establecimiento_id']] = ($registradoresPorEst[(int) $u['establecimiento_id']] ?? 0) + 1;
            }
        }
        $this->vista('catalogos/usuarios/index', [
            'tituloVista'      => 'Usuarios',
            'rutaActual'       => self::RUTA,
            'vistaAncha'       => true,
            'usuarios'         => $usuarios,
            'anio'             => $anio,
            'fichas'           => ResumenCatalogo::fichasPorUsuario($anio),
            'actividad'        => ResumenCatalogo::actividad(),
            'registradoresPorEst' => $registradoresPorEst,
            'establecimientos' => array_values(array_filter(Establecimiento::paraCatalogo(), fn($e) => (bool) $e['activo'])),
            'redes'            => \App\Models\RedSalud::ordenadas(),
        ]);
    }

    public function nuevo(): void
    {
        Auth::exigirRol('ADMIN');

        $this->vista('catalogos/usuarios/formulario', [
            'tituloVista' => 'Nuevo usuario',
            'rutaActual'  => self::RUTA,
            // ?establecimiento_id= llega de "Asignar registrador" en Establecimientos.
            'usuario'     => ['id' => null, 'nombre' => '', 'email' => '', 'rol' => 'REGISTRADOR', 'establecimiento_id' => ctype_digit((string) ($_GET['establecimiento_id'] ?? '')) ? (int) $_GET['establecimiento_id'] : '', 'red_id' => '', 'activo' => 1, 'celular' => ''],
            'establecimientos' => Establecimiento::todos('nombre'),
            'errores'     => [],
        ]);
    }

    public function crear(): void
    {
        Auth::exigirRol('ADMIN');
        $this->exigirCsrf();

        [$datos, $errores] = $this->validar($_POST, null);

        if (!empty($errores)) {
            $this->vista('catalogos/usuarios/formulario', [
                'tituloVista' => 'Nuevo usuario',
                'rutaActual'  => self::RUTA,
                'usuario'     => $datos + ['id' => null],
                'establecimientos' => Establecimiento::todos('nombre'),
                'errores'     => $errores,
            ]);
            return;
        }

        $datos['password_hash'] = password_hash($datos['clave'], PASSWORD_BCRYPT);
        $celular = $datos['celular'];
        unset($datos['clave'], $datos['tipo_doc'], $datos['num_doc'], $datos['apellido_paterno'], $datos['apellido_materno'], $datos['nombres'], $datos['mostrar_manual'], $datos['celular']);

        Usuario::crear($datos);
        // Al crear, vacío no borra el que la persona ya tuviera.
        if ($celular !== null) {
            \App\Models\Persona::actualizar((int) $datos['persona_id'], ['celular' => $celular]);
        }
        Flash::set('Usuario registrado.');
        header('Location: /catalogos/usuarios');
        exit;
    }

    public function editar(string $id): void
    {
        Auth::exigirRol('ADMIN');

        $usuario = Usuario::buscar((int) $id);
        if (!$usuario) {
            Flash::set('El usuario solicitado no existe.');
            header('Location: /catalogos/usuarios');
            exit;
        }
        
        $persona = \App\Models\Persona::buscar((int)$usuario['persona_id']);
        $usuario['tipo_doc'] = $persona['tipo_doc'] ?? '';
        $usuario['num_doc'] = $persona['num_doc'] ?? '';
        $usuario['celular'] = $persona['celular'] ?? '';
        // El recuadro "Apellidos y nombres" muestra la persona del documento,
        // no el nombre de la cuenta.
        $usuario['nombre_persona'] = $persona ? \App\Models\Persona::nombreCompleto($persona) : '';

        $this->vista('catalogos/usuarios/formulario', [
            'tituloVista' => 'Editar usuario',
            'rutaActual'  => self::RUTA,
            'usuario'     => $usuario,
            'establecimientos' => Establecimiento::todos('nombre'),
            'errores'     => [],
        ]);
    }

    public function actualizar(string $id): void
    {
        Auth::exigirRol('ADMIN');
        $this->exigirCsrf();

        [$datos, $errores] = $this->validar($_POST, (int) $id);

        if (!empty($errores)) {
            $this->vista('catalogos/usuarios/formulario', [
                'tituloVista' => 'Editar usuario',
                'rutaActual'  => self::RUTA,
                'usuario'     => $datos + ['id' => $id],
                'establecimientos' => Establecimiento::todos('nombre'),
                'errores'     => $errores,
            ]);
            return;
        }

        if (!empty($datos['clave'])) {
            $datos['password_hash'] = password_hash($datos['clave'], PASSWORD_BCRYPT);
        }
        $celular = $datos['celular'];
        unset($datos['clave'], $datos['tipo_doc'], $datos['num_doc'], $datos['apellido_paterno'], $datos['apellido_materno'], $datos['nombres'], $datos['mostrar_manual'], $datos['celular']);

        Usuario::actualizar((int) $id, $datos);
        // Al editar, el campo viene con el celular actual: vacío lo quita.
        \App\Models\Persona::actualizar((int) $datos['persona_id'], ['celular' => $celular]);
        // Quien se cambia su propio rol vuelve a ingresar para tomar el permiso nuevo.
        if ((int) $id === (int) Auth::usuario()['id'] && $datos['rol'] === Auth::usuario()['rol']) {
            Auth::renovarHuella();
        }
        Flash::set('Usuario actualizado.');
        header('Location: /catalogos/usuarios');
        exit;
    }

    public function alternarActivo(string $id): void
    {
        Auth::exigirRol('ADMIN');
        $this->exigirCsrf();

        if ((int) $id === Auth::usuario()['id']) {
            Flash::set('No puedes desactivar tu propia cuenta.');
            header('Location: /catalogos/usuarios');
            exit;
        }

        $usuario = Usuario::buscar((int) $id);
        $motivo = mb_substr(trim((string) ($_POST['motivo'] ?? '')), 0, 255);
        if ($usuario && $usuario['activo'] && $motivo === '') {
            Flash::set('Indica el motivo para desactivar al usuario.');
        } elseif ($usuario) {
            // Desactivar pide motivo (2026-10-19); reactivar lo borra.
            Usuario::actualizar((int) $id, $usuario['activo'] ? ['activo' => 0, 'motivo_inactivo' => $motivo] : ['activo' => 1, 'motivo_inactivo' => null]);
            Flash::set($usuario['activo'] ? 'Usuario desactivado.' : 'Usuario reactivado.');
        }

        header('Location: /catalogos/usuarios');
        exit;
    }

    /**
     * Transferir a un registrador a otro establecimiento (cambio de
     * colocación, 2026-10-19). Conserva su cuenta; las fichas que ya
     * registró siguen en el establecimiento donde se notificaron.
     */
    public function transferir(string $id): void
    {
        Auth::exigirRol('ADMIN');
        $this->exigirCsrf();

        $usuario = Usuario::buscar((int) $id);
        $destino = Establecimiento::buscar((int) ($_POST['establecimiento_id'] ?? 0));
        if (!$usuario || $usuario['rol'] !== 'REGISTRADOR' || !$usuario['activo']) {
            Flash::set('Solo se puede transferir a un registrador activo.');
        } elseif (!$destino || !$destino['activo']) {
            Flash::set('Elige un establecimiento activo.');
        } elseif ((int) $destino['id'] === (int) $usuario['establecimiento_id']) {
            Flash::set('El registrador ya está en ese establecimiento.');
        } else {
            Usuario::actualizar((int) $id, ['establecimiento_id' => (int) $destino['id']]);
            Flash::set('Registrador transferido a ' . nombreEnOracion($destino['nombre']) . '.');
        }

        header('Location: /catalogos/usuarios');
        exit;
    }

    /**
     * AJAX (ADMIN, 2026-11-09): apellidos y nombres del documento, para que
     * el administrador confirme que es la persona correcta antes de crear el
     * usuario. Misma búsqueda que al guardar (padrón local y luego RENIEC,
     * PersonaService::buscarOCrear), así lo que se ve es lo que se guarda.
     * ?excluir= es el usuario que se edita (no cuenta como duplicado).
     */
    public function buscarPersona(): void
    {
        Auth::exigirRol('ADMIN');
        header('Content-Type: application/json; charset=utf-8');

        $tipoDoc = trim((string) ($_GET['tipo_doc'] ?? ''));
        $numDoc = trim((string) ($_GET['num_doc'] ?? ''));
        $excluir = ctype_digit((string) ($_GET['excluir'] ?? '')) ? (int) $_GET['excluir'] : null;
        if (!in_array($tipoDoc, ['DNI', 'CE', 'PAS', 'PTP'], true) || $numDoc === '' || strlen($numDoc) > 20) {
            echo json_encode(['estado' => 'INVALIDO', 'mensaje' => 'Ingresa el tipo y el número de documento.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if ($tipoDoc === 'DNI' && !preg_match('/^\d{8}$/', $numDoc)) {
            echo json_encode(['estado' => 'INVALIDO', 'mensaje' => 'El DNI tiene 8 dígitos.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $persona = \App\Services\PersonaService::buscarOCrear($tipoDoc, $numDoc);
        if (!$persona) {
            echo json_encode(['estado' => 'NO_ENCONTRADA'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $aviso = null;
        if (Usuario::existePersona((int) $persona['id'], $excluir)) {
            $aviso = 'Esta persona ya tiene un usuario.';
        } elseif (Usuario::existeDocumento($numDoc, $excluir)) {
            $aviso = 'Ya existe un usuario con este número de documento.';
        }
        echo json_encode([
            'estado' => 'ENCONTRADA',
            'nombre' => \App\Models\Persona::nombreCompleto($persona),
            'aviso'  => $aviso,
        ], JSON_UNESCAPED_UNICODE);
    }

    private function validar(array $entrada, ?int $idActual): array
    {
        $datos = [
            'tipo_doc'           => trim($entrada['tipo_doc'] ?? ''),
            'num_doc'            => trim($entrada['num_doc'] ?? ''),
            'email'              => trim($entrada['email'] ?? ''),
            'rol'                => $entrada['rol'] ?? '',
            'establecimiento_id' => ($entrada['establecimiento_id'] ?? '') !== '' ? (int) $entrada['establecimiento_id'] : null,
            'red_id'             => ($entrada['red_id'] ?? '') !== '' ? (int) $entrada['red_id'] : null,
            'clave'              => (string) ($entrada['clave'] ?? ''),
        ];

        $datos['apellido_paterno'] = trim($entrada['apellido_paterno'] ?? '');
        $datos['apellido_materno'] = trim($entrada['apellido_materno'] ?? '');
        $datos['nombres'] = trim($entrada['nombres'] ?? '');
        $datos['mostrar_manual'] = false;

        $errores = [];
        if ($datos['tipo_doc'] === '' || $datos['num_doc'] === '') {
            $errores['documento'] = 'El documento es obligatorio.';
        } else {
            $persona = \App\Services\PersonaService::buscarOCrear($datos['tipo_doc'], $datos['num_doc']);

            if (!$persona && $datos['apellido_paterno'] !== '' && $datos['nombres'] !== '') {
                $persona = \App\Services\PersonaService::crearManual($datos['tipo_doc'], $datos['num_doc'], [
                    'apellido_paterno' => $datos['apellido_paterno'],
                    'apellido_materno' => $datos['apellido_materno'],
                    'nombres'          => $datos['nombres'],
                ]);
            }

            if (!$persona) {
                $errores['documento'] = 'El documento no existe en RENIEC ni en el padrón local. Completa los apellidos y nombres para registrarlo manualmente.';
                $datos['mostrar_manual'] = true;
            } else {
                $datos['persona_id'] = $persona['id'];
                // usuario.nombre es obligatorio (NOT NULL, sin valor por
                // defecto): sin él, el alta fallaba con MySQL en modo estricto.
                $datos['nombre'] = \App\Models\Persona::nombreCompleto($persona);
                if (Usuario::existePersona($datos['persona_id'], $idActual)) {
                    $errores['documento'] = 'Ya existe un usuario asociado a este documento.';
                } elseif (Usuario::existeDocumento($datos['num_doc'], $idActual)) {
                    // Se entra con el número de documento: dos cuentas con el
                    // mismo número (aunque de distinto tipo) no podrían entrar.
                    $errores['documento'] = 'Ya existe un usuario con este número de documento.';
                }
            }
        }

        $datos['celular'] = \App\Models\Persona::normalizarCelular(trim((string) ($entrada['celular'] ?? '')));
        if ($datos['celular'] === false) {
            $errores['celular'] = 'El celular debe tener 9 dígitos y empezar con 9.';
            $datos['celular'] = trim((string) ($entrada['celular'] ?? ''));
        }

        // Opcional desde el 29/10 (se entra con DNI): solo para avisos y para
        // "Olvidé mi contraseña" cuando el envío de correo esté configurado.
        if ($datos['email'] === '') {
            $datos['email'] = null;
        } elseif (!filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) {
            $errores['email'] = 'Ingresa un correo electrónico válido o déjalo vacío.';
        } elseif (Usuario::existeEmail($datos['email'], $idActual)) {
            $errores['email'] = 'Ya existe un usuario con este correo.';
        }

        if (!in_array($datos['rol'], self::ROLES, true)) {
            $errores['rol'] = 'Selecciona un rol válido.';
        }

        if ($datos['rol'] === 'REGISTRADOR' && $datos['establecimiento_id'] === null) {
            $errores['establecimiento_id'] = 'El rol Registrador debe tener un establecimiento asignado.';
        }

        // Estadística DIRSAPOL (2026-12-19): alcance nacional, sin establecimiento ni red.
        if ($datos['rol'] === 'ESTADISTICA') {
            $datos['establecimiento_id'] = null;
        }

        // El jefe de red responde por una red, no por un establecimiento.
        if ($datos['rol'] === 'JEFE_RED') {
            $datos['establecimiento_id'] = null;
            if ($datos['red_id'] === null || !\App\Models\RedSalud::buscar($datos['red_id'])) {
                $errores['red_id'] = 'El rol Jefe/a de red debe tener una macrorregión / red asignada.';
            }
        } else {
            $datos['red_id'] = null;
        }

        if ($idActual === null && strlen($datos['clave']) < 8) {
            $errores['clave'] = 'La contraseña debe tener al menos 8 caracteres.';
        } elseif ($idActual !== null && $datos['clave'] !== '' && strlen($datos['clave']) < 8) {
            $errores['clave'] = 'La contraseña debe tener al menos 8 caracteres.';
        }

        return [$datos, $errores];
    }

    private function exigirCsrf(): void
    {
        if (!Csrf::valido($_POST['csrf_token'] ?? null)) {
            Flash::set('La sesión del formulario expiró. Vuelve a intentarlo.');
            header('Location: /catalogos/usuarios');
            exit;
        }
    }
}
