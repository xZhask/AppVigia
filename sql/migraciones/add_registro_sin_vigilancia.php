<?php
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

// Diagnósticos no sujetos a vigilancia (2026-12-10, PLAN_DIAGNOSTICOS_NO_VIGILANCIA.md):
// hipertensión arterial y obesidad, que piden los establecimientos para su
// propio control. No se notifican: un registro por atención, como febriles,
// fuera de la Notificación semanal, el Panel, los reportes de vigilancia, el
// consolidado, las sábanas y NOTI.
//
//   - enfermedad.modalidad suma SIN_VIGILANCIA.
//   - Una enfermedad nueva, REG-NOV. Sus secciones y campos los carga
//     cargar_fichas.php desde manifiesto_fichas.json:
//       php cargar_fichas.php --cie10=REG-NOV                      (plan)
//       php cargar_fichas.php --apply --confirmo-apply --cie10=REG-NOV
//
// Idempotente. En el servidor (sin consola), el mismo SQL en phpMyAdmin: ver
// HOJA_DE_RUTA.
$pdo = Database::conexion();

$tipo = $pdo->query("SHOW COLUMNS FROM enfermedad LIKE 'modalidad'")->fetch()['Type'];
if (!str_contains($tipo, 'SIN_VIGILANCIA')) {
    $pdo->exec("ALTER TABLE enfermedad MODIFY modalidad enum('FICHA','REGISTRO','SIN_VIGILANCIA') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'FICHA'");
    echo "enfermedad.modalidad: SIN_VIGILANCIA agregada.\n";
} else {
    echo "enfermedad.modalidad: ya tenía SIN_VIGILANCIA.\n";
}

$existe = $pdo->prepare('SELECT id FROM enfermedad WHERE cie10 = ?');
$existe->execute(['REG-NOV']);
if ($existe->fetchColumn()) {
    echo "enfermedad REG-NOV: ya existe.\n";
} else {
    $pdo->prepare(
        "INSERT INTO enfermedad (nombre, nombre_corto, palabras_clave, cie10, tipo_notif, modalidad, grupo, familia, activo)
         VALUES (?, ?, ?, 'REG-NOV', 'SEMANAL', 'SIN_VIGILANCIA', 'N', 'No sujetos a vigilancia', 1)"
    )->execute([
        'Diagnósticos no sujetos a vigilancia',
        'Otros diagnósticos',
        'hipertension presion arterial obesidad imc peso talla',
    ]);
    echo "enfermedad REG-NOV: creada. Falta cargar sus campos con cargar_fichas.php --cie10=REG-NOV.\n";
}
