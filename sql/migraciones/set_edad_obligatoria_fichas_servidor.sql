-- Edad obligatoria en las fichas MINSA y edad en semanas (2026-12-14). Mismo
-- cambio que set_edad_obligatoria_fichas.php, para phpMyAdmin. Idempotente.
ALTER TABLE caso MODIFY edad_unidad enum('ANIOS','MESES','SEMANAS','DIAS','HORAS','MINUTOS') COLLATE utf8mb4_unicode_ci DEFAULT NULL;

UPDATE enfermedad SET unidades_edad = '["ANIOS","MESES","DIAS"]'
 WHERE unidades_edad IS NULL
   AND cie10 IN ('A97','B01','B26','A36','A95','B55','B57','A44','A80','B05','Z21','B24','A50','Y07','V99','O95');
UPDATE enfermedad SET unidades_edad = '["DIAS"]' WHERE unidades_edad IS NULL AND cie10 = 'A33';

UPDATE enfermedad SET unidades_edad = REPLACE(unidades_edad, '"MESES","DIAS"', '"MESES","SEMANAS","DIAS"')
 WHERE unidades_edad LIKE '%"ANIOS","MESES","DIAS"%';

-- Comprobación: solo P96 sin edad; P35.0 = ["MESES","DIAS"], A33 = ["DIAS"],
-- A35 y A37.0 = ["ANIOS","MESES"]; las demás con "SEMANAS".
SELECT cie10, unidades_edad FROM enfermedad WHERE activo = 1 ORDER BY unidades_edad IS NULL DESC, cie10;
