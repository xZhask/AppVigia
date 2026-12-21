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
 * - Plazo: el mismo día o el siguiente. En nivel I (21/12), hasta el
 *   siguiente día con atención: el sábado se puede marcar el lunes.
 * - Nivel I (21/12): los domingos y feriados nacionales figuran «sin
 *   atención» solos, con la misma regla de los febriles
 *   (FebrilesSinCasos::sinAtencionAutomatica), y no se marcan. Otro día
 *   sin atención se toma del aviso «No hubo atención» del registro de
 *   febriles: la IPRESS no lo notifica dos veces.
 * - El botón no se ofrece si ese día ya tiene una ficha de dengue
 *   (cualquier clasificación); registrar una después anula la marca.
 * - El día es la fecha de notificación de la ficha.
 */
class DengueSinCasos
{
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

    /**
     * Por qué ese día no hubo atención, listo para mostrar, o null.
     *
     * @param array<string, true> $avisos días que la IPRESS notificó sin atención en febriles (FebrilesSinCasos::avisosSinAtencion())
     */
    public static function sinAtencion(string $fecha, ?string $categoria, array $avisos): ?string
    {
        $auto = FebrilesSinCasos::sinAtencionAutomatica($fecha, $categoria);
        if ($auto !== null) {
            return $auto === 'Domingo' ? 'domingo' : 'feriado: ' . $auto;
        }

        return isset($avisos[$fecha]) ? 'avisado en el registro de febriles' : null;
    }

    /** Último día para marcar $fecha: el siguiente día con atención (en nivel II y III, el día siguiente). */
    public static function plazo(string $fecha, ?string $categoria, array $avisos): string
    {
        $dia = new \DateTimeImmutable($fecha);
        do {
            $dia = $dia->modify('+1 day');
        } while (self::sinAtencion($dia->format('Y-m-d'), $categoria, $avisos) !== null);

        return $dia->format('Y-m-d');
    }

    /**
     * Fechas del recuadro, de la más reciente a la más antigua: hoy, ayer y,
     * si ayer no hubo atención (nivel I), los días anteriores hasta el último
     * con atención.
     *
     * @return string[]
     */
    public static function diasConPlazo(?string $categoria, array $avisos, ?string $hoy = null): array
    {
        $dia = new \DateTimeImmutable($hoy ?? date('Y-m-d'));
        $dias = [$dia->format('Y-m-d')];
        do {
            $dia = $dia->modify('-1 day');
            $dias[] = $dia->format('Y-m-d');
        } while (self::sinAtencion($dia->format('Y-m-d'), $categoria, $avisos) !== null);

        return $dias;
    }

    /**
     * Días que el establecimiento puede ver hoy en el recuadro, con el motivo
     * si no hubo atención.
     *
     * @return array<string, ?string> fecha => motivo o null
     */
    public static function diasDelRecuadro(int $establecimientoId): array
    {
        $categoria = Establecimiento::buscar($establecimientoId)['categoria'] ?? null;
        $avisos = FebrilesSinCasos::avisosSinAtencion([$establecimientoId], date('Y-m-d', strtotime('-31 days')), date('Y-m-d'))[$establecimientoId] ?? [];
        $dias = [];
        foreach (self::diasConPlazo($categoria, $avisos) as $fecha) {
            $dias[$fecha] = self::sinAtencion($fecha, $categoria, $avisos);
        }

        return $dias;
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
     * Recuadro «Dengue» del Panel del registrador: los días de diasConPlazo(),
     * con sus fichas de dengue, su marca «sin casos» o el motivo por el que
     * no hubo atención ('sin_atencion').
     *
     * @return list<array{fecha: string, fichas: int, marca: ?array, sin_atencion: ?string}>
     */
    public static function recuadro(int $establecimientoId): array
    {
        $motivos = self::diasDelRecuadro($establecimientoId);
        $dias = array_keys($motivos);
        $desde = end($dias);
        $fichas = EstadisticaDengue::fichasPorDia([$establecimientoId], $desde, $dias[0]);
        $marcas = self::activas([$establecimientoId], $desde, $dias[0]);
        $resultado = [];
        foreach ($dias as $fecha) {
            $resultado[] = [
                'fecha'  => $fecha,
                'fichas' => $fichas[$establecimientoId][$fecha] ?? 0,
                'marca'  => $marcas[$establecimientoId][$fecha] ?? null,
                'sin_atencion' => $motivos[$fecha],
            ];
        }

        return $resultado;
    }
}
