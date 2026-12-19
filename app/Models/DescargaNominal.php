<?php
namespace App\Models;

use App\Core\Database;

/**
 * Registro de descargas con datos de pacientes (2026-12-19): quién bajó la
 * base nominal, cuándo, con qué filtros y cuántas filas. Lo ve el ADMIN al
 * pie de Estadística de dengue. No se borra.
 */
class DescargaNominal
{
    public static function registrar(int $usuarioId, string $reporte, string $detalle, int $filas): void
    {
        Database::conexion()->prepare(
            'INSERT INTO descarga_nominal (usuario_id, reporte, detalle, filas, ip) VALUES (:usuario, :reporte, :detalle, :filas, :ip)'
        )->execute([
            'usuario' => $usuarioId,
            'reporte' => mb_substr($reporte, 0, 60),
            'detalle' => mb_substr($detalle, 0, 255),
            'filas'   => $filas,
            'ip'      => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        ]);
    }

    /** Las últimas descargas de un reporte, con el nombre de quien descargó. */
    public static function recientes(string $reporte, int $limite = 15): array
    {
        $consulta = Database::conexion()->prepare(
            'SELECT d.creado_en, d.detalle, d.filas, u.nombre AS usuario_nombre, u.rol
               FROM descarga_nominal d JOIN usuario u ON u.id = d.usuario_id
              WHERE d.reporte = :reporte ORDER BY d.creado_en DESC, d.id DESC LIMIT ' . max(1, $limite)
        );
        $consulta->execute(['reporte' => $reporte]);

        return $consulta->fetchAll();
    }
}
