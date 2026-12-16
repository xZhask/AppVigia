-- =====================================================================
-- Base de laboratorio del Hospital Central LNS, fase 2 (2026-12-17).
-- Correr en phpMyAdmin (base de VIGÍA) DESPUÉS de
-- set_hospitalizacion_servicio_cama_servidor.sql y ANTES de subir el ZIP.
--
--   1. caso: condición de egreso (hosp_condicion_egreso) y entrega del
--      resultado de laboratorio (resultado_entrega, resultado_entrega_fecha).
--   2. Catálogos de muestra: raspado de lesión, LCR, esputo; IgM, IgG.
--   3. Registro PNP: muestras (tipo, prueba, fechas, resultado).
--   4. Leishmaniasis (B55) y ESAVI (Y59.0): pregunta "¿Hospitalizado?".
--   5. Las 15 fichas MINSA con hospitalización: de qué campo propio sale la
--      fecha de ingreso, la condición y la fecha de egreso (para la sábana).
--
-- Sentencias directas (sin PREPARE ni information_schema). Si se corre dos
-- veces, el ALTER del paso 1 falla con "Duplicate column": todo lo demás
-- no repite nada. Es lo mismo que set_base_laboratorio.php en local.
-- =====================================================================

-- ---------- 1. Columnas en caso ----------
ALTER TABLE `caso`
  ADD COLUMN `hosp_condicion_egreso` enum('ALTA','REFERIDO','RETIRO_VOLUNTARIO') DEFAULT NULL AFTER `hosp_cama`,
  ADD COLUMN `resultado_entrega` enum('PENDIENTE','ENTREGADO','ENVIADO') DEFAULT NULL AFTER `hosp_condicion_egreso`,
  ADD COLUMN `resultado_entrega_fecha` date DEFAULT NULL AFTER `resultado_entrega`;

-- ---------- 2. Catálogos de muestra (tipo_muestra = 4, tipo_prueba = 5) ----------
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden) SELECT 4, 'RASPADO', 'Raspado de lesión', 22 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM catalogo_item WHERE catalogo_id = 4 AND valor = 'RASPADO');
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden) SELECT 4, 'LCR', 'Líquido cefalorraquídeo (LCR)', 23 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM catalogo_item WHERE catalogo_id = 4 AND valor = 'LCR');
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden) SELECT 4, 'ESPUTO', 'Esputo', 24 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM catalogo_item WHERE catalogo_id = 4 AND valor = 'ESPUTO');
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden) SELECT 5, 'IGM', 'Serología IgM', 14 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM catalogo_item WHERE catalogo_id = 5 AND valor = 'IGM');
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden) SELECT 5, 'IGG', 'Serología IgG', 15 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM catalogo_item WHERE catalogo_id = 5 AND valor = 'IGG');

-- ---------- 3. Registro PNP: muestras ----------
UPDATE enfermedad SET usa_muestras = 1, tablas_hijas = '["caso_muestra"]',
  columnas_muestra = '{"columnas":["tipo_muestra","tipo_prueba","fecha_toma","resultado","fecha_result","observaciones"],"opciones":{"tipo_muestra":["SUERO","SANGRE","HNF_ORF","HISOPADO","RASPADO","LESION","LCR","ORINA","HECES","ESPUTO","BIOPSIA"],"tipo_prueba":["RAPIDA","ELISA","IGM","IGG","PCR","AG","CULT","MICROSCOPIA","FROTIS_DIRECTO","HISTOPATOLOGIA","OTROS"],"resultado":["POS","NEG","IND"]}}'
  WHERE cie10 = 'REG-PNP';

-- ---------- 4. "¿Hospitalizado?" en B55 y Y59.0 ----------
SET @b55_existe := (SELECT COUNT(*) FROM campo_def WHERE clave = 'b55_hospitalizado');
SET @y59_existe := (SELECT COUNT(*) FROM campo_def WHERE clave = 'y59_0_hospitalizado');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, obligatorio, rol_sujeto, sensible, catalogo_id, depende_de, valor_activador, config, origen, orden)
  SELECT s.id, 'b55_hospitalizado', '¿Hospitalizado?', 'SI_NO', 0, 'CASO_INDICE', 0, NULL, NULL, NULL, NULL, 'FICHA_MINSA', 4
    FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id
   WHERE e.cie10 = 'B55' AND s.nombre = 'Diagnóstico' AND @b55_existe = 0;

-- Y59.0: va después de la historia clínica; los demás datos de la hospitalización dependen de él.
UPDATE campo_def c JOIN seccion_def s ON s.id = c.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id
   SET c.orden = c.orden + 1
 WHERE e.cie10 = 'Y59.0' AND s.nombre = 'Hospitalización' AND c.orden >= 2 AND @y59_existe = 0;
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, obligatorio, rol_sujeto, sensible, catalogo_id, depende_de, valor_activador, config, origen, orden)
  SELECT s.id, 'y59_0_hospitalizado', '¿Hospitalizado?', 'SI_NO', 0, 'CASO_INDICE', 0, NULL, NULL, NULL, NULL, 'FICHA_MINSA', 2
    FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id
   WHERE e.cie10 = 'Y59.0' AND s.nombre = 'Hospitalización' AND @y59_existe = 0;
