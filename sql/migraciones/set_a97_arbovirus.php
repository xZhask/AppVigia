<?php
/**
 * A97: códigos y opciones de arbovirosis del Área de Epidemiología PNP
 * (2026-12-17, imagen compartida por el área; decisión del usuario: "los de
 * la imagen").
 *
 *   - Chikungunya grave: A92.5 -> A92.G.   Zika: U06.9 -> A92.5.
 *   - Opciones nuevas: Zika en gestantes (U06.G), recién nacido expuesto a
 *     Zika (U06.E), síndrome congénito asociado a Zika (P35.4), Mayaro
 *     (A92.8) y Oropouche (A93.0).
 *
 * El valor guardado sale del texto de la opción (cargar_fichas.php:
 * mb_strtoupper(slug(...))), así que cambiar el código cambia el valor: los
 * casos que ya eligieron Chikungunya grave o Zika se pasan al valor nuevo
 * (misma enfermedad, código corregido). Deja el catálogo de
 * a97_enfermedad_evento igual al manifiesto (valores, textos y orden) y
 * copia del manifiesto el valor_activador de los campos que dependen de él.
 * Amplía campo_def.valor_activador a 500 (la lista de a97_clasificacion
 * pasa de 191). Idempotente. Para el servidor: set_a97_arbovirus_servidor.sql.
 *
 * Uso: php sql/migraciones/set_a97_arbovirus.php
 */
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

$pdo = Database::conexion();
$manifiesto = json_decode(file_get_contents(__DIR__ . '/../../manifiesto_fichas.json'), true);
$slug = function (string $texto): string {
    $texto = strtr(mb_strtolower(trim($texto), 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    return mb_strtoupper(trim(preg_replace('/[^a-z0-9]+/', '_', $texto), '_'));
};

$enfermedadId = (int) $pdo->query("SELECT id FROM enfermedad WHERE cie10 = 'A97'")->fetchColumn();
if (!$enfermedadId) {
    fwrite(STDERR, "A97 no existe en esta base (correr antes cargar_fichas.php).\n");
    exit(1);
}
$camposManifiesto = [];
foreach ($manifiesto['fichas']['A97']['secciones'] as $seccion) {
    foreach ($seccion['campos'] ?? [] as $c) {
        $camposManifiesto[$c['clave']] = $c;
    }
}
$campo = function (string $clave) use ($pdo, $enfermedadId): ?array {
    $consulta = $pdo->prepare('SELECT cd.* FROM campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id
                                WHERE s.enfermedad_id = ? AND cd.clave = ?');
    $consulta->execute([$enfermedadId, $clave]);
    return $consulta->fetch() ?: null;
};

$evento = $campo('a97_enfermedad_evento');
if (!$evento) {
    fwrite(STDERR, "A97: no existe a97_enfermedad_evento en esta base.\n");
    exit(1);
}
$catalogoId = (int) $evento['catalogo_id'];
$usos = $pdo->prepare('SELECT COUNT(*) FROM campo_def WHERE catalogo_id = ?');
$usos->execute([$catalogoId]);
if ((int) $usos->fetchColumn() !== 1) {
    fwrite(STDERR, "A97: el catálogo $catalogoId lo usa más de un campo; no se toca.\n");
    exit(1);
}

// Valor viejo -> valor nuevo (misma enfermedad, código corregido).
$renombres = [
    'CHIKUNGUNYA_GRAVE_CIE_10_A92_5' => 'CHIKUNGUNYA_GRAVE_CIE_10_A92_G',
    'ZIKA_CIE_10_U06_9'              => 'ZIKA_CIE_10_A92_5',
];

// La lista de a97_clasificacion pasa de 191 caracteres (sin índice: se
// puede ampliar). Va antes de la transacción: un ALTER la cerraría.
$largo = (int) $pdo->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'campo_def' AND COLUMN_NAME = 'valor_activador'")->fetchColumn();
if ($largo < 500) {
    $pdo->exec('ALTER TABLE campo_def MODIFY valor_activador varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL');
    echo "campo_def.valor_activador: varchar($largo) -> varchar(500).\n";
}

$pdo->beginTransaction();

foreach ($renombres as $viejo => $nuevo) {
    $casos = $pdo->prepare('UPDATE caso_valor SET valor = ? WHERE campo_def_id = ? AND valor = ?');
    $casos->execute([$nuevo, (int) $evento['id'], $viejo]);
    $item = $pdo->prepare('UPDATE catalogo_item SET valor = ? WHERE catalogo_id = ? AND valor = ?');
    $item->execute([$nuevo, $catalogoId, $viejo]);
    echo "A97: $viejo -> $nuevo (" . $item->rowCount() . ' opción, ' . $casos->rowCount() . " caso(s)).\n";
}

$existentes = $pdo->prepare('SELECT valor FROM catalogo_item WHERE catalogo_id = ?');
$existentes->execute([$catalogoId]);
$existentes = $existentes->fetchAll(PDO::FETCH_COLUMN);
$actualizar = $pdo->prepare('UPDATE catalogo_item SET etiqueta = ?, orden = ? WHERE catalogo_id = ? AND valor = ?');
$insertar = $pdo->prepare('INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden) VALUES (?, ?, ?, ?)');
$valoresManifiesto = [];
foreach ($camposManifiesto['a97_enfermedad_evento']['opciones'] as $i => $etiqueta) {
    $valor = $slug($etiqueta);
    $valoresManifiesto[] = $valor;
    if (in_array($valor, $existentes, true)) {
        $actualizar->execute([$etiqueta, $i + 1, $catalogoId, $valor]);
    } else {
        $insertar->execute([$catalogoId, $valor, $etiqueta, $i + 1]);
        echo "A97: opción nueva \"$etiqueta\".\n";
    }
}
foreach (array_diff(array_map(fn($v) => $renombres[$v] ?? $v, $existentes), $valoresManifiesto) as $valor) {
    echo "A97: aviso, la opción $valor está en la base y no en el manifiesto (no se borra).\n";
}

foreach (['a97_clasificacion', 'a97_clasificacion_zika'] as $clave) {
    $fila = $campo($clave);
    $activador = $camposManifiesto[$clave]['valor_activador'] ?? null;
    if ($fila && $activador !== null && $fila['valor_activador'] !== $activador) {
        $pdo->prepare('UPDATE campo_def SET valor_activador = ? WHERE id = ?')->execute([$activador, (int) $fila['id']]);
        echo "A97: $clave se muestra ahora con: $activador.\n";
    }
}

// Lista del CDC (cie10_vigilancia): de ella sale el tipo de notificación de
// cada fila del Panel y de «inmediatas recientes». Con A92.5 como
// chikungunya grave, un Zika salía como inmediato.
$pdo->exec("UPDATE cie10_vigilancia SET descripcion = 'Zika', notificacion = 'SEMANAL' WHERE codigo = 'A92.5'");
$pdo->exec("INSERT INTO cie10_vigilancia (codigo, prefijos, descripcion, notificacion, enfermedad_cie10, orden)
            SELECT 'A92.G', 'A92G', 'Fiebre de chikungunya grave', 'INMEDIATA', 'A97', COALESCE((SELECT orden FROM cie10_vigilancia WHERE codigo = 'A92.5'), 0)
            ON DUPLICATE KEY UPDATE descripcion = VALUES(descripcion), notificacion = VALUES(notificacion)");
echo "cie10_vigilancia: A92.5 = Zika (semanal), A92.G = chikungunya grave (inmediata).\n";

$pdo->commit();
echo "A97: listo.\n";
