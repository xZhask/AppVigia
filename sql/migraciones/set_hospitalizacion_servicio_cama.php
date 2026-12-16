<?php
/**
 * Celular del paciente en todas las fichas y servicio/cama de hospitalización
 * (2026-12-16, pedido de Epidemiología antes de replicar la base de
 * laboratorio del Hospital Central LNS).
 *
 *   1. Tabla servicio_hospitalario (Catálogos › Establecimientos › Servicios
 *      de hospitalización), con una lista inicial.
 *   2. caso.hosp_servicio_id / hosp_servicio_otro / hosp_cama /
 *      hosp_fecha_ingreso: se llenan solo si la ficha marca al paciente como
 *      hospitalizado (nucleo_ajustes.hospitalizacion).
 *   3. nucleo_omitidos: ninguna ficha omite ya "celular" (opcional en todas).
 *      O95 y P96 lo llaman "Teléfono de contacto (familiar o responsable)"
 *      (nucleo_ajustes.etiquetas.celular).
 *   4. nucleo_ajustes.hospitalizacion en las 15 fichas MINSA con pregunta de
 *      hospitalización y en el Registro PNP (este, además, con fecha de
 *      ingreso).
 *   5. A80: "Servicio" y "N.° cama" propios pasan a las columnas comunes
 *      (hosp_servicio_otro, hosp_cama) y se borran sus campo_def.
 *
 * Es lo mismo que manifiesto_fichas.json. Idempotente.
 * En el servidor: set_hospitalizacion_servicio_cama_servidor.sql en phpMyAdmin.
 */
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

const SERVICIOS_INICIALES = [
    'Cirugía', 'Clínica de oficiales', 'Emergencia / observación', 'Ginecoobstetricia',
    'Medicina interna', 'Neonatología', 'Pediatría', 'UCI', 'UCI neonatal', 'UCI pediátrica',
];

// Campo de la ficha que dice si el paciente está hospitalizado y valor que lo
// activa (el mismo valor_activador de sus campos hijos).
const HOSPITALIZACION = [
    'A00'     => ['si' => ['clave' => 'a00_hospitalizado', 'valores' => ['SI']]],
    'A33'     => ['si' => ['clave' => 'a33_hospitalizado', 'valores' => ['SI']]],
    'A35'     => ['si' => ['clave' => 'a35_hospitalizado', 'valores' => ['SI']]],
    'A36'     => ['si' => ['clave' => 'a36_hospitalizado', 'valores' => ['SI']]],
    'A37.0'   => ['si' => ['clave' => 'a37_0_hospitalizacion', 'valores' => ['1']]],
    'A44'     => ['si' => ['clave' => 'a44_hospitalizado', 'valores' => ['1']]],
    'A80'     => ['si' => ['clave' => 'a80_hospitalizacion', 'valores' => ['SI']]],
    'A95'     => ['si' => ['clave' => 'a95_hospitalizado', 'valores' => ['1']]],
    'A97'     => ['si' => ['clave' => 'a97_hospitalizado', 'valores' => ['1']]],
    'B01'     => ['si' => ['clave' => 'b01_hospitalizacion', 'valores' => ['1']]],
    'B04X'    => ['si' => ['clave' => 'b04x_hospitalizado', 'valores' => ['SI']]],
    'B05'     => ['si' => ['clave' => 'b05_hospitalizado', 'valores' => ['SI']]],
    'B26'     => ['si' => ['clave' => 'b26_hospitalizacion', 'valores' => ['1']]],
    'B57'     => ['si' => ['clave' => 'b57_hospitalizado', 'valores' => ['1']]],
    'P35.0'   => ['si' => ['clave' => 'p35_0_hospitalizacion', 'valores' => ['1']]],
    'REG-PNP' => ['si' => ['clave' => 'reg_situacion', 'valores' => ['HOSPITALIZADO']], 'fecha_ingreso' => true],
];

$pdo = Database::conexion();

