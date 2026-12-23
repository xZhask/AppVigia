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
-- Correr en phpMyAdmin ANTES de subir el ZIP. Se puede repetir sin efecto.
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

-- ---------- 7. Fecha de alta en el bloque de hospitalización y control de fechas ----------
UPDATE enfermedad
   SET nucleo_ajustes = '{"fecha_inicio_sintomas_desde":"a97_fecha_de_inicio_de_sintomas","hospitalizacion":{"si":{"clave":"a97_hospitalizado","valores":["1"]},"fecha_ingreso_desde":"a97_fecha_de_hospitalizacion","fecha_egreso_desde":"a97_fecha_de_alta"}}',
       reglas_campos = '[{"_nota":"El chip genérico no se pinta (nucleo_omitidos, 2026-10-16): caso.clasificacion sale de esta clasificación propia, con la equivalencia que antes aplicaba ficha.js. Solo una de las 3 está visible según la enfermedad notificada; Síndrome febril va a Sospechoso.","si":{"clave":"a97_clasificacion","valores":["PROBABLE"]},"clasificar":"PROBABLE"},{"si":{"clave":"a97_clasificacion","valores":["CONFIRMADO"]},"clasificar":"CONFIRMADO"},{"si":{"clave":"a97_clasificacion","valores":["DESCARTADO"]},"clasificar":"DESCARTADO"},{"si":{"clave":"a97_clasificacion_zika","valores":["SOSPECHOSO"]},"clasificar":"SOSPECHOSO"},{"si":{"clave":"a97_clasificacion_zika","valores":["CONFIRMADO"]},"clasificar":"CONFIRMADO"},{"si":{"clave":"a97_clasificacion_zika","valores":["DESCARTADO"]},"clasificar":"DESCARTADO"},{"_nota":"Ninguna de las 2 elegida (las reglas anteriores ya cubren cualquier valor). Hasta el 2026-10-30 eran 3: la de fiebre amarilla se quitó con su opción (ver _nota_fiebre_amarilla en a97_enfermedad_evento).","si":{"clave":"a97_clasificacion","valores":[""]},"clasificar":"SOSPECHOSO"},{"si":{"clave":"a97_hospitalizado","valores":["1"]},"comparar_fechas":{"desde":"a97_fecha_de_hospitalizacion","hasta":"a97_fecha_de_alta","dias_minimo":0,"mensaje":"La fecha de alta no puede ser anterior a la fecha de hospitalización."}},{"si":{"clave":"a97_ingreso_uci","valores":["1"]},"comparar_fechas":{"desde":"a97_fecha_de_hospitalizacion","hasta":"a97_fecha_ingreso_uci","dias_minimo":0,"mensaje":"La fecha de ingreso a UCI no puede ser anterior a la fecha de hospitalización."}},{"si":{"clave":"a97_tratamiento_ambulatorio","valores":["SI"]},"comparar_fechas":{"desde":"a97_fecha_de_inicio_de_sintomas","hasta":"a97_fecha_alta_ambulatoria","dias_minimo":0,"mensaje":"La fecha de alta del tratamiento ambulatorio no puede ser anterior al inicio de síntomas."}}]'
 WHERE cie10 = 'A97';

-- ---------- 8. Comprobación: vacunación con 10 campos y evolución con 13 ----------
SELECT s.orden, s.nombre, COUNT(cd.id) AS campos
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  LEFT JOIN campo_def cd ON cd.seccion_id = s.id
 GROUP BY s.id, s.orden, s.nombre
 ORDER BY s.orden;
