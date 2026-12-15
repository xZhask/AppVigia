-- Edad obligatoria en las fichas MINSA (2026-12-14). Mismo cambio que
-- set_edad_obligatoria_fichas.php, para phpMyAdmin. Idempotente.
UPDATE enfermedad SET unidades_edad = '["ANIOS","MESES","DIAS"]'
 WHERE unidades_edad IS NULL
   AND cie10 IN ('A97','B01','B26','A36','A95','B55','B57','A44','A80','B05','Z21','B24','A50','Y07','V99','O95');
UPDATE enfermedad SET unidades_edad = '["DIAS"]' WHERE unidades_edad IS NULL AND cie10 = 'A33';

-- Comprobación: solo P96 debe quedar sin unidades_edad.
SELECT cie10, unidades_edad FROM enfermedad WHERE activo = 1 ORDER BY unidades_edad IS NULL DESC, cie10;
