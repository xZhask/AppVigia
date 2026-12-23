-- =====================================================================
-- Ficha A97 (dengue) con la ficha MINSA V.03 (2026-12-23):
--   - Antecedentes de vacunación como el ítem 50: fiebre amarilla, dengue y
--     otra vacuna arboviral, cada una con dosis y año. «Fecha de la última
--     dosis (dengue)» pasa a «Año» (los casos registrados conservan el año) y
--     se quita «Vacuna aplicada».
--   - Evolución de casos graves y egreso como los ítems 62 a 71: lugar,
--     ingreso a UCI y su fecha, fecha de alta y si el fallecimiento se
--     relaciona con la arbovirosis. «Falleció» ya no depende de Hospitalizado.
--   - Dato de la PNP para el reporte diario a la Comandancia: ¿recibe
--     tratamiento ambulatorio? y la fecha de alta de ese tratamiento.
--   - Una sola fecha de alta: la de la ficha (ya no la de «Observaciones
--     adicionales (PNP)»).
-- Correr en phpMyAdmin ANTES de subir el ZIP, el archivo completo (esta parte y
-- la del resto de la ficha V.03, más abajo). Se puede repetir sin efecto.
-- Sirve igual para la base local (mysql --default-character-set=utf8mb4).
-- =====================================================================

-- ---------- 1. Listas de opciones ----------
INSERT INTO catalogo (nombre)
SELECT n.nombre
  FROM (SELECT 'Compartido: Sí/No' AS nombre
        UNION ALL SELECT 'A97 - ¿Fallecimiento relacionado a la arbovirosis?') n
 WHERE NOT EXISTS (SELECT 1 FROM catalogo x WHERE x.nombre = n.nombre);

INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden)
SELECT c.id, n.valor, n.etiqueta, n.orden
  FROM catalogo c
  JOIN (SELECT 'Compartido: Sí/No' AS nombre, 'SI' AS valor, 'Sí' AS etiqueta, 1 AS orden
        UNION ALL SELECT 'Compartido: Sí/No', 'NO', 'No', 2
        UNION ALL SELECT 'A97 - ¿Fallecimiento relacionado a la arbovirosis?', 'SI', 'Sí', 1
        UNION ALL SELECT 'A97 - ¿Fallecimiento relacionado a la arbovirosis?', 'NO', 'No', 2
        UNION ALL SELECT 'A97 - ¿Fallecimiento relacionado a la arbovirosis?', 'EN_INVESTIGACION', 'En investigación', 3) n ON n.nombre = c.nombre
 WHERE NOT EXISTS (SELECT 1 FROM catalogo_item x WHERE x.catalogo_id = c.id AND x.valor = n.valor);

-- ---------- 2. Vacunas: campos nuevos ----------
-- Los que dependen de una pregunta Sí/No/Desconocido (padre) de la misma sección.
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, catalogo_id, depende_de, valor_activador, config, orden)
SELECT s.id, n.clave, n.etiqueta, n.tipo, c.id, p.id, 'SI', n.config, n.orden
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN (SELECT 'a97_vacuna_antiamarilica_dosis' AS clave, 'Dosis (fiebre amarilla)' AS etiqueta, 'SELECT' AS tipo, 'a97_recibio_vacuna_antiamarilica' AS padre, 'A97 - N.° de dosis recibidas (dengue)' AS lista, NULL AS config, 2 AS orden
        UNION ALL SELECT 'a97_vacuna_dengue_anio', 'Año de vacunación (dengue)', 'NUMERO', 'a97_vacuna_dengue', NULL, '{"minimo":1950}', 6) n
  JOIN campo_def p ON p.seccion_id = s.id AND p.clave = n.padre
  LEFT JOIN catalogo c ON c.nombre = n.lista
 WHERE s.nombre = 'Antecedentes de vacunación'
   AND NOT EXISTS (SELECT 1 FROM campo_def x WHERE x.seccion_id = s.id AND x.clave = n.clave);

-- Otra vacuna arboviral: la pregunta usa la lista Sí / No / Desconocido de la antiamarílica.
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, catalogo_id, orden)
SELECT s.id, 'a97_otra_vacuna_arboviral', '¿Recibió otra vacuna arboviral?', 'SELECT', am.catalogo_id, 7
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN campo_def am ON am.seccion_id = s.id AND am.clave = 'a97_recibio_vacuna_antiamarilica'
 WHERE s.nombre = 'Antecedentes de vacunación'
   AND NOT EXISTS (SELECT 1 FROM campo_def x WHERE x.seccion_id = s.id AND x.clave = 'a97_otra_vacuna_arboviral');

INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, catalogo_id, depende_de, valor_activador, config, orden)
SELECT s.id, n.clave, n.etiqueta, n.tipo, c.id, p.id, 'SI', n.config, n.orden
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN campo_def p ON p.seccion_id = s.id AND p.clave = 'a97_otra_vacuna_arboviral'
  JOIN (SELECT 'a97_otra_vacuna_arboviral_cual' AS clave, '¿Cuál? (otra vacuna arboviral)' AS etiqueta, 'TEXTO' AS tipo, NULL AS lista, NULL AS config, 8 AS orden
        UNION ALL SELECT 'a97_otra_vacuna_arboviral_dosis', 'Dosis (otra vacuna arboviral)', 'SELECT', 'A97 - N.° de dosis recibidas (dengue)', NULL, 9
        UNION ALL SELECT 'a97_otra_vacuna_arboviral_anio', 'Año de vacunación (otra vacuna arboviral)', 'NUMERO', NULL, '{"minimo":1950}', 10) n
  LEFT JOIN catalogo c ON c.nombre = n.lista
 WHERE s.nombre = 'Antecedentes de vacunación'
   AND NOT EXISTS (SELECT 1 FROM campo_def x WHERE x.seccion_id = s.id AND x.clave = n.clave);

-- ---------- 3. Vacunas: la fecha de la dosis de dengue pasa a año ----------
INSERT INTO caso_valor (caso_id, campo_def_id, valor)
SELECT cv.caso_id, anio.id, YEAR(cv.valor)
  FROM caso_valor cv
  JOIN campo_def fe ON fe.id = cv.campo_def_id AND fe.clave = 'a97_vacuna_dengue_fecha'
  JOIN campo_def anio ON anio.seccion_id = fe.seccion_id AND anio.clave = 'a97_vacuna_dengue_anio'
 WHERE cv.valor REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'
   AND NOT EXISTS (SELECT 1 FROM caso_valor x WHERE x.caso_id = cv.caso_id AND x.campo_def_id = anio.id);

DELETE cv FROM caso_valor cv
  JOIN campo_def cd ON cd.id = cv.campo_def_id
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE cd.clave IN ('a97_vacuna_dengue_fecha', 'a97_vacuna_dengue_nombre');

DELETE cd FROM campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE cd.clave IN ('a97_vacuna_dengue_fecha', 'a97_vacuna_dengue_nombre');

DELETE c FROM catalogo c
 WHERE c.nombre = 'A97 - Vacuna aplicada (dengue)'
   AND NOT EXISTS (SELECT 1 FROM campo_def x WHERE x.catalogo_id = c.id);

-- ---------- 4. Vacunas: orden y año con mínimo ----------
UPDATE campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = CASE cd.clave
         WHEN 'a97_recibio_vacuna_antiamarilica' THEN 1
         WHEN 'a97_ano_vacunacion' THEN 3
         WHEN 'a97_vacuna_dengue' THEN 4
         WHEN 'a97_vacuna_dengue_dosis' THEN 5 END,
       cd.config = CASE cd.clave WHEN 'a97_ano_vacunacion' THEN '{"minimo":1950}' ELSE cd.config END
 WHERE cd.clave IN ('a97_recibio_vacuna_antiamarilica', 'a97_ano_vacunacion', 'a97_vacuna_dengue', 'a97_vacuna_dengue_dosis');

