<?php
/**
 * Formulario diario de EDAs e IRAs (2026-12-15, decisión del usuario con el
 * Área de Epidemiología): desde la SE 50 de 2026, EDA, disentería, IRA,
 * neumonía, SOB y asma ya no se registran por paciente, sino como conteos por
 * establecimiento, día y tipo de beneficiario, con las casillas de NOTI más
 * las del consolidado del Área. Ver App\Models\EdaIraDiario.
 *
 *   eda_ira_dia     un día reportado de un establecimiento (sin conteos =
 *                   día notificado sin casos).
 *   eda_ira_conteo  las casillas distintas de cero de ese día, por tipo de
 *                   beneficiario (titular en actividad, retiro o
 *                   disponibilidad, familiar, alumno o cadete, particular).
 *
 * Se puede correr más de una vez (CREATE TABLE IF NOT EXISTS y las claves
 * foráneas solo si faltan), igual en MySQL y MariaDB. La misma lista de sentencias es la del servidor (phpMyAdmin):
 * add_eda_ira_diario_servidor.sql, generado con
 *   php sql/migraciones/add_eda_ira_diario.php --sql
 */
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

const SENTENCIAS = [
    "CREATE TABLE IF NOT EXISTS `eda_ira_dia` (
  `id` int NOT NULL AUTO_INCREMENT,
  `establecimiento_id` int NOT NULL,
  `fecha` date NOT NULL,
  `anio_epi` smallint NOT NULL,
  `semana_epi` smallint NOT NULL,
  `usuario_id` int NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_por` int DEFAULT NULL,
  `actualizado_en` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_eda_ira_dia` (`establecimiento_id`,`fecha`),
  KEY `ix_eda_ira_dia_se` (`anio_epi`,`semana_epi`),
  KEY `fk_eda_ira_dia_usuario` (`usuario_id`),
  KEY `fk_eda_ira_dia_actualizado_por` (`actualizado_por`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS `eda_ira_conteo` (
  `dia_id` int NOT NULL,
  `beneficiario` enum('TITULAR_ACT','TITULAR_RET','TITULAR_DISP','FAMILIAR','FORMACION','PARTICULAR') COLLATE utf8mb4_unicode_ci NOT NULL,
  `formulario` enum('EDA','IRA') COLLATE utf8mb4_unicode_ci NOT NULL,
  `fila` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `columna` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `valor` smallint unsigned NOT NULL,
  PRIMARY KEY (`dia_id`,`beneficiario`,`formulario`,`fila`,`columna`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];

/**
 * Claves foráneas aparte, con ALTER TABLE (2026-12-15): en el servidor
 * (MariaDB 10.11, phpMyAdmin) el CREATE TABLE con las CONSTRAINT adentro
 * fallaba con «#1044 Acceso denegado ... a la base de datos
 * 'information_schema'»; las mismas tablas sin ellas y luego estos ALTER
 * funcionaron. La app no depende de ellas (EdaIraDiario::guardar borra los
 * conteos del día por su cuenta). nombre => sentencia.
 */
const CLAVES_FORANEAS = [
    'fk_eda_ira_dia_est'             => 'ALTER TABLE `eda_ira_dia` ADD CONSTRAINT `fk_eda_ira_dia_est` FOREIGN KEY (`establecimiento_id`) REFERENCES `establecimiento` (`id`)',
    'fk_eda_ira_dia_usuario'         => 'ALTER TABLE `eda_ira_dia` ADD CONSTRAINT `fk_eda_ira_dia_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`)',
    'fk_eda_ira_dia_actualizado_por' => 'ALTER TABLE `eda_ira_dia` ADD CONSTRAINT `fk_eda_ira_dia_actualizado_por` FOREIGN KEY (`actualizado_por`) REFERENCES `usuario` (`id`)',
    'fk_eda_ira_conteo_dia'          => 'ALTER TABLE `eda_ira_conteo` ADD CONSTRAINT `fk_eda_ira_conteo_dia` FOREIGN KEY (`dia_id`) REFERENCES `eda_ira_dia` (`id`) ON DELETE CASCADE',
];

/** Comprobación: debe dar 2 tablas. */
const COMPROBACION = "SELECT COUNT(*) AS tablas_de_2 FROM information_schema.tables
 WHERE table_schema = DATABASE() AND table_name IN ('eda_ira_dia', 'eda_ira_conteo')";

if (in_array('--sql', $argv, true)) {
    echo "-- Formulario diario de EDAs e IRAs (2026-12-15).\n"
        . "-- Mismo cambio que add_eda_ira_diario.php, para phpMyAdmin. GENERADO con:\n"
        . "--   php sql/migraciones/add_eda_ira_diario.php --sql\n"
        . "-- (no editar a mano).\n"
        . "-- Servidor MariaDB: las claves foráneas van aparte (ver el .php). Si las\n"
        . "-- tablas ya existen, correr solo el bloque 1; los ALTER del bloque 2\n"
        . "-- fallan si su clave ya existe (\"Duplicate key\" / \"errno: 121\").\n"
        . "-- APLICADO EN PRODUCCIÓN el 15/12/2026 (bloques 1 y 2).\n\n"
        . "-- 1. Tablas (se pueden correr más de una vez).\n"
        . implode(";\n\n", SENTENCIAS) . ";\n\n"
        . "-- 2. Claves foráneas, una por una.\n"
        . implode(";\n", CLAVES_FORANEAS) . ";\n\n"
        . "-- Comprobación: deben salir las 2 tablas.\n"
        . "SHOW TABLES LIKE 'eda_ira%';\n";
    exit;
}

$pdo = Database::conexion();
$antes = (int) $pdo->query(COMPROBACION)->fetchColumn();
foreach (SENTENCIAS as $sentencia) {
    $pdo->exec($sentencia);
}
$existentes = $pdo->query("SELECT constraint_name FROM information_schema.table_constraints
  WHERE table_schema = DATABASE() AND table_name IN ('eda_ira_dia', 'eda_ira_conteo') AND constraint_type = 'FOREIGN KEY'")->fetchAll(PDO::FETCH_COLUMN);
foreach (CLAVES_FORANEAS as $nombre => $sentencia) {
    if (!in_array($nombre, $existentes, true)) {
        $pdo->exec($sentencia);
        echo "Clave foránea {$nombre} agregada.\n";
    }
}
$despues = (int) $pdo->query(COMPROBACION)->fetchColumn();
echo "Tablas del formulario diario de EDAs e IRAs: antes {$antes} de 2, ahora {$despues}.\n";
