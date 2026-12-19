<?php
/**
 * Estadística de dengue (2026-12-19): rol ESTADISTICA (Estadística DIRSAPOL,
 * la central: solo lectura nacional del dengue), la notificación diaria
 * «sin casos de dengue» de las IPRESS y el registro de quién descarga la
 * base nominal. Idempotente. En el servidor: add_estadistica_dengue_servidor.sql.
 *
 * Uso: php sql/migraciones/add_estadistica_dengue.php
 */
require __DIR__ . '/../../app/Core/Autoload.php';

use App\Core\Database;

$pdo = Database::conexion();

$rol = $pdo->query("SHOW COLUMNS FROM usuario LIKE 'rol'")->fetch();
if (!str_contains($rol['Type'], 'ESTADISTICA')) {
    $pdo->exec("ALTER TABLE usuario MODIFY rol enum('ADMIN','REGISTRADOR','JEFE_RED','ESTADISTICA')
                COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'REGISTRADOR'");
    echo "usuario.rol: agregado ESTADISTICA.\n";
} else {
    echo "usuario.rol: ya tiene ESTADISTICA.\n";
}

// "Hoy no hubo casos de dengue" (botón del Panel del registrador). Una fila
// por establecimiento + fecha; anularla no la borra. Registrar una ficha de
// dengue de ese día la anula sola (CasosController). No es obligatoria.
if (!$pdo->query("SHOW TABLES LIKE 'dengue_sin_casos'")->fetchColumn()) {
    $pdo->exec(
        "CREATE TABLE dengue_sin_casos (
            id int NOT NULL AUTO_INCREMENT,
            establecimiento_id int NOT NULL,
            fecha date NOT NULL,
            usuario_id int NOT NULL,
            creado_en timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            anulada_por int DEFAULT NULL,
            anulada_en timestamp NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_dengue_sin_casos (establecimiento_id, fecha),
            KEY fk_dengue_sin_casos_usuario (usuario_id),
            KEY fk_dengue_sin_casos_anulada_por (anulada_por),
            CONSTRAINT fk_dengue_sin_casos_est FOREIGN KEY (establecimiento_id) REFERENCES establecimiento (id),
            CONSTRAINT fk_dengue_sin_casos_usuario FOREIGN KEY (usuario_id) REFERENCES usuario (id),
            CONSTRAINT fk_dengue_sin_casos_anulada_por FOREIGN KEY (anulada_por) REFERENCES usuario (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "Tabla dengue_sin_casos creada.\n";
} else {
    echo "Tabla dengue_sin_casos ya existe.\n";
}

// Quién descargó datos con nombre y documento de pacientes, y cuándo.
if (!$pdo->query("SHOW TABLES LIKE 'descarga_nominal'")->fetchColumn()) {
    $pdo->exec(
        "CREATE TABLE descarga_nominal (
            id int NOT NULL AUTO_INCREMENT,
            usuario_id int NOT NULL,
            reporte varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
            detalle varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            filas int NOT NULL DEFAULT 0,
            ip varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
            creado_en timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY ix_descarga_nominal_fecha (creado_en),
            KEY fk_descarga_nominal_usuario (usuario_id),
            CONSTRAINT fk_descarga_nominal_usuario FOREIGN KEY (usuario_id) REFERENCES usuario (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "Tabla descarga_nominal creada.\n";
} else {
    echo "Tabla descarga_nominal ya existe.\n";
}