-- ---------- 5. Evolución: campos nuevos ----------
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden, depende_de, valor_activador)
SELECT s.id, 'a97_ingreso_uci', 'Ingreso a UCI', 'BOOLEANO', 4, h.id, '1'
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN campo_def h ON h.seccion_id = s.id AND h.clave = 'a97_hospitalizado'
 WHERE NOT EXISTS (SELECT 1 FROM campo_def x WHERE x.seccion_id = s.id AND x.clave = 'a97_ingreso_uci');

INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, catalogo_id, orden)
SELECT s.id, 'a97_tratamiento_ambulatorio', '¿Recibe tratamiento ambulatorio?', 'SELECT', c.id, 12
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN campo_def h ON h.seccion_id = s.id AND h.clave = 'a97_hospitalizado'
  JOIN catalogo c ON c.nombre = 'Compartido: Sí/No'
 WHERE NOT EXISTS (SELECT 1 FROM campo_def x WHERE x.seccion_id = s.id AND x.clave = 'a97_tratamiento_ambulatorio');

INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, catalogo_id, depende_de, valor_activador, orden)
SELECT s.id, n.clave, n.etiqueta, n.tipo, c.id, p.id, n.activador, n.orden
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN (SELECT 'a97_fecha_ingreso_uci' AS clave, 'Fecha de ingreso a UCI' AS etiqueta, 'FECHA' AS tipo, 'a97_ingreso_uci' AS padre, '1' AS activador, NULL AS lista, 5 AS orden
        UNION ALL SELECT 'a97_fecha_de_alta', 'Fecha de alta', 'FECHA', 'a97_hospitalizado', '1', NULL, 6
        UNION ALL SELECT 'a97_fallecido_relacionado', '¿Fallecimiento relacionado a la arbovirosis?', 'SELECT', 'a97_fallecio', '1', 'A97 - ¿Fallecimiento relacionado a la arbovirosis?', 11
        UNION ALL SELECT 'a97_fecha_alta_ambulatoria', 'Fecha de alta del tratamiento ambulatorio', 'FECHA', 'a97_tratamiento_ambulatorio', 'SI', NULL, 13) n
  JOIN campo_def p ON p.seccion_id = s.id AND p.clave = n.padre
  LEFT JOIN catalogo c ON c.nombre = n.lista
 WHERE NOT EXISTS (SELECT 1 FROM campo_def x WHERE x.seccion_id = s.id AND x.clave = n.clave);

-- ---------- 6. Evolución: orden, «Lugar» y «Falleció» para todos ----------
UPDATE campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = CASE cd.clave
         WHEN 'a97_hospitalizado' THEN 1
         WHEN 'a97_fecha_de_hospitalizacion' THEN 2
         WHEN 'a97_hospital_c_s' THEN 3
         WHEN 'a97_fue_referido' THEN 7
         WHEN 'a97_fecha_de_referencia' THEN 8
         WHEN 'a97_fallecio' THEN 9
         WHEN 'a97_fecha_de_defuncion' THEN 10 END,
       cd.etiqueta = CASE cd.clave WHEN 'a97_hospital_c_s' THEN 'Lugar (establecimiento de salud u otros)' ELSE cd.etiqueta END,
       cd.depende_de = CASE cd.clave WHEN 'a97_fallecio' THEN NULL ELSE cd.depende_de END,
       cd.valor_activador = CASE cd.clave WHEN 'a97_fallecio' THEN NULL ELSE cd.valor_activador END
 WHERE cd.clave IN ('a97_hospitalizado', 'a97_fecha_de_hospitalizacion', 'a97_hospital_c_s', 'a97_fue_referido',
                    'a97_fecha_de_referencia', 'a97_fallecio', 'a97_fecha_de_defuncion');

-- ---------- 7. Fecha de alta: una sola, la de la ficha ----------
-- «Fecha de alta» de «Observaciones adicionales (PNP)» deja de pedirse en la
-- A97: sale de la ficha (alta de la hospitalización o del tratamiento
-- ambulatorio) y se copia a caso.fecha_alta al grabar. Las fichas que ya la
-- tenían la pasan a la ficha: hospitalizados → «Fecha de alta»; los demás →
-- «¿Recibe tratamiento ambulatorio?» = Sí con su fecha de alta.
INSERT INTO caso_valor (caso_id, campo_def_id, valor)
SELECT c.id, alta.id, c.fecha_alta
  FROM caso c
  JOIN enfermedad e ON e.id = c.enfermedad_id AND e.cie10 = 'A97'
  JOIN seccion_def s ON s.enfermedad_id = e.id
  JOIN campo_def alta ON alta.seccion_id = s.id AND alta.clave = 'a97_fecha_de_alta'
  JOIN campo_def h ON h.seccion_id = s.id AND h.clave = 'a97_hospitalizado'
  JOIN caso_valor hv ON hv.caso_id = c.id AND hv.campo_def_id = h.id AND hv.valor = '1'
 WHERE c.fecha_alta IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM caso_valor x WHERE x.caso_id = c.id AND x.campo_def_id = alta.id);

INSERT INTO caso_valor (caso_id, campo_def_id, valor)
SELECT c.id, n.id, IF(n.clave = 'a97_tratamiento_ambulatorio', 'SI', c.fecha_alta)
  FROM caso c
  JOIN enfermedad e ON e.id = c.enfermedad_id AND e.cie10 = 'A97'
  JOIN seccion_def s ON s.enfermedad_id = e.id
  JOIN campo_def n ON n.seccion_id = s.id AND n.clave IN ('a97_tratamiento_ambulatorio', 'a97_fecha_alta_ambulatoria')
  JOIN campo_def h ON h.seccion_id = s.id AND h.clave = 'a97_hospitalizado'
 WHERE c.fecha_alta IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM caso_valor hv WHERE hv.caso_id = c.id AND hv.campo_def_id = h.id AND hv.valor = '1')
   AND NOT EXISTS (SELECT 1 FROM caso_valor x JOIN campo_def xd ON xd.id = x.campo_def_id
                    WHERE x.caso_id = c.id AND xd.seccion_id = s.id AND xd.clave IN ('a97_tratamiento_ambulatorio', 'a97_fecha_alta_ambulatoria'));

