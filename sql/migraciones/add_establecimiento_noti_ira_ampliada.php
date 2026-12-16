<?php
/**
 * establecimiento.noti_ira_ampliada (2026-12-15): el establecimiento tiene en
 * NOTI casillas de IRAS de 5 años a más por grupo de edad y SOB/ASMA de 05
 * años a más (ver EdaIraDiario::FILAS_5_MAS). Lo marca el ADMIN en
 * Catálogos › Establecimientos. Idempotente: si la columna ya existe, no hace
 * nada. En el servidor: add_establecimiento_noti_ira_ampliada_servidor.sql.
 */
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

$pdo = Database::conexion();
$existe = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.columns
      WHERE table_schema = DATABASE() AND table_name = 'establecimiento' AND column_name = 'noti_ira_ampliada'"
)->fetchColumn();

if ($existe) {
    echo "establecimiento.noti_ira_ampliada ya existe: nada que hacer.\n";
} else {
    $pdo->exec("ALTER TABLE `establecimiento` ADD COLUMN `noti_ira_ampliada` tinyint(1) NOT NULL DEFAULT '0' AFTER `correo`");
    echo "Columna establecimiento.noti_ira_ampliada creada (0 en todos).\n";
}
echo 'Establecimientos con NOTI ampliado: ' . (int) $pdo->query('SELECT COUNT(*) FROM establecimiento WHERE noti_ira_ampliada = 1')->fetchColumn() . "\n";
