<?php
namespace App\Models;

use App\Core\Database;

class CasoValor
{
    /**
     * Guarda un valor por cada campo dinámico respondido. $valores va indexado
     * por campo_def_id => valor (string).
     */
    public static function guardarTodos(int $casoId, array $valores): void
    {
        if (empty($valores)) {
            return;
        }

        $consulta = Database::conexion()->prepare(
            'INSERT INTO caso_valor (caso_id, campo_def_id, valor) VALUES (:caso, :campo, :valor)'
        );

        foreach ($valores as $campoDefId => $valor) {
            $consulta->execute([
                'caso'  => $casoId,
                'campo' => $campoDefId,
                'valor' => $valor,
            ]);
        }
    }

    /**
     * Reemplaza solo algunos campos de un caso (campo_def_id => valor; null o
     * '' lo deja vacío). Registrar la hospitalización desde otro
     * establecimiento (2026-12-23) no toca el resto de la ficha.
     */
    public static function reemplazarCampos(int $casoId, array $valores): void
    {
        if (!$valores) {
            return;
        }
        $ids = implode(',', array_map('intval', array_keys($valores)));
        $borrar = Database::conexion()->prepare("DELETE FROM caso_valor WHERE caso_id = :caso AND campo_def_id IN ($ids)");
        $borrar->execute(['caso' => $casoId]);
        self::guardarTodos($casoId, array_filter($valores, fn($v) => $v !== null && $v !== ''));
    }

    public static function eliminarPorCaso(int $casoId): void
    {
        $consulta = Database::conexion()->prepare('DELETE FROM caso_valor WHERE caso_id = :caso');
        $consulta->execute(['caso' => $casoId]);
    }

    /**
     * Valores ya guardados de un caso, indexados por campo_def_id => valor (string).
     */
    public static function porCaso(int $casoId): array
    {
        $consulta = Database::conexion()->prepare(
            'SELECT campo_def_id, valor FROM caso_valor WHERE caso_id = :caso'
        );
        $consulta->execute(['caso' => $casoId]);

        $valores = [];
        foreach ($consulta->fetchAll() as $fila) {
            $valores[(int) $fila['campo_def_id']] = $fila['valor'];
        }

        return $valores;
    }
}