-- ---------- 8. Bloque de hospitalización, fecha de alta y control de fechas ----------
UPDATE enfermedad
   SET nucleo_ajustes = '{"fecha_inicio_sintomas_desde":"a97_fecha_de_inicio_de_sintomas","hospitalizacion":{"si":{"clave":"a97_hospitalizado","valores":["1"]},"fecha_ingreso_desde":"a97_fecha_de_hospitalizacion","fecha_egreso_desde":"a97_fecha_de_alta"},"fecha_alta_desde":["a97_fecha_de_alta","a97_fecha_alta_ambulatoria"],"etiquetas":{"tipo_zona":"Procedencia"},"investigador":{"campos":{"nombre":"Nombre del responsable que llenó la ficha","cargo":true,"telefono":"Celular"}}}',
       reglas_campos = '[{"_nota":"El chip genérico no se pinta (nucleo_omitidos, 2026-10-16): caso.clasificacion sale de esta clasificación propia, con la equivalencia que antes aplicaba ficha.js. Solo una de las 3 está visible según la enfermedad notificada; Síndrome febril va a Sospechoso.","si":{"clave":"a97_clasificacion","valores":["PROBABLE"]},"clasificar":"PROBABLE"},{"si":{"clave":"a97_clasificacion","valores":["CONFIRMADO"]},"clasificar":"CONFIRMADO"},{"si":{"clave":"a97_clasificacion","valores":["DESCARTADO"]},"clasificar":"DESCARTADO"},{"si":{"clave":"a97_clasificacion_zika","valores":["SOSPECHOSO"]},"clasificar":"SOSPECHOSO"},{"si":{"clave":"a97_clasificacion_zika","valores":["CONFIRMADO"]},"clasificar":"CONFIRMADO"},{"si":{"clave":"a97_clasificacion_zika","valores":["DESCARTADO"]},"clasificar":"DESCARTADO"},{"_nota":"Ninguna de las 2 elegida (las reglas anteriores ya cubren cualquier valor). Hasta el 2026-10-30 eran 3: la de fiebre amarilla se quitó con su opción (ver _nota_fiebre_amarilla en a97_enfermedad_evento).","si":{"clave":"a97_clasificacion","valores":[""]},"clasificar":"SOSPECHOSO"},{"si":{"clave":"a97_hospitalizado","valores":["1"]},"comparar_fechas":{"desde":"a97_fecha_de_hospitalizacion","hasta":"a97_fecha_de_alta","dias_minimo":0,"mensaje":"La fecha de alta no puede ser anterior a la fecha de hospitalización."}},{"si":{"clave":"a97_ingreso_uci","valores":["1"]},"comparar_fechas":{"desde":"a97_fecha_de_hospitalizacion","hasta":"a97_fecha_ingreso_uci","dias_minimo":0,"mensaje":"La fecha de ingreso a UCI no puede ser anterior a la fecha de hospitalización."}},{"si":{"clave":"a97_tratamiento_ambulatorio","valores":["SI"]},"comparar_fechas":{"desde":"a97_fecha_de_inicio_de_sintomas","hasta":"a97_fecha_alta_ambulatoria","dias_minimo":0,"mensaje":"La fecha de alta del tratamiento ambulatorio no puede ser anterior al inicio de síntomas."}}]'
 WHERE cie10 = 'A97';

-- ---------- 9. Comprobación (parte de vacunas y evolución) ----------
SELECT s.orden, s.nombre, COUNT(cd.id) AS campos
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  LEFT JOIN campo_def cd ON cd.seccion_id = s.id
 GROUP BY s.id, s.orden, s.nombre
 ORDER BY s.orden;

-- =====================================================================
-- Ficha A97 (dengue y arbovirosis): resto de la ficha MINSA V.03, que rige
-- desde el 24/12/2026. Correr DESPUÉS de la parte de vacunas y evolución
-- (arriba en este mismo archivo). Se puede repetir sin efecto.
--   - Datos del paciente: nacionalidad, etnia, pueblo étnico, referencia y
--     dirección detallada (procedencia, vía, número, Mz./Lote, agrupamiento);
--     investigador con nombre, cargo y celular.
--   - Antecedentes: EE.SS. más cercano, comorbilidades marcables (las
--     anteriores pasan a «Otros» con su texto) y ¿acudió a otro EE.SS.?
--   - Datos clínicos: fecha de evaluación médica, fiebre ≤ 7 días, cefalea
--     leve/moderada/severa, náuseas y vómitos por separado, fecha de inicio
--     del rash, prurito, fotofobia, edema articular, signos de alarma y de
--     gravedad de la V.03 (los anteriores pasan a su texto nuevo), Glasgow
--     con puntuación final, trastornos neurológicos y otras complicaciones.
--   - Laboratorio: pruebas de la V.03 (sin aislamiento viral ni
--     inmunohistoquímica; qRT-PCR → prueba molecular) y serotipo.
--   - Clasificación: Zika (A92.5) como Probable/Confirmado/Descartado (los
--     «Sospechoso» pasan a «Probable») y lista de prioridad diagnóstica.
-- Las listas de opciones se buscan por su contenido exacto, no por nombre.
-- =====================================================================
SET SESSION group_concat_max_len = 100000;

-- ---------- 1. Laboratorio: filas de la V.03 ----------
-- Antes: 0 NS1, 1 Aislamiento viral, 2 qRT-PCR suero, 3 qRT-PCR orina, 4 IgM 1.ª,
-- 5 IgM 2.ª, 6 Otros, 7 Inmunohistoquímica. Ahora: NS1, Prueba molecular suero,
-- Prueba molecular orina, IgM 1.ª, IgM 2.ª, Otros. Un aislamiento o una
-- inmunohistoquímica con resultado pasa a «Otros» si esa fila estaba libre.
-- Solo corre mientras la ficha tenga las filas anteriores.
INSERT INTO caso_valor (caso_id, campo_def_id, valor)
SELECT cv.caso_id, esp.id, IF((IFNULL(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[1]'), JSON_EXTRACT(cv.valor, '$."1"')), '$._radio')), '') IN ('POSITIVO', 'NEGATIVO')), 'Aislamiento viral', 'Muestra de tejido para inmunohistoquímica')
  FROM caso_valor cv
  JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_pruebas_de_laboratorio' AND cd.config LIKE '%Aislamiento viral%'
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN campo_def esp ON esp.seccion_id = s.id AND esp.clave = 'a97_otros_prueba_especificar'
 WHERE JSON_VALID(cv.valor) AND (IFNULL(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[6]'), JSON_EXTRACT(cv.valor, '$."6"')), '$._radio')), '') IN ('', 'NO REALIZADO')) AND ((IFNULL(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[1]'), JSON_EXTRACT(cv.valor, '$."1"')), '$._radio')), '') IN ('POSITIVO', 'NEGATIVO')) OR (IFNULL(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[7]'), JSON_EXTRACT(cv.valor, '$."7"')), '$._radio')), '') IN ('POSITIVO', 'NEGATIVO')))
   AND NOT EXISTS (SELECT 1 FROM caso_valor x WHERE x.caso_id = cv.caso_id AND x.campo_def_id = esp.id);

UPDATE caso_valor cv
  JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_pruebas_de_laboratorio' AND cd.config LIKE '%Aislamiento viral%'
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cv.valor = CONCAT('{', CONCAT_WS(',',
         IF(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[0]'), JSON_EXTRACT(cv.valor, '$."0"')) IS NULL, NULL, CONCAT('"0":', IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[0]'), JSON_EXTRACT(cv.valor, '$."0"')))),
         IF(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[2]'), JSON_EXTRACT(cv.valor, '$."2"')) IS NULL, NULL, CONCAT('"1":', IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[2]'), JSON_EXTRACT(cv.valor, '$."2"')))),
         IF(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[3]'), JSON_EXTRACT(cv.valor, '$."3"')) IS NULL, NULL, CONCAT('"2":', IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[3]'), JSON_EXTRACT(cv.valor, '$."3"')))),
         IF(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[4]'), JSON_EXTRACT(cv.valor, '$."4"')) IS NULL, NULL, CONCAT('"3":', IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[4]'), JSON_EXTRACT(cv.valor, '$."4"')))),
         IF(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[5]'), JSON_EXTRACT(cv.valor, '$."5"')) IS NULL, NULL, CONCAT('"4":', IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[5]'), JSON_EXTRACT(cv.valor, '$."5"')))),
         CASE WHEN (IFNULL(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[6]'), JSON_EXTRACT(cv.valor, '$."6"')), '$._radio')), '') IN ('', 'NO REALIZADO')) AND (IFNULL(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[1]'), JSON_EXTRACT(cv.valor, '$."1"')), '$._radio')), '') IN ('POSITIVO', 'NEGATIVO')) THEN CONCAT('"5":', IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[1]'), JSON_EXTRACT(cv.valor, '$."1"')))
              WHEN (IFNULL(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[6]'), JSON_EXTRACT(cv.valor, '$."6"')), '$._radio')), '') IN ('', 'NO REALIZADO')) AND (IFNULL(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[7]'), JSON_EXTRACT(cv.valor, '$."7"')), '$._radio')), '') IN ('POSITIVO', 'NEGATIVO')) THEN CONCAT('"5":', IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[7]'), JSON_EXTRACT(cv.valor, '$."7"')))
              WHEN IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[6]'), JSON_EXTRACT(cv.valor, '$."6"')) IS NULL THEN NULL ELSE CONCAT('"5":', IF(JSON_TYPE(cv.valor) = 'ARRAY', JSON_EXTRACT(cv.valor, '$[6]'), JSON_EXTRACT(cv.valor, '$."6"'))) END), '}')
 WHERE JSON_VALID(cv.valor);

