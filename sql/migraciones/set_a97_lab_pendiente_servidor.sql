-- =====================================================================
-- Ficha A97 (dengue y arbovirosis), 2026-12-28: «Pendiente» en las
-- pruebas de laboratorio (prueba solicitada sin resultado, como NotiWeb).
-- Nueva columna entre «No realizado» y «Positivo», igual que el manifiesto.
--
-- Al insertarla, «Fecha de resultado» pasa de la columna 3 a la 4, así que
-- primero se mueven las fechas ya guardadas ("3":"…" → "4":"…") y después
-- se cambia la definición. Las dos sentencias solo actúan mientras la
-- definición NO tenga «PENDIENTE»: se puede repetir sin efecto.
-- MariaDB 10.11 y MySQL 8 (local). Correr el archivo completo, en orden.
-- =====================================================================

-- 1) Fechas de resultado ya guardadas: clave 3 → 4.
UPDATE caso_valor cv
  JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_pruebas_de_laboratorio'
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cv.valor = REPLACE(cv.valor, '"3":"', '"4":"')
 WHERE cd.config NOT LIKE '%PENDIENTE%'
   AND cv.valor LIKE '%"3":"%';

-- 2) Definición: columna «PENDIENTE» después de «NO REALIZADO».
UPDATE campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.config = REPLACE(cd.config, '"NO REALIZADO","POSITIVO"', '"NO REALIZADO","PENDIENTE","POSITIVO"')
 WHERE cd.clave = 'a97_pruebas_de_laboratorio'
   AND cd.config NOT LIKE '%PENDIENTE%';

-- Comprobación: una fila con "NO REALIZADO","PENDIENTE","POSITIVO","NEGATIVO","Fecha de resultado".
SELECT cd.id, cd.clave, cd.config
  FROM campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE cd.clave = 'a97_pruebas_de_laboratorio';

-- Comprobación: debe decir 0 (ninguna ficha con fecha en la columna vieja).
SELECT COUNT(*) AS con_fecha_en_columna_3
  FROM caso_valor cv
  JOIN campo_def cd ON cd.id = cv.campo_def_id AND cd.clave = 'a97_pruebas_de_laboratorio'
 WHERE cv.valor LIKE '%"3":"%';
