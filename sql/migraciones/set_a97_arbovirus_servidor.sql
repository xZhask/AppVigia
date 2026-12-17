-- A97: códigos y opciones de arbovirosis del Área de Epidemiología PNP
-- (2026-12-17). Mismo cambio que set_a97_arbovirus.php, para phpMyAdmin:
-- sentencias directas, sin PREPARE. Los ids del servidor no son los de la
-- base local: todo se ubica por la ficha (cie10 = 'A97') y la clave del campo.
--   - Chikungunya grave: A92.5 -> A92.G.   Zika: U06.9 -> A92.5.
--     Los casos que ya eligieron esas opciones pasan al valor nuevo.
--   - Opciones nuevas: Zika en gestantes (U06.G), recién nacido expuesto a
--     Zika (U06.E), síndrome congénito asociado a Zika (P35.4), Mayaro
--     (A92.8) y Oropouche (A93.0).
-- Correr UNA vez, ANTES de subir el ZIP. Se puede repetir sin efecto.

-- ---------- 1. Columna más larga (la lista de la clasificación pasa de 191) ----------
ALTER TABLE `campo_def` MODIFY `valor_activador` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL;

-- ---------- 2. Casos ya registrados: valor nuevo ----------
UPDATE caso_valor cv
  JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_enfermedad_evento'
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cv.valor = 'CHIKUNGUNYA_GRAVE_CIE_10_A92_G'
 WHERE cv.valor = 'CHIKUNGUNYA_GRAVE_CIE_10_A92_5';

UPDATE caso_valor cv
  JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_enfermedad_evento'
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cv.valor = 'ZIKA_CIE_10_A92_5'
 WHERE cv.valor = 'ZIKA_CIE_10_U06_9';

-- ---------- 3. Opciones de «Enfermedad / evento a notificar» ----------
UPDATE catalogo_item ci
  JOIN campo_def cd ON cd.catalogo_id = ci.catalogo_id AND cd.clave = 'a97_enfermedad_evento'
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET ci.valor = 'CHIKUNGUNYA_GRAVE_CIE_10_A92_G', ci.etiqueta = 'Chikungunya grave (CIE-10: A92.G)'
 WHERE ci.valor = 'CHIKUNGUNYA_GRAVE_CIE_10_A92_5';

UPDATE catalogo_item ci
  JOIN campo_def cd ON cd.catalogo_id = ci.catalogo_id AND cd.clave = 'a97_enfermedad_evento'
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET ci.valor = 'ZIKA_CIE_10_A92_5', ci.etiqueta = 'Zika (CIE-10: A92.5)'
 WHERE ci.valor = 'ZIKA_CIE_10_U06_9';

INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden)
SELECT cd.catalogo_id, n.valor, n.etiqueta, n.orden
  FROM campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
  JOIN (SELECT 'ZIKA_EN_GESTANTES_CIE_10_U06_G' AS valor, 'Zika en gestantes (CIE-10: U06.G)' AS etiqueta, 7 AS orden
        UNION ALL SELECT 'RECIEN_NACIDO_EXPUESTO_A_ZIKA_CIE_10_U06_E', 'Recién nacido expuesto a Zika (CIE-10: U06.E)', 8
        UNION ALL SELECT 'SINDROME_CONGENITO_ASOCIADO_A_ZIKA_CIE_10_P35_4', 'Síndrome congénito asociado a Zika (CIE-10: P35.4)', 9
        UNION ALL SELECT 'MAYARO_CIE_10_A92_8', 'Mayaro (CIE-10: A92.8)', 10
        UNION ALL SELECT 'OROPOUCHE_CIE_10_A93_0', 'Oropouche (CIE-10: A93.0)', 11) n
 WHERE cd.clave = 'a97_enfermedad_evento'
   AND NOT EXISTS (SELECT 1 FROM catalogo_item x WHERE x.catalogo_id = cd.catalogo_id AND x.valor = n.valor);

-- «Otras arbovirosis» queda al final.
UPDATE catalogo_item ci
  JOIN campo_def cd ON cd.catalogo_id = ci.catalogo_id AND cd.clave = 'a97_enfermedad_evento'
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET ci.orden = 12
 WHERE ci.valor = 'OTRAS_ARBOVIROSIS';

-- ---------- 4. Qué clasificación se muestra con cada opción ----------
UPDATE campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.valor_activador = 'DENGUE_SIN_SIGNOS_DE_ALARMA_CIE_10_A97_0,DENGUE_CON_SIGNOS_DE_ALARMA_CIE_10_A97_1,DENGUE_GRAVE_CIE_10_A97_2,CHIKUNGUNYA_CIE_10_A92_0,CHIKUNGUNYA_GRAVE_CIE_10_A92_G,MAYARO_CIE_10_A92_8,OROPOUCHE_CIE_10_A93_0'
 WHERE cd.clave = 'a97_clasificacion';

UPDATE campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.valor_activador = 'ZIKA_CIE_10_A92_5,ZIKA_EN_GESTANTES_CIE_10_U06_G,RECIEN_NACIDO_EXPUESTO_A_ZIKA_CIE_10_U06_E,SINDROME_CONGENITO_ASOCIADO_A_ZIKA_CIE_10_P35_4'
 WHERE cd.clave = 'a97_clasificacion_zika';

-- ---------- 5. Lista del CDC (tipo de notificación en el Panel) ----------
UPDATE cie10_vigilancia SET descripcion = 'Zika', notificacion = 'SEMANAL' WHERE codigo = 'A92.5';

INSERT INTO cie10_vigilancia (codigo, prefijos, descripcion, notificacion, enfermedad_cie10, orden)
SELECT 'A92.G', 'A92G', 'Fiebre de chikungunya grave', 'INMEDIATA', 'A97', COALESCE((SELECT orden FROM cie10_vigilancia WHERE codigo = 'A92.5'), 0)
ON DUPLICATE KEY UPDATE descripcion = VALUES(descripcion), notificacion = VALUES(notificacion);

-- ---------- 6. Comprobación: deben salir 12 opciones, en este orden ----------
SELECT ci.orden, ci.valor, ci.etiqueta
  FROM catalogo_item ci
  JOIN campo_def cd ON cd.catalogo_id = ci.catalogo_id AND cd.clave = 'a97_enfermedad_evento'
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 ORDER BY ci.orden;