-- ---------- 2. Listas de opciones (se crean solo si no hay una con el mismo contenido) ----------
INSERT INTO catalogo (nombre)
SELECT 'A97 - ¿Cuál comorbilidad? (V.03)' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM catalogo x WHERE x.nombre = 'A97 - ¿Cuál comorbilidad? (V.03)')
   AND NOT EXISTS (SELECT 1 FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                    HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('HIPERTENSION_ARTERIAL=Hipertensión arterial|OBESIDAD=Obesidad|DIABETES=Diabetes|OTROS=Otros' AS BINARY)) t);
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden)
SELECT c.id, n.valor, n.etiqueta, n.orden FROM catalogo c
  JOIN (SELECT 'HIPERTENSION_ARTERIAL' AS valor, 'Hipertensión arterial' AS etiqueta, 1 AS orden UNION ALL SELECT 'OBESIDAD', 'Obesidad', 2 UNION ALL SELECT 'DIABETES', 'Diabetes', 3 UNION ALL SELECT 'OTROS', 'Otros', 4) n
 WHERE c.nombre = 'A97 - ¿Cuál comorbilidad? (V.03)' AND NOT EXISTS (SELECT 1 FROM catalogo_item x WHERE x.catalogo_id = c.id);

INSERT INTO catalogo (nombre)
SELECT 'A97 - Signos y síntomas frecuentes (V.03)' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM catalogo x WHERE x.nombre = 'A97 - Signos y síntomas frecuentes (V.03)')
   AND NOT EXISTS (SELECT 1 FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                    HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('ARTRALGIAS=Artralgias|MIALGIAS=Mialgias|CEFALEA=Cefalea|DOLOR_OCULAR_O_RETROOCULAR=Dolor ocular o retroocular|DOLOR_LUMBAR=Dolor lumbar|NAUSEAS=Náuseas|VOMITOS=Vómitos|RASH_EXANTEMA=Rash/exantema|PRURITO_O_ESCOZOR=Prurito o escozor|CONJUNTIVITIS_NO_PURULENTA_OJOS_ROJOS=Conjuntivitis no purulenta (ojos rojos)|FOTOFOBIA=Fotofobia|EDEMA_ARTICULAR=Edema articular|OTROS=Otros' AS BINARY)) t);
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden)
SELECT c.id, n.valor, n.etiqueta, n.orden FROM catalogo c
  JOIN (SELECT 'ARTRALGIAS' AS valor, 'Artralgias' AS etiqueta, 1 AS orden UNION ALL SELECT 'MIALGIAS', 'Mialgias', 2 UNION ALL SELECT 'CEFALEA', 'Cefalea', 3 UNION ALL SELECT 'DOLOR_OCULAR_O_RETROOCULAR', 'Dolor ocular o retroocular', 4 UNION ALL SELECT 'DOLOR_LUMBAR', 'Dolor lumbar', 5 UNION ALL SELECT 'NAUSEAS', 'Náuseas', 6 UNION ALL SELECT 'VOMITOS', 'Vómitos', 7 UNION ALL SELECT 'RASH_EXANTEMA', 'Rash/exantema', 8 UNION ALL SELECT 'PRURITO_O_ESCOZOR', 'Prurito o escozor', 9 UNION ALL SELECT 'CONJUNTIVITIS_NO_PURULENTA_OJOS_ROJOS', 'Conjuntivitis no purulenta (ojos rojos)', 10 UNION ALL SELECT 'FOTOFOBIA', 'Fotofobia', 11 UNION ALL SELECT 'EDEMA_ARTICULAR', 'Edema articular', 12 UNION ALL SELECT 'OTROS', 'Otros', 13) n
 WHERE c.nombre = 'A97 - Signos y síntomas frecuentes (V.03)' AND NOT EXISTS (SELECT 1 FROM catalogo_item x WHERE x.catalogo_id = c.id);

INSERT INTO catalogo (nombre)
SELECT 'A97 - Signos de alarma (V.03)' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM catalogo x WHERE x.nombre = 'A97 - Signos de alarma (V.03)')
   AND NOT EXISTS (SELECT 1 FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                    HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('DOLOR_ABDOMINAL_INTENSO_Y_CONTINUO=Dolor abdominal intenso y continuo|VOMITOS_PERSISTENTES=Vómitos persistentes|SANGRADO_DE_MUCOSAS_O_PIEL_O_AMBAS=Sangrado de mucosas o piel o ambas|ESTADO_MENTAL_ALTERADO_LETARGO_INQUIETUD_IRRITABILIDAD=Estado mental alterado (letargo, inquietud, irritabilidad)|DERRAME_SEROSO_AL_EXAMEN_CLINICO_Y_O_POR_ESTUDIO_DE_IMAGENES=Derrame seroso al examen clínico y/o por estudio de imágenes (ascitis o derrame pleural o pericárdico)|LIPOTIMIA=Lipotimia|HEPATOMEGALIA_MAYOR_DE_2_CM=Hepatomegalia mayor de 2 cm|INCREMENTO_DEL_HEMATOCRITO=Incremento del hematocrito|DISMINUCION_DE_LA_DIURESIS_DISMINUCION_DEL_VOLUMEN_URINARIO=Disminución de la diuresis (disminución del volumen urinario)|DIFICULTAD_PARA_CAMINAR=Dificultad para caminar|DOLOR_DE_TORAX=Dolor de tórax|ICTERICIA=Ictericia' AS BINARY)) t);
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden)
SELECT c.id, n.valor, n.etiqueta, n.orden FROM catalogo c
  JOIN (SELECT 'DOLOR_ABDOMINAL_INTENSO_Y_CONTINUO' AS valor, 'Dolor abdominal intenso y continuo' AS etiqueta, 1 AS orden UNION ALL SELECT 'VOMITOS_PERSISTENTES', 'Vómitos persistentes', 2 UNION ALL SELECT 'SANGRADO_DE_MUCOSAS_O_PIEL_O_AMBAS', 'Sangrado de mucosas o piel o ambas', 3 UNION ALL SELECT 'ESTADO_MENTAL_ALTERADO_LETARGO_INQUIETUD_IRRITABILIDAD', 'Estado mental alterado (letargo, inquietud, irritabilidad)', 4 UNION ALL SELECT 'DERRAME_SEROSO_AL_EXAMEN_CLINICO_Y_O_POR_ESTUDIO_DE_IMAGENES', 'Derrame seroso al examen clínico y/o por estudio de imágenes (ascitis o derrame pleural o pericárdico)', 5 UNION ALL SELECT 'LIPOTIMIA', 'Lipotimia', 6 UNION ALL SELECT 'HEPATOMEGALIA_MAYOR_DE_2_CM', 'Hepatomegalia mayor de 2 cm', 7 UNION ALL SELECT 'INCREMENTO_DEL_HEMATOCRITO', 'Incremento del hematocrito', 8 UNION ALL SELECT 'DISMINUCION_DE_LA_DIURESIS_DISMINUCION_DEL_VOLUMEN_URINARIO', 'Disminución de la diuresis (disminución del volumen urinario)', 9 UNION ALL SELECT 'DIFICULTAD_PARA_CAMINAR', 'Dificultad para caminar', 10 UNION ALL SELECT 'DOLOR_DE_TORAX', 'Dolor de tórax', 11 UNION ALL SELECT 'ICTERICIA', 'Ictericia', 12) n
 WHERE c.nombre = 'A97 - Signos de alarma (V.03)' AND NOT EXISTS (SELECT 1 FROM catalogo_item x WHERE x.catalogo_id = c.id);

