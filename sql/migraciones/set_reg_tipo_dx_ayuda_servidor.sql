-- =====================================================================
-- Registro PNP: leyenda debajo de «Tipo de diagnóstico» (2026-12-18).
-- Pedido del usuario: que se vea qué significa cada letra del formato PNP,
-- porque en el HIS P, D y R significan otra cosa. Mismo texto que
-- "ayuda" de reg_tipo_dx en manifiesto_fichas.json.
-- Correr en phpMyAdmin (también sirve en local con el cliente mysql).
-- Se puede repetir sin efecto.
-- =====================================================================
UPDATE campo_def c
  JOIN seccion_def s ON s.id = c.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id
   SET c.config = JSON_SET(COALESCE(NULLIF(c.config, ''), '{}'), '$.ayuda', 'En el formato PNP: P = Probable · C = Confirmado · D = Descartado.')
 WHERE e.cie10 = 'REG-PNP' AND c.clave = 'reg_tipo_dx';

-- Verificación: una fila con la leyenda.
SELECT c.clave, JSON_UNQUOTE(JSON_EXTRACT(c.config, '$.ayuda')) AS ayuda
  FROM campo_def c JOIN seccion_def s ON s.id = c.seccion_id JOIN enfermedad e ON e.id = s.enfermedad_id
 WHERE e.cie10 = 'REG-PNP' AND c.clave = 'reg_tipo_dx';
