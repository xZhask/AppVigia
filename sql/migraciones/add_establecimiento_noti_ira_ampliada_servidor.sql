-- establecimiento.noti_ira_ampliada (2026-12-15): IRAS de 5 años a más por
-- grupo de edad en el formulario diario y en NOTI, por establecimiento.
-- Para phpMyAdmin. Se puede correr más de una vez: si la columna existe, no
-- hace nada. Después se marca cada IPRESS en Catálogos › Establecimientos.

SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'establecimiento' AND column_name = 'noti_ira_ampliada') = 0,
  'ALTER TABLE `establecimiento` ADD COLUMN `noti_ira_ampliada` tinyint(1) NOT NULL DEFAULT ''0'' AFTER `correo`',
  'DO 0');
PREPARE paso FROM @sql;
EXECUTE paso;
DEALLOCATE PREPARE paso;

-- Comprobación: debe dar 1 columna.
SELECT COUNT(*) AS columna_creada FROM information_schema.columns
 WHERE table_schema = DATABASE() AND table_name = 'establecimiento' AND column_name = 'noti_ira_ampliada';