INSERT INTO catalogo (nombre)
SELECT 'A97 - Signos de gravedad (V.03)' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM catalogo x WHERE x.nombre = 'A97 - Signos de gravedad (V.03)')
   AND NOT EXISTS (SELECT 1 FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                    HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('PULSO_DEBIL_E_INDETECTABLE=Pulso débil e indetectable|EXTREMIDADES_FRIAS_O_CIANOTICAS=Extremidades frías o cianóticas|DIFERENCIAL_DE_PRESION_ARTERIAL_20_MMHG=Diferencial de Presión Arterial ≤20 mmHg|SINDROME_DE_DIFICULTAD_RESPIRATORIA_POR_EXTRAVASACION_IMPORT=Síndrome de dificultad respiratoria (por extravasación importante de plasma)|COMPROMISO_GRAVE_DE_ORGANOS=Compromiso grave de órganos|SANGRADO_GRAVE=Sangrado grave|PRESENTACIONES_CLINICAS_O_TRASTORNOS_NEUROLOGICOS=Presentaciones clínicas o trastornos neurológicos' AS BINARY)) t);
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden)
SELECT c.id, n.valor, n.etiqueta, n.orden FROM catalogo c
  JOIN (SELECT 'PULSO_DEBIL_E_INDETECTABLE' AS valor, 'Pulso débil e indetectable' AS etiqueta, 1 AS orden UNION ALL SELECT 'EXTREMIDADES_FRIAS_O_CIANOTICAS', 'Extremidades frías o cianóticas', 2 UNION ALL SELECT 'DIFERENCIAL_DE_PRESION_ARTERIAL_20_MMHG', 'Diferencial de Presión Arterial ≤20 mmHg', 3 UNION ALL SELECT 'SINDROME_DE_DIFICULTAD_RESPIRATORIA_POR_EXTRAVASACION_IMPORT', 'Síndrome de dificultad respiratoria (por extravasación importante de plasma)', 4 UNION ALL SELECT 'COMPROMISO_GRAVE_DE_ORGANOS', 'Compromiso grave de órganos', 5 UNION ALL SELECT 'SANGRADO_GRAVE', 'Sangrado grave', 6 UNION ALL SELECT 'PRESENTACIONES_CLINICAS_O_TRASTORNOS_NEUROLOGICOS', 'Presentaciones clínicas o trastornos neurológicos', 7) n
 WHERE c.nombre = 'A97 - Signos de gravedad (V.03)' AND NOT EXISTS (SELECT 1 FROM catalogo_item x WHERE x.catalogo_id = c.id);

INSERT INTO catalogo (nombre)
SELECT 'A97 - Prioridad diagnóstica 2 (V.03)' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM catalogo x WHERE x.nombre = 'A97 - Prioridad diagnóstica 2 (V.03)')
   AND NOT EXISTS (SELECT 1 FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                    HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('DENGUE_SIN_SIGNOS_DE_ALARMA=Dengue sin signos de alarma|DENGUE_CON_SIGNOS_DE_ALARMA=Dengue con signos de alarma|DENGUE_GRAVE=Dengue grave|CHIKUNGUNYA=Chikungunya|CHIKUNGUNYA_GRAVE=Chikungunya grave|ZIKA=Zika|OROPOUCHE=Oropouche|MAYARO=Mayaro|OTRA_ARBOVIROSIS=Otra arbovirosis' AS BINARY)) t);
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden)
SELECT c.id, n.valor, n.etiqueta, n.orden FROM catalogo c
  JOIN (SELECT 'DENGUE_SIN_SIGNOS_DE_ALARMA' AS valor, 'Dengue sin signos de alarma' AS etiqueta, 1 AS orden UNION ALL SELECT 'DENGUE_CON_SIGNOS_DE_ALARMA', 'Dengue con signos de alarma', 2 UNION ALL SELECT 'DENGUE_GRAVE', 'Dengue grave', 3 UNION ALL SELECT 'CHIKUNGUNYA', 'Chikungunya', 4 UNION ALL SELECT 'CHIKUNGUNYA_GRAVE', 'Chikungunya grave', 5 UNION ALL SELECT 'ZIKA', 'Zika', 6 UNION ALL SELECT 'OROPOUCHE', 'Oropouche', 7 UNION ALL SELECT 'MAYARO', 'Mayaro', 8 UNION ALL SELECT 'OTRA_ARBOVIROSIS', 'Otra arbovirosis', 9) n
 WHERE c.nombre = 'A97 - Prioridad diagnóstica 2 (V.03)' AND NOT EXISTS (SELECT 1 FROM catalogo_item x WHERE x.catalogo_id = c.id);

-- ---------- 3. Campos nuevos ----------
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_eess_mas_cercano', 'Establecimiento de salud más cercano a la zona de residencia', 'TEXTO', 1 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Antecedentes epidemiológicos' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_eess_mas_cercano');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_comorbilidades', '¿Cuál comorbilidad?', 'MULTISELECT', 7 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Antecedentes epidemiológicos' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_comorbilidades');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_acudio_otro_eess', '¿Antes de acudir a este establecimiento, acudió a otro?', 'SELECT', 9 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Antecedentes epidemiológicos' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_acudio_otro_eess');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_fecha_evaluacion_medica', 'Fecha de evaluación médica', 'FECHA', 4 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Cuadro clínico' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_fecha_evaluacion_medica');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_fiebre_7_dias', 'Fiebre ≤ 7 días de evolución', 'SELECT', 5 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Cuadro clínico' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_fiebre_7_dias');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_cefalea_intensidad', 'Intensidad de la cefalea', 'SELECT', 9 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Cuadro clínico' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_cefalea_intensidad');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_fecha_inicio_rash', 'Fecha de inicio del rash', 'FECHA', 10 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Cuadro clínico' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_fecha_inicio_rash');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_trastornos_neurologicos_especificar', 'Presentaciones clínicas o trastornos neurológicos (especificar)', 'TEXTO', 16 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Cuadro clínico' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_trastornos_neurologicos_especificar');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_otras_complicaciones_graves', 'Otras complicaciones graves', 'TEXTO', 17 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Cuadro clínico' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_otras_complicaciones_graves');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_escala_de_glasgow_puntuacion', 'Escala de Glasgow: puntuación final', 'NUMERO', 21 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Cuadro clínico' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_escala_de_glasgow_puntuacion');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_resultado_serotipo', 'Resultado de serotipo', 'TEXTO', 3 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Laboratorio' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_resultado_serotipo');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_prioridad_dx_2', 'Prioridad diagnóstica 2', 'SELECT', 5 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Clasificación' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_prioridad_dx_2');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_prioridad_dx_3', 'Prioridad diagnóstica 3', 'SELECT', 6 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Clasificación' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_prioridad_dx_3');
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, orden)
SELECT s.id, 'a97_prioridad_dx_4', 'Prioridad diagnóstica 4', 'SELECT', 7 FROM seccion_def s JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE s.nombre = 'Clasificación' AND NOT EXISTS (SELECT 1 FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id WHERE xs.enfermedad_id = e.id AND x.clave = 'a97_prioridad_dx_4');

