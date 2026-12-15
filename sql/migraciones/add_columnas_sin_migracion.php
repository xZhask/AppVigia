<?php
/**
 * Columnas que están en sql/01_esquema_actual.sql y usa el código, pero que
 * ninguna migración creaba (2026-12-15; vistas al poner al día una estación
 * el 10/12). Una base instalada desde el esquema ya las tiene; una que se fue
 * poniendo al día con migraciones, no, y al guardar fichas con esos datos
 * fallaba (investigador, envíos de muestra, contactos con dirección,
 * vacunas de ESAVI).
 *
 * Cada cambio se hace solo si falta (consulta information_schema), así que se
 * puede correr más de una vez y en una base que ya las tenga no hace nada.
 * Sin "ADD COLUMN IF NOT EXISTS", que MySQL 8 no tiene: cada ALTER se arma
 * como texto y se ejecuta con PREPARE, igual en MySQL y MariaDB.
 *
 * Esta misma lista de sentencias es la del servidor (phpMyAdmin):
 * add_columnas_sin_migracion_servidor.sql, generado con
 *   php sql/migraciones/add_columnas_sin_migracion.php --sql
 */
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

const UTF = 'COLLATE utf8mb4_unicode_ci DEFAULT NULL';

// [tabla, columna, definición, columna después de la cual va (si existe)]
const COLUMNAS = [
    ['caso', 'investigador_telefono', 'varchar(20) ' . UTF, 'investigador_cargo'],
    ['caso', 'investigador_email', 'varchar(150) ' . UTF, 'investigador_telefono'],
    ['caso_muestra', 'fecha_envio_eess_red', 'date DEFAULT NULL', 'fecha_toma'],
    ['caso_muestra', 'fecha_envio_red_lrr', 'date DEFAULT NULL', 'fecha_envio_eess_red'],
    ['caso_muestra', 'fecha_envio_lrr_ins', 'date DEFAULT NULL', 'fecha_envio_red_lrr'],
    ['caso_sujeto', 'distrito_id', 'char(6) ' . UTF, 'ocupacion'],
    ['caso_sujeto', 'direccion', 'varchar(200) ' . UTF, 'distrito_id'],
    ['caso_vacuna', 'fabricante', 'varchar(120) ' . UTF, 'hora'],
    ['caso_vacuna', 'lote', 'varchar(60) ' . UTF, 'fabricante'],
    ['caso_vacuna', 'via', 'varchar(40) ' . UTF, 'lote'],
    ['caso_vacuna', 'sitio', 'varchar(60) ' . UTF, 'via'],
    ['caso_vacuna', 'fecha_vencimiento', 'date DEFAULT NULL', 'sitio'],
    ['caso_vacuna', 'establecimiento', 'varchar(160) ' . UTF, 'fecha_vencimiento'],
    ['caso_vacuna', 'adyuvante', 'varchar(20) ' . UTF, 'establecimiento'],
];

/** @return string[] las sentencias, en orden; las mismas en local y en el servidor. */
function sentencias(): array
{
    $existe = fn(string $vista, string $condicion) =>
        "(SELECT COUNT(*) FROM information_schema.{$vista} WHERE table_schema = DATABASE() AND {$condicion})";
    $ejecutar = fn(string $armado) => [
        "SET @sql = {$armado}",
        'PREPARE paso FROM @sql',
        'EXECUTE paso',
        'DEALLOCATE PREPARE paso',
    ];

    $lista = [];
    foreach (COLUMNAS as [$tabla, $columna, $definicion, $despues]) {
        $falta = $existe('columns', "table_name = '{$tabla}' AND column_name = '{$columna}'") . ' = 0';
        $hayAncla = $existe('columns', "table_name = '{$tabla}' AND column_name = '{$despues}'") . ' > 0';
        array_push($lista, ...$ejecutar(
            "IF({$falta}, CONCAT('ALTER TABLE `{$tabla}` ADD COLUMN `{$columna}` {$definicion}', "
            . "IF({$hayAncla}, ' AFTER `{$despues}`', '')), 'DO 0')"
        ));
    }

    // Índice y clave foránea de caso_sujeto.distrito_id.
    $faltaIndice = $existe('statistics', "table_name = 'caso_sujeto' AND index_name = 'fk_cs_distrito'") . ' = 0';
    array_push($lista, ...$ejecutar(
        "IF({$faltaIndice}, 'ALTER TABLE `caso_sujeto` ADD KEY `fk_cs_distrito` (`distrito_id`)', 'DO 0')"
    ));
    $faltaFk = $existe('table_constraints', "table_name = 'caso_sujeto' AND constraint_name = 'fk_cs_distrito' AND constraint_type = 'FOREIGN KEY'") . ' = 0';
    array_push($lista, ...$ejecutar(
        "IF({$faltaFk}, 'ALTER TABLE `caso_sujeto` ADD CONSTRAINT `fk_cs_distrito` FOREIGN KEY (`distrito_id`) REFERENCES `distrito` (`id`)', 'DO 0')"
    ));

    return $lista;
}

/** Comprobación: debe dar 14 columnas, 1 índice y 1 clave foránea. */
const COMPROBACION = "SELECT
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND (table_name, column_name) IN (
     ('caso','investigador_telefono'), ('caso','investigador_email'),
     ('caso_muestra','fecha_envio_eess_red'), ('caso_muestra','fecha_envio_red_lrr'), ('caso_muestra','fecha_envio_lrr_ins'),
     ('caso_sujeto','distrito_id'), ('caso_sujeto','direccion'),
     ('caso_vacuna','fabricante'), ('caso_vacuna','lote'), ('caso_vacuna','via'), ('caso_vacuna','sitio'),
     ('caso_vacuna','fecha_vencimiento'), ('caso_vacuna','establecimiento'), ('caso_vacuna','adyuvante'))) AS columnas_de_14,
  (SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'caso_sujeto' AND index_name = 'fk_cs_distrito') AS indice_de_1,
  (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = 'caso_sujeto' AND constraint_name = 'fk_cs_distrito' AND constraint_type = 'FOREIGN KEY') AS clave_foranea_de_1";

if (in_array('--sql', $argv, true)) {
    echo "-- Columnas que estaban en 01_esquema_actual.sql sin migración (2026-12-15).\n"
        . "-- Mismo cambio que add_columnas_sin_migracion.php, para phpMyAdmin. GENERADO con:\n"
        . "--   php sql/migraciones/add_columnas_sin_migracion.php --sql\n"
        . "-- (no editar a mano). Idempotente: agrega solo lo que falta; si la base se\n"
        . "-- instaló desde el esquema, ya lo tiene todo y no cambia nada.\n\n"
        . implode(";\n", sentencias()) . ";\n\n"
        . "-- Comprobación: 14, 1 y 1.\n" . COMPROBACION . ";\n";
    exit;
}

$pdo = Database::conexion();
$antes = $pdo->query(COMPROBACION)->fetch();
foreach (sentencias() as $sentencia) {
    $pdo->exec($sentencia);
}
$despues = $pdo->query(COMPROBACION)->fetch();
printf(
    "Antes: %d de 14 columnas, índice %d, clave foránea %d. Ahora: %d, %d, %d.\n",
    $antes['columnas_de_14'], $antes['indice_de_1'], $antes['clave_foranea_de_1'],
    $despues['columnas_de_14'], $despues['indice_de_1'], $despues['clave_foranea_de_1']
);
