<?php
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

// Edad obligatoria en las fichas MINSA y edad en semanas (2026-12-14, pedido
// de Epidemiología: la sábana de dengue salía sin edad, y los menores se
// anotan "3 M" o "32 S").
//   - caso.edad_unidad suma SEMANAS.
//   - Las fichas que no tenían casilla de edad la reciben (A33, tétanos
//     neonatal, solo días) y CasosController::errorSinEdad() exige la fecha
//     de nacimiento o la edad. P96 queda sin edad (puede ser un óbito fetal).
//   - Las listas con años, meses y días suman semanas (no P35.0, A33, A35 ni
//     A37.0, que declaran sus propias unidades).
//
// Es lo mismo que "unidades_edad" en manifiesto_fichas.json. Idempotente.
// En el servidor: set_edad_obligatoria_fichas_servidor.sql en phpMyAdmin.
$pdo = Database::conexion();

$tipo = $pdo->query("SHOW COLUMNS FROM caso LIKE 'edad_unidad'")->fetch()['Type'];
if (!str_contains($tipo, 'SEMANAS')) {
    $pdo->exec("ALTER TABLE caso MODIFY edad_unidad enum('ANIOS','MESES','SEMANAS','DIAS','HORAS','MINUTOS') COLLATE utf8mb4_unicode_ci DEFAULT NULL");
    echo "caso.edad_unidad: SEMANAS agregada.\n";
} else {
    echo "caso.edad_unidad: ya tenía SEMANAS.\n";
}

$sinEdad = ['A97', 'B01', 'B26', 'A36', 'A95', 'B55', 'B57', 'A44', 'A80', 'B05', 'Z21', 'B24', 'A50', 'Y07', 'V99', 'O95'];
$actualizar = $pdo->prepare('UPDATE enfermedad SET unidades_edad = ? WHERE cie10 = ? AND unidades_edad IS NULL');
foreach ($sinEdad as $cie10) {
    $actualizar->execute(['["ANIOS","MESES","DIAS"]', $cie10]);
}
$actualizar->execute(['["DIAS"]', 'A33']);

$n = $pdo->exec("UPDATE enfermedad SET unidades_edad = REPLACE(unidades_edad, '\"MESES\",\"DIAS\"', '\"MESES\",\"SEMANAS\",\"DIAS\"')
                  WHERE unidades_edad LIKE '%\"ANIOS\",\"MESES\",\"DIAS\"%'");
echo "unidades_edad con semanas: $n enfermedad(es).\n";
foreach ($pdo->query('SELECT cie10, unidades_edad FROM enfermedad WHERE activo = 1 ORDER BY cie10') as $fila) {
    echo '  ' . $fila['cie10'] . ': ' . ($fila['unidades_edad'] ?? 'sin edad') . "\n";
}