SET @y59_hosp := (SELECT c.id FROM campo_def c JOIN seccion_def s ON s.id = c.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id
                   WHERE e.cie10 = 'Y59.0' AND c.clave = 'y59_0_hospitalizado');
UPDATE campo_def c JOIN seccion_def s ON s.id = c.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id
   SET c.depende_de = @y59_hosp, c.valor_activador = 'SI'
 WHERE e.cie10 = 'Y59.0' AND c.clave IN ('y59_0_fecha_de_ingreso', 'y59_0_fecha_de_alta', 'y59_0_dx_de_ingreso', 'y59_0_dx_de_egreso', 'y59_0_estado_de_alta', 'y59_0_transferido')
   AND @y59_hosp IS NOT NULL;

UPDATE enfermedad SET nucleo_ajustes = '{"fecha_inicio_sintomas_desde":"b55_fecha_de_inicio_de_sintomas_mucosa","hospitalizacion":{"si":{"clave":"b55_hospitalizado","valores":["SI"]},"fecha_ingreso":true}}'
  WHERE cie10 = 'B55' AND IFNULL(nucleo_ajustes, '') NOT LIKE '%"hospitalizacion"%';
UPDATE enfermedad SET reglas_campos = '[{"si":{"clave":"b55_hospitalizado","valores":["SI"]},"hospitalizado":true}]'
  WHERE cie10 = 'B55' AND IFNULL(reglas_campos, '') NOT LIKE '%b55_hospitalizado%';
UPDATE enfermedad SET nucleo_ajustes = '{"sin_documento":true,"investigador":{"campos":{"nombre":true,"cargo":true,"telefono":true}},"hospitalizacion":{"si":{"clave":"y59_0_hospitalizado","valores":["SI"]},"fecha_ingreso_desde":"y59_0_fecha_de_ingreso","condicion_egreso_desde":"y59_0_estado_de_alta","fecha_egreso_desde":"y59_0_fecha_de_alta"}}'
  WHERE cie10 = 'Y59.0' AND IFNULL(nucleo_ajustes, '') NOT LIKE '%"hospitalizacion"%';
UPDATE enfermedad SET reglas_campos = '[{"_nota":"Gestante solo con sexo Mujer, como Y07.","si":{"clave":"nucleo:sexo","valores":["F"]},"mostrar":["y59_0_gestante"]},{"_nota":"Estado de alta = Fallecido marca el caso como defunción (caso.fallecido).","si":{"clave":"y59_0_estado_de_alta","valores":["FALLECIDO"]},"fallecido":true},{"si":{"clave":"y59_0_hospitalizado","valores":["SI"]},"hospitalizado":true}]'
  WHERE cie10 = 'Y59.0' AND IFNULL(reglas_campos, '') NOT LIKE '%y59_0_hospitalizado%';

