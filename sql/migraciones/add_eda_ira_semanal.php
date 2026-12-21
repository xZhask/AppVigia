<?php
/**
 * EDAs e IRAs semanales (2026-12-21): eda_ira_dia.semanal = 1 marca la fila
 * que reporta la semana completa (fecha = domingo de la SE). Las filas por
 * día conservan 0. Idempotente. Para el servidor:
 * add_eda_ira_semanal_servidor.sql.
 *
 * Uso: php sql/migraciones/add_eda_ira_semanal.php
 */
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

$pdo = Database::conexion();
if ($pdo->query("SHOW COLUMNS FROM eda_ira_dia LIKE 'semanal'")->fetch()) {
    echo "eda_ira_dia.semanal ya existe.\n";
} else {
    $pdo->exec('ALTER TABLE eda_ira_dia ADD COLUMN semanal tinyint(1) NOT NULL DEFAULT 0 AFTER semana_epi');
    echo "eda_ira_dia: + semanal.\n";
}
