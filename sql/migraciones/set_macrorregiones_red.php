<?php
/**
 * Macrorregiones y redes de la Sanidad PNP en lugar de las redes por
 * departamento (2026-12-15, pedido de Epidemiología).
 *
 * Fuente: docs/fuentes/VIGILANCIA_DE LOS REPORTES.xlsx (hojas ET_PROVINCIA y
 * ET_LIMA), que coincide con la organización de DIRSAPOL: 15 macrorregiones
 * de sanidad (MR I a XV), las 5 DIVRISSP de Lima y 3 hospitales que van
 * solos. Decisiones del usuario (15/12): cada hospital es su propia
 * agrupación; nombres "MR VI Junín" y "DIVRISSP Lima Norte"; en pantalla se
 * llama "Macrorregión / red". Siete establecimientos no están en el Excel y
 * se ubicaron por su distrito (marcados abajo con "fuera del Excel").
 *
 * Qué hace (idempotente; se puede correr más de una vez):
 *   1. Crea las 23 agrupaciones en red_salud, en orden (las listas de la
 *      aplicación ordenan las redes por id: RedSalud::ordenadas()).
 *   2. Pasa a cada usuario con red (jefe de red) a la nueva agrupación cuando
 *      todos los establecimientos de su red van a la misma. Si su red se
 *      divide (Red Lima), no lo toca: queda en la red vieja, sin
 *      establecimientos, y se lista para reasignarlo en Catálogos > Usuarios.
 *   3. Reasigna cada establecimiento por su código RENIPRESS (el mismo en
 *      todas las bases; los id no).
 *   4. Borra las redes viejas que ya no usa ningún establecimiento ni usuario.
 *
 * En el servidor, el mismo cambio en phpMyAdmin:
 * set_macrorregiones_red_servidor.sql (generado con `--sql` desde este
 * archivo: php sql/migraciones/set_macrorregiones_red.php --sql).
 */
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

