<?php
namespace App\Models;

use App\Core\Database;
use App\Core\Model;

class Enfermedad extends Model
{
    protected static string $tabla = 'enfermedad';

    /**
     * Enfermedades activas de la vigilancia. Sin los diagnósticos no sujetos a
     * vigilancia (modalidad SIN_VIGILANCIA, 2026-12-10): no se notifican, así
     * que no van en la Notificación semanal, la importación ni los selectores.
     */
    public static function activas(): array
    {
        return Database::conexion()->query(
            "SELECT * FROM enfermedad WHERE activo = 1 AND modalidad <> 'SIN_VIGILANCIA' ORDER BY nombre"
        )->fetchAll();
    }

    /** Todas las de la vigilancia (activas o no), para los filtros de listados y reportes. */
    public static function deVigilancia(): array
    {
        return Database::conexion()->query(
            "SELECT * FROM enfermedad WHERE modalidad <> 'SIN_VIGILANCIA' ORDER BY nombre"
        )->fetchAll();
    }

    /**
     * Fichas de la coyuntura (2026-12-28, dengue): salen primero en «Cambiar
     * enfermedad», en el grupo GRUPO_DESTACADAS, y son la que abre «Nueva
     * ficha» sin enfermedad elegida. Cuando pase la coyuntura, vaciar la lista
     * (o cambiarla) devuelve el orden por familias.
     */
    public const DESTACADAS = ['A97'];
    public const GRUPO_DESTACADAS = 'Coyuntura actual';

    /**
     * Igual que activas(), agrupadas por `grupo` y con la bandera
     * `tiene_definicion` (si ya tiene al menos una seccion_def propia), para
     * el selector de "Nueva ficha": agrupar por optgroup y avisar cuáles
     * todavía no tienen ficha definida, sin que el usuario abra un
     * formulario vacío. Los registros PNP (2026-10-21) van al final: la
     * primera de la lista es la que abre "Nueva ficha" sin enfermedad elegida.
     */
    public static function activasConDefinicion(): array
    {
        $destacadas = implode(', ', array_map(fn($c) => Database::conexion()->quote($c), self::DESTACADAS ?: ['']));
        return Database::conexion()->query(
            "SELECT e.*, EXISTS(
                        SELECT 1 FROM seccion_def sd WHERE sd.enfermedad_id = e.id
                    ) AS tiene_definicion
               FROM enfermedad e
              WHERE e.activo = 1 AND e.modalidad <> 'SIN_VIGILANCIA'
           ORDER BY e.cie10 IN ($destacadas) DESC,
                    e.modalidad = 'REGISTRO',
                    FIELD(e.familia, 'Inmunoprevenibles', 'Metaxénicas y zoonóticas', 'Transmisión hídrica y alimentaria', 'Materno-perinatal y transmisión vertical', 'Otros eventos bajo vigilancia'),
                    tiene_definicion DESC, 
                    e.nombre_corto"
        )->fetchAll();
    }

    public static function buscarPorCie10(string $cie10): ?array
    {
        $consulta = Database::conexion()->prepare(
            'SELECT * FROM enfermedad WHERE cie10 = :cie10 LIMIT 1'
        );
        $consulta->execute(['cie10' => $cie10]);
        $r = $consulta->fetch();
        return $r ?: null;
    }

    /**
     * ¿Es un registro ligero y no una ficha MINSA? Los registros PNP
     * (enfermedad.modalidad REGISTRO, 2026-10-21) y los diagnósticos no
     * sujetos a vigilancia (SIN_VIGILANCIA, 2026-12-10) usan el mismo
     * formulario corto, la edad obligatoria y «Registrar y agregar otra».
     */
    public static function esRegistro(array $enfermedad): bool
    {
        return in_array($enfermedad['modalidad'] ?? 'FICHA', ['REGISTRO', 'SIN_VIGILANCIA'], true);
    }

    /** ¿Diagnóstico no sujeto a vigilancia (hipertensión, obesidad...)? */
    public static function esSinVigilancia(array $enfermedad): bool
    {
        return ($enfermedad['modalidad'] ?? 'FICHA') === 'SIN_VIGILANCIA';
    }
}
