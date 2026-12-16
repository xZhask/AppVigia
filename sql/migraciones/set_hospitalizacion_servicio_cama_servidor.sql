-- Celular del paciente en todas las fichas y servicio/cama de hospitalización
-- (2026-12-16). Mismo cambio que set_hospitalizacion_servicio_cama.php, para
-- phpMyAdmin: sentencias directas, sin PREPARE ni information_schema.
-- Correr UNA vez, ANTES de subir el ZIP. El ALTER TABLE de la sección 2 falla
-- si se repite (columna duplicada); el resto se puede repetir sin efecto.

-- ---------- 1. Catálogo de servicios ----------
CREATE TABLE IF NOT EXISTS `servicio_hospitalario` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nombre` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_servicio_hosp_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO servicio_hospitalario (nombre) VALUES ('Cirugía'),('Clínica de oficiales'),('Emergencia / observación'),('Ginecoobstetricia'),('Medicina interna'),('Neonatología'),('Pediatría'),('UCI'),('UCI neonatal'),('UCI pediátrica');

-- ---------- 2. Columnas en caso ----------
ALTER TABLE `caso`
  ADD COLUMN `hosp_fecha_ingreso` date DEFAULT NULL AFTER `fecha_alta`,
  ADD COLUMN `hosp_servicio_id` int DEFAULT NULL AFTER `hosp_fecha_ingreso`,
  ADD COLUMN `hosp_servicio_otro` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `hosp_servicio_id`,
  ADD COLUMN `hosp_cama` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `hosp_servicio_otro`,
  ADD KEY `ix_caso_hosp_servicio` (`hosp_servicio_id`),
  ADD CONSTRAINT `fk_caso_hosp_servicio` FOREIGN KEY (`hosp_servicio_id`) REFERENCES `servicio_hospitalario` (`id`);

-- ---------- 3. Celular visible en todas las fichas ----------
UPDATE enfermedad
   SET nucleo_omitidos = REPLACE(REPLACE(REPLACE(nucleo_omitidos, '"celular",', ''), ', "celular"', ''), ',"celular"', '')
 WHERE nucleo_omitidos LIKE '%"celular"%';

UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"etiquetas":{"celular":"Teléfono de contacto (familiar o responsable)"}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"etiquetas":{"celular":"Teléfono de contacto (familiar o responsable)"}}'))
 WHERE cie10 = 'O95' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"etiquetas"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"etiquetas":{"celular":"Teléfono de contacto (familiar o responsable)"}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"etiquetas":{"celular":"Teléfono de contacto (familiar o responsable)"}}'))
 WHERE cie10 = 'P96' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"etiquetas"%');

-- ---------- 4. Servicio y cama bajo la pregunta de hospitalización ----------
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"a00_hospitalizado","valores":["SI"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"a00_hospitalizado","valores":["SI"]}}}'))
 WHERE cie10 = 'A00' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"a33_hospitalizado","valores":["SI"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"a33_hospitalizado","valores":["SI"]}}}'))
 WHERE cie10 = 'A33' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"a35_hospitalizado","valores":["SI"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"a35_hospitalizado","valores":["SI"]}}}'))
 WHERE cie10 = 'A35' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"a36_hospitalizado","valores":["SI"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"a36_hospitalizado","valores":["SI"]}}}'))
 WHERE cie10 = 'A36' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"a37_0_hospitalizacion","valores":["1"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"a37_0_hospitalizacion","valores":["1"]}}}'))
 WHERE cie10 = 'A37.0' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"a44_hospitalizado","valores":["1"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"a44_hospitalizado","valores":["1"]}}}'))
 WHERE cie10 = 'A44' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"a80_hospitalizacion","valores":["SI"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"a80_hospitalizacion","valores":["SI"]}}}'))
 WHERE cie10 = 'A80' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"a95_hospitalizado","valores":["1"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"a95_hospitalizado","valores":["1"]}}}'))
 WHERE cie10 = 'A95' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"a97_hospitalizado","valores":["1"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"a97_hospitalizado","valores":["1"]}}}'))
 WHERE cie10 = 'A97' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"b01_hospitalizacion","valores":["1"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"b01_hospitalizacion","valores":["1"]}}}'))
 WHERE cie10 = 'B01' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"b04x_hospitalizado","valores":["SI"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"b04x_hospitalizado","valores":["SI"]}}}'))
 WHERE cie10 = 'B04X' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"b05_hospitalizado","valores":["SI"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"b05_hospitalizado","valores":["SI"]}}}'))
 WHERE cie10 = 'B05' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"b26_hospitalizacion","valores":["1"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"b26_hospitalizacion","valores":["1"]}}}'))
 WHERE cie10 = 'B26' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"b57_hospitalizado","valores":["1"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"b57_hospitalizado","valores":["1"]}}}'))
 WHERE cie10 = 'B57' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"p35_0_hospitalizacion","valores":["1"]}}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"p35_0_hospitalizacion","valores":["1"]}}}'))
 WHERE cie10 = 'P35.0' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');
UPDATE enfermedad SET nucleo_ajustes = IF(nucleo_ajustes IS NULL OR TRIM(nucleo_ajustes) IN ('', '{}', 'null'),
    '{"hospitalizacion":{"si":{"clave":"reg_situacion","valores":["HOSPITALIZADO"]},"fecha_ingreso":true}}',
    CONCAT(LEFT(TRIM(nucleo_ajustes), CHAR_LENGTH(TRIM(nucleo_ajustes)) - 1), ',"hospitalizacion":{"si":{"clave":"reg_situacion","valores":["HOSPITALIZADO"]},"fecha_ingreso":true}}'))
 WHERE cie10 = 'REG-PNP' AND (nucleo_ajustes IS NULL OR nucleo_ajustes NOT LIKE '%"hospitalizacion"%');

-- ---------- 5. A80: Servicio y N.° cama propios pasan a las columnas comunes ----------
UPDATE caso c
  JOIN caso_valor cv ON cv.caso_id = c.id
  JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a80_servicio'
   SET c.hosp_servicio_otro = LEFT(TRIM(cv.valor), 80)
 WHERE TRIM(cv.valor) <> '' AND c.hosp_servicio_id IS NULL AND c.hosp_servicio_otro IS NULL;
UPDATE caso c
  JOIN caso_valor cv ON cv.caso_id = c.id
  JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a80_n_cama'
   SET c.hosp_cama = LEFT(TRIM(cv.valor), 20)
 WHERE TRIM(cv.valor) <> '' AND c.hosp_cama IS NULL;
DELETE cv FROM caso_valor cv JOIN campo_def cd ON cd.id = cv.campo_def_id WHERE cd.clave IN ('a80_servicio', 'a80_n_cama');
DELETE FROM campo_def WHERE clave IN ('a80_servicio', 'a80_n_cama');

-- ---------- Comprobación ----------
-- 10 servicios; ninguna ficha con "celular" omitido (0 filas);
-- 16 con hospitalizacion; O95 y P96 con la etiqueta; A80 sin sus 2 campos (0).
SELECT COUNT(*) AS servicios FROM servicio_hospitalario;
SELECT cie10 FROM enfermedad WHERE nucleo_omitidos LIKE '%"celular"%';
SELECT cie10, nucleo_ajustes FROM enfermedad WHERE nucleo_ajustes LIKE '%"hospitalizacion"%' OR nucleo_ajustes LIKE '%"celular"%' ORDER BY cie10;
SELECT COUNT(*) AS campos_a80_restantes FROM campo_def WHERE clave IN ('a80_servicio', 'a80_n_cama');
