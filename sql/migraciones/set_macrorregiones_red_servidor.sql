-- Macrorregiones y redes de la Sanidad PNP en lugar de las redes por
-- departamento (2026-12-15). Mismo cambio que set_macrorregiones_red.php,
-- para phpMyAdmin. GENERADO con: php sql/migraciones/set_macrorregiones_red.php --sql
-- (no editar a mano: cambiar el .php y volver a generar). Idempotente.

START TRANSACTION;

-- 1. Las 23 agrupaciones, en orden (las listas ordenan las redes por id).
INSERT INTO red_salud (nombre, diresa) SELECT 'MR I Piura', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR I Piura');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR II Lambayeque', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR II Lambayeque');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR III La Libertad', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR III La Libertad');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR IV Loreto', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR IV Loreto');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR V Huánuco', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR V Huánuco');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR VI Junín', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR VI Junín');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR VII Cusco', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR VII Cusco');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR VIII Ayacucho', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR VIII Ayacucho');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR IX Arequipa', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR IX Arequipa');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR X Puno', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR X Puno');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR XI San Martín', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR XI San Martín');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR XII Áncash', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR XII Áncash');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR XIII Ucayali', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR XIII Ucayali');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR XIV Tacna', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR XIV Tacna');
INSERT INTO red_salud (nombre, diresa) SELECT 'MR XV Madre de Dios', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'MR XV Madre de Dios');
INSERT INTO red_salud (nombre, diresa) SELECT 'DIVRISSP Lima Centro', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'DIVRISSP Lima Centro');
INSERT INTO red_salud (nombre, diresa) SELECT 'DIVRISSP Lima Este', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'DIVRISSP Lima Este');
INSERT INTO red_salud (nombre, diresa) SELECT 'DIVRISSP Lima Norte', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'DIVRISSP Lima Norte');
INSERT INTO red_salud (nombre, diresa) SELECT 'DIVRISSP Lima Oeste', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'DIVRISSP Lima Oeste');
INSERT INTO red_salud (nombre, diresa) SELECT 'DIVRISSP Lima Sur', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'DIVRISSP Lima Sur');
INSERT INTO red_salud (nombre, diresa) SELECT 'Hospital Nacional Luis N. Sáenz', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'Hospital Nacional Luis N. Sáenz');
INSERT INTO red_salud (nombre, diresa) SELECT 'Hospital Geriátrico San José', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'Hospital Geriátrico San José');
INSERT INTO red_salud (nombre, diresa) SELECT 'Hospital Augusto B. Leguía', 'DIRSAPOL' FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM red_salud WHERE nombre = 'Hospital Augusto B. Leguía');

