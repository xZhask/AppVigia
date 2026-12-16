<?php
namespace App\Models;

use App\Core\Database;
use App\Core\Model;

/**
 * Servicios de hospitalización (2026-12-16): la lista de "Servicio" que se
 * pide con el N.° de cama cuando la ficha marca al paciente como
 * hospitalizado (caso.hosp_servicio_id). La administra el ADMIN en
 * Catálogos › Establecimientos; se desactiva en vez de borrarse porque las
 * fichas la referencian. "Otro" no es una fila: es caso.hosp_servicio_otro.
 */
class ServicioHospitalario extends Model
{
    protected static string $tabla = 'servicio_hospitalario';

    /** Código del "Otro (especificar)" en el formulario. */
    public const OTRO = 'OTRO';

    public static function ordenados(): array
    {
        return self::todos('nombre');
    }

    /**
     * Los activos, más el que ya tiene la ficha aunque se haya desactivado
     * después (para no perderlo al editarla).
     */
    public static function paraFormulario(?int $actualId = null): array
    {
        $consulta = Database::conexion()->prepare(
            'SELECT id, nombre FROM servicio_hospitalario WHERE activo = 1 OR id = :actual ORDER BY nombre'
        );
        $consulta->execute(['actual' => $actualId ?? 0]);

        return $consulta->fetchAll();
    }

    public static function buscarPorNombre(string $nombre): ?array
    {
        $consulta = Database::conexion()->prepare('SELECT * FROM servicio_hospitalario WHERE nombre = :nombre');
        $consulta->execute(['nombre' => $nombre]);
        $fila = $consulta->fetch();

        return $fila ?: null;
    }
}
