-- Columnas que estaban en 01_esquema_actual.sql sin migración (2026-12-15).
-- Mismo cambio que add_columnas_sin_migracion.php, para phpMyAdmin. GENERADO con:
--   php sql/migraciones/add_columnas_sin_migracion.php --sql
-- (no editar a mano). Idempotente: agrega solo lo que falta; si la base se
-- instaló desde el esquema, ya lo tiene todo y no cambia nada.

SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso' AND column_name = 'investigador_telefono') = 0, CONCAT('ALTER TABLE `caso` ADD COLUMN `investigador_telefono` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso' AND column_name = 'investigador_cargo') > 0, ' AFTER `investigador_cargo`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso' AND column_name = 'investigador_email') = 0, CONCAT('ALTER TABLE `caso` ADD COLUMN `investigador_email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso' AND column_name = 'investigador_telefono') > 0, ' AFTER `investigador_telefono`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_muestra' AND column_name = 'fecha_envio_eess_red') = 0, CONCAT('ALTER TABLE `caso_muestra` ADD COLUMN `fecha_envio_eess_red` date DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_muestra' AND column_name = 'fecha_toma') > 0, ' AFTER `fecha_toma`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_muestra' AND column_name = 'fecha_envio_red_lrr') = 0, CONCAT('ALTER TABLE `caso_muestra` ADD COLUMN `fecha_envio_red_lrr` date DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_muestra' AND column_name = 'fecha_envio_eess_red') > 0, ' AFTER `fecha_envio_eess_red`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_muestra' AND column_name = 'fecha_envio_lrr_ins') = 0, CONCAT('ALTER TABLE `caso_muestra` ADD COLUMN `fecha_envio_lrr_ins` date DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_muestra' AND column_name = 'fecha_envio_red_lrr') > 0, ' AFTER `fecha_envio_red_lrr`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_sujeto' AND column_name = 'distrito_id') = 0, CONCAT('ALTER TABLE `caso_sujeto` ADD COLUMN `distrito_id` char(6) COLLATE utf8mb4_unicode_ci DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_sujeto' AND column_name = 'ocupacion') > 0, ' AFTER `ocupacion`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_sujeto' AND column_name = 'direccion') = 0, CONCAT('ALTER TABLE `caso_sujeto` ADD COLUMN `direccion` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_sujeto' AND column_name = 'distrito_id') > 0, ' AFTER `distrito_id`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'fabricante') = 0, CONCAT('ALTER TABLE `caso_vacuna` ADD COLUMN `fabricante` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'hora') > 0, ' AFTER `hora`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'lote') = 0, CONCAT('ALTER TABLE `caso_vacuna` ADD COLUMN `lote` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'fabricante') > 0, ' AFTER `fabricante`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'via') = 0, CONCAT('ALTER TABLE `caso_vacuna` ADD COLUMN `via` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'lote') > 0, ' AFTER `lote`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'sitio') = 0, CONCAT('ALTER TABLE `caso_vacuna` ADD COLUMN `sitio` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'via') > 0, ' AFTER `via`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'fecha_vencimiento') = 0, CONCAT('ALTER TABLE `caso_vacuna` ADD COLUMN `fecha_vencimiento` date DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'sitio') > 0, ' AFTER `sitio`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'establecimiento') = 0, CONCAT('ALTER TABLE `caso_vacuna` ADD COLUMN `establecimiento` varchar(160) COLLATE utf8mb4_unicode_ci DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'fecha_vencimiento') > 0, ' AFTER `fecha_vencimiento`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'adyuvante') = 0, CONCAT('ALTER TABLE `caso_vacuna` ADD COLUMN `adyuvante` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL', IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'caso_vacuna' AND column_name = 'establecimiento') > 0, ' AFTER `establecimiento`', '')), 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'caso_sujeto' AND index_name = 'fk_cs_distrito') = 0, 'ALTER TABLE `caso_sujeto` ADD KEY `fk_cs_distrito` (`distrito_id`)', 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;
SET @sql = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = 'caso_sujeto' AND constraint_name = 'fk_cs_distrito' AND constraint_type = 'FOREIGN KEY') = 0, 'ALTER TABLE `caso_sujeto` ADD CONSTRAINT `fk_cs_distrito` FOREIGN KEY (`distrito_id`) REFERENCES `distrito` (`id`)', 'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;

-- Comprobación: 14, 1 y 1.
SELECT
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND (table_name, column_name) IN (
     ('caso','investigador_telefono'), ('caso','investigador_email'),
     ('caso_muestra','fecha_envio_eess_red'), ('caso_muestra','fecha_envio_red_lrr'), ('caso_muestra','fecha_envio_lrr_ins'),
     ('caso_sujeto','distrito_id'), ('caso_sujeto','direccion'),
     ('caso_vacuna','fabricante'), ('caso_vacuna','lote'), ('caso_vacuna','via'), ('caso_vacuna','sitio'),
     ('caso_vacuna','fecha_vencimiento'), ('caso_vacuna','establecimiento'), ('caso_vacuna','adyuvante'))) AS columnas_de_14,
  (SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'caso_sujeto' AND index_name = 'fk_cs_distrito') AS indice_de_1,
  (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = 'caso_sujeto' AND constraint_name = 'fk_cs_distrito' AND constraint_type = 'FOREIGN KEY') AS clave_foranea_de_1;