-- Establecimiento (código RENIPRESS) -> macrorregión o red.
DROP TEMPORARY TABLE IF EXISTS tmp_macro;
CREATE TEMPORARY TABLE tmp_macro (cod_renipress VARCHAR(8) COLLATE utf8mb4_unicode_ci PRIMARY KEY, red VARCHAR(120) COLLATE utf8mb4_unicode_ci NOT NULL);
INSERT INTO tmp_macro VALUES
  ('00010679', 'MR I Piura'),
  ('00012088', 'MR I Piura'),
  ('00010688', 'MR I Piura'),
  ('00010680', 'MR I Piura'),
  ('00011833', 'MR II Lambayeque'),
  ('00009296', 'MR II Lambayeque'),
  ('00010929', 'MR II Lambayeque'),
  ('00018950', 'MR II Lambayeque'),
  ('00011154', 'MR III La Libertad'),
  ('00025659', 'MR III La Libertad'),
  ('00011369', 'MR IV Loreto'),
  ('00011421', 'MR V Huánuco'),
  ('00015771', 'MR V Huánuco'),
  ('00011773', 'MR V Huánuco'),
  ('00010710', 'MR VI Junín'),
  ('00011874', 'MR VI Junín'),
  ('00011913', 'MR VI Junín'),
  ('00012454', 'MR VI Junín'),
  ('00009476', 'MR VI Junín'),
  ('00010153', 'MR VI Junín'),
  ('00011485', 'MR VI Junín'),
  ('00025776', 'MR VI Junín'),
  ('00011743', 'MR VII Cusco'),
  ('00011747', 'MR VII Cusco'),
  ('00011744', 'MR VII Cusco'),
  ('00024663', 'MR VII Cusco'),
  ('00008036', 'MR VII Cusco'),
  ('00035044', 'MR VII Cusco'),
  ('00011894', 'MR VII Cusco'),
  ('00036660', 'MR VII Cusco'),
  ('00011426', 'MR VIII Ayacucho'),
  ('00011437', 'MR VIII Ayacucho'),
  ('00010900', 'MR VIII Ayacucho'),
  ('00011399', 'MR VIII Ayacucho'),
  ('00011400', 'MR VIII Ayacucho'),
  ('00011398', 'MR VIII Ayacucho'),
  ('00027415', 'MR VIII Ayacucho'),
  ('00027203', 'MR VIII Ayacucho'),
  ('00011794', 'MR IX Arequipa'),
  ('00011664', 'MR IX Arequipa'),
  ('00011661', 'MR IX Arequipa'),
  ('00017336', 'MR IX Arequipa'),
  ('00010235', 'MR X Puno'),
  ('00010236', 'MR X Puno'),
  ('00020827', 'MR XI San Martín'),
  ('00018077', 'MR XI San Martín'),
  ('00035992', 'MR XI San Martín'),
  ('00018106', 'MR XI San Martín'),
  ('00035199', 'MR XI San Martín'),
  ('00025272', 'MR XI San Martín'),
  ('00035261', 'MR XI San Martín'),
  ('00010205', 'MR XII Áncash'),
  ('00017690', 'MR XII Áncash'),
  ('00010148', 'MR XIII Ucayali'),
  ('00011528', 'MR XIV Tacna'),
  ('00015236', 'MR XIV Tacna'),
  ('00025870', 'MR XIV Tacna'),
  ('00009320', 'MR XV Madre de Dios'),
  ('00017391', 'DIVRISSP Lima Centro'),
  ('00012885', 'DIVRISSP Lima Centro'),
  ('00012822', 'DIVRISSP Lima Centro'),
  ('00030839', 'DIVRISSP Lima Este'),
  ('00012275', 'DIVRISSP Lima Este'),
  ('00011227', 'DIVRISSP Lima Este'),
  ('00012739', 'DIVRISSP Lima Norte'),
  ('00011876', 'DIVRISSP Lima Norte'),
  ('00012923', 'DIVRISSP Lima Norte'),
  ('00012741', 'DIVRISSP Lima Norte'),
  ('00012664', 'DIVRISSP Lima Norte'),
  ('00010834', 'DIVRISSP Lima Norte'),
  ('00010557', 'DIVRISSP Lima Oeste'),
  ('00010573', 'DIVRISSP Lima Oeste'),
  ('00010610', 'DIVRISSP Lima Oeste'),
  ('00010451', 'DIVRISSP Lima Oeste'),
  ('00038693', 'DIVRISSP Lima Oeste'),
  ('00020382', 'DIVRISSP Lima Sur'),
  ('00017849', 'DIVRISSP Lima Sur'),
  ('00012740', 'DIVRISSP Lima Sur'),
  ('00019390', 'DIVRISSP Lima Sur'),
  ('00013591', 'Hospital Nacional Luis N. Sáenz'),
  ('00014718', 'Hospital Geriátrico San José'),
  ('00016094', 'Hospital Augusto B. Leguía');

