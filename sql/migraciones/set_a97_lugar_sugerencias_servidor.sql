-- =====================================================================
-- Ficha A97 (dengue y arbovirosis), 2026-12-23: «Lugar (establecimiento de
-- salud u otros)» de Evolución sugiere los establecimientos PNP y los lugares
-- ya escritos (sigue siendo texto libre). Igual que el manifiesto
-- ("sugerencias": "lugares_salud"). Se puede repetir sin efecto.
-- =====================================================================
UPDATE campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
   SET cd.config = '{"sugerencias":"lugares_salud"}'
 WHERE cd.clave = 'a97_hospital_c_s';

-- Comprobación: una fila con config {"sugerencias":"lugares_salud"}.
SELECT cd.id, cd.clave, cd.config
  FROM campo_def cd
  JOIN seccion_def s ON s.id = cd.seccion_id
  JOIN enfermedad e ON e.id = s.enfermedad_id AND e.cie10 = 'A97'
 WHERE cd.clave = 'a97_hospital_c_s';