-- ---------- 4. Todos los campos como el manifiesto (etiqueta, lista, dependencia, orden…) ----------
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Antecedentes epidemiológicos'),
       cd.etiqueta = 'Establecimiento de salud más cercano a la zona de residencia',
       cd.tipo = 'TEXTO',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = NULL,
       cd.depende_de = NULL,
       cd.valor_activador = NULL,
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 1
 WHERE cd.clave = 'a97_eess_mas_cercano';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = 2
 WHERE cd.clave = 'a97_caso_autoctono';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = 3
 WHERE cd.clave = 'a97_caso_importado';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = 4
 WHERE cd.clave = 'a97_tuvo_dengue_anteriormente';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.config = '{"minimo":1950}',
       cd.orden = 5
 WHERE cd.clave = 'a97_ano_dengue_anterior';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = 6
 WHERE cd.clave = 'a97_tiene_comorbilidad';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Antecedentes epidemiológicos'),
       cd.etiqueta = '¿Cuál comorbilidad?',
       cd.tipo = 'MULTISELECT',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = (SELECT MIN(t.catalogo_id) FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                 HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('HIPERTENSION_ARTERIAL=Hipertensión arterial|OBESIDAD=Obesidad|DIABETES=Diabetes|OTROS=Otros' AS BINARY)) t),
       cd.depende_de = (SELECT p.id FROM (SELECT x.id, x.clave, xs.enfermedad_id FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id) p WHERE p.enfermedad_id = e.id AND p.clave = 'a97_tiene_comorbilidad'),
       cd.valor_activador = 'SI',
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 7
 WHERE cd.clave = 'a97_comorbilidades';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.etiqueta = 'Otras comorbilidades (especificar)',
       cd.depende_de = (SELECT p.id FROM (SELECT x.id, x.clave, xs.enfermedad_id FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id) p WHERE p.enfermedad_id = e.id AND p.clave = 'a97_comorbilidades'),
       cd.valor_activador = 'OTROS',
       cd.orden = 8
 WHERE cd.clave = 'a97_comorbilidad_cual';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Antecedentes epidemiológicos'),
       cd.etiqueta = '¿Antes de acudir a este establecimiento, acudió a otro?',
       cd.tipo = 'SELECT',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = (SELECT MIN(t.catalogo_id) FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                 HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('SI=Sí|NO=No' AS BINARY)) t),
       cd.depende_de = NULL,
       cd.valor_activador = NULL,
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 9
 WHERE cd.clave = 'a97_acudio_otro_eess';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Cuadro clínico'),
       cd.etiqueta = 'Fecha de evaluación médica',
       cd.tipo = 'FECHA',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = NULL,
       cd.depende_de = NULL,
       cd.valor_activador = NULL,
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 4
 WHERE cd.clave = 'a97_fecha_evaluacion_medica';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Cuadro clínico'),
       cd.etiqueta = 'Fiebre ≤ 7 días de evolución',
       cd.tipo = 'SELECT',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = (SELECT MIN(t.catalogo_id) FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                 HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('SI=Sí|NO=No' AS BINARY)) t),
       cd.depende_de = NULL,
       cd.valor_activador = NULL,
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 5
 WHERE cd.clave = 'a97_fiebre_7_dias';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.etiqueta = 'Temperatura actual (°C)',
       cd.orden = 6
 WHERE cd.clave = 'a97_temperatura_c';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.catalogo_id = (SELECT MIN(t.catalogo_id) FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                 HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('ARTRALGIAS=Artralgias|MIALGIAS=Mialgias|CEFALEA=Cefalea|DOLOR_OCULAR_O_RETROOCULAR=Dolor ocular o retroocular|DOLOR_LUMBAR=Dolor lumbar|NAUSEAS=Náuseas|VOMITOS=Vómitos|RASH_EXANTEMA=Rash/exantema|PRURITO_O_ESCOZOR=Prurito o escozor|CONJUNTIVITIS_NO_PURULENTA_OJOS_ROJOS=Conjuntivitis no purulenta (ojos rojos)|FOTOFOBIA=Fotofobia|EDEMA_ARTICULAR=Edema articular|OTROS=Otros' AS BINARY)) t),
       cd.orden = 7
 WHERE cd.clave = 'a97_signos_y_sintomas_frecuentes';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = 8
 WHERE cd.clave = 'a97_artralgias_localizacion';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Cuadro clínico'),
       cd.etiqueta = 'Intensidad de la cefalea',
       cd.tipo = 'SELECT',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = (SELECT MIN(t.catalogo_id) FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                 HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('LEVE=Leve|MODERADA=Moderada|SEVERA=Severa' AS BINARY)) t),
       cd.depende_de = (SELECT p.id FROM (SELECT x.id, x.clave, xs.enfermedad_id FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id) p WHERE p.enfermedad_id = e.id AND p.clave = 'a97_signos_y_sintomas_frecuentes'),
       cd.valor_activador = 'CEFALEA',
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 9
 WHERE cd.clave = 'a97_cefalea_intensidad';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Cuadro clínico'),
       cd.etiqueta = 'Fecha de inicio del rash',
       cd.tipo = 'FECHA',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = NULL,
       cd.depende_de = (SELECT p.id FROM (SELECT x.id, x.clave, xs.enfermedad_id FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id) p WHERE p.enfermedad_id = e.id AND p.clave = 'a97_signos_y_sintomas_frecuentes'),
       cd.valor_activador = 'RASH_EXANTEMA',
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 10
 WHERE cd.clave = 'a97_fecha_inicio_rash';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = 11
 WHERE cd.clave = 'a97_otros_sintomas_especificar';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.catalogo_id = (SELECT MIN(t.catalogo_id) FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                 HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('DOLOR_ABDOMINAL_INTENSO_Y_CONTINUO=Dolor abdominal intenso y continuo|VOMITOS_PERSISTENTES=Vómitos persistentes|SANGRADO_DE_MUCOSAS_O_PIEL_O_AMBAS=Sangrado de mucosas o piel o ambas|ESTADO_MENTAL_ALTERADO_LETARGO_INQUIETUD_IRRITABILIDAD=Estado mental alterado (letargo, inquietud, irritabilidad)|DERRAME_SEROSO_AL_EXAMEN_CLINICO_Y_O_POR_ESTUDIO_DE_IMAGENES=Derrame seroso al examen clínico y/o por estudio de imágenes (ascitis o derrame pleural o pericárdico)|LIPOTIMIA=Lipotimia|HEPATOMEGALIA_MAYOR_DE_2_CM=Hepatomegalia mayor de 2 cm|INCREMENTO_DEL_HEMATOCRITO=Incremento del hematocrito|DISMINUCION_DE_LA_DIURESIS_DISMINUCION_DEL_VOLUMEN_URINARIO=Disminución de la diuresis (disminución del volumen urinario)|DIFICULTAD_PARA_CAMINAR=Dificultad para caminar|DOLOR_DE_TORAX=Dolor de tórax|ICTERICIA=Ictericia' AS BINARY)) t),
       cd.orden = 12
 WHERE cd.clave = 'a97_signos_de_alarma';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.catalogo_id = (SELECT MIN(t.catalogo_id) FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                 HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('PULSO_DEBIL_E_INDETECTABLE=Pulso débil e indetectable|EXTREMIDADES_FRIAS_O_CIANOTICAS=Extremidades frías o cianóticas|DIFERENCIAL_DE_PRESION_ARTERIAL_20_MMHG=Diferencial de Presión Arterial ≤20 mmHg|SINDROME_DE_DIFICULTAD_RESPIRATORIA_POR_EXTRAVASACION_IMPORT=Síndrome de dificultad respiratoria (por extravasación importante de plasma)|COMPROMISO_GRAVE_DE_ORGANOS=Compromiso grave de órganos|SANGRADO_GRAVE=Sangrado grave|PRESENTACIONES_CLINICAS_O_TRASTORNOS_NEUROLOGICOS=Presentaciones clínicas o trastornos neurológicos' AS BINARY)) t),
       cd.orden = 13
 WHERE cd.clave = 'a97_signos_de_gravedad';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = 14
 WHERE cd.clave = 'a97_compromiso_grave_de_organos_especificar';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = 15
 WHERE cd.clave = 'a97_sangrado_grave_especificar';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Cuadro clínico'),
       cd.etiqueta = 'Presentaciones clínicas o trastornos neurológicos (especificar)',
       cd.tipo = 'TEXTO',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = NULL,
       cd.depende_de = (SELECT p.id FROM (SELECT x.id, x.clave, xs.enfermedad_id FROM campo_def x JOIN seccion_def xs ON xs.id = x.seccion_id) p WHERE p.enfermedad_id = e.id AND p.clave = 'a97_signos_de_gravedad'),
       cd.valor_activador = 'PRESENTACIONES_CLINICAS_O_TRASTORNOS_NEUROLOGICOS',
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 16
 WHERE cd.clave = 'a97_trastornos_neurologicos_especificar';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Cuadro clínico'),
       cd.etiqueta = 'Otras complicaciones graves',
       cd.tipo = 'TEXTO',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = NULL,
       cd.depende_de = NULL,
       cd.valor_activador = NULL,
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 17
 WHERE cd.clave = 'a97_otras_complicaciones_graves';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.config = '{"minimo":1,"maximo":4}',
       cd.orden = 18
 WHERE cd.clave = 'a97_escala_de_glasgow_apertura_ocular';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.config = '{"minimo":1,"maximo":6}',
       cd.orden = 19
 WHERE cd.clave = 'a97_escala_de_glasgow_respuesta_motora';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.config = '{"minimo":1,"maximo":5}',
       cd.orden = 20
 WHERE cd.clave = 'a97_escala_de_glasgow_respuesta_verbal';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Cuadro clínico'),
       cd.etiqueta = 'Escala de Glasgow: puntuación final',
       cd.tipo = 'NUMERO',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = NULL,
       cd.depende_de = NULL,
       cd.valor_activador = NULL,
       cd.config = '{"minimo":3,"maximo":15}',
       cd.origen = 'FICHA_MINSA',
       cd.orden = 21
 WHERE cd.clave = 'a97_escala_de_glasgow_puntuacion';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.config = '{"columnas":["NO REALIZADO","POSITIVO","NEGATIVO","Fecha de resultado"],"filas":["ELISA NS1 dengue","Prueba molecular suero","Prueba molecular orina","ELISA IgM (1.ª muestra)","ELISA IgM (2.ª muestra)","Otros"],"filas_nota":null,"sin_gate_libres":false,"grupos_columnas":[]}'
 WHERE cd.clave = 'a97_pruebas_de_laboratorio';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Laboratorio'),
       cd.etiqueta = 'Resultado de serotipo',
       cd.tipo = 'TEXTO',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = NULL,
       cd.depende_de = NULL,
       cd.valor_activador = NULL,
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 3
 WHERE cd.clave = 'a97_resultado_serotipo';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.valor_activador = 'DENGUE_SIN_SIGNOS_DE_ALARMA_CIE_10_A97_0,DENGUE_CON_SIGNOS_DE_ALARMA_CIE_10_A97_1,DENGUE_GRAVE_CIE_10_A97_2,CHIKUNGUNYA_CIE_10_A92_0,CHIKUNGUNYA_GRAVE_CIE_10_A92_G,MAYARO_CIE_10_A92_8,OROPOUCHE_CIE_10_A93_0,ZIKA_CIE_10_A92_5'
 WHERE cd.clave = 'a97_clasificacion';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.valor_activador = 'ZIKA_EN_GESTANTES_CIE_10_U06_G,RECIEN_NACIDO_EXPUESTO_A_ZIKA_CIE_10_U06_E,SINDROME_CONGENITO_ASOCIADO_A_ZIKA_CIE_10_P35_4'
 WHERE cd.clave = 'a97_clasificacion_zika';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Clasificación'),
       cd.etiqueta = 'Prioridad diagnóstica 2',
       cd.tipo = 'SELECT',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = (SELECT MIN(t.catalogo_id) FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                 HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('DENGUE_SIN_SIGNOS_DE_ALARMA=Dengue sin signos de alarma|DENGUE_CON_SIGNOS_DE_ALARMA=Dengue con signos de alarma|DENGUE_GRAVE=Dengue grave|CHIKUNGUNYA=Chikungunya|CHIKUNGUNYA_GRAVE=Chikungunya grave|ZIKA=Zika|OROPOUCHE=Oropouche|MAYARO=Mayaro|OTRA_ARBOVIROSIS=Otra arbovirosis' AS BINARY)) t),
       cd.depende_de = NULL,
       cd.valor_activador = NULL,
       cd.config = '{"indicacion":"Ítem 80: si sospecha de dos o más enfermedades, anótelas en orden de prioridad. La 1 es la enfermedad notificada."}',
       cd.origen = 'FICHA_MINSA',
       cd.orden = 5
 WHERE cd.clave = 'a97_prioridad_dx_2';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Clasificación'),
       cd.etiqueta = 'Prioridad diagnóstica 3',
       cd.tipo = 'SELECT',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = (SELECT MIN(t.catalogo_id) FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                 HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('DENGUE_SIN_SIGNOS_DE_ALARMA=Dengue sin signos de alarma|DENGUE_CON_SIGNOS_DE_ALARMA=Dengue con signos de alarma|DENGUE_GRAVE=Dengue grave|CHIKUNGUNYA=Chikungunya|CHIKUNGUNYA_GRAVE=Chikungunya grave|ZIKA=Zika|OROPOUCHE=Oropouche|MAYARO=Mayaro|OTRA_ARBOVIROSIS=Otra arbovirosis' AS BINARY)) t),
       cd.depende_de = NULL,
       cd.valor_activador = NULL,
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 6
 WHERE cd.clave = 'a97_prioridad_dx_3';