// Orden = orden de creación = orden en las listas.
const MACRORREGIONES = [
    'MR I Piura' => [
        '00010679', // Policlínico Policial Almirante Miguel Grau Piura
        '00012088', // Policlínico Policial "La Cruz" Tumbes
        '00010688', // Posta Médica Policial Sullana
        '00010680', // Posta de Salud Policial Huancabamba
    ],
    'MR II Lambayeque' => [
        '00011833', // Hospital Regional Policial Chiclayo
        '00009296', // Policlínico PNP Cajamarca
        '00010929', // Posta Médica Policial Chota
        '00018950', // Policlínico Policial Jaén
    ],
    'MR III La Libertad' => [
        '00011154', // Policlínico Policial Trujillo
        '00025659', // Puesto de Salud Policial Chepén
    ],
    'MR IV Loreto' => [
        '00011369', // Policlínico Policial Iquitos
    ],
    'MR V Huánuco' => [
        '00011421', // Policlínico Policial Huánuco
        '00015771', // Posta Médica Policial Tingo María
        '00011773', // Posta Médica PNP Cerro de Pasco
    ],
    'MR VI Junín' => [
        '00010710', // Policlínico Policial Huancayo
        '00011874', // Posta Médica Policial Jauja
        '00011913', // Posta Médica Policial La Merced
        '00012454', // Posta Médica Policial Los Sinchis (Mazamari)
        '00009476', // Posta de Salud Policial Huancavelica
        '00010153', // Posta Médica Policial Pampas
        '00011485', // Policial Satipo
        '00025776', // Posta Médica Policial EESTP Huancayo (fuera del Excel)
    ],
    'MR VII Cusco' => [
        '00011743', // Policial "Santa Rosa" Cusco
        '00011747', // Policial Pucuto
        '00011744', // Sanidad PNP La Convención - Quillabamba
        '00024663', // Sanidad PNP Sicuani
        '00008036', // Policlínico Policial Abancay
        '00035044', // Posta de Salud Policial Andahuaylas
        '00011894', // Posta Médica Sanidad Chincheros
        '00036660', // Médica Policial Pichari (fuera del Excel)
    ],
    'MR VIII Ayacucho' => [
        '00011426', // Policlínico Policial de Ayacucho
        '00011437', // Posta Médica PNP Huanta
        '00010900', // Policlínico Policial Ica
        '00011399', // Unidad Ejecutora 020: Sanidad de la PNP (Nasca)
        '00011400', // Posta Médica Policial Pisco
        '00011398', // Policlínico Policial Chincha
        '00027415', // Posta Médico Policial EESTP PNP Ayacucho (fuera del Excel)
        '00027203', // Puesto de Salud PNP Palmapampa (fuera del Excel)
    ],
    'MR IX Arequipa' => [
        '00011794', // Hospital Regional PNP Arequipa
        '00011664', // Posta Médica Policial "San Martín de Porres" Arequipa
        '00011661', // Posta Médica Policial Camaná
        '00017336', // Posta Médica Policial Islay
    ],
    'MR X Puno' => [
        '00010235', // Policlínico Policial Puno
        '00010236', // Policlínico Policial Juliaca
    ],
    'MR XI San Martín' => [
        '00020827', // Policlínico PNP Tarapoto
        '00018077', // Policlínico Policial Moyobamba
        '00035992', // Policlínico Policial Chachapoyas
        '00018106', // Policlínico Policial Bagua Grande
        '00035199', // Sanidad PNP Bagua
        '00025272', // Posta de Salud Policial Santa Lucía
        '00035261', // Posta Médica Policial EESPP Tarapoto (fuera del Excel)
    ],
    'MR XII Áncash' => [
        '00010205', // Policlínico PNP Huaraz
        '00017690', // Policlínico PNP Chimbote
    ],
    'MR XIII Ucayali' => [
        '00010148', // Policlínico Policial Pucallpa
    ],
    'MR XIV Tacna' => [
        '00011528', // Policlínico Policial Tacna
        '00015236', // Posta Médica Policial Moquegua
        '00025870', // Posta de Salud Policial Ilo
    ],
    'MR XV Madre de Dios' => [
        '00009320', // Posta Médica de la PNP (Puerto Maldonado)
    ],
    'DIVRISSP Lima Centro' => [
        '00017391', // Policlínico COIP
        '00012885', // Policlínico PNP Walter Rosales León
        '00012822', // Centro Odontológico PNP Angamos (fuera del Excel)
    ],
    'DIVRISSP Lima Este' => [
        '00030839', // Policlínico Policial Zárate
        '00012275', // Policlínico PNP DINOES
        '00011227', // Posta de Salud Policial Chaclacayo
    ],
    'DIVRISSP Lima Norte' => [
        '00012739', // Policlínico Policial San Diego
        '00011876', // Policlínico PNP San Martín de Porres
        '00012923', // Posta Médica Policial ETS Escuela Puente Piedra
        '00012741', // Posta de Salud Policial Independencia
        '00012664', // Policlínico Policial Defensores de la Democracia Carabayllo
        '00010834', // Posta Médica Policial Huacho
    ],
    'DIVRISSP Lima Oeste' => [
        '00010557', // Policlínico Policial Callao
        '00010573', // Posta Médica Policial Ventanilla
        '00010610', // Posta Médica Policial Sede DIRAVPOL
        '00010451', // Posta Médica Policial VIPOL
        '00038693', // Centro de Salud Mental Comunitario de la PNP (fuera del Excel)
    ],
    'DIVRISSP Lima Sur' => [
        '00020382', // Policlínico Policial Chorrillos
        '00017849', // Policlínico Policial Cañete
        '00012740', // Policlínico Policial MININTER
        '00019390', // Posta Médica ETS PNP San Bartolo
    ],
    'Hospital Nacional Luis N. Sáenz' => [
        '00013591',
    ],
    'Hospital Geriátrico San José' => [
        '00014718',
    ],
    'Hospital Augusto B. Leguía' => [
        '00016094',
    ],
];

if (in_array('--sql', $argv, true)) {
    echo sqlServidor();
    exit;
}

$pdo = Database::conexion();
$pdo->beginTransaction();

// 1. Las 23 agrupaciones, en orden.
$buscarRed = $pdo->prepare('SELECT id FROM red_salud WHERE nombre = ?');
$crearRed = $pdo->prepare("INSERT INTO red_salud (nombre, diresa) VALUES (?, 'DIRSAPOL')");
$idRed = [];
$creadas = 0;
foreach (array_keys(MACRORREGIONES) as $nombre) {
    $buscarRed->execute([$nombre]);
    $id = $buscarRed->fetchColumn();
    if (!$id) {
        $crearRed->execute([$nombre]);
        $id = $pdo->lastInsertId();
        $creadas++;
    }
    $idRed[$nombre] = (int) $id;
}
echo "red_salud: {$creadas} agrupación(es) creada(s) de " . count(MACRORREGIONES) . ".\n";

