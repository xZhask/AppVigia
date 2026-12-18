<?php
/**
 * EDAs e IRAs: alumno y cadete por separado (2026-12-18). Agrega ALUMNO y
 * CADETE al ENUM eda_ira_conteo.beneficiario (FORMACION se conserva para lo
 * ya guardado). Idempotente. Para el servidor:
 * set_eda_ira_alumno_cadete_servidor.sql.
 *
 * Uso: php sql/migraciones/set_eda_ira_alumno_cadete.php
 */
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

$pdo = Database::conexion();
$tipo = (string) $pdo->query("SHOW COLUMNS FROM eda_ira_conteo LIKE 'beneficiario'")->fetch()['Type'];
if (str_contains($tipo, "'ALUMNO'") && str_contains($tipo, "'CADETE'")) {
    echo "eda_ira_conteo.beneficiario ya tiene ALUMNO y CADETE.\n";
} else {
    $pdo->exec("ALTER TABLE eda_ira_conteo MODIFY beneficiario enum('TITULAR_ACT','TITULAR_RET','TITULAR_DISP','FAMILIAR','FORMACION','PARTICULAR','ALUMNO','CADETE') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL");
    echo "eda_ira_conteo.beneficiario: + ALUMNO, CADETE.\n";
}
$n = (int) $pdo->query("SELECT COUNT(DISTINCT dia_id) FROM eda_ira_conteo WHERE beneficiario = 'FORMACION'")->fetchColumn();
echo "Días con «Alumno o cadete» sin separar: $n.\n";