UPDATE campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.seccion_id = (SELECT s2.id FROM seccion_def s2 WHERE s2.enfermedad_id = e.id AND s2.nombre = 'Clasificación'),
       cd.etiqueta = 'Prioridad diagnóstica 4',
       cd.tipo = 'SELECT',
       cd.obligatorio = 0,
       cd.rol_sujeto = 'CASO_INDICE',
       cd.sensible = 0,
       cd.catalogo_id = (SELECT MIN(t.catalogo_id) FROM (SELECT catalogo_id FROM catalogo_item GROUP BY catalogo_id
                 HAVING CAST(GROUP_CONCAT(CONCAT(valor, '=', etiqueta) ORDER BY orden SEPARATOR '|') AS BINARY) = CAST('DENGUE_SIN_SIGNOS_DE_ALARMA=Dengue sin signos de alarma|DENGUE_CON_SIGNOS_DE_ALARMA=Dengue con signos de alarma|DENGUE_GRAVE=Dengue grave|CHIKUNGUNYA=Chikungunya|CHIKUNGUNYA_GRAVE=Chikungunya grave|ZIKA=Zika|OROPOUCHE=Oropouche|MAYARO=Mayaro|OTRA_ARBOVIROSIS=Otra arbovirosis' AS BINARY)) t),
       cd.depende_de = NULL,
       cd.valor_activador = NULL,
       cd.config = NULL,
       cd.origen = 'FICHA_MINSA',
       cd.orden = 7
 WHERE cd.clave = 'a97_prioridad_dx_4';

