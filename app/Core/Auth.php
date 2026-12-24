<?php
namespace App\Core;

use App\Models\Usuario;

class Auth
{
    // Jefe de red: lista cerrada. Lo que no esté aquí queda prohibido, también
    // las rutas que se agreguen más adelante (ver rutaPermitida).
    private const RUTAS_JEFE_RED = [
        '', 'reportes', 'reportes/exportar',
        'notificacion-semanal', 'notificacion-semanal/recordar',
        'notificacion-semanal/febriles', 'notificacion-semanal/febriles/exportar',
        'otros-diagnosticos', 'otros-diagnosticos/exportar',
        // Estadística de dengue de su red (2026-12-24).
        'estadistica-dengue', 'estadistica-dengue/exportar', 'estadistica-dengue/exportar-casos',
        'estadistica-dengue/diario', 'estadistica-dengue/diario/exportar', 'estadistica-dengue/seguimiento',
        'estadistica-dengue/confirmados', 'estadistica-dengue/confirmados/exportar',
        'perfil/contrasena', 'perfil/completar', 'ayuda/jefe-red',
        'login', 'login/olvide', 'login/restablecer', 'logout',
    ];

    // Estadística DIRSAPOL (2026-12-19): solo la estadística de dengue, de
    // todo el país. También lista cerrada. '' (el Panel) redirige a su pantalla.
    private const RUTAS_ESTADISTICA = [
        '', 'estadistica-dengue', 'estadistica-dengue/exportar', 'estadistica-dengue/exportar-casos',
        'estadistica-dengue/diario', 'estadistica-dengue/diario/exportar', 'estadistica-dengue/seguimiento',
        'estadistica-dengue/confirmados', 'estadistica-dengue/confirmados/exportar',
        'perfil', 'perfil/contrasena', 'perfil/completar', 'ayuda/estadistica',
        'login', 'login/olvide', 'login/restablecer', 'logout',
    ];

    // Hash bcrypt señuelo: sin esto, un correo inexistente devuelve false
    // antes de llamar a password_verify(), y esa diferencia de tiempo deja
    // adivinar por cronometraje qué correos sí están registrados. Se compara
    // contra este hash igual, aunque el resultado nunca pueda ser válido, así
    // el tiempo de respuesta no depende de si el correo existe.
    private const HASH_SENUELO = '$2y$12$OEI7VlDoim5KlyTQFEY6ouu7WghSAU3MePH5DQRK0yI/iHLnZ.TiC';

    /**
     * Ingreso con documento (el DNI de la persona del usuario) y contraseña.
     * Un identificador con "@" se busca como correo, pero solo en cuentas
     * que todavía no tienen documento (creadas por scripts/migrar_usuarios.php
     * o antes del 29/10): entran así una vez, completan el perfil y desde
     * ahí usan su documento.
     */
    public static function intentarLogin(string $identificador, string $clave): bool
    {
        if (str_contains($identificador, '@')) {
            $fila = Usuario::buscarPorEmail($identificador);
            if ($fila && trim((string) ($fila['persona_num_doc'] ?? '')) !== '') {
                $fila = null;
            }
        } else {
            $fila = Usuario::buscarPorDocumento($identificador);
        }
        $existeYActivo = $fila && (int) $fila['activo'] === 1;
        $hashParaComparar = $existeYActivo ? $fila['password_hash'] : self::HASH_SENUELO;
        $claveValida = password_verify($clave, $hashParaComparar);

        if (!$existeYActivo || !$claveValida) {
            return false;
        }

        session_regenerate_id(true);

        // Último acceso (2026-10-19): para "nunca ingresó" / "sin acceso" en Usuarios y Establecimientos.
        Database::conexion()->prepare('UPDATE usuario SET ultimo_acceso = CURRENT_TIMESTAMP WHERE id = :id')->execute(['id' => (int) $fila['id']]);

        $_SESSION['usuario'] = [
            'id'                     => (int) $fila['id'],
            'nombre'                 => $fila['nombre'],
            'email'                  => $fila['email'],
            'rol'                    => $fila['rol'],
            'establecimiento_id'     => $fila['establecimiento_id'] !== null ? (int) $fila['establecimiento_id'] : null,
            'establecimiento_nombre' => $fila['establecimiento_nombre'],
            'red_id'                 => $fila['red_id'] !== null ? (int) $fila['red_id'] : null,
            'red_nombre'             => $fila['red_nombre'],
            'persona_id'             => $fila['persona_id'] !== null ? (int) $fila['persona_id'] : null,
            'perfil_incompleto'      => (int) ($fila['perfil_incompleto'] ?? 0),
        ];
        $_SESSION['_huella_clave'] = self::huella($fila);

        return true;
    }

    /**
     * Una sesión vale mientras la cuenta siga activa y con la misma contraseña,
     * rol y alcance con que se abrió: si cambian, las sesiones abiertas dejan
     * de valer y el permiso nuevo rige desde ya. Sin columna nueva: se compara
     * una huella de esos datos. Las sesiones abiertas antes de este cambio no
     * traen huella y la toman en su siguiente petición.
     */
    public static function sesionVigente(): bool
    {
        $fila = self::filaActual();
        if ($fila === null || !(int) $fila['activo']) {
            return false;
        }
        if (!isset($_SESSION['_huella_clave'])) {
            $_SESSION['_huella_clave'] = self::huella($fila);
        }

        return hash_equals($_SESSION['_huella_clave'], self::huella($fila));
    }

    /** Tras cambiar los datos propios: esta sesión sigue, las demás no. */
    public static function renovarHuella(): void
    {
        $_SESSION['_huella_clave'] = self::huella((array) self::filaActual());
    }

    /** ¿Este rol puede abrir la ruta? El jefe de red y Estadística tienen lista cerrada. */
    public static function rutaPermitida(string $ruta): bool
    {
        if (self::tieneRol('JEFE_RED')) {
            return in_array($ruta, self::RUTAS_JEFE_RED, true);
        }
        if (self::tieneRol('ESTADISTICA')) {
            return in_array($ruta, self::RUTAS_ESTADISTICA, true);
        }

        return true;
    }

    /** Cierra la sesión y lleva al ingreso con un aviso. */
    public static function expulsar(string $aviso): void
    {
        self::cerrarSesion();
        Session::iniciar();
        $_SESSION['_error_login'] = $aviso;
        header('Location: /login');
        exit;
    }

    private static function filaActual(): ?array
    {
        return Usuario::buscar((int) (self::usuario()['id'] ?? 0));
    }

    private static function huella(array $fila): string
    {
        return hash('sha256', implode('|', [
            $fila['password_hash'] ?? '', $fila['rol'] ?? '', $fila['red_id'] ?? '', $fila['establecimiento_id'] ?? '',
        ]));
    }

    public static function cerrarSesion(): void
    {
        $_SESSION = [];
        session_destroy();
    }

    public static function estaAutenticado(): bool
    {
        return isset($_SESSION['usuario']);
    }

    public static function usuario(): ?array
    {
        return $_SESSION['usuario'] ?? null;
    }

    public static function tieneRol(string ...$roles): bool
    {
        $usuario = self::usuario();
        return $usuario !== null && in_array($usuario['rol'], $roles, true);
    }

    public static function exigirRol(string ...$roles): void
    {
        if (!self::tieneRol(...$roles)) {
            http_response_code(403);
            require __DIR__ . '/../Views/403.php';
            exit;
        }
    }
}
