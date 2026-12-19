-- Estadística de dengue (2026-12-19) - versión para el servidor (phpMyAdmin).
-- Correr UNA vez, antes de subir los archivos. Equivale a add_estadistica_dengue.php.
-- 1) Rol ESTADISTICA (Estadística DIRSAPOL: solo lectura nacional del dengue).
-- 2) dengue_sin_casos: botón «Sin casos de dengue» del Panel del registrador.
-- 3) descarga_nominal: quién descargó la base con datos de pacientes.

ALTER TABLE usuario MODIFY rol enum('ADMIN','REGISTRADOR','JEFE_RED','ESTADISTICA')
  COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'REGISTRADOR';

CREATE TABLE IF NOT EXISTS dengue_sin_casos (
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
  KEY fk_dengue_sin_casos_anulada_por (anulada_por)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE dengue_sin_casos
  ADD CONSTRAINT fk_dengue_sin_casos_est FOREIGN KEY (establecimiento_id) REFERENCES establecimiento (id),
  ADD CONSTRAINT fk_dengue_sin_casos_usuario FOREIGN KEY (usuario_id) REFERENCES usuario (id),
  ADD CONSTRAINT fk_dengue_sin_casos_anulada_por FOREIGN KEY (anulada_por) REFERENCES usuario (id);

CREATE TABLE IF NOT EXISTS descarga_nominal (
  id int NOT NULL AUTO_INCREMENT,
  usuario_id int NOT NULL,
  reporte varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  detalle varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  filas int NOT NULL DEFAULT 0,
  ip varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  creado_en timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_descarga_nominal_fecha (creado_en),
  KEY fk_descarga_nominal_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE descarga_nominal
  ADD CONSTRAINT fk_descarga_nominal_usuario FOREIGN KEY (usuario_id) REFERENCES usuario (id);

-- Verificación: el rol debe listar ESTADISTICA y las dos tablas deben existir.
SHOW COLUMNS FROM usuario LIKE 'rol';
SHOW TABLES LIKE 'dengue_sin_casos';
SHOW TABLES LIKE 'descarga_nominal';