-- ---------- 5. Campos propios de ingreso y egreso (15 fichas MINSA) ----------
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"a97_hospitalizado","valores":["1"]}}',
  '"hospitalizacion":{"si":{"clave":"a97_hospitalizado","valores":["1"]},"fecha_ingreso_desde":"a97_fecha_de_hospitalizacion"}')
  WHERE cie10 = 'A97';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"a37_0_hospitalizacion","valores":["1"]}}',
  '"hospitalizacion":{"si":{"clave":"a37_0_hospitalizacion","valores":["1"]},"fecha_ingreso_desde":"a37_0_fecha_de_hospitalizacion","fecha_egreso_desde":"a37_0_fecha_de_alta"}')
  WHERE cie10 = 'A37.0';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"b01_hospitalizacion","valores":["1"]}}',
  '"hospitalizacion":{"si":{"clave":"b01_hospitalizacion","valores":["1"]},"fecha_ingreso_desde":"b01_fecha_de_hospitalizacion","condicion_egreso_desde":"b01_condicion_de_egreso","fecha_egreso_desde":"b01_fecha_de_egreso"}')
  WHERE cie10 = 'B01';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"b26_hospitalizacion","valores":["1"]}}',
  '"hospitalizacion":{"si":{"clave":"b26_hospitalizacion","valores":["1"]},"fecha_ingreso_desde":"b26_fecha_de_hospitalizacion","condicion_egreso_desde":"b26_condicion_de_egreso","fecha_egreso_desde":"b26_fecha_de_egreso"}')
  WHERE cie10 = 'B26';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"a36_hospitalizado","valores":["SI"]}}',
  '"hospitalizacion":{"si":{"clave":"a36_hospitalizado","valores":["SI"]},"fecha_ingreso_desde":"a36_fecha_de_hospitalizacion","condicion_egreso_desde":"a36_egreso_del_hospital","fecha_egreso_desde":"a36_fecha_de_alta"}')
  WHERE cie10 = 'A36';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"a95_hospitalizado","valores":["1"]}}',
  '"hospitalizacion":{"si":{"clave":"a95_hospitalizado","valores":["1"]},"fecha_ingreso_desde":"a95_fecha_de_hospitalizacion","condicion_egreso_desde":"a95_condicion_de_egreso","fecha_egreso_desde":"a95_fecha_de_egreso"}')
  WHERE cie10 = 'A95';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"b57_hospitalizado","valores":["1"]}}',
  '"hospitalizacion":{"si":{"clave":"b57_hospitalizado","valores":["1"]},"fecha_ingreso_desde":"b57_fecha_de_hospitalizacion","condicion_egreso_desde":"b57_condicion_de_egreso","fecha_egreso_desde":"b57_fecha_alta"}')
  WHERE cie10 = 'B57';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"a44_hospitalizado","valores":["1"]}}',
  '"hospitalizacion":{"si":{"clave":"a44_hospitalizado","valores":["1"]},"fecha_ingreso_desde":"a44_fecha_de_hospitalizacion","condicion_egreso_desde":"a44_condicion_de_alta"}')
  WHERE cie10 = 'A44';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"b04x_hospitalizado","valores":["SI"]}}',
  '"hospitalizacion":{"si":{"clave":"b04x_hospitalizado","valores":["SI"]},"fecha_ingreso_desde":"b04x_fecha_de_ingreso","fecha_egreso_desde":"b04x_fecha_de_egreso"}')
  WHERE cie10 = 'B04X';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"a00_hospitalizado","valores":["SI"]}}',
  '"hospitalizacion":{"si":{"clave":"a00_hospitalizado","valores":["SI"]},"fecha_ingreso_desde":"a00_fecha_de_hospitalizacion","fecha_egreso_desde":"a00_fecha_de_alta"}')
  WHERE cie10 = 'A00';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"a35_hospitalizado","valores":["SI"]}}',
  '"hospitalizacion":{"si":{"clave":"a35_hospitalizado","valores":["SI"]},"fecha_ingreso_desde":"a35_fecha_de_hospitalizacion","fecha_egreso_desde":"a35_fecha_de_alta"}')
  WHERE cie10 = 'A35';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"a33_hospitalizado","valores":["SI"]}}',
  '"hospitalizacion":{"si":{"clave":"a33_hospitalizado","valores":["SI"]},"fecha_ingreso_desde":"a33_fecha_de_hospitalizacion","condicion_egreso_desde":"a33_condiciones_de_alta","fecha_egreso_desde":"a33_fecha_de_alta"}')
  WHERE cie10 = 'A33';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"a80_hospitalizacion","valores":["SI"]}}',
  '"hospitalizacion":{"si":{"clave":"a80_hospitalizacion","valores":["SI"]},"fecha_ingreso_desde":"a80_fecha_de_hospitalizacion"}')
  WHERE cie10 = 'A80';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"b05_hospitalizado","valores":["SI"]}}',
  '"hospitalizacion":{"si":{"clave":"b05_hospitalizado","valores":["SI"]},"fecha_ingreso_desde":"b05_fecha_de_hospitalizacion"}')
  WHERE cie10 = 'B05';
UPDATE enfermedad SET nucleo_ajustes = REPLACE(nucleo_ajustes, '"hospitalizacion":{"si":{"clave":"p35_0_hospitalizacion","valores":["1"]}}',
  '"hospitalizacion":{"si":{"clave":"p35_0_hospitalizacion","valores":["1"]},"fecha_ingreso_desde":"p35_0_fecha_de_hospitalizacion"}')
  WHERE cie10 = 'P35.0';

-- ---------- Verificación ----------
SHOW COLUMNS FROM caso WHERE Field IN ('hosp_condicion_egreso', 'resultado_entrega', 'resultado_entrega_fecha');
SELECT catalogo_id, valor, etiqueta FROM catalogo_item WHERE catalogo_id IN (4, 5) AND valor IN ('RASPADO', 'LCR', 'ESPUTO', 'IGM', 'IGG');
-- 18 filas: campos_propios = 1 en las 15 fichas MINSA y Y59.0; 0 en B55 y REG-PNP (usan la fecha de ingreso común).
SELECT cie10, usa_muestras, (LOCATE('ingreso_desde', nucleo_ajustes) > 0) AS campos_propios FROM enfermedad WHERE nucleo_ajustes LIKE '%"hospitalizacion"%' ORDER BY cie10;
SELECT e.cie10, c.clave, c.orden, c.depende_de, c.valor_activador FROM campo_def c JOIN seccion_def s ON s.id = c.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id
 WHERE (e.cie10 = 'Y59.0' AND s.nombre = 'Hospitalización') OR c.clave = 'b55_hospitalizado' ORDER BY e.cie10, c.orden;
