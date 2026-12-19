<?php
namespace App\Models;

use App\Core\Database;

/**
 * «Hoy no hubo casos de dengue» (2026-12-19): botón del Panel del
 * registrador para que Estadística DIRSAPOL distinga, día por día, «sin
 * casos» de «sin reporte». Mismo patrón que FebrilesSinCasos, pero
 * voluntario: no bloquea el cierre semanal ni genera avisos.
 *
 * Decisiones del usuario (19/12):
 * - Plazo: el mismo día o el siguiente (PLAZO_DIAS).
 * - El botón no se ofrece si ese día ya tiene una ficha de dengue
 *   (cualquier clasificación); registrar una después anula la marca.
 * - El día es la fecha de notificación de la ficha.
 */
class DengueSinCasos
{
    /** Días hacia atrás que se pueden marcar, además de hoy. */
    public const PLAZO_DIAS = 1;

    /** La marca de ese día, activa o anulada, con los nombres. null si nunca se marcó. */
    public static function buscar(int $establecimientoId, string $fecha): ?array
    {
        $consulta = Database::conexion()->prepare(
            'SELECT d.*, u.nombre AS usuario_nombre
               FROM dengue_sin_casos d
               JOIN usuario u ON u.id = d.usuario_id
              WHERE d.establecimiento_id = :establecimiento AND d.fecha = :fecha'
        );
        $consulta->execute(['establecimiento' => $establecimientoId, 'fecha' => $fecha]);

        return $consulta->fetch() ?: null;
    }

    /** Registra (o reactiva, si estaba anulada) la marca de ese día. */
    public static function registrar(int $establecimientoId, string $fecha, int $usuarioId): void
    {
        Database::conexion()->prepare(
            'INSERT INTO dengue_sin_casos (establecimiento_id, fecha, usuario_id)
             VALUES (:establecimiento, :fecha, :usuario)
             ON DUPLICATE KEY UPDATE usuario_id = VALUES(usuario_id), creado_en = CURRENT_TIMESTAMP,
                                     anulada_por = NULL, anulada_en = NULL'
        )->execute(['establecimiento' => $establecimientoId, 'fecha' => $fecha, 'usuario' => $usuarioId]);
    }

    public static function anular(int $id, int $usuarioId): void
    {
        Database::conexion()->prepare(
            'UPDATE dengue_sin_casos SET anulada_por = :usuario, anulada_en = CURRENT_TIMESTAMP
              WHERE id = :id AND anulada_en IS NULL'
        )->execute(['usuario' => $usuarioId, 'id' => $id]);
    }

    /**
     * Si ese día ya tiene fichas de dengue, la marca «sin casos» activa se
     * anula a nombre de quien guardó. true si había una y se anuló.
     */
    public static function anularSiHayFichas(int $establecimientoId, string $fecha, int $usuarioId): bool
    {
        $marca = self::buscar($establecimientoId, $fecha);
        if (!$marca || $marca['anulada_en'] !== null || !EstadisticaDengue::fichasDelDia($establecimientoId, $fecha)) {
            return false;
        }
        self::anular((int) $marca['id'], $usuarioId);

        return true;
    }

    /** Fechas que el registrador puede marcar hoy: de la más reciente a la más antigua. */
    public static function diasConPlazo(): array
    {
        $dias = [];
        for ($i = 0; $i <= self::PLAZO_DIAS; $i++) {
            $dias[] = date('Y-m-d', strtotime("-$i days"));
        }

        return $dias;
    }

    public static function dentroDelPlazo(string $fecha): bool
    {
        return in_array($fecha, self::diasConPlazo(), true);
    }

    /**
     * Marcas activas por establecimiento y día.
     *
     * @param int[] $establecimientoIds vacío = todos
     * @return array<int, array<string, array>> establecimiento => fecha => fila
     */
    public static function activas(array $establecimientoIds, string $desde, string $hasta): array
    {
        $ids = array_values(array_unique(array_map('intval', $establecimientoIds)));
        $consulta = Database::conexion()->prepare(
            'SELECT d.id, d.establecimiento_id, d.fecha, d.usuario_id, d.creado_en
               FROM dengue_sin_casos d
              WHERE d.anulada_en IS NULL AND d.fecha BETWEEN :desde AND :hasta'
            . ($ids ? ' AND d.establecimiento_id IN (' . implode(',', $ids) . ')' : '')
        );
        $consulta->execute(['desde' => $desde, 'hasta' => $hasta]);
        $resultado = [];
        foreach ($consulta as $fila) {
            $resultado[(int) $fila['establecimiento_id']][$fila['fecha']] = $fila;
        }

        return $resultado;
    }

    /**
     * Recuadro «Dengue» del Panel del registrador: hoy y ayer, con las fichas
     * de dengue de cada día o su marca «sin casos».
     *
     * @return list<array{fecha: string, fichas: int, marca: ?array}>
     */
    public static function recuadro(int $establecimientoId): array
    {
        $dias = self::diasConPlazo();
        $desde = end($dias);
        $fichas = EstadisticaDengue::fichasPorDia([$establecimientoId], $desde, $dias[0]);
        $marcas = self::activas([$establecimientoId], $desde, $dias[0]);
        $resultado = [];
        foreach ($dias as $fecha) {
            $resultado[] = [
                'fecha'  => $fecha,
                'fichas' => $fichas[$establecimientoId][$fecha] ?? 0,
                'marca'  => $marcas[$establecimientoId][$fecha] ?? null,
            ];
        }

        return $resultado;
    }
}
