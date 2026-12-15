<?php
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

// Registros PNP (2026-11-27): campo "Edad" (número y unidad) en el registro
// de otras enfermedades y en el de febriles, para escribirla cuando no se
// conoce la fecha de nacimiento (RENIEC no la da). Con fecha, la edad se
// calcula de ella. Fecha o edad es obligatoria en los dos: se cuentan por
// grupo de edad. Idempotente.
//
// 2026-12-15: incluye SEMANAS, como set_edad_obligatoria_fichas.php y el
// manifiesto. Antes dejaba ANIOS, MESES, DIAS y, corrida después de esa
// migración, le quitaba las semanas a REG-PNP y REG-FEB. Las unidades se
// ofrecen en el formulario, así que primero se asegura que caso.edad_unidad
// admita SEMANAS (mismo ALTER que set_edad_obligatoria_fichas.php).
// En el servidor no hace falta: lo cubre set_edad_obligatoria_fichas_servidor.sql.
$pdo = Database::conexion();

$tipo = $pdo->query("SHOW COLUMNS FROM caso LIKE 'edad_unidad'")->fetch()['Type'];
if (!str_contains($tipo, 'SEMANAS')) {
    $pdo->exec("ALTER TABLE caso MODIFY edad_unidad enum('ANIOS','MESES','SEMANAS','DIAS','HORAS','MINUTOS') COLLATE utf8mb4_unicode_ci DEFAULT NULL");
    echo "caso.edad_unidad: SEMANAS agregada.\n";
}

$filas = $pdo->exec(
    "UPDATE enfermedad SET unidades_edad = '[\"ANIOS\",\"MESES\",\"SEMANAS\",\"DIAS\"]' WHERE cie10 IN ('REG-PNP', 'REG-FEB')"
);
echo "REG-PNP y REG-FEB: unidades_edad ANIOS, MESES, SEMANAS, DIAS ({$filas} fila(s) cambiada(s)).\n";
