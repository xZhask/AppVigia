<?php
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

// Edad obligatoria en las fichas MINSA (2026-12-14, pedido de Epidemiología:
// la sábana de dengue salía sin edad). Las fichas que no tenían casilla de
// edad la reciben (años, meses o días; A33, tétanos neonatal, solo días) y
// CasosController::errorSinEdad() exige la fecha de nacimiento o la edad.
// P96 queda sin edad (el fallecido puede ser un óbito fetal).
//
// Es lo mismo que "unidades_edad" en manifiesto_fichas.json (cargar_fichas.php
// lo deja igual). Idempotente: solo toca las que siguen sin unidades_edad.
// En el servidor: set_edad_obligatoria_fichas_servidor.sql en phpMyAdmin.
$pdo = Database::conexion();

$unidades = [
    '["ANIOS","MESES","DIAS"]' => ['A97', 'B01', 'B26', 'A36', 'A95', 'B55', 'B57', 'A44', 'A80', 'B05', 'Z21', 'B24', 'A50', 'Y07', 'V99', 'O95'],
    '["DIAS"]'                 => ['A33'],
];
$actualizar = $pdo->prepare('UPDATE enfermedad SET unidades_edad = ? WHERE cie10 = ? AND unidades_edad IS NULL');
foreach ($unidades as $json => $codigos) {
    foreach ($codigos as $cie10) {
        $actualizar->execute([$json, $cie10]);
        echo $cie10 . ': ' . ($actualizar->rowCount() ? "unidades_edad = $json" : 'ya tenía unidades_edad') . "\n";
    }
}