// ---------- 1. Catálogo de servicios ----------
$pdo->exec("CREATE TABLE IF NOT EXISTS `servicio_hospitalario` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_servicio_hosp_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$insertar = $pdo->prepare('INSERT IGNORE INTO servicio_hospitalario (nombre) VALUES (?)');
foreach (SERVICIOS_INICIALES as $nombre) {
    $insertar->execute([$nombre]);
}
echo 'servicio_hospitalario: ' . (int) $pdo->query('SELECT COUNT(*) FROM servicio_hospitalario')->fetchColumn() . " servicio(s).\n";

// ---------- 2. Columnas en caso ----------
$columnas = array_column($pdo->query("SHOW COLUMNS FROM caso LIKE 'hosp\\_%'")->fetchAll(), 'Field');
if (!in_array('hosp_servicio_id', $columnas, true)) {
    $pdo->exec("ALTER TABLE `caso`
        ADD COLUMN `hosp_fecha_ingreso` date DEFAULT NULL AFTER `fecha_alta`,
        ADD COLUMN `hosp_servicio_id` int DEFAULT NULL AFTER `hosp_fecha_ingreso`,
        ADD COLUMN `hosp_servicio_otro` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `hosp_servicio_id`,
        ADD COLUMN `hosp_cama` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `hosp_servicio_otro`,
        ADD KEY `ix_caso_hosp_servicio` (`hosp_servicio_id`),
        ADD CONSTRAINT `fk_caso_hosp_servicio` FOREIGN KEY (`hosp_servicio_id`) REFERENCES `servicio_hospitalario` (`id`)");
    echo "caso: columnas hosp_* creadas.\n";
} else {
    echo "caso: columnas hosp_* ya existían.\n";
}

// ---------- 3 y 4. Ajustes del núcleo ----------
$etiquetaContacto = 'Teléfono de contacto (familiar o responsable)';
$leer = $pdo->prepare('SELECT nucleo_omitidos, nucleo_ajustes FROM enfermedad WHERE cie10 = ?');
$guardar = $pdo->prepare('UPDATE enfermedad SET nucleo_omitidos = ?, nucleo_ajustes = ? WHERE cie10 = ?');
foreach ($pdo->query('SELECT cie10 FROM enfermedad ORDER BY cie10')->fetchAll(PDO::FETCH_COLUMN) as $cie10) {
    $leer->execute([$cie10]);
    $fila = $leer->fetch();
    $omitidos = json_decode((string) ($fila['nucleo_omitidos'] ?? ''), true);
    $ajustes = json_decode((string) ($fila['nucleo_ajustes'] ?? ''), true);
    $ajustes = is_array($ajustes) ? $ajustes : [];
    $cambios = [];

    if (is_array($omitidos) && in_array('celular', $omitidos, true)) {
        $omitidos = array_values(array_diff($omitidos, ['celular']));
        $cambios[] = 'muestra el celular';
    }
    if (in_array($cie10, ['O95', 'P96'], true) && ($ajustes['etiquetas']['celular'] ?? null) !== $etiquetaContacto) {
        $ajustes['etiquetas'] = ($ajustes['etiquetas'] ?? []) + ['celular' => $etiquetaContacto];
        $cambios[] = 'celular como teléfono de contacto';
    }
    if (isset(HOSPITALIZACION[$cie10]) && !isset($ajustes['hospitalizacion'])) {
        $ajustes['hospitalizacion'] = HOSPITALIZACION[$cie10];
        $cambios[] = 'servicio y cama';
    }
    if ($cambios) {
        $guardar->execute([
            is_array($omitidos) ? json_encode($omitidos, JSON_UNESCAPED_UNICODE) : $fila['nucleo_omitidos'],
            $ajustes ? json_encode($ajustes, JSON_UNESCAPED_UNICODE) : null,
            $cie10,
        ]);
        echo "  {$cie10}: " . implode(', ', $cambios) . ".\n";
    }
}

// ---------- 5. A80: Servicio y N.° cama a las columnas comunes ----------
$copiados = $pdo->exec("UPDATE caso c
      JOIN caso_valor cv ON cv.caso_id = c.id
      JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a80_servicio'
       SET c.hosp_servicio_otro = LEFT(TRIM(cv.valor), 80)
     WHERE TRIM(cv.valor) <> '' AND c.hosp_servicio_id IS NULL AND c.hosp_servicio_otro IS NULL");
$copiados += $pdo->exec("UPDATE caso c
      JOIN caso_valor cv ON cv.caso_id = c.id
      JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a80_n_cama'
       SET c.hosp_cama = LEFT(TRIM(cv.valor), 20)
     WHERE TRIM(cv.valor) <> '' AND c.hosp_cama IS NULL");
$pdo->exec("DELETE cv FROM caso_valor cv JOIN campo_def cd ON cd.id = cv.campo_def_id WHERE cd.clave IN ('a80_servicio', 'a80_n_cama')");
$borrados = $pdo->exec("DELETE FROM campo_def WHERE clave IN ('a80_servicio', 'a80_n_cama')");
echo "A80: {$copiados} valor(es) copiados, {$borrados} campo(s) propios borrados.\n";