$redDe = [];
foreach (MACRORREGIONES as $nombre => $codigos) {
    foreach ($codigos as $codigo) {
        $redDe[$codigo] = $idRed[$nombre];
    }
}

// 2. Usuarios con red: a la nueva agrupación si su red va entera a una sola.
$destinos = [];
foreach ($pdo->query('SELECT red_id, cod_renipress FROM establecimiento WHERE red_id IS NOT NULL') as $fila) {
    if (isset($redDe[$fila['cod_renipress']])) {
        $destinos[(int) $fila['red_id']][$redDe[$fila['cod_renipress']]] = true;
    }
}
$moverUsuarios = $pdo->prepare('UPDATE usuario SET red_id = ? WHERE red_id = ?');
$usuariosMovidos = 0;
foreach ($destinos as $redVieja => $nuevas) {
    if (count($nuevas) === 1 && !in_array($redVieja, $idRed, true)) {
        $moverUsuarios->execute([array_key_first($nuevas), $redVieja]);
        $usuariosMovidos += $moverUsuarios->rowCount();
    }
}
echo "usuario: {$usuariosMovidos} usuario(s) pasados a su macrorregión o red.\n";

// 3. Establecimientos, por código RENIPRESS.
$moverEstablecimiento = $pdo->prepare('UPDATE establecimiento SET red_id = ? WHERE cod_renipress = ?');
$establecimientosMovidos = 0;
foreach ($redDe as $codigo => $red) {
    $moverEstablecimiento->execute([$red, $codigo]);
    $establecimientosMovidos += $moverEstablecimiento->rowCount();
}
echo "establecimiento: {$establecimientosMovidos} establecimiento(s) reasignado(s).\n";

// 4. Redes viejas sin uso.
$nuevas = implode(',', $idRed);
$borradas = $pdo->exec(
    "DELETE FROM red_salud
      WHERE id NOT IN ({$nuevas})
        AND id NOT IN (SELECT red_id FROM establecimiento WHERE red_id IS NOT NULL)
        AND id NOT IN (SELECT red_id FROM usuario WHERE red_id IS NOT NULL)"
);
echo "red_salud: {$borradas} red(es) vieja(s) borrada(s).\n";

$pdo->commit();

// Lo que queda por revisar a mano.
foreach ($pdo->query(
    "SELECT es.cod_renipress, es.nombre, r.nombre AS red FROM establecimiento es
       LEFT JOIN red_salud r ON r.id = es.red_id
      WHERE es.red_id IS NULL OR es.red_id NOT IN ({$nuevas}) ORDER BY es.nombre"
) as $fila) {
    echo "  REVISAR establecimiento sin macrorregión: {$fila['cod_renipress']} {$fila['nombre']} (" . ($fila['red'] ?? 'sin red') . ")\n";
}
foreach ($pdo->query(
    "SELECT u.nombre, u.rol, r.nombre AS red FROM usuario u JOIN red_salud r ON r.id = u.red_id
      WHERE u.red_id NOT IN ({$nuevas}) ORDER BY u.nombre"
) as $fila) {
    echo "  REVISAR usuario en una red que se dividió: {$fila['nombre']} ({$fila['rol']}, {$fila['red']}). Asígnale su macrorregión o red en Catálogos > Usuarios.\n";
}
foreach ($pdo->query(
    'SELECT r.nombre, COUNT(es.id) AS n FROM red_salud r LEFT JOIN establecimiento es ON es.red_id = r.id GROUP BY r.id, r.nombre ORDER BY r.id'
) as $fila) {
    echo "  {$fila['nombre']}: {$fila['n']}\n";
}

