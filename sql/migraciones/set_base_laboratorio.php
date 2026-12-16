<?php
/**
 * Base de laboratorio del Hospital Central LNS, fase 2 (2026-12-17).
 *
 *   1. caso.hosp_condicion_egreso (Alta, Referido / transferido, Retiro
 *      voluntario) en el bloque de hospitalización, y caso.resultado_entrega
 *      / resultado_entrega_fecha en "Observaciones adicionales (PNP)".
 *   2. Catálogos de muestra: raspado de lesión, LCR y esputo; serología IgM
 *      e IgG.
 *   3. Registro PNP: muestras (caso_muestra).
 *   4. Leishmaniasis (B55) y ESAVI (Y59.0): pregunta "¿Hospitalizado?" que
 *      el PDF no trae; con Sí se piden servicio y cama.
 *   5. nucleo_ajustes.hospitalizacion de las 15 fichas MINSA: campos propios
 *      con la fecha de ingreso, la condición y la fecha de egreso, que lee
 *      la sábana "Base de laboratorio".
 *
 * Es lo mismo que manifiesto_fichas.json. Ejecuta las sentencias de
 * set_base_laboratorio_servidor.sql (el SQL del servidor), menos el ALTER,
 * que acá solo corre si faltan las columnas. Idempotente.
 */
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

$pdo = Database::conexion();

$columnas = array_column($pdo->query('SHOW COLUMNS FROM caso')->fetchAll(), 'Field');
if (!in_array('hosp_condicion_egreso', $columnas, true)) {
    $pdo->exec("ALTER TABLE `caso`
        ADD COLUMN `hosp_condicion_egreso` enum('ALTA','REFERIDO','RETIRO_VOLUNTARIO') DEFAULT NULL AFTER `hosp_cama`,
        ADD COLUMN `resultado_entrega` enum('PENDIENTE','ENTREGADO','ENVIADO') DEFAULT NULL AFTER `hosp_condicion_egreso`,
        ADD COLUMN `resultado_entrega_fecha` date DEFAULT NULL AFTER `resultado_entrega`");
    echo "caso: columnas de egreso y entrega del resultado creadas.\n";
} else {
    echo "caso: las columnas ya existían.\n";
}

$sql = file_get_contents(__DIR__ . '/set_base_laboratorio_servidor.sql');
$sql = substr($sql, 0, (int) strpos($sql, '-- ---------- Verificación'));
$sentencias = 0;
foreach (preg_split('/;\s*\n/', $sql) as $sentencia) {
    $lineas = array_filter(explode("\n", $sentencia), fn($l) => !str_starts_with(ltrim($l), '--'));
    $sentencia = trim(implode("\n", $lineas));
    if ($sentencia === '' || str_starts_with($sentencia, 'ALTER TABLE `caso`')) {
        continue;
    }
    $pdo->exec($sentencia);
    $sentencias++;
}
echo "{$sentencias} sentencia(s) de set_base_laboratorio_servidor.sql.\n";

foreach ($pdo->query("SELECT cie10, nucleo_ajustes FROM enfermedad WHERE nucleo_ajustes LIKE '%\"hospitalizacion\"%' ORDER BY cie10") as $fila) {
    $hosp = json_decode($fila['nucleo_ajustes'], true)['hospitalizacion'] ?? [];
    echo str_pad($fila['cie10'], 8) . ' ' . implode(', ', array_keys(array_diff_key($hosp, ['si' => 1]))) . "\n";
}
