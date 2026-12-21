-- =====================================================================
-- Ficha A97 (dengue): sección «Antecedentes de vacunación» (2026-12-21).
-- Agrega la vacuna contra el dengue (dosis, fecha de la última y vacuna
-- aplicada) y pasa ahí la antiamarílica, que estaba en Antecedentes
-- epidemiológicos. Lo ya registrado se conserva: los campos se mueven con
-- su mismo id. Correr en phpMyAdmin ANTES de subir el ZIP. Se puede repetir.
-- Sirve igual para la base local (mysql --default-character-set=utf8mb4).
-- =====================================================================

-- ---------- 1. Sección nueva y orden de las demás ----------
UPDATE seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET s.orden = CASE s.nombre
        WHEN 'Cuadro clínico' THEN 5
        WHEN 'Laboratorio' THEN 6
        WHEN 'Evolución de casos graves y egreso' THEN 7
        WHEN 'Clasificación' THEN 8
        WHEN 'Observaciones' THEN 9
        ELSE s.orden END;

INSERT INTO seccion_def (enfermedad_id, nombre, orden)
SELECT e.id, 'Antecedentes de vacunación', 4
  FROM enfermedad e
 WHERE e.cie10 = 'A97'
   AND NOT EXISTS (SELECT 1 FROM seccion_def x WHERE x.enfermedad_id = e.id AND x.nombre = 'Antecedentes de vacunación');

-- ---------- 2. Listas de opciones ----------
INSERT INTO catalogo (nombre)
SELECT n.nombre
  FROM (SELECT 'A97 - N.° de dosis recibidas (dengue)' AS nombre
        UNION ALL SELECT 'A97 - Vacuna aplicada (dengue)') n
 WHERE NOT EXISTS (SELECT 1 FROM catalogo x WHERE x.nombre = n.nombre);

INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden)
SELECT c.id, n.valor, n.etiqueta, n.orden
  FROM catalogo c
  JOIN (SELECT 'A97 - N.° de dosis recibidas (dengue)' AS nombre, '1_DOSIS' AS valor, '1 dosis' AS etiqueta, 1 AS orden
        UNION ALL SELECT 'A97 - N.° de dosis recibidas (dengue)', '2_DOSIS', '2 dosis', 2
        UNION ALL SELECT 'A97 - N.° de dosis recibidas (dengue)', 'DESCONOCIDO', 'Desconocido', 3
        UNION ALL SELECT 'A97 - Vacuna aplicada (dengue)', 'QDENGA_TAK_003', 'Qdenga (TAK-003)', 1
        UNION ALL SELECT 'A97 - Vacuna aplicada (dengue)', 'OTRA', 'Otra', 2
        UNION ALL SELECT 'A97 - Vacuna aplicada (dengue)', 'DESCONOCIDA', 'Desconocida', 3) n ON n.nombre = c.nombre
 WHERE NOT EXISTS (SELECT 1 FROM catalogo_item x WHERE x.catalogo_id = c.id AND x.valor = n.valor);

-- ---------- 3. Vacuna contra el dengue ----------
-- La pregunta usa la misma lista Sí / No / Desconocido de la antiamarílica.
INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, catalogo_id, orden)
SELECT s.id, 'a97_vacuna_dengue', '¿Recibió vacuna contra el dengue?', 'SELECT', am.catalogo_id, 1
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN seccion_def sa ON sa.enfermedad_id = e.id
  JOIN campo_def am ON am.seccion_id = sa.id AND am.clave = 'a97_recibio_vacuna_antiamarilica'
 WHERE s.nombre = 'Antecedentes de vacunación'
   AND NOT EXISTS (SELECT 1 FROM campo_def x WHERE x.seccion_id = s.id AND x.clave = 'a97_vacuna_dengue');

INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, catalogo_id, depende_de, valor_activador, orden)
SELECT s.id, n.clave, n.etiqueta, n.tipo, c.id, p.id, 'SI', n.orden
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN campo_def p ON p.seccion_id = s.id AND p.clave = 'a97_vacuna_dengue'
  JOIN (SELECT 'a97_vacuna_dengue_dosis' AS clave, 'N.° de dosis recibidas (dengue)' AS etiqueta, 'SELECT' AS tipo, 'A97 - N.° de dosis recibidas (dengue)' AS lista, 2 AS orden
        UNION ALL SELECT 'a97_vacuna_dengue_fecha', 'Fecha de la última dosis (dengue)', 'FECHA', NULL, 3
        UNION ALL SELECT 'a97_vacuna_dengue_nombre', 'Vacuna aplicada (dengue)', 'SELECT', 'A97 - Vacuna aplicada (dengue)', 4) n
  LEFT JOIN catalogo c ON c.nombre = n.lista
 WHERE s.nombre = 'Antecedentes de vacunación'
   AND NOT EXISTS (SELECT 1 FROM campo_def x WHERE x.seccion_id = s.id AND x.clave = n.clave);

-- ---------- 4. La antiamarílica pasa a la sección nueva ----------
UPDATE campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN seccion_def nueva ON nueva.enfermedad_id = e.id AND nueva.nombre = 'Antecedentes de vacunación'
   SET cd.orden = CASE cd.clave WHEN 'a97_recibio_vacuna_antiamarilica' THEN 5 ELSE 6 END,
       cd.etiqueta = CASE cd.clave WHEN 'a97_ano_vacunacion' THEN 'Año de vacunación (antiamarílica)' ELSE cd.etiqueta END,
       cd.seccion_id = nueva.id
 WHERE cd.clave IN ('a97_recibio_vacuna_antiamarilica', 'a97_ano_vacunacion');

UPDATE campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.orden = CASE cd.clave WHEN 'a97_tiene_comorbilidad' THEN 5 ELSE 6 END
 WHERE cd.clave IN ('a97_tiene_comorbilidad', 'a97_comorbilidad_cual');

-- ---------- 5. Comprobación: 9 secciones; la 4 con 6 campos ----------
SELECT s.orden, s.nombre, COUNT(cd.id) AS campos
  FROM seccion_def s
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  LEFT JOIN campo_def cd ON cd.seccion_id = s.id
 GROUP BY s.id, s.orden, s.nombre
 ORDER BY s.orden;
