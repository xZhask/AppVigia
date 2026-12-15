-- Formulario diario de EDAs e IRAs (2026-12-15).
-- Mismo cambio que add_eda_ira_diario.php, para phpMyAdmin. GENERADO con:
--   php sql/migraciones/add_eda_ira_diario.php --sql
-- (no editar a mano).
-- Servidor MariaDB: las claves foráneas van aparte (ver el .php). Si las
-- tablas ya existen, correr solo el bloque 1; los ALTER del bloque 2
-- fallan si su clave ya existe ("Duplicate key" / "errno: 121").
-- APLICADO EN PRODUCCIÓN el 15/12/2026 (bloques 1 y 2).

-- 1. Tablas (se pueden correr más de una vez).
CREATE TABLE IF NOT EXISTS `eda_ira_dia` (
  `id` int NOT NULL AUTO_INCREMENT,
  `establecimiento_id` int NOT NULL,
  `fecha` date NOT NULL,
  `anio_epi` smallint NOT NULL,
  `semana_epi` smallint NOT NULL,
  `usuario_id` int NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `actualizado_por` int DEFAULT NULL,
  `actualizado_en` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_eda_ira_dia` (`establecimiento_id`,`fecha`),
  KEY `ix_eda_ira_dia_se` (`anio_epi`,`semana_epi`),
  KEY `fk_eda_ira_dia_usuario` (`usuario_id`),
  KEY `fk_eda_ira_dia_actualizado_por` (`actualizado_por`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `eda_ira_conteo` (
  `dia_id` int NOT NULL,
  `beneficiario` enum('TITULAR_ACT','TITULAR_RET','TITULAR_DISP','FAMILIAR','FORMACION','PARTICULAR') COLLATE utf8mb4_unicode_ci NOT NULL,
  `formulario` enum('EDA','IRA') COLLATE utf8mb4_unicode_ci NOT NULL,
  `fila` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `columna` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL,
  `valor` smallint unsigned NOT NULL,
  PRIMARY KEY (`dia_id`,`beneficiario`,`formulario`,`fila`,`columna`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Claves foráneas, una por una.
ALTER TABLE `eda_ira_dia` ADD CONSTRAINT `fk_eda_ira_dia_est` FOREIGN KEY (`establecimiento_id`) REFERENCES `establecimiento` (`id`);
ALTER TABLE `eda_ira_dia` ADD CONSTRAINT `fk_eda_ira_dia_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`);
ALTER TABLE `eda_ira_dia` ADD CONSTRAINT `fk_eda_ira_dia_actualizado_por` FOREIGN KEY (`actualizado_por`) REFERENCES `usuario` (`id`);
ALTER TABLE `eda_ira_conteo` ADD CONSTRAINT `fk_eda_ira_conteo_dia` FOREIGN KEY (`dia_id`) REFERENCES `eda_ira_dia` (`id`) ON DELETE CASCADE;

-- Comprobación: deben salir las 2 tablas.
SHOW TABLES LIKE 'eda_ira%';