-- 2. Usuarios con red: a la nueva agrupación si su red va entera a una sola.
DROP TEMPORARY TABLE IF EXISTS tmp_red_usuario;
CREATE TEMPORARY TABLE tmp_red_usuario AS
  SELECT es.red_id AS red_vieja, MIN(n.id) AS red_nueva, COUNT(DISTINCT n.id) AS destinos
    FROM establecimiento es
    JOIN tmp_macro t ON t.cod_renipress = es.cod_renipress
    JOIN red_salud n ON n.nombre = t.red
   WHERE es.red_id IS NOT NULL
   GROUP BY es.red_id;
UPDATE usuario u JOIN tmp_red_usuario m ON m.red_vieja = u.red_id
   SET u.red_id = m.red_nueva
 WHERE m.destinos = 1 AND m.red_vieja <> m.red_nueva;

-- 3. Establecimientos, por código RENIPRESS.
UPDATE establecimiento es
  JOIN tmp_macro t ON t.cod_renipress = es.cod_renipress
  JOIN red_salud n ON n.nombre = t.red
   SET es.red_id = n.id;

-- 4. Redes viejas sin uso.
DELETE FROM red_salud
 WHERE nombre NOT IN (
  'MR I Piura',
  'MR II Lambayeque',
  'MR III La Libertad',
  'MR IV Loreto',
  'MR V Huánuco',
  'MR VI Junín',
  'MR VII Cusco',
  'MR VIII Ayacucho',
  'MR IX Arequipa',
  'MR X Puno',
  'MR XI San Martín',
  'MR XII Áncash',
  'MR XIII Ucayali',
  'MR XIV Tacna',
  'MR XV Madre de Dios',
  'DIVRISSP Lima Centro',
  'DIVRISSP Lima Este',
  'DIVRISSP Lima Norte',
  'DIVRISSP Lima Oeste',
  'DIVRISSP Lima Sur',
  'Hospital Nacional Luis N. Sáenz',
  'Hospital Geriátrico San José',
  'Hospital Augusto B. Leguía')
   AND id NOT IN (SELECT red_id FROM establecimiento WHERE red_id IS NOT NULL)
   AND id NOT IN (SELECT red_id FROM usuario WHERE red_id IS NOT NULL);

COMMIT;

-- Comprobación 1: las 23 agrupaciones con sus establecimientos, en orden.
-- Deben ser 23 filas y ninguna red vieja (si aparece una, ver la 3).
SELECT r.id, r.nombre, COUNT(es.id) AS establecimientos
  FROM red_salud r LEFT JOIN establecimiento es ON es.red_id = r.id
 GROUP BY r.id, r.nombre ORDER BY r.id;

-- Comprobación 2: establecimientos que no están en la lista (debe salir vacía).
SELECT es.cod_renipress, es.nombre, r.nombre AS red
  FROM establecimiento es LEFT JOIN red_salud r ON r.id = es.red_id
 WHERE es.cod_renipress NOT IN (SELECT cod_renipress FROM tmp_macro);

-- Comprobación 3: usuarios en una red que se dividió (Red Lima...). Asignarles
-- su macrorregión o red en Catálogos > Usuarios; después, borrar la red vieja
-- en Catálogos > Redes.
SELECT u.id, u.nombre, u.rol, r.nombre AS red
  FROM usuario u JOIN red_salud r ON r.id = u.red_id
 WHERE r.nombre NOT IN (
  'MR I Piura',
  'MR II Lambayeque',
  'MR III La Libertad',
  'MR IV Loreto',
  'MR V Huánuco',
  'MR VI Junín',
  'MR VII Cusco',
  'MR VIII Ayacucho',
  'MR IX Arequipa',
  'MR X Puno',
  'MR XI San Martín',
  'MR XII Áncash',
  'MR XIII Ucayali',
  'MR XIV Tacna',
  'MR XV Madre de Dios',
  'DIVRISSP Lima Centro',
  'DIVRISSP Lima Este',
  'DIVRISSP Lima Norte',
  'DIVRISSP Lima Oeste',
  'DIVRISSP Lima Sur',
  'Hospital Nacional Luis N. Sáenz',
  'Hospital Geriátrico San José',
  'Hospital Augusto B. Leguía');