/** El mismo cambio en SQL para phpMyAdmin (el servidor no tiene consola). */
function sqlServidor(): string
{
    $q = fn(string $s) => "'" . str_replace("'", "''", $s) . "'";
    $nombres = implode(",\n  ", array_map($q, array_keys(MACRORREGIONES)));

    $sql = "-- Macrorregiones y redes de la Sanidad PNP en lugar de las redes por\n"
        . "-- departamento (2026-12-15). Mismo cambio que set_macrorregiones_red.php,\n"
        . "-- para phpMyAdmin. GENERADO con: php sql/migraciones/set_macrorregiones_red.php --sql\n"
        . "-- (no editar a mano: cambiar el .php y volver a generar). Idempotente.\n\n"
        . "START TRANSACTION;\n\n"
        . "-- 1. Las 23 agrupaciones, en orden (las listas ordenan las redes por id).\n";
    foreach (array_keys(MACRORREGIONES) as $nombre) {
        $sql .= "INSERT INTO red_salud (nombre, diresa) SELECT {$q($nombre)}, 'DIRSAPOL' FROM DUAL\n"
            . " WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = {$q($nombre)});\n";
    }

    $filas = [];
    foreach (MACRORREGIONES as $nombre => $codigos) {
        foreach ($codigos as $codigo) {
            $filas[] = "  ({$q($codigo)}, {$q($nombre)})";
        }
    }
    $sql .= "\n-- Establecimiento (código RENIPRESS) -> macrorregión o red.\n"
        . "DROP TEMPORARY TABLE IF EXISTS tmp_macro;\n"
        . "CREATE TEMPORARY TABLE tmp_macro (cod_renipress VARCHAR(8) COLLATE utf8mb4_unicode_ci PRIMARY KEY, red VARCHAR(120) COLLATE utf8mb4_unicode_ci NOT NULL);\n"
        . "INSERT INTO tmp_macro VALUES\n" . implode(",\n", $filas) . ";\n\n"
        . "-- 2. Usuarios con red: a la nueva agrupación si su red va entera a una sola.\n"
        . "DROP TEMPORARY TABLE IF EXISTS tmp_red_usuario;\n"
        . "CREATE TEMPORARY TABLE tmp_red_usuario AS\n"
        . "  SELECT es.red_id AS red_vieja, MIN(n.id) AS red_nueva, COUNT(DISTINCT n.id) AS destinos\n"
        . "    FROM establecimiento es\n"
        . "    JOIN tmp_macro t ON t.cod_renipress = es.cod_renipress\n"
        . "    JOIN red_salud n ON n.nombre = t.red\n"
        . "   WHERE es.red_id IS NOT NULL\n"
        . "   GROUP BY es.red_id;\n"
        . "UPDATE usuario u JOIN tmp_red_usuario m ON m.red_vieja = u.red_id\n"
        . "   SET u.red_id = m.red_nueva\n"
        . " WHERE m.destinos = 1 AND m.red_vieja <> m.red_nueva;\n\n"
        . "-- 3. Establecimientos, por código RENIPRESS.\n"
        . "UPDATE establecimiento es\n"
        . "  JOIN tmp_macro t ON t.cod_renipress = es.cod_renipress\n"
        . "  JOIN red_salud n ON n.nombre = t.red\n"
        . "   SET es.red_id = n.id;\n\n"
        . "-- 4. Redes viejas sin uso.\n"
        . "DELETE FROM red_salud\n"
        . " WHERE nombre NOT IN (\n  {$nombres})\n"
        . "   AND id NOT IN (SELECT red_id FROM establecimiento WHERE red_id IS NOT NULL)\n"
        . "   AND id NOT IN (SELECT red_id FROM usuario WHERE red_id IS NOT NULL);\n\n"
        . "COMMIT;\n\n"
        . "-- Comprobación 1: las 23 agrupaciones con sus establecimientos, en orden.\n"
        . "-- Deben ser 23 filas y ninguna red vieja (si aparece una, ver la 3).\n"
        . "SELECT r.id, r.nombre, COUNT(es.id) AS establecimientos\n"
        . "  FROM red_salud r LEFT JOIN establecimiento es ON es.red_id = r.id\n"
        . " GROUP BY r.id, r.nombre ORDER BY r.id;\n\n"
        . "-- Comprobación 2: establecimientos que no están en la lista (debe salir vacía).\n"
        . "SELECT es.cod_renipress, es.nombre, r.nombre AS red\n"
        . "  FROM establecimiento es LEFT JOIN red_salud r ON r.id = es.red_id\n"
        . " WHERE es.cod_renipress NOT IN (SELECT cod_renipress FROM tmp_macro);\n\n"
        . "-- Comprobación 3: usuarios en una red que se dividió (Red Lima...). Asignarles\n"
        . "-- su macrorregión o red en Catálogos > Usuarios; después, borrar la red vieja\n"
        . "-- en Catálogos > Redes.\n"
        . "SELECT u.id, u.nombre, u.rol, r.nombre AS red\n"
        . "  FROM usuario u JOIN red_salud r ON r.id = u.red_id\n"
        . " WHERE r.nombre NOT IN (\n  {$nombres});\n";

    return $sql;
}
