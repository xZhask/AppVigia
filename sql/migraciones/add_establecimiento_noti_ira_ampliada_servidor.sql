-- establecimiento.noti_ira_ampliada (2026-12-15): marca del catálogo para
-- que el formato NOTI muestre IRAS de 5 años a más por grupo de edad.
-- Para phpMyAdmin. Sentencia directa: el usuario del hosting no puede
-- preparar consultas sobre information_schema (#1044), así que no se usa
-- PREPARE. Correr una sola vez; si responde «Duplicate column name», la
-- columna ya existía y no hay nada que hacer.
-- Después se marca cada IPRESS en Catálogos › Establecimientos.

ALTER TABLE `establecimiento` ADD COLUMN `noti_ira_ampliada` tinyint(1) NOT NULL DEFAULT 0 AFTER `correo`;

-- Comprobación (aparte): debe dar una fila, tinyint(1), por defecto 0.
-- SHOW COLUMNS FROM `establecimiento` LIKE 'noti_ira_ampliada';