-- ---------- 5. Fichas ya registradas ----------
-- Comorbilidad: el texto anterior queda en «Otras comorbilidades» y se marca «Otros».
INSERT INTO caso_valor (caso_id, campo_def_id, valor)
SELECT cv.caso_id, nuevo.id, 'OTROS'
  FROM caso_valor cv
  JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_comorbilidad_cual'
  JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN campo_def nuevo ON nuevo.seccion_id = s.id AND nuevo.clave = 'a97_comorbilidades'
 WHERE TRIM(cv.valor) <> ''
   AND NOT EXISTS (SELECT 1 FROM caso_valor x WHERE x.caso_id = cv.caso_id AND x.campo_def_id = nuevo.id);

-- Síntomas: «Náuseas/vómitos» se marca como Náuseas y Vómitos.
UPDATE caso_valor cv JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_signos_y_sintomas_frecuentes'
  JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cv.valor = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', cv.valor, ','), ',NAUSEAS_VOMITOS,', ',NAUSEAS,VOMITOS,'))
 WHERE CONCAT(',', cv.valor, ',') LIKE '%,NAUSEAS_VOMITOS,%';

-- Signos de alarma con su texto de la V.03.
UPDATE caso_valor cv JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_signos_de_alarma'
  JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cv.valor = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', cv.valor, ','), ',DOLOR_TORACICO_O_DISNEA,', ',DOLOR_DE_TORAX,'))
 WHERE CONCAT(',', cv.valor, ',') LIKE '%,DOLOR_TORACICO_O_DISNEA,%';
UPDATE caso_valor cv JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_signos_de_alarma'
  JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cv.valor = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', cv.valor, ','), ',DERRAME_SEROSO_ASCITIS_O_DERRAME_PLEURAL_O_PERICARDICO,', ',DERRAME_SEROSO_AL_EXAMEN_CLINICO_Y_O_POR_ESTUDIO_DE_IMAGENES,'))
 WHERE CONCAT(',', cv.valor, ',') LIKE '%,DERRAME_SEROSO_ASCITIS_O_DERRAME_PLEURAL_O_PERICARDICO,%';
UPDATE caso_valor cv JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_signos_de_alarma'
  JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cv.valor = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', cv.valor, ','), ',DISMINUCION_DE_LA_DIURESIS,', ',DISMINUCION_DE_LA_DIURESIS_DISMINUCION_DEL_VOLUMEN_URINARIO,'))
 WHERE CONCAT(',', cv.valor, ',') LIKE '%,DISMINUCION_DE_LA_DIURESIS,%';
UPDATE caso_valor cv JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_signos_de_alarma'
  JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cv.valor = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', cv.valor, ','), ',HEPATOMEGALIA,', ',HEPATOMEGALIA_MAYOR_DE_2_CM,'))
 WHERE CONCAT(',', cv.valor, ',') LIKE '%,HEPATOMEGALIA,%';
UPDATE caso_valor cv JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_signos_de_alarma'
  JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cv.valor = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', cv.valor, ','), ',ESTADO_MENTAL_ALTERADO_SOMNOLENCIA_INQUIETUD_IRRITABILIDAD_O,', ',ESTADO_MENTAL_ALTERADO_LETARGO_INQUIETUD_IRRITABILIDAD,'))
 WHERE CONCAT(',', cv.valor, ',') LIKE '%,ESTADO_MENTAL_ALTERADO_SOMNOLENCIA_INQUIETUD_IRRITABILIDAD_O,%';

-- Zika (A92.5): pasa a Probable/Confirmado/Descartado; «Sospechoso» queda en «Probable».
UPDATE caso c
  JOIN enfermedad e ON e.id = c.enfermedad_id AND e.cie10 = 'A97'
  JOIN seccion_def s ON s.enfermedad_id = e.id
  JOIN campo_def ev ON ev.seccion_id = s.id AND ev.clave = 'a97_enfermedad_evento'
  JOIN caso_valor vev ON vev.caso_id = c.id AND vev.campo_def_id = ev.id AND vev.valor = 'ZIKA_CIE_10_A92_5'
   SET c.clasificacion = 'PROBABLE'
 WHERE c.clasificacion = 'SOSPECHOSO';

INSERT INTO caso_valor (caso_id, campo_def_id, valor)
SELECT vz.caso_id, cl.id, IF(vz.valor = 'SOSPECHOSO', 'PROBABLE', vz.valor)
  FROM caso_valor vz
  JOIN campo_def z ON z.id = vz.campo_def_id AND z.clave = 'a97_clasificacion_zika'
  JOIN seccion_def s ON s.id = z.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN seccion_def s2 ON s2.enfermedad_id = e.id
  JOIN campo_def ev ON ev.seccion_id = s2.id AND ev.clave = 'a97_enfermedad_evento'
  JOIN caso_valor vev ON vev.caso_id = vz.caso_id AND vev.campo_def_id = ev.id AND vev.valor = 'ZIKA_CIE_10_A92_5'
  JOIN campo_def cl ON cl.seccion_id = s.id AND cl.clave = 'a97_clasificacion'
 WHERE NOT EXISTS (SELECT 1 FROM caso_valor x WHERE x.caso_id = vz.caso_id AND x.campo_def_id = cl.id);

DELETE vz FROM caso_valor vz
  JOIN campo_def z ON z.id = vz.campo_def_id AND z.clave = 'a97_clasificacion_zika'
  JOIN seccion_def s ON s.id = z.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN seccion_def s2 ON s2.enfermedad_id = e.id
  JOIN campo_def ev ON ev.seccion_id = s2.id AND ev.clave = 'a97_enfermedad_evento'
  JOIN caso_valor vev ON vev.caso_id = vz.caso_id AND vev.campo_def_id = ev.id AND vev.valor = 'ZIKA_CIE_10_A92_5';

-- ---------- 6. Datos del paciente, investigador y ajustes de la ficha ----------
UPDATE enfermedad
   SET `nucleo_omitidos` = '["nombre_tutor","celular_tutor","clasificacion"]',
       `detalle_domicilio` = '["TIPO_ZONA","TIPO_ASENTAMIENTO","NOMBRE_ZONA","TIPO_VIA","NOMBRE_VIA","NUMERO","MZ_LOTE"]',
       `nucleo_ajustes` = '{"fecha_inicio_sintomas_desde":"a97_fecha_de_inicio_de_sintomas","hospitalizacion":{"si":{"clave":"a97_hospitalizado","valores":["1"]},"fecha_ingreso_desde":"a97_fecha_de_hospitalizacion","fecha_egreso_desde":"a97_fecha_de_alta"},"fecha_alta_desde":["a97_fecha_de_alta","a97_fecha_alta_ambulatoria"],"etiquetas":{"tipo_zona":"Procedencia"},"investigador":{"campos":{"nombre":"Nombre del responsable que llenó la ficha","cargo":true,"telefono":"Celular"}}}'
 WHERE cie10 = 'A97';

-- ---------- 7. Comprobación: 9 secciones y 66 campos ----------
SELECT s.orden, s.nombre, COUNT(cd.id) AS campos
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  LEFT JOIN campo_def cd ON cd.seccion_id = s.id
 GROUP BY s.id, s.orden, s.nombre
 ORDER BY s.orden;
SELECT COUNT(*) AS campos_sin_lista FROM campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE cd.tipo IN ('SELECT', 'MULTISELECT') AND cd.catalogo_id IS NULL;
