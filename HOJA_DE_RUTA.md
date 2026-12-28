# Hoja de ruta — estado al 2026-12-24

Punto de partida para retomar desde cualquier estación. `PENDIENTES.md` es la
bitácora histórica (más de 7.000 líneas); esto es lo que sigue vigente.

> **PRODUCCIÓN AL DÍA HASTA `00c1054` (subido el 28/12/2026, `parche_cc4de1a.zip`,
> 13 archivos, con `set_a97_lab_pendiente_servidor.sql` corrido después: config con PENDIENTE y 0 fechas en la columna 3; pusheado).** El siguiente parche se arma desde ahí:
> `git archive -o despliegue/parche_<commit>.zip HEAD $(git diff --name-only --diff-filter=d 00c1054 HEAD -- app public sql config)`
>
> **SUBIDO EL 28/12: `parche_cc4de1a.zip` (13 archivos desde 9e08fb3, incluye 1bd2b28). Dengue primero en Nueva ficha (`Enfermedad::DESTACADAS`, grupo «Coyuntura actual»; vaciarla al pasar la coyuntura) y «Pendiente» en las pruebas de laboratorio de la A97.** Pedido de una IPRESS
> en la reunión (como NotiWeb: prueba solicitada sin resultado). Columna PENDIENTE entre No realizado y
> Positivo (No realizado sigue por defecto, opción A del usuario; sin las pruebas rápidas, que no están en el
> papel). Pendiente apaga la fecha de resultado y habilita «Otros: especificar»; sale en la base de
> laboratorio y en el aviso de probables (Panel y Seguimiento). **SQL justo DESPUÉS de subir los archivos:**
> `set_a97_lab_pendiente_servidor.sql` (mueve las fechas guardadas de la clave 3 a la 4 y cambia la
> definición; repetible; probado en MySQL local y MariaDB 11.8).
>
> **SUBIDO EL 28/12 (en parche_cc4de1a.zip): `1bd2b28`, aviso en EDAs e IRAs (26/12, 1 archivo: `app/Views/eda-ira/index.php`, sin SQL).**
> Desde la SE 51 el formulario es uno por semana y al guardar **reemplaza** lo anterior (no suma). Algunas
> IPRESS, al llegar un caso nuevo, escribían solo ese caso y se perdían los ya guardados (p. ej. guardó 1 el
> 20/12, llegaron 2 el 21/12 → debe escribir 3, no 2). Ahora, con la semana ya reportada, sale un aviso
> arriba y una nota junto a «Guardar la semana». Armar el ZIP desde la base de abajo (incluirá este commit).
>
> **Ficha devuelta con errores (26/12).** La posta de Huacho no lograba registrar una ficha de dengue:
> el servidor la rechazaba por un campo y el formulario volvía arriba sin aviso (lo vimos en su video).
> Ahora `ficha.js` muestra un aviso arriba («La ficha todavía no se guardó…»), salta al primer campo con
> error y marca en rojo su sección en «Avance de la ficha». Probado en local con Edge sin interfaz.
>
> **Antes, `f197860`.**
>
> **Estadística de dengue para IPRESS y jefes de red (24/12).** Pedido de IPRESS para su control interno.
> El REGISTRADOR la ve solo de su IPRESS y el JEFE_RED solo de su red (filtro fijo,
> `EstadisticaDengueController::alcance()`), con las 4 pantallas y sus Excel (los nominales quedan
> registrados). El reporte diario del registrador suma a los pacientes que su IPRESS hospitalizó en
> fichas de otra (bitácora HOSPITALIZACION de un usuario suyo), marcados «Referido a su IPRESS», sin
> enlace a la ficha (no tiene permiso de verla). El jefe de red no ve referidos de otras redes.
>
> **Antes, `e075de6`.**
>
> **Hospitalización en fichas de dengue en validación (24/12).** Muchas IPRESS envían la ficha a
> validación creyendo que hace falta para los reportes (no hace falta) y en validación nadie podía
> anotar la hospitalización ni el alta. Ahora el formulario de hospitalización acepta fichas ABIERTA o
> VALIDACION (`puedeRegistrarHospitalizacion`). La edición completa sigue bloqueada en validación.
> `consulta_a97_en_validacion_servidor.sql` (solo lee) dio en producción 58 fichas A97 en validación
> de 18 IPRESS (Moyobamba 16). `reabrir_a97_en_validacion_servidor.sql` las devuelve a Abierta con
> bitácora: **corrido en producción el 24/12** (decisión del usuario; las 58 quedaron en Abierta). Mensaje para la
> capacitación del 24/12: no enviar fichas de dengue a validación mientras el caso siga en curso.
>
> **Antes, `0f18169`.**
>
> **SUBIDO EL 24/12: `parche_d9bfdc7.zip` (7 archivos, sin SQL), «Confirmados recientes» de dengue.** Último pedido de la jefa. Pantalla
> /estadistica-dengue/confirmados (ADMIN y ESTADISTICA; botón en Estadística de dengue) y su Excel (registrado
> en descarga_nominal como `dengue-confirmados`): fichas A97 hoy confirmadas con fecha de confirmación = último
> «De X a CONFIRMADO» de caso_bitacora o, si nunca cambió, la de registro. ZIP desde `a815859`.
>
> **SUBIDO EL 24/12: `parche_d2b473c.zip` (11 archivos, sin SQL), aviso de probables de dengue hace más de 14 días y autóctono/importado en la sábana.** Pedido de la jefa
> («probables sin cerrar desde la SE 48»). Ficha A97 en «Probable» más de 14 días después de la notificación:
> recuadro «Dengue» del Panel de la IPRESS que notificó (hasta 10, con «y N más»; mira el último año) y,
> en Seguimiento, aviso de cabecera, filtro «Probables hace más de 14 días», aviso en la fila y en la línea
> de tiempo. Guías de registrador y estadística actualizadas. ZIP con el comando de arriba (base 169f171).
> Además (mismo parche): columna «Autóctono / importado» en la sábana individual DIRSAPOL y en la base
> nominal de dengue (A97: autóctono / importado nacional / internacional / desconocido; B05: fuente de infección).
>
> **SUBIDO EL 24/12: `parche_6a7ab63.zip` (aa19106 + 6a7ab63), aviso de internados sin alta y sugerencias del lugar.**
> 12 archivos (11 + el SQL). SQL ANTES de subir: `set_a97_lugar_sugerencias_servidor.sql`
> (un UPDATE de `campo_def.config` de `a97_hospital_c_s`; sin él, el campo sigue como texto libre
> sin sugerencias). Trae: aviso y filtro «Internados hace más de 10 días sin alta» en Seguimiento;
> en el Panel del registrador, sus pacientes internados más de 10 días sin alta; sugerencias de
> hospitales PNP (I-4, II y III; no postas ni policlínicos) y lugares ya escritos en «Lugar» de la A97 y en el formulario de hospitalización.
> Pendiente aparte (con visto bueno del usuario): corregir los lugares mal escritos ya registrados.
>
> **SUBIDO EL 23/12: reporte diario de dengue y ficha A97 con la V.03 completa (rige desde el 24/12).**
> **ZIP armado y subido (`parche_4fcb5c7.zip`):** commits desde la producción anterior (`5c0edac`): 60b5857, 5cbc1f6, 46b5bc5, 7ee9b2f, 917c36d y
> a12d800, fc6e852, 5240d5f y f118d4d (más b34d256, 271cf41 y ee100f8, solo docs). Comando:
> `git archive -o despliegue/parche_<commit>.zip HEAD $(git diff --name-only --diff-filter=d 5c0edac HEAD -- app public sql config)`
> (22 archivos, incluye los nuevos `estadistica-dengue/seguimiento.php` y
> `fichas/hospitalizacion.php`). Un solo SQL: `set_a97_v03_servidor.sql`, ANTES de
> subir. Después: push y anotar aquí que producción quedó al día.
> Avisos a las IPRESS al subir: la V.03 rige desde el 24/12; completar
> «¿Recibe tratamiento ambulatorio?» y las fechas de alta; ya no se graba una ficha
> duplicada sin elegir qué hacer; los hospitales que reciben referidos de dengue
> registran la hospitalización en la ficha existente (no crean otra).
> 5240d5f: la sábana individual y la base de laboratorio (Excel) llevan una sola
> columna «Edad» (se quitó «Edad (años)», que la repetía).
>
> Correr `sql/migraciones/set_a97_v03_servidor.sql` (archivo completo) en phpMyAdmin
> ANTES de subir los archivos. Probado dos veces en MariaDB temporal desde el estado
> de producción, con fichas de prueba para cada migración: la ficha queda igual que
> la que deja `cargar_fichas.php` con el manifiesto. Qué trae:
> - Reporte diario para la Comandancia General (pedido de Epidemiología):
>   `/estadistica-dengue/diario`, botón «Reporte diario» en Estadística de dengue,
>   para ADMIN y ESTADISTICA. A una fecha de corte, hospitalizados (sin alta; los
>   referidos siguen), en tratamiento ambulatorio (sin alta de ese tratamiento) y,
>   aparte, fallecidos del año, con nombres. Efectivos y derechohabientes, sin
>   particulares ni descartados; alumno y cadete por separado. Excel y «Imprimir /
>   PDF», las dos registradas en `descarga_nominal` (reporte `dengue-diario`).
> - A97, ítem 50 de la ficha MINSA V.03 (`f_arbovirosis (4).pdf`): fiebre
>   amarilla, dengue y otra vacuna arboviral con dosis y año (hasta el año
>   actual). La fecha de la vacuna del dengue pasa a año (el SQL conserva el año)
>   y se quita «Vacuna aplicada».
> - A97, ítems 62 a 71: lugar, ingreso a UCI y su fecha, fecha de alta (también
>   alimenta el bloque de hospitalización), «Falleció» para todos y si el
>   fallecimiento se relaciona con la arbovirosis. Pedido de la jefa:
>   «¿Recibe tratamiento ambulatorio?» con su fecha de alta.
> - Una sola fecha de alta en A97 (decisión del usuario): la de la ficha
>   (`nucleo_ajustes.fecha_alta_desde`: alta de la hospitalización o del
>   tratamiento ambulatorio), copiada a `caso.fecha_alta`; la de «Observaciones
>   adicionales (PNP)» no se pinta. Las fichas que la tenían la pasan a la ficha.
> - Resto de la V.03: nacionalidad, etnia, pueblo étnico, referencia y dirección
>   detallada (Block, Interior, Km y Sector no tienen campo); EE.SS. más cercano;
>   comorbilidades marcables; ¿acudió a otro EE.SS.?; fecha de evaluación médica,
>   fiebre ≤ 7 días, cefalea leve/moderada/severa, náuseas y vómitos aparte, fecha
>   de inicio del rash, signos de alarma y de gravedad de la V.03, Glasgow con
>   límites y puntuación final; pruebas de laboratorio de la V.03 y serotipo; Zika
>   (A92.5) como Probable/Confirmado/Descartado (Zika en gestantes, RN expuesto y
>   síndrome congénito siguen Sospechoso/Confirmado/Descartado); lista de prioridad
>   diagnóstica; investigador con nombre, cargo y celular. El SQL migra los datos
>   registrados (ver sus comentarios).
> - Las fichas registradas antes del 23/12 no tienen la pregunta de ambulatorio:
>   hay que avisar a las IPRESS que la completen.
> - «¿Recibe tratamiento ambulatorio?» obligatoria salvo hospitalizado, fallecido
>   o Descartado (validación en `CasosController`, sin SQL). La fecha de alta
>   ambulatoria no puede caer dentro de la hospitalización: hasta la fecha de
>   hospitalización (terminó al internarlo) o desde el alta del hospital. Sin alta
>   del hospital, `caso.fecha_alta` queda vacía aunque haya alta ambulatoria.
> - Reporte diario: sin respuesta y síntomas en los últimos 30 días, figura como
>   ambulatorio «Sin dato…»; sin alta, «Sin fecha de alta registrada». Tratamiento
>   en casa posterior al hospital solo cuenta desde el alta del hospital; la
>   condición de egreso «Alta» ya no adelanta el alta cuando hay fecha.
> - Seguimiento de pacientes (`/estadistica-dengue/seguimiento`, ADMIN y ESTADISTICA):
>   una fila por persona con buscador (nombre, DNI, CIP, código), situación de hoy
>   (la más grave entre sus fichas) y línea de tiempo con las fechas de la ficha y
>   la bitácora (clasificación, hospitalización de otro EE.SS., caso nuevo pese a
>   duplicado). Marca a quien tiene más de una ficha y, bajo la IPRESS que
>   notificó, dónde estuvo hospitalizado (a12d800).
> - Posible duplicado obligatorio en las fichas MINSA (todas): actualizar la
>   existente, registrar ahí la hospitalización (dengue de otro EE.SS.:
>   `/casos/{id}/hospitalizacion`, permiso de 4 h en la sesión tras teclear el
>   documento) o «Es un caso nuevo» con motivo (bitácora `DUPLICADO_NUEVO`). Los
>   registros PNP siguen solo con aviso. Sin SQL.
>
> **RENIEC sin límite diario por usuario (22/12).** Un establecimiento
> reportó que el DNI no se autocompletaba: los hospitales pasan de 20
> consultas al día y el tope por usuario cortaba la búsqueda con el mismo
> aviso de «no figura… (los menores de edad no aparecen)». `limite_diario_usuario`
> pasó de 20 a 0 (decisión del usuario). Siguen la pausa de 6 h tras un rechazo
> y los 30 días de un DNI no encontrado. Vigilar el consumo del plan en
> apiperu.dev. Pendiente, si se quiere: que el aviso diga el motivo real.
>
> **Antes, `f32d1d9` (22/12, `parche_panel_agrupado_883748b.zip`, sin SQL).**
>
> **Panel agrupado (22/12, pedido del usuario).** En «Enfermedades en
> vigilancia», los registros PNP van en una fila por enfermedad de
> `cie10_vigilancia` (J00, J02.9, J03.9… = IRA; A09.X y A09.X0 = EDA), con sus
> códigos debajo; los que no son de vigilancia (J20.9…), en «Otros
> diagnósticos». En las fichas, dengue (A97.0/1/2) y chikungunya (A92.0/A92.G)
> en una fila (`Tablero::GRUPOS_FICHA`); los graves en rojo y con la etiqueta
> Inmediata. Bajo la curva, el desglose por código. Solo el Panel: los reportes
> no cambian (decisión del usuario). Al subirlo salió E-00006 (`entidad()` no
> definido) por cargar el Panel a mitad de la descompresión; se resolvió solo.
>
> **Descartado (22/12): temperatura opcional en febriles.** Una IPRESS pidió
> no exigirla (la toma otro servicio y no viene en sus datos). Se probó en local
> una casilla «Temperatura no disponible» y se deshizo sin commit ni subida:
> Epidemiología indica que sin temperatura no tiene sentido registrar el febril.
> La temperatura sigue obligatoria (rango 30–45 °C, sin exigir ≥ 38; el reporte
> marca en rojo las ≥ 38). No volver a proponerlo sin el visto de Epidemiología.
>
> **Antes, `883748b` (subido el 21/12/2026, `parche_883748b.zip`, y corrido su SQL).**
>
> **Vacuna contra el dengue en la ficha A97** (pedido de los establecimientos). Sección «Antecedentes de
> vacunación»: vacuna contra el dengue (Sí/No/Desconocido), dosis, fecha de la
> última y vacuna aplicada; la antiamarílica se movió ahí. Nada obligatorio y
> visible con cualquier enfermedad de la ficha. Dato adicional de la PNP: la
> ficha MINSA no lo trae. Opciones según el país: Qdenga (TAK-003), 2 dosis;
> «Otra» para las aplicadas fuera del programa. Sin establecimiento de
> vacunación (decisión del usuario). La base nominal de Estadística de dengue
> trae 4 columnas nuevas.
> SQL corrido: `add_a97_vacuna_dengue_servidor.sql`. En otra PC, correr el mismo
> SQL en la base local.
>
> **Antes, `cdd157f` (subido el 21/12/2026,
> `parche_cdd157f.zip`, y corrido su SQL).**
> Una semana cerrada a
> tiempo y reabierta por un administrador conserva «a tiempo» al volver a
> cerrarla (`NotificacionSemanal::conservaATiempo()`). SQL corrido:
> `reabrir_eda_ira_sin_reportar_servidor.sql`: reabre las SE 48
> a 50 cerradas sin EDAs e IRAs (43 semanas de 33 IPRESS según la lista del
> 21/12) y lista a quiénes avisar. No hay que reabrirlas a mano.
>
> **Antes, `1e65a36` (subido el 21/12/2026,
> `parche_1e65a36.zip`, sin SQL):** SE 48 a 50 sin reportar con el formulario
> semanal. Antes, el mismo día, `7e4c317` (`parche_7e4c317.zip`): EDAs e IRAs
> semanales y Estadística de dengue, con estos SQL, en este orden: `add_estadistica_dengue_servidor.sql` y
> `add_eda_ira_semanal_servidor.sql`.
>
> **Por hacer tras la subida:** crear en Usuarios las cuentas «Estadística
> DIRSAPOL»; avisar a las IPRESS del reporte semanal, primero a las que ya
> cargaron días de la SE 51 (las lista el segundo SQL); avisar a las
> IPRESS de las SE 48 a 50 sin reportar (ya reabiertas con el SQL; deben volver a
> cerrar la semana).
>
> **HECHO Y EN PRODUCCIÓN EL 21/12 (sin SQL): SE 48 a 50 con el formulario semanal**
> para las IPRESS que no reportaron nada en ellas (pedido del usuario).
> - `EdaIraDiario::esSemanalPara()` decide por IPRESS y semana: si no cargó
>   ningún día, formulario semanal; si ya cargó alguno, sigue por día. La SE 48
>   con registros por paciente sigue contando con esos registros.
> - Si la semana está cerrada, el administrador debe reabrirla.
> - `sql/migraciones/consulta_eda_ira_sin_reportar_servidor.sql` (solo lectura)
>   lista las IPRESS y semanas sin reportar, y cuáles hay que reabrir.
>
> **Alojamiento en el servidor del área de Tecnología (reunión del 19/12, datos
> que se les dieron):**
> - Software: PHP 8.1+ (pdo_mysql, mbstring, curl, zip), MySQL 8 o MariaDB
>   10.11, Apache con mod_rewrite y el dominio apuntando a `public/`.
> - HTTPS obligatorio, salida a internet hacia la API de RENIEC y respaldo
>   diario de la base.
> - Disco: la app pesa ~16 MB; la base, ~8 MB (casi todo catálogos), y crece
>   unos 10 KB por caso (~200 MB al año con 20 000 casos). No guarda archivos
>   subidos. Se recomendaron 5 GB (10 GB con holgura), contando respaldos y
>   logs.
>
> **Hecho el 19/12 y EN PRODUCCIÓN (subido el 19/12): EDAs e IRAs de la SE 48
> con el formulario diario, por IPRESS** (pedido del usuario: que las IPRESS
> SIN registros de la SE 48 puedan cargar los conteos de esa semana).
> - Sin SQL. Se subió `despliegue/parche_se48_742f926.zip`: 6 archivos
>   armados sobre `742f926` con solo este cambio, sin dengue, porque
>   `CasosController.php` de HEAD ya llama a `DengueSinCasos`, cuya tabla no
>   existe en producción. Archivos: CasosController, EdaIraController,
>   ConsolidadoPnp, EdaIraDiario, FormatoPnp, `eda-ira/index.php`.
> - `EdaIraDiario::TRANSICION = [2026, 48]`; `VIGENTE_DESDE` sigue en la 49.
>   En la SE 48, `diarioPara()` decide por IPRESS:
>   - si ya cargó días, usa el formulario;
>   - si no tiene registros PNP de EDA/IRA que cuenten (sin anular ni
>     descartar, sin cólera), puede cargarlo;
>   - si tiene esos registros, cuenta con ellos: días deshabilitados y un aviso
>     en `bloqueo()`.
> - Contra el doble conteo:
>   - `ConsolidadoPnp::reemplazadoPorDiario()` deja de contar los registros
>     de la SE 48 solo si esa IPRESS ya tiene días cargados (para eso
>     `FormatoPnp::casos()` ahora trae `c.establecimiento_id`);
>   - `errorEdaIraPorPaciente()` rechaza un registro nuevo de EDA/IRA en la
>     SE 48 si la IPRESS ya cargó días.
> - Una SE 48 cerrada en Notificación semanal hay que reabrirla para cargar.
> - Consulta de solo lectura para phpMyAdmin:
>   `sql/migraciones/consulta_eda_ira_se48_servidor.sql`. Por IPRESS muestra
>   registros, días cargados, cierre y situación («Puede cargar», «REABRIR la
>   semana», «Cuenta con sus registros», «Usa el formulario»).
> - Probado en local (datos PRB temporales, revertidos) y sobre `742f926`.
> - Los textos de ayuda siguen diciendo «desde la SE 49» (es la regla
>   general). Si el Área lo pide, agregar la nota de la SE 48 en
>   `ayuda/registrador.php`; ese archivo ya trae cambios de dengue.
> - Pendiente: correr la consulta, reabrir la SE 48 a las IPRESS que salgan
>   con «REABRIR» y avisarles que pueden cargar.
>
> **HECHO Y EN PRODUCCIÓN EL 21/12: EDAs e IRAs SEMANALES desde la SE 51** (pedido
> del Área; el usuario definió la semana de inicio y las dos reglas de abajo).
> - `EdaIraDiario::SEMANAL_DESDE = [2026, 51]`: se guarda el total de la semana
>   en una sola fila (`eda_ira_dia.semanal = 1`, fecha = domingo de la SE).
>   Las SE 48 a 50 siguen por día.
> - Beneficiarios: titular en actividad, titular en retiro, familiar, alumno y
>   cadete. **Disponibilidad cuenta en actividad. Particular ya no se reporta**
>   (NOTI y el consolidado bajan en esa cantidad).
> - Los días de la SE 51 ya cargados aparecen sumados («Falta guardar la
>   semana»). Los reportes los cuentan desde ya con las dos reglas. Al guardar
>   la semana, esa fila reemplaza a los días.
> - Un formulario por día que quedó abierto antes del cambio no se guarda.
> - Notificación semanal avisa si falta la semana; no impide cerrarla.
> - En otra estación: `php sql/migraciones/add_eda_ira_semanal.php`.
>
> **EN PRODUCCIÓN DESDE EL 21/12:**
> - `8fe09b6` (19/12) — **Estadística de dengue** para Estadística DIRSAPOL:
>   rol nuevo ESTADISTICA (solo `/estadistica-dengue`, su guía y su perfil),
>   pantalla de cifras por fecha de notificación y tipo A97.0/A97.1/A97.2,
>   descartados aparte, casos por IPRESS, cuadro IPRESS × día, tendencia,
>   alerta de febriles con dengue sin ficha, Excel de cifras y base nominal
>   (cada descarga queda en `descarga_nominal`), y el recuadro «Dengue ·
>   reporte del día» con el botón voluntario «sin casos» en el Panel del
>   registrador (`dengue_sin_casos`).
>   - Ajuste del 21/12 (sin SQL, en la misma subida): en nivel I, los
>     domingos y feriados nacionales figuran «sin atención» solos (misma regla
>     de los febriles), sin botón y sin contar como «sin reporte»; igual los
>     días con el aviso «No hubo atención» del registro de febriles; y el plazo
>     llega hasta el siguiente día con atención (el sábado se marca el lunes).
>   - Para mostrarlo en local en otra estación: `git pull`, correr
>     `php sql/migraciones/add_estadistica_dengue.php` y crear un usuario con
>     ese rol.
>
> **Antes, servidor al día hasta `eab61e9` (17/12/2026).** Antes, `06f94e4` (base de
> laboratorio, subida el 17/12 desde la otra estación); después, el parche
> del 17/12 detallado abajo. El siguiente parche se arma desde ahí:
> `git archive -o despliegue/parche_<commit>.zip HEAD $(git diff --name-only --diff-filter=d eab61e9 HEAD -- app public sql config)`
> (`--diff-filter=d` deja fuera los archivos borrados, que `git archive` no
> encuentra; en el servidor quedan sin uso). Si cambia `manifiesto_fichas.json`,
> agregarlo a la lista.
> **Por hacer tras la subida:** revisar en NOTI / Consolidado de la SE 49 los
> «Registros por paciente que no cuentan» y avisar a esas IPRESS; reabrir
> la SE 49 a las que ya la cerraron.
>
> **Hecho el 17/12 DESPUÉS de la subida, en GitHub pero SIN SUBIR al servidor
> (sin SQL, sin manifiesto).** Para subirlo desde otra estación: `git pull` y
> `git archive -o despliegue/parche_<commit>.zip HEAD $(git diff --name-only --diff-filter=d eab61e9 HEAD -- app public sql config)`
> (hoy son 3 archivos: `app/Models/Caso.php`, `app/Controllers/CasosController.php`,
> `app/Views/fichas/index.php`). Descomprimir en la raíz del subdominio.
> - **Listado de Fichas: los registros van en «Sin clasificación»** (pregunta
>   del usuario: los febriles no registran clasificación, ¿inflan algo?). La
>   base les guarda SOSPECHOSO por defecto y quedan «Abiertos»; el Panel, el
>   número del menú y Reportes ya no los contaban, pero el listado de Fichas
>   con «Todas» sí: el contador «Sospechoso» sumaba los 43 registros de
>   prueba (eran 5 fichas) y cada registro llevaba el punto de «Sin
>   clasificación final». Ahora Registro PNP y febriles cuentan en un
>   contador propio «Sin clasificación» (filtra igual que los demás; también
>   el badge de la fila, el orden por clasificación y el Excel del listado) y
>   no llevan punto de pendiente. `Caso::SQL_CLASIFICACION_LISTA`; la
>   columna `caso.clasificacion` no se toca.
>   - Probado con admin y registrador: Sospechoso 5, Sin clasificación 43,
>     filtro, orden y Excel cuadran.
>   - Pendiente de decidir con el área: en la sábana individual el Registro
>     PNP sale con Tipo de Dx «P» por esa misma clasificación por defecto
>     (el formato solo admite P, C o D). Se dejó así.
>     *(Corrección: los registros PNP reales siempre traen Tipo de Dx, que es
>     obligatorio, así que nunca quedan en el SOSPECHOSO por defecto. Ver la
>     propuesta de abajo.)*
>
> **PROPUESTA del 17/12, APLICADA el 18/12 (propuestas 1 y 2 y la exclusión;
> la 3 cambió a solo una leyenda, ver el bloque siguiente). Análisis original:**
> - **Lo que se encontró:** el Registro PNP SÍ tiene clasificación.
>   `reg_tipo_dx` (Probable/Confirmado/Descartado, obligatorio) la llena en
>   `caso.clasificacion` mediante las `reglas_campos` «clasificar» de REG-PNP
>   (`clasificacionDerivada()` en ayudantes.php; se recalcula al crear y al
>   editar). REG-FEB no tiene esas reglas, así que queda en el SOSPECHOSO por
>   defecto. Pero hoy los dos se muestran como «Sin clasificación», porque la
>   condición es `e.modalidad = 'REGISTRO'`, y eso oculta el dato real del PNP en:
>   - `Consolidado.php:64` (dimensión clasificación de Reportes y mapa) y
>     `Tablero.php:268` (badges del Panel), los dos YA en producción (`eab61e9`);
>   - `Caso::SQL_CLASIFICACION_LISTA` (listado de Fichas, `7383d32`, sin subir).
>   Los `PRB-…` locales de REG-PNP no tienen `reg_tipo_dx` porque se insertaron
>   directo en la base. Para probar esto, hay que crear registros con el
>   formulario o ponerles el valor.
> - **Propuesta 1:** «Sin clasificación» solo para los registros cuya
>   enfermedad no tiene reglas «clasificar» (hoy solo REG-FEB). REG-PNP muestra
>   y cuenta su clasificación real junto con las fichas en el listado, el Panel,
>   Reportes y el mapa. Hacerlo con una sola expresión SQL compartida, por
>   ejemplo `CASE WHEN e.modalidad='REGISTRO' AND (e.reglas_campos IS NULL OR
>   e.reglas_campos NOT LIKE '%"clasificar"%') THEN 'SIN_CLASIFICACION' ELSE
>   c.clasificacion END` como constante en Consolidado, reusada por Caso y
>   Tablero. Así cualquier registro futuro con Tipo de Dx se clasifica solo.
>   Solo toca archivos, sin SQL. Revisar el GROUP BY para MariaDB.
> - **Propuesta 2:** el punto rojo de «sin clasificación final» sigue solo
>   para las fichas (`enfermedad_modalidad === 'FICHA'`, como ya está). Un
>   registro Probable es una notificación semanal, no un caso que espere cierre.
> - **Propuesta 3:** poner un texto de ayuda en «Tipo de diagnóstico» del
>   Registro PNP, porque las letras chocan con el HIS:
>   - en el HIS, P = Presuntivo, D = Definitivo y R = Repetitivo;
>   - en el formato PNP, P = Probable, C = Confirmado y **D = Descartado**.
>
>   Riesgo: quien viene del HIS marca «D» pensando en Definitivo y el caso queda
>   Descartado. Texto sugerido: «Epidemiológico: Definitivo del HIS = Confirmado;
>   Presuntivo = Probable». Repetitivo no tiene equivalente (es un control, no
>   un caso nuevo). Validar con el área que Definitivo = Confirmado, porque un
>   Dx clínico definitivo no siempre es un caso confirmado por laboratorio o
>   nexo. Va en el `_nota`/ayuda del campo en el manifiesto, así que habría que
>   subir el manifiesto y recargar las fichas.
> - **Confirmar con el área:** un registro PNP que se pasa a ficha MINSA
>   (`caso.caso_origen_id` en la ficha) hoy contaría dos veces, el registro y la
>   ficha. ¿Se descuenta el registro vinculado y manda la clasificación de la
>   ficha? Si dicen que sí, excluir en Consolidado y Tablero los registros que
>   tengan una ficha no anulada con `caso_origen_id` igual a su id.
> - Con la propuesta 1, la nota de la sábana («P» por defecto) deja de importar
>   para REG-PNP.
>
> **Hecho el 18/12 y EN PRODUCCIÓN (subido el 18/12, `parche_742f926.zip`):
> servidor al día hasta `742f926`; el siguiente parche se arma desde ahí.
> Alumno y cadete por separado en el formulario diario de EDAs e IRAs.** Pedido del Área: saber si es alumno o
> cadete; en NOTI y en el consolidado del Área (columna A/C) sigue como está.
> 1. phpMyAdmin: `sql/migraciones/set_eda_ira_alumno_cadete_servidor.sql`
>    (ALTER del ENUM `eda_ira_conteo.beneficiario` + ALUMNO, CADETE; se puede
>    repetir; la última consulta lista los días con «Alumno o cadete» sin
>    separar, para avisar a esas IPRESS). Probado en MariaDB temporal.
> 2. ZIP desde `e88d8f1`.
> - Pestañas «Alumno» y «Cadete» (17 a 29 años) en vez de «Alumno o cadete».
>   Lo ya guardado como FORMACION no se puede repartir solo: el formulario
>   muestra esa pestaña solo en los días que la tienen, con un aviso para
>   pasarlo a Alumno o Cadete (`EdaIraDiario::BENEFICIARIOS_ANTERIORES`,
>   `beneficiariosDelDia()`).
> - Sábana consolidada: condición ALUMNO / CADETE (como en la individual);
>   FORMACION sigue como «ALUMNO O CADETE». Consolidado del Área: A/C para
>   los tres. NOTI: sin cambios (suma todos los tipos).
> - Probado: guardar alumno y cadete, sábana, consolidado y NOTI de la SE
>   50, día con FORMACION (pestaña y aviso; al pasarlo, desaparece).
>
> **Hecho el 18/12 y EN PRODUCCIÓN (subido el 18/12): servidor al día hasta
> `e88d8f1`.** El usuario corrió el SQL y subió `parche_3fe5fed.zip`; el Panel
> falló en el servidor (E-00003…: MariaDB rechaza con 1055 un GROUP BY por la
> expresión de clasificación, MySQL 8 lo acepta) y se corrigió con
> `parche_e88d8f1.zip` (`Caso.php`, `Tablero.php`: GROUP BY e.modalidad,
> c.clasificacion), probado en una instancia MariaDB temporal. El siguiente
> parche se arma desde `e88d8f1`. Pasos que se siguieron:
> 1. phpMyAdmin: `sql/migraciones/set_reg_tipo_dx_ayuda_servidor.sql` (se
>    puede repetir).
> 2. ZIP desde `eab61e9` (incluye el arreglo del listado de arriba) más
>    `manifiesto_fichas.json` a mano:
>    `git archive -o despliegue/parche_<commit>.zip HEAD manifiesto_fichas.json $(git diff --name-only --diff-filter=d eab61e9 HEAD -- app public sql config)`.
> - **Clasificación de los registros** (`Caso::SQL_CLASIFICACION_LISTA`, una
>   sola expresión para el listado, el Panel y Reportes/mapa): un registro
>   muestra su clasificación si es Probable, Confirmado o Descartado (el
>   Tipo de Dx de REG-PNP); si no (REG-FEB, o un REG-PNP sin Tipo de Dx, en
>   el SOSPECHOSO por defecto), «Sin clasificación». Se eligió por valor y no
>   por buscar «clasificar» en reglas_campos: cubre los registros sin Tipo de
>   Dx y no lee JSON por fila. El punto de «sin clasificación final» sigue
>   solo en fichas (propuesta 2, ya estaba).
> - **Registro pasado a ficha no suma** en el Panel ni en Reportes
>   (`Caso::SQL_SIN_REGISTRO_PASADO_A_FICHA` en `Tablero::base()` y
>   `Consolidado::cruzar()`): cuenta la ficha con su clasificación; si la
>   ficha se anula, el registro vuelve a contar. El listado de Fichas lo
>   sigue mostrando. La grilla de cumplimiento por IPRESS no cambia (mide
>   actividad).
> - **Leyenda bajo «Tipo de diagnóstico»** del Registro PNP: «En el formato
>   PNP: P = Probable · C = Confirmado · D = Descartado.» Sin equivalencias
>   con el HIS (decisión del usuario: no ponerlas hasta que el área las
>   valide). Clave nueva `"ayuda"` del manifiesto → `campo_def.config.ayuda`
>   (cargar_fichas.php), pintada como `span.hint` por `campos/select.php`.
> - Guía del registrador: los registros suman en Panel y Reportes con su
>   Tipo de Dx (el párrafo decía que no sumaban con «Todas», ya no era así).
> - Probado con casos de prueba en una transacción deshecha: Panel y Reportes
>   dan Probable 2 (registro + ficha), Confirmado 1 (el pasado a ficha no
>   suma), Descartado 1, Sin clasificación 2 (febril y REG-PNP sin Tipo de
>   Dx); con la ficha anulada, Confirmado 2. **Efecto esperado en
>   producción:** los registros por paciente (EDA/IRA antes de la SE 49 y
>   demás) pasan de «Sin clasificación» a Probable/Confirmado/Descartado en
>   el Panel y Reportes: los números suben, no es un error.
>
> **Hecho el 17/12 y EN PRODUCCIÓN (subido el 17/12):** el usuario corrió en
> phpMyAdmin `sql/migraciones/set_a97_arbovirus_servidor.sql` y subió
> `despliegue/parche_2026-12-17.zip` (18 archivos, con `manifiesto_fichas.json`,
> que está en la raíz y el comando del ZIP no toma: si un parche cambia el
> manifiesto, agregarlo a mano). `aviso-registros-pnp.php` queda en el
> servidor sin uso.
> - **Sábana individual: «Inicio de síntomas» también en pantalla**
>   (pedido del Área de Epidemiología; en el Excel ya estaba, antes de
>   «Notificación»). Y el diagnóstico de las fichas toma el nombre de la
>   opción cuando la lista del CDC no trae el código exacto: A92.8 sale
>   «Mayaro» y no «Otras fiebres virales…» (`Cie10Vigilancia::tieneCodigo`).
> - **Reportes › Formatos por grupos** (pedido del usuario: que no se
>   confunda entre enfermedades, consolidados y datos generales): «De una
>   enfermedad» (Z21, VIH/SIDA, P96, febriles), «Notificación de la semana»
>   (registro semanal, consolidado EDA/IRA, NOTI) y «Bases de datos» (base de
>   laboratorio; sábanas, solo administrador). Cada grupo con título, una
>   línea de qué contiene y su cantidad. Solo vista y CSS.
> - **Panel y Reportes cuentan todo junto con «Todas las enfermedades»**
>   (pedido del usuario: muchos no leían el aviso «No incluye N atenciones
>   de registros PNP»). Badges combinables bajo el título de Reportes y bajo
>   el encabezado del Panel: **Fichas · Registro PNP · Febriles**, cada uno
>   con su número; por defecto los tres; el último marcado no se puede
>   quitar. En la URL, `?cat=FICHA,REG-PNP` (sin `cat` = los tres).
>   `Caso::CATEGORIAS`, `leerCategorias`, `conteoPorCategoria`;
>   `partials/categorias-conteo.php` reemplaza a `aviso-registros-pnp.php`
>   (borrado).
>   - Registro PNP y febriles no tienen clasificación (la base guarda
>     SOSPECHOSO por defecto): en la columna Clasificación van en
>     **«Sin clasificación»** (`Consolidado::SIN_CLASIFICACION`), también en
>     la tarjeta de clasificación del Panel.
>   - Panel: el total («Notificaciones», o «Fichas» si solo está ese badge),
>     la tabla de enfermedades (registro PNP, una fila por diagnóstico;
>     febriles, una fila), la curva, la clasificación y la oportunidad siguen
>     los badges. En investigación, confirmados, validación e inmediatas
>     siguen siendo solo de fichas.
>   - Título y Excel dicen qué incluye («Fichas y febriles · casos por…»;
>     fila «Incluye» en el Excel). El formulario diario de EDAs e IRAs no
>     entra (cantidades por día, sin paciente); REG-NOV tampoco.
>   - Probado en una copia local con casos de prueba de las tres
>     categorías: totales de los badges = total de la tabla, combinaciones,
>     una enfermedad elegida, gráfico, mapa, Excel, alcance del registrador.
> - **Filtro «Diagnóstico» en Reportes** (pedido del usuario: «dengue en qué
>   regiones, zika en qué regiones», y dengue con o sin signos de alarma).
>   Aparece al elegir una ficha que separa diagnósticos con código CIE-10
>   (A97 y B05). Grupos «Dengue / Chikungunya / Zika (todas las formas)»
>   (`Consolidado::GRUPOS_DIAGNOSTICO`, porque Zika no comparte prefijo) y
>   cada forma suelta. Vale para tabla, gráfico, pirámide, **mapa** y Excel;
>   el título lleva el diagnóstico y el Excel una fila «Diagnóstico». En la
>   URL `?dx=DENGUE`, `dx=A97.1`, `dx=A93.0`, `dx=FICHA:A97`; un valor que no
>   sea de la ficha elegida se ignora. `Consolidado::opcionesDiagnostico`.
> - **Códigos de arbovirosis del Área de Epidemiología PNP** (imagen de la
>   Brig. del área, 17/12; el usuario eligió «los de la imagen»): en la ficha
>   A97, Chikungunya grave A92.5 → **A92.G** y Zika U06.9 → **A92.5**; opciones
>   nuevas Zika en gestantes (U06.G), recién nacido expuesto a Zika (U06.E),
>   síndrome congénito asociado a Zika (P35.4), Mayaro (A92.8) y Oropouche
>   (A93.0). Las de Zika muestran «Clasificación (Zika)»; Mayaro y Oropouche,
>   la de dengue/chikungunya. Los casos ya registrados pasan al valor nuevo
>   (misma enfermedad). `campo_def.valor_activador` pasa a varchar(500). En
>   `cie10_vigilancia`, A92.5 = Zika (semanal) y A92.G = chikungunya grave
>   (inmediata), también en la siembra `add_registro_pnp.php`. El Panel toma
>   los nombres solo de catálogos en uso (había uno viejo de A97 sin uso).
>   Migración local: `set_a97_arbovirus.php`.
>   - **Pendiente de confirmar con el área:** tipo de notificación de Mayaro,
>     Oropouche, U06.E y P35.4 (no están en la lista del CDC del sistema; hoy
>     toman el de la ficha A97, inmediata).
>
> En el mismo parche: **el formulario diario de EDAs e IRAs empieza en la
> SE 49** (06–12/12; antes SE 50), pedido del usuario el 16/12 para que las
> IPRESS carguen los conteos de esa semana. Solo cambia
> `EdaIraDiario::VIGENTE_DESDE`, sin SQL. Sus registros por paciente de
> EDA/IRA de la SE 49 dejan de contar (NOTI y consolidado los listan para
> pasarlos); si una IPRESS ya cerró la SE 49, el administrador la reabre.
>
> Fase 1 (`6e0671e`):
> - **Celular opcional en todas las fichas** (16 lo ocultaban). En O95 y P96 se
>   llama «Teléfono de contacto (familiar o responsable)»
>   (`nucleo_ajustes.etiquetas.celular`).
> - **Servicio y N.° de cama** (`caso.hosp_servicio_id`/`hosp_servicio_otro`/
>   `hosp_cama`) bajo la pregunta de hospitalización de 15 fichas MINSA y del
>   Registro PNP (Situación = Hospitalizado; ahí también **Fecha de ingreso**,
>   `caso.hosp_fecha_ingreso`). Declarado en `nucleo_ajustes.hospitalizacion`;
>   `partials/hospitalizacion-servicio.php` y ficha.js lo ubican.
> - **Catálogos › Establecimientos › Servicios de hospitalización**
>   (tabla `servicio_hospitalario`, se desactiva en vez de borrarse).
> - **A80:** sus campos propios Servicio y N.° cama pasan a las columnas comunes.
>
> Fase 2 (17/12):
> - **Condición de egreso** común (`caso.hosp_condicion_egreso`: alta,
>   referido/transferido, retiro voluntario) en el bloque de hospitalización
>   de las fichas que no traen la suya. Las que sí la traen (A33, A36, A44,
>   A95, B01, B26, B57, Y59.0) y sus fechas de ingreso/egreso se declaran en
>   `nucleo_ajustes.hospitalizacion.*_desde`; la sábana las lee de ahí.
> - **Entrega del resultado de laboratorio** (`caso.resultado_entrega`,
>   `resultado_entrega_fecha`) en «Observaciones adicionales (PNP)».
> - **Muestras en el Registro PNP** (caso_muestra: tipo, prueba, toma,
>   resultado, fecha, observaciones). Catálogos de muestra nuevos: raspado de
>   lesión, LCR, esputo, serología IgM e IgG.
> - **«¿Hospitalizado?» en B55 y Y59.0** (el PDF no lo trae). En Y59.0 los
>   datos de su sección «Hospitalización» pasan a depender de él.
> - **«Otra enfermedad (cualquier CIE-10)»** siempre visible en la ventana
>   «Cambiar enfermedad»: abre el Registro PNP, que ya aceptaba cualquier
>   CIE-10 sin ficha MINSA.
> - **Reportes › Formatos › Base de laboratorio** (`BaseLaboratorio`,
>   `/reportes/base-laboratorio`): una fila por muestra (del dengue, las
>   pruebas marcadas del panel), con descartados, Excel de 41 columnas. ADMIN
>   ve todo; REGISTRADOR, su establecimiento. Sin Y07, V99, O95 ni P96.
> - Fichas revisadas tocadas (fases 1 y 2): A36, A80, A95, B01, B05, B26,
>   O95, P35.0 (en la fase 2 solo metadatos de `nucleo_ajustes` y, en las que
>   no traen condición de egreso propia, el selector nuevo).

> **Antes, servidor al día hasta `04012f2` (15/12/2026, noche).** El usuario subió
> `despliegue/parche_04012f2.zip` (10 archivos desde `fe95f3c`, sin SQL):
> vista **Mapa** en Reportes › Consolidado (departamentos coloreados por
> casos según la ubicación de la IPRESS que notifica, detalle por IPRESS al
> pasar el cursor, tabla y Excel; dimensión «Departamento de la IPRESS» en
> Filas; dibujo en `public/img/mapa_peru.svg`). El siguiente parche se arma
> desde ahí:
> `git archive -o despliegue/parche_<commit>.zip HEAD $(git diff --name-only 04012f2 HEAD -- app public sql config)`.
>
> **Antes, servidor al día hasta `fe95f3c` (15/12/2026, noche).** El usuario corrió
> en phpMyAdmin el ALTER de `noti_ira_ampliada` y subió
> `despliegue/parche_fe95f3c.zip` (21 archivos desde `17ebfb6`). Pendiente:
> marcar Chaclacayo en Catálogos › Establecimientos (si no se hizo).
>
> **Antes, servidor al día hasta `17ebfb6` (15/12/2026).** El usuario corrió en
> phpMyAdmin los 4 SQL de abajo y subió `despliegue/parche_2026-12-15.zip`
> (54 archivos desde `53e7987`, armado del árbol de trabajo). **Todo lo
> anotado abajo hasta el 15/12 está en producción** (nada hecho en local
> queda sin subir). Un backup de
> producción posterior a los SQL (`backups/produccion_2026-12-15_1407.sql`)
> se cotejó con la base local: misma estructura (columnas, índices, claves
> foráneas), 23 agrupaciones con los 82 establecimientos, tablas de EDAs e
> IRAs creadas. Con una copia de ese backup se probó el registro (editar y
> crear A97, REG-PNP, REG-FEB, REG-NOV y las 23 fichas MINSA sin uso; el
> formulario diario como registrador; cierre de SE; 48 rutas sin errores;
> NOTI, consolidado y sábana en Excel): sin problemas. Después se borraron
> la copia y el backup (datos personales).
>
> **Subido el 15/12 (`parche_2026-12-15`):** formulario diario de EDAs e
> IRAs desde la SE 50, macrorregiones/redes, personal en formación como
> alumno o cadete, edad en semanas y obligatoria en fichas MINSA, columnas
> sin migración. **Aviso a las IPRESS (mensaje redactado el 15/12, lo envía
> el usuario):** 18 establecimientos tenían
> 132 casos de EDA/IRA/neumonía de la SE 50 (13–15/12) registrados por
> paciente, que ya no cuentan en NOTI ni en el consolidado: deben cargarlos
> en el formulario diario antes de cerrar la SE 50 (decisión del usuario:
> mantener la SE 50 como inicio).
>
> **Subido el 15/12 noche (`parche_fe95f3c`, con 1 SQL):** el ALTER de
> `sql/migraciones/add_establecimiento_noti_ira_ampliada_servidor.sql`
> (directo: el hosting no deja usar PREPARE sobre information_schema).
> - **IRAS de 5 años a más por grupo de edad, por establecimiento (15/12):**
>   algunas IPRESS (Chaclacayo) tienen en NOTI IRAS en 05-09, 10-19, 20-59 y
>   60 a más, y SOB/ASMA de 05 a más; otras (Carabayllo), solo menores de 5.
>   No hay norma pública que diga de qué depende (la DS 061 define IRA y
>   SOB/asma solo en menores de 5; el formato oficial no las trae). El ADMIN
>   marca «En su NOTI tiene IRAS de 5 años a más por grupo de edad» en el
>   establecimiento (`establecimiento.noti_ira_ampliada`): solo cambia su
>   formato NOTI. El formulario diario es igual para todos (decisión del
>   usuario): IRAS de 5 años a más siempre por grupo (05-09, 10-19, 20-59, 60
>   a más) y SOB/asma en «05 años a más»; las casillas que no están en el NOTI
>   de esa IPRESS salen sombreadas. El consolidado del Área y la sábana las
>   suman en «5 años a más». En NOTI sin marca, si hay casos, esas filas
>   aparecen igual con un aviso (nadie deja de ver lo que registró). La
>   IRAS sin grupo de los días 13-15/12 se conserva y solo se muestra si el
>   día la tiene, para pasarla a su grupo.
> - **Edad mínima de titulares y alumnos o cadetes en el formulario diario (15/12):** las pestañas
>   de titular (actividad, retiro, disponibilidad) muestran solo los grupos
>   con mayores de 18 (EDA 18-29, 30-59, >60; IRAs 10-19, 20-59, 60 a más y
>   5 a más); alumno o cadete de 17 a 29 (EDA 12-17 y 18-29; IRAs
>   10-19, 20-59 y 5 a más). El servidor
>   rechaza un menor en esas pestañas. En el detalle del establecimiento (catálogo) se ve si
>   tiene IRAS de 5 años a más en NOTI.
>
> - **Celular opcional del usuario (15/12):** se guarda en `persona.celular`
>   (la columna ya existía). Se pide en «Completar perfil» y en la página
>   nueva «Mi perfil» (`/perfil`, se abre al hacer clic en el nombre, abajo en
>   el menú lateral). Acepta espacios, guiones y +51; guarda 9 dígitos que
>   empiezan con 9. El ADMIN también lo pone al crear o editar un usuario
>   (al crear, vacío no borra el que la persona ya tuviera; al editar, vacío
>   lo quita), lo ve en Usuarios bajo el documento y en el detalle del
>   usuario (enlace para llamar), y lo puede buscar.
>
> **Subido el 10/12 (`parche_53e7987`):**
> - **Diagnósticos no sujetos a vigilancia** (hipertensión y obesidad, §3
>   punto 13): menú «Otros diagnósticos», registro REG-NOV fuera de la
>   vigilancia, lista, resumen, historial y Excel.
> - `f250365`: en Notificación semanal, bajo «Cerrar SE», se dice qué falta
>   para cerrar.
>
> **Antes, el 27/11 (`parche_b568241`):** EDAs e IRAs y formato NOTI (§3,
> punto 12) y la edad obligatoria en los registros PNP (fecha de nacimiento
> canónica; `enfermedad.unidades_edad`).
>
> **Pendiente:**
> - **Parche del 15/12 (desde `53e7987`), SUBIDO el 15/12.** Además de
>   los archivos, en phpMyAdmin y **antes** de subirlos, en este orden (los
>   tres son idempotentes; cada uno termina con su comprobación):
>   1. `sql/migraciones/add_columnas_sin_migracion_servidor.sql` (14 columnas
>      que el código usa; si el servidor se instaló desde el esquema ya las
>      tiene y no cambia nada). Comprobación: 14, 1 y 1.
>   2. `sql/migraciones/set_edad_obligatoria_fichas_servidor.sql` (edad en
>      semanas y obligatoria en las fichas MINSA). Comprobación: solo P96 sin
>      edad.
>   3. `sql/migraciones/set_macrorregiones_red_servidor.sql` (macrorregiones,
>      ver abajo). Comprobaciones: 23 agrupaciones, ningún establecimiento
>      fuera de la lista, y los jefes de red que haya que reasignar a mano
>      (los de "Red Lima", que se divide).
>   4. `sql/migraciones/add_eda_ira_diario_servidor.sql` (tablas del
>      formulario diario de EDAs e IRAs, ver abajo). Comprobación: 2.
>   Los `*_servidor.sql` nuevos se generan con `--sql` desde su migración PHP
>   (no editarlos a mano) y se probaron en una copia de la base local.
>   **15/12, corridos en producción:** 1 y 2 sin problema; el 3 aplicó sus
>   cambios, pero su comprobación 1 falló por el GROUP BY (ya corregido:
>   volver a correrlo completo para ver las comprobaciones); el 4 se corrió
>   en dos pasos (tablas sin claves foráneas y luego los 4 ALTER), que es
>   como quedó su `_servidor.sql`.
>   **El servidor es MariaDB 10.11 (local: MySQL 8.4).** En los próximos SQL
>   de servidor: (a) en un GROUP BY, nombrar toda columna no agregada
>   (MariaDB no deduce la dependencia funcional); (b) no poner CONSTRAINT
>   FOREIGN KEY dentro de un CREATE TABLE: allí falla con «#1044 Acceso
>   denegado ... 'information_schema'»; crear la tabla y agregar las claves
>   con ALTER TABLE aparte.
> - **Macrorregiones / redes (15/12), EN PRODUCCIÓN.** Las 25 redes por
>   departamento pasan a las 23 agrupaciones de DIRSAPOL: MR I a XV, las 5
>   DIVRISSP de Lima y 3 hospitales (Luis N. Sáenz, Geriátrico San José y
>   Augusto B. Leguía), cada uno por su cuenta. Fuente:
>   `docs/fuentes/VIGILANCIA_DE LOS REPORTES.xlsx`; 7 establecimientos que no
>   están ahí se ubicaron por su distrito (comentados en la migración). En
>   pantalla se llama «Macrorregión / red»; las listas van en orden de
>   creación (`RedSalud::ordenadas()`). Los formatos oficiales (NOTI,
>   «Cabecera de red», registro de febriles) conservan su rótulo y muestran
>   la macrorregión. Migración `set_macrorregiones_red.php` (el cruce está
>   ahí).
> - **Formulario diario de EDAs e IRAs (15/12), EN PRODUCCIÓN.**
>   Decisión del usuario con el Área de Epidemiología: desde la **SE 50 de
>   2026** (adelantada a la **SE 49** el 16/12, ver arriba;
>   `EdaIraDiario::VIGENTE_DESDE`) EDA, disentería, IRA, neumonía,
>   SOB y asma ya no se registran por paciente. Cada IPRESS reporta cada día
>   cuántos hubo (menú «EDAs e IRAs», `/eda-ira`, ADMIN y REGISTRADOR).
>   - **Casillas:** las de NOTI («Notificación EDAS» e «IRAS»; el Área
>     respondió «pégate a lo que NOTI», así que la neumonía de 5+ va en 5-9,
>     10-19, 20-59 y 60+, no en los rangos del Excel IRA de MINSA). Se
>     agregan las que pide el consolidado del Área: fila «5 años a más»
>     (IRA, SOB, asma; no va a NOTI) y SOB y asma por separado (NOTI los
>     suma).
>   - **Una pestaña por tipo de beneficiario** (pedido del Área: titulares,
>     familiares, actividad y retiro): titular en actividad, en retiro y en
>     disponibilidad, familiar, alumno o cadete, particular. Sin lugar
>     probable de infección, etnia ni procedencia.
>   - Día en blanco = sin casos. Se corrige hasta que la SE se cierre en
>     Notificación semanal (después, reabrir). Al cerrar, los días sin
>     reportar solo avisan (no bloquean: la SE 50 empezó antes del cambio).
>   - **Reportes:** NOTI (lugar = el del establecimiento), consolidado
>     semanal del Área (situación T con ACT/RET/DISP, F, A/C y P; antes solo
>     T y F) y sábana consolidada (nueva columna «Situación») suman los días.
>     Los registros por paciente de EDA/IRA de la SE 50 en adelante ya no
>     cuentan: NOTI y el consolidado los listan para pasarlos al formulario.
>     Antes de la SE 50, todo sigue igual. El cólera sigue en su ficha A00.
>   - El registro de otras enfermedades rechaza, al crear, diagnósticos de
>     EDA/IRA con fecha desde la SE 50 (editar los existentes sí se puede).
>     «Cambiar enfermedad» muestra un solo acceso «EDAs e IRAs · formulario
>     diario»; «Nueva ficha» ya no abre diarrea aguda.
>   - Tablas `eda_ira_dia` y `eda_ira_conteo`: migración
>     `add_eda_ira_diario.php` (agregada a §1.3), probada en una copia
>     (misma estructura, segunda corrida sin cambios).
>   - **Aviso a las IPRESS:** los casos de EDA/IRA del 13/12 en adelante que
>     ya registraron por paciente hay que pasarlos al formulario diario
>     (mensaje redactado el 15/12).
>   - Probado como ADMIN y REGISTRADOR con el harness sobre una copia del
>     backup de producción; falta verlo usado por un registrador real. El
>     Panel y el Tablero no cuentan los conteos diarios.
> - **Tipo de personal en formación obligatorio (15/12), EN PRODUCCIÓN:** las sábanas
>   escriben CADETE o ALUMNO según el "Tipo" de la ficha, pero el campo era
>   opcional y sin él salía "EN FORMACIÓN". Ahora la ficha no se guarda sin
>   tipo y la importación Excel exige `grado` (Cad. o Al.). Sin SQL. Las
>   fichas ya guardadas sin tipo salen "ALUMNO O CADETE" (antes "EN
>   FORMACIÓN") hasta que se editen y se elija el tipo; en producción se
>   cuentan con
>   `SELECT COUNT(*) FROM persona WHERE condicion='EN_FORMACION' AND grado_id IS NULL`.
> - **Arreglado el 15/12 (dos problemas vistos el 10/12):**
>   - `01_esquema_actual.sql` no se instalaba en una base vacía (el `INSERT`
>     de `establecimiento` no traía `correo`). Se reemplazaron los `INSERT`
>     de `establecimiento` y `red_salud` por un mysqldump local (mismos 82
>     establecimientos, ya con macrorregiones). Probado: se instala, misma
>     estructura que la base local (52 tablas, 630 columnas, 171 índices, 96
>     claves foráneas) y, tras la lista de §1.3, los tres verificadores en
>     verde. **Sus datos de fichas siguen atrasados** (sin REG-NOV ni edad en
>     semanas): tras instalar desde él hay que correr §1.3 hasta que se
>     regenere en la estación de referencia (§1.2).
>   - Las 14 columnas que ninguna migración creaba: ahora las crea
>     `add_columnas_sin_migracion.php` (agregada a §1.3).
> - **Estado al cerrar la sesión del 15/12 (estación con Laragon, `c:\laragon\www\AppVigia`):**
>   - **Sin commitear** (falta que el usuario lo autorice): todo lo de arriba,
>     `set_reg_pnp_unidades_edad.php` con SEMANAS y esta hoja de ruta.
>   - **Por decidir:** si `docs/fuentes/VIGILANCIA_DE LOS REPORTES.xlsx` va al
>     repositorio público (solo nombres de unidades, sin datos personales), y
>     si los formatos oficiales (NOTI "Red", "Cabecera de red", febriles)
>     también dicen «Macrorregión / red».
>   - **Base local al día** hasta `c892743` + macrorregiones. Respaldos en
>     `backups/` (`vigia_antes_pull_2026-12-15.sql`,
>     `vigia_antes_macrorregiones_2026-12-15.sql`). Verificadores en verde.
>   - **No probado:** las pantallas con un usuario Jefe de Red real (sí como
>     ADMIN: 20 pantallas sin errores); los SQL del servidor en MariaDB (se
>     escribieron para que funcionen igual; probados en MySQL 8.4).
> - **Sábanas DIRSAPOL, fase 3:** la lista de macrorregiones ya está (arriba).
>   Falta, si se pide, la segunda columna del Área («DEPARTAMENTO»: RED
>   NORTE, HUANCAYO...) y los nombres cortos de sus 144 unidades.

## 0. Al llegar a una estación (lista corta)

Cada vez que se retoma en otra PC o en el servidor, en este orden. El
detalle de cada paso está en §1.

1. **Traer los cambios:** `git pull --ff-only`.
2. **Respaldar la base antes de migrar** (Git Bash; en PowerShell, la misma
   línea con `--result-file=respaldo.sql` en vez de `>`):
   `C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqldump -uroot -h127.0.0.1 --single-transaction --routines vigia > respaldo.sql`
   (guardarlo fuera del proyecto o en `/backups/`, que git ignora).
3. **Revisar que exista `config/config.local.php`** (no viene con el pull:
   git lo ignora a propósito porque el repositorio es público). Si no existe:
   `copy config\config.local.example.php config\config.local.php` y escribir
   el token de apiperu.dev en `'reniec' => ['token' => '...']`. El token se
   ve en el panel de apiperu.dev; **nunca** escribirlo en `config.php`, en un
   commit ni en este archivo. Sin `config.local.php` la app funciona, pero
   sin RENIEC (los nombres se digitan a mano).
4. **Correr la secuencia de §1.3** completa (todas se pueden repetir sin
   daño). Avisos que son normales: el cargador dice "No se borra sin
   --confirmar-perdida" en O95 y P96 (protege datos capturados; no pasar
   esa opción).
5. **Comprobar:** la base debe tener las tablas que dice §1.1 (51 al
   29/10) y la app debe abrir sin errores.

Pendiente de una sola vez, por estación (29/10): paso 3,
`add_reniec_resultado.php` y `login_por_documento.php` (los dos ya están en
§1.3). El nombre de la PC lo da `hostname`.

**Desde el 29/10 se entra con DNI y contraseña, no con el correo.** Cada
usuario entra con el número de documento de su persona (el que se puso al
crearlo en Catálogos > Usuarios); la contraseña no cambia. Las cuentas que
aún no tienen documento (perfil incompleto) entran **una vez** con su correo,
completan el perfil y desde ahí con el DNI. El correo es opcional. Si alguien
olvida la contraseña y no tiene correo (o el envío no está configurado), el
ADMIN le pone una nueva en Catálogos > Usuarios > Editar.

- [x] Estadistica02 (29/10)
- [x] DESKTOP-DV253KA (29/10)
- [ ] Las demás PC
- [ ] Servidor de prueba

Al terminar en una, marcarla aquí y commitear.

**Descargas en Excel con diseño (30/10) — probadas con datos; falta mirarlas
en Excel.** Las 7 descargas (listado de fichas, reporte general, búsqueda
activa VIH, muerte fetal/neonatal, registro individual y VIH, consolidado
PNP, febriles) pasaron de CSV a `.xlsx` con `App\Core\LibroXlsx`
(encabezados agrupados como el Excel oficial de `docs/fuentes`, colores del
sistema, fechas reales, filtros, encabezado fijo, A4 horizontal).
`XlsxEscritor` sigue solo para la plantilla de importación.

Probado el 30/10 en Estadistica02 con los casos de prueba (SE 30–43, SE 40
para las semanales), como ADMIN y como REGISTRADOR: las 7 bajan como .xlsx;
zip y XML válidos, sin combinadas superpuestas ni celdas fuera de orden ni
estilos inexistentes (lo que Excel "repara"); los totales cuadran con la base
(93 casos sin anular; SE 40 = 23 en el registro individual + 2 en el de VIH;
leishmaniasis 8); fechas como fecha, DNI como texto, VIH con iniciales; un
REGISTRADOR recibe solo su establecimiento aunque pida otro en la URL.
Falta: (1) **abrirlas en Excel** y revisar el diseño a ojo (colores, anchos,
impresión); (2) consolidado PNP y febriles con registros PNP reales (la base
de prueba no tiene ninguno; salen bien vacíos).

**Reportes por diagnóstico (30/10).** Filas → "Diagnóstico (CIE-10)" separa
lo que una ficha agrupa: A97 en dengue (A97.0/1/2), chikungunya (A92.0/5) y
zika (U06.9); B05 en sarampión (B05) y rubéola (B06). El código sale de la
opción elegida en la ficha (las que dicen "(CIE-10: …)") o del diagnóstico
propio de los registros PNP; las opciones genéricas ("Otras arbovirosis",
"Otras febriles eruptivas") van en una fila aparte, "(otro, sin código
específico)"; el resto de fichas, una fila por ficha. Sin migración
(`Consolidado::dimensiones()`). Probado con los casos de prueba: A97 = 4 + 2
+ 1, B05 = 4 + 2 + 2 otros; pantalla, gráfico y Excel.

## 1. Base de datos

Servidor: MySQL 8.4.3 de Laragon. La app se conecta según
`config/config.php` (`127.0.0.1:3306`, base `vigia`, `root` sin clave).

**Configuración propia de cada estación (desde el 29/10).** El repositorio es
público: `config/config.php` no lleva tokens ni claves. Lo propio de cada
estación o servidor va en `config/config.local.php` (git lo ignora; plantilla
`config/config.local.example.php`), que se combina por clave sobre
`config.php`. Sin él, RENIEC queda apagado (los datos se digitan a mano).
Cada estación nueva, y las que ya existen después del `git pull` del 29/10:

```
copy config\config.local.example.php config\config.local.php
```

y escribir ahí el token de apiperu.dev (`'reniec' => ['token' => '...']`).
Si el servidor tenía claves propias escritas en `config.php`, pasarlas a su
`config.local.php` antes del pull.

### 1.1 Instalar la base desde cero (estación sin `vigia`)

`sql/01_esquema_actual.sql` trae la estructura de las 51 tablas (las 15 `iaas_*` desde el 26/10 y `error_registro` desde el 27/10) y la
configuración de las 24 fichas (enfermedades, secciones, campos, catálogos,
ubigeo, establecimientos, grados y el catálogo CIE-10 del MINSA), ya cargada
con el manifiesto del 16/10. No
trae casos, personas ni usuarios. Desde la raíz del proyecto:

```
mysql --host=127.0.0.1 -uroot -e "CREATE DATABASE vigia CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql --host=127.0.0.1 -uroot --default-character-set=utf8mb4 vigia -e "source sql/01_esquema_actual.sql"
php scripts/crear_admin.php 12345678 "Apellido paterno" "Apellido materno" "Nombres" [correo]
php verificar_fichas.php
php verificar_claves.php
php verificar_render.php
```

- `mysql` es `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe` (ruta
  completa, o esa carpeta en el PATH). Se usa `source` y no `<` porque
  PowerShell no admite esa redirección; así funciona igual en PowerShell, cmd
  y Git Bash (probado en PowerShell el 15/10).
- **Servidor de la marcha blanca (hosting con cPanel, sin consola PHP):** se
  instala con `despliegue/vigia_servidor.sql` (un solo archivo para
  phpMyAdmin: esquema + A97 sin fiebre amarilla en SQL + admin inicial) y
  `despliegue/config.local.php` (se sube como `config/config.local.php`:
  base, usuario y clave del hosting, `debug` en false y token de RENIEC). La
  carpeta `despliegue/` está en `.gitignore` y solo existe en Estadistica02;
  el SQL lo arma un script a partir de `01_esquema_actual.sql` y
  `02_admin_inicial.sql`. Probado el 30/10 importándolo en una base vacía.
- **Servidor de la marcha blanca:** en vez de `crear_admin.php`, importar
  `sql/02_admin_inicial.sql` después del esquema (`-e "source
  sql/02_admin_inicial.sql"`). Trae el ADMIN inicial (con su DNI y los datos
  de RENIEC) con su contraseña ya cifrada. **No está en git** (DNI, nombre y hash
  de una persona real en un repositorio público): se lleva al servidor a
  mano desde la estación Estadistica02. La contraseña la tiene el usuario;
  cambiarla al entrar (Catálogos > Usuarios > Editar).
- `crear_admin.php` (desde el 29/10) crea el ADMIN con su DNI, que es con lo
  que entra; el correo es opcional. Imprime una contraseña aleatoria una sola
  vez: cambiarla al entrar (Catálogos > Usuarios > Editar). No consulta
  RENIEC: los nombres son los que se escriben (en mayúsculas).
- No hace falta correr las migraciones ni el cargador: el archivo ya los trae
  aplicados (si se corren, no cambian nada). **Excepción desde el 30/10:**
  correr `php sql/migraciones/set_a97_sin_fiebre_amarilla.php` después de
  importar, porque el archivo todavía trae la opción "Fiebre amarilla" en A97
  (sin eso `verificar_fichas.php` marca diferencias en A97). Deja de hacer
  falta cuando se regenere el archivo en la estación de referencia.
- Los tres verificadores deben salir en verde, sin huérfanos.

### 1.2 Mantener `sql/01_esquema_actual.sql` instalable

El 15/10 el archivo dejó de instalarse: se agregó `enfermedad.tablas_hijas` a
mano al `CREATE TABLE`, pero los `INSERT` de `enfermedad` seguían sin esa
columna ("Column count doesn't match value count"). Se regeneró el mismo día.
Para que no vuelva a pasar:

- **Nunca editar a mano** el `CREATE TABLE` ni los `INSERT` del archivo. Todo
  cambio de esquema va como migración en `sql/migraciones/`, se aplica y luego
  **se regenera el archivo completo** en el mismo commit.
- Regenerar cuando cambie el esquema **o** el contenido de las fichas (después
  de `cargar_fichas.php --apply`), porque el archivo transporta ambos.
- Procedimiento (`mysqldump` de la 8.4.3, siempre con `--result-file`):

  ```
  mysqldump --host=127.0.0.1 -uroot --column-statistics=0 --single-transaction --routines --triggers --set-gtid-purged=OFF --default-character-set=utf8mb4 --no-data --result-file=estructura.sql vigia
  mysqldump --host=127.0.0.1 -uroot --column-statistics=0 --single-transaction --set-gtid-purged=OFF --default-character-set=utf8mb4 --no-create-info --skip-triggers --result-file=datos.sql vigia campo_def catalogo catalogo_item cie10 cie10_vigilancia departamento distrito enfermedad establecimiento grado_pnp iaas_antimicrobiano iaas_horas_t iaas_microorganismo provincia red_salud seccion_def
  ```

  Armar el archivo en este orden: la cabecera de comentarios (agregar arriba
  una entrada con la fecha y qué cambió), `estructura.sql` hasta antes de la
  línea `SET TIME_ZONE=@OLD_TIME_ZONE`, los bloques `-- Dumping data` de
  `datos.sql` (sin su prólogo ni su epílogo) y, al final, el resto de
  `estructura.sql`.
- **Probar que se instala antes de commitear:** crear `vigia_limpia`, importar
  el archivo tal cual y comparar contra `vigia` las columnas, índices y claves
  foráneas (`information_schema`) y el contenido de las 16 tablas de
  configuración (desde el 21/10 también `cie10_vigilancia`; desde el 26/10,
  los tres catálogos `iaas_*`). Luego borrar `vigia_limpia`. El 27/10 dio 51
  tablas, 619 columnas, 193 índices y 92 claves foráneas idénticas. El 26/10 dio 601
  columnas, 186 índices y 89 claves foráneas idénticas. El 15/10 dio 403 columnas,
  115 índices y 53 claves foráneas idénticas, 24 enfermedades, 195 secciones,
  1216 campos, 338 catálogos y 1861 ítems.

### 1.3 Sincronizar una estación que ya tiene `vigia` (después de `git pull`)

En este orden:

```
php sql/migraciones/add_tablas_hijas_enfermedad.php
php sql/migraciones/add_tipo_asentamiento_persona.php
php sql/migraciones/add_cie10.php
php sql/migraciones/add_tipo_notif_mensual.php
php sql/migraciones/add_notificacion_semanal.php
php sql/migraciones/cierre_notificacion_semanal.php
php sql/migraciones/add_catalogos_rediseno.php
php sql/migraciones/add_registro_pnp.php
php sql/migraciones/add_modulo_iaas.php
php sql/migraciones/add_registro_errores.php
php sql/migraciones/add_personal_en_formacion.php
php sql/migraciones/add_rol_jefe_red.php
php sql/migraciones/add_reniec_resultado.php
php sql/migraciones/login_por_documento.php
php sql/migraciones/add_febriles_sin_casos.php
php sql/migraciones/add_correo_establecimiento.php
php sql/migraciones/add_febriles_sin_atencion.php
php sql/migraciones/add_tipo_doc_otro_persona.php
php sql/migraciones/add_hora_caso_vacuna.php
php sql/migraciones/add_caso_cuestionario.php
php sql/migraciones/add_columnas_sin_migracion.php
php sql/migraciones/add_registro_sin_vigilancia.php
php sql/migraciones/add_eda_ira_diario.php
php sql/migraciones/add_eda_ira_semanal.php
php sql/migraciones/set_edad_obligatoria_fichas.php
php cargar_fichas.php --apply --confirmo-apply
php sql/migraciones/set_o95_anexo2_campos_condicionados.php
php sql/migraciones/set_o95_ubigeo_formatos.php
php sql/migraciones/set_o95_condiciones_lugar_referencia.php
php sql/migraciones/set_o95_fecha_inicio_desde_fallecimiento.php
php sql/migraciones/set_b26_condiciones.php
php sql/migraciones/set_p350_clasificacion_propia.php
php sql/migraciones/set_clasificacion_propia.php A35 A33 B57 A95 A00 B04X A97 B05 A80 O95
php sql/migraciones/set_fecha_inicio_sintomas_desde.php A35 A37.0 A97 B57 B04X A00 B01 A95 B55 P35.0 A80 B05 A44
php sql/migraciones/set_fecha_notif_en.php A37.0 B01 B26 A35 A33 A80 P35.0
php sql/migraciones/set_o95_categoria_desde_ipress.php
php sql/migraciones/set_z21_observaciones_ambas_ramas.php
php sql/migraciones/copiar_nucleo_ajustes.php P96
php sql/migraciones/set_a97_sin_fiebre_amarilla.php
php sql/migraciones/set_a97_evento_obligatorio.php
php sql/migraciones/set_reg_pnp_agregar_otra.php
php sql/migraciones/set_reg_pnp_unidades_edad.php
php sql/migraciones/set_macrorregiones_red.php
```

- `set_reg_pnp_unidades_edad.php` (27/11; 15/12 con SEMANAS): antes dejaba
  REG-PNP y REG-FEB con ANIOS, MESES, DIAS y, corrida después de
  `set_edad_obligatoria_fichas.php`, les quitaba las semanas. Ahora pone
  ANIOS, MESES, SEMANAS, DIAS y asegura `caso.edad_unidad` con SEMANAS. Solo
  para estaciones locales; en el servidor lo cubre
  `set_edad_obligatoria_fichas_servidor.sql`.

- La migración agrega `enfermedad.tablas_hijas`. Sin ella, el cargador falla al
  escribir esa columna.
- `add_tipo_asentamiento_persona.php` (16/10, antes del cargador): agrega
  `persona.tipo_asentamiento` y `persona.anterior_tipo_asentamiento` (sección
  3, ítem 3) y copia `detalle_domicilio` y `nucleo_ajustes` de A00, A95 y B57.
  Se puede correr más de una vez.
- `add_notificacion_semanal.php` (17/10): crea `notificacion_semanal`, la
  notificación negativa semanal por establecimiento que usa el mapa de
  cumplimiento del Panel. Se puede correr más de una vez.
- `cierre_notificacion_semanal.php` (17/10, después de la anterior): convierte
  `notificacion_semanal` en el cierre semanal obligatorio (con o sin casos):
  cierre tardío con motivo, reapertura por el ADMIN y solicitud de reapertura.
  El plazo se configura en `config.php` (`notificacion_semanal`, por defecto
  lunes 12:00). Se puede correr más de una vez.
- `add_catalogos_rediseno.php` (19/10): `usuario.ultimo_acceso` (se rellena
  con el último login exitoso de `login_intento`), `usuario.motivo_inactivo`,
  `establecimiento.nombre_corto` y `establecimiento.motivo_inactivo`, para los
  catálogos rediseñados. Se puede correr más de una vez.
- `add_modulo_iaas.php` (26/10): las 15 tablas `iaas_*` del módulo IAAS y
  sus catálogos (Anexo 11, antimicrobianos literales y horas t). No toca las
  fichas. Se puede correr más de una vez: los catálogos se cargan solo si
  están vacíos.
- `add_registro_errores.php` (27/10): tabla `error_registro`, el registro
  de errores del servidor y del navegador (`App\Core\RegistroErrores`). El
  id es el código que ve el usuario (E-00042); el ADMIN los revisa en
  Catálogos > Errores (`/sistema/errores`). No guarda lo escrito en los
  formularios, solo los nombres de los campos. Se puede correr más de una vez.
- `set_a97_evento_obligatorio.php` (04/11, después del cargador): vuelve
  obligatorio "Enfermedad / evento a notificar" de A97, en las bases donde el
  cargador deja A97 bloqueada por tener casos. También hay que correrlo tras
  instalar desde `01_esquema_actual.sql`, hasta que se regenere ese archivo.
- `add_rol_jefe_red.php` (04/11, antes del cargador): rol JEFE_RED y
  `usuario.red_id`. El jefe de red ve cifras y cumplimiento de su red, sin
  fichas: sus rutas son una lista cerrada en `Auth::RUTAS_JEFE_RED`.
- `add_personal_en_formacion.php` (04/11, antes del cargador): decisión del
  área, cadetes y alumnos son la condición "Personal en formación", no un
  grado de Efectivo PNP ni titulares de un derechohabiente. Agrega EN_FORMACION
  a `persona.condicion`, pasa a esa condición a quienes ya estaban como efectivo
  con grado Cadete o Alumno (sin situación ni categoría) y desvincula a sus
  derechohabientes. Se puede correr más de una vez.
- `set_a97_sin_fiebre_amarilla.php` (30/10, después del cargador y de
  `set_clasificacion_propia.php`): decisión del usuario, "si tiene su ficha
  propia, esa es la que manda". Quita de A97 la opción "Fiebre amarilla
  (CIE-10: A95)", el campo "Clasificación (Fiebre amarilla)" con su catálogo
  y sus 4 reglas de clasificación; fiebre amarilla se notifica solo en A95.
  Si algún caso de A97 guardó esa opción, no toca nada y lista los códigos
  (hay que pasarlos antes a A95). Se puede correr más de una vez.
- `login_por_documento.php` (29/10): ingreso con DNI y contraseña en vez de
  correo (el correo daba problemas). `usuario.email` pasa a opcional y
  `login_intento.email` se llama `identificador`. Al final dice cuántos
  usuarios activos no tienen documento todavía (entran una vez con su
  correo). Mismo día: el alta de usuarios en Catálogos > Usuarios fallaba
  siempre con MySQL en modo estricto (`usuario.nombre` sin valor); ahora
  toma el nombre de la persona. Un número de documento solo puede tener una
  cuenta (aunque sea de otro tipo), para que el ingreso no sea ambiguo.
  `01_esquema_actual.sql` editado a mano solo en esos dos `CREATE TABLE`
  (sin `INSERT`; instalación probada). Se puede correr más de una vez.
- `add_reniec_resultado.php` (29/10): `reniec_consulta.resultado`
  (ENCONTRADO, NO_ENCONTRADO, RECHAZADA, FALLA). El plan de apiperu.dev
  llegó a 100/100 en octubre porque el token estaba en `config.php`, en el
  repositorio público (se regeneró el token). Desde entonces
  `PersonaService::buscarOCrear()` es la única puerta a RENIEC (se quitó
  `/api/reniec/{dni}`, que no pasaba por el padrón) y no consulta: tras un
  rechazo del proveedor (cuota o token; 6 h para todos), un DNI que RENIEC
  no tenía (30 días) ni más de 20 consultas por usuario y día. Los tres
  valores están en `config.php` (`reniec`). `01_esquema_actual.sql` se editó
  a mano solo en ese `CREATE TABLE` (sin `INSERT`; instalación probada en
  `vigia_limpia`): esta estación no es la de referencia y regenerar desde
  aquí cambiaba los ids de las fichas. La próxima regeneración desde la
  estación de referencia lo deja como siempre. Se puede correr más de una vez.
- `add_registro_pnp.php` (21/10, antes del cargador): registros PNP.
  `enfermedad.modalidad` (FICHA/REGISTRO), `caso.cie10_dx`,
  `caso.caso_origen_id`, la tabla `cie10_vigilancia` (listado de vigilancia
  del Área de Epidemiología PNP, con la ficha MINSA que cubre cada código) y
  las enfermedades REG-PNP (otras enfermedades) y REG-FEB (febriles), cuyas
  secciones carga después `cargar_fichas.php`. También `caso.descanso1_*`,
  `descanso2_*` y `fecha_alta` ("Observaciones adicionales (PNP)", omitida en
  O95, P96, A33, P35.0, Z21, A50 y febriles) y los grupos del consolidado
  semanal de EDA/IRA (`cie10_vigilancia.consolidado`), y los criterios de uso
  de las fichas y registros que se parecen (`enfermedad.criterio`,
  `cie10_vigilancia.par_cie10`/`indicacion`; los de cólera y EDA grave son
  borrador a validar con las definiciones de caso del MINSA). Se puede correr
  más de una vez.
- `add_tipo_notif_mensual.php` (16/10): agrega MENSUAL a
  `enfermedad.tipo_notif` y pasa B24 a mensual si seguía en semanal. Se puede
  correr más de una vez.
- `set_z21_observaciones_ambas_ramas.php` (16/10): crea la sección final
  "Observaciones" de Z21 y mueve ahí `z21_observaciones` (mismo id, no toca
  valores). Se puede correr más de una vez.
- `copiar_nucleo_ajustes.php <fichas>` (16/10): copia del manifiesto el
  `nucleo_ajustes` de esas fichas (P96: `edad_a_la_fecha`). No toca casos.
  Se puede correr más de una vez.
- `add_cie10.php` (16/10): crea la tabla `cie10` y la carga desde
  `sql/datos/cie10_minsa_2025-01-27.csv` (catálogo oficial del MINSA, 13 023
  códigos). Se puede correr más de una vez (vuelve a cargar el CSV).
- `set_o95_anexo2_campos_condicionados.php` (15/10, después del cargador):
  condiciona a Anexo 2 los 10 campos de O95 descritos en la sección 2. Hace
  falta porque, si O95 tiene casos, el cargador la bloquea y no aplica el
  cambio del manifiesto. Actualiza esos `campo_def` (no los recrea) y borra
  los valores de Anexo 2 que hayan quedado grabados en casos que no son de
  Anexo 2. Se puede correr más de una vez.
- `set_o95_ubigeo_formatos.php` (15/10, después del cargador): mismo motivo;
  fija el `config` de los 6 campos de ubigeo de O95 (ver sección 2) y corrige
  en los casos guardados el departamento o la provincia que no correspondan
  al nivel de abajo. Se puede correr más de una vez.
- `set_o95_condiciones_lugar_referencia.php` (15/10, después de la anterior):
  mismo motivo; toma del manifiesto los `depende_de`, el `con_hora` y las
  `reglas_campos` de "Datos del fallecimiento" y "Referencia" (ver sección 2),
  los fija en los `campo_def` existentes y borra en los casos guardados los
  valores que ya no corresponden. Se puede correr más de una vez.
- `set_o95_fecha_inicio_desde_fallecimiento.php` (15/10): mismo motivo; fija
  `nucleo_ajustes.fecha_inicio_sintomas_desde`, vuelve obligatoria la fecha de
  fallecimiento y copia esa fecha a `caso.fecha_inicio_sintomas` en los casos
  guardados. Se puede correr más de una vez.
- `set_b26_condiciones.php` (15/10): mismo motivo para B26; fija sus
  `depende_de`, pasa "¿Tuvo contacto con gestante?" a SELECT (de sus valores
  viejos, `1` → `SI` y `0` se borra) y borra los valores que ya no aplican.
  Se puede correr más de una vez.
- `set_p350_clasificacion_propia.php` (16/10): mismo motivo para P35.0; copia
  del manifiesto `nucleo_omitidos`, `reglas_campos` y `bloques_condicionales`
  y recalcula `caso.clasificacion`. Se puede correr más de una vez.
- `set_clasificacion_propia.php <fichas>` (16/10): lo mismo, genérico, para
  las fichas pasadas a clasificación única (A35, A33, B57, A95, A00, B04X,
  A97, B05, A80 y O95):
  copia `nucleo_omitidos`, `reglas_campos` y la obligatoriedad de sus campos,
  y recalcula `caso.clasificacion`. En las 6 últimas el campo propio vacío
  también da una clasificación, así que un caso viejo con el chip elegido a
  mano y el campo propio vacío pasa a la de "vacío" (los casos son de prueba).
- `set_fecha_inicio_sintomas_desde.php <fichas>` (16/10): mismo motivo para la
  fecha de inicio de síntomas por ficha (sección 3, ítem 2); copia
  `nucleo_ajustes` y `nucleo_omitidos` y recalcula
  `caso.fecha_inicio_sintomas` como al editar y guardar. Se puede correr más
  de una vez.
- `set_fecha_notif_en.php <fichas>` (16/10): mismo motivo para la fecha de
  notificación en la cadena del PDF (sección 3, ítem 2); copia
  `nucleo_ajustes` y pone `caso.fecha_notif` en ese campo de los casos
  guardados. Se puede correr más de una vez.
- El cargador va **sin** `--cie10`: el 15/10 cambió `tablas_hijas` en las 24
  fichas. Si una ficha sale "bloqueada por datos capturados", igual recibe sus
  tablas hijas (el cargador las aplica aparte); el resto de esa ficha queda
  como estaba.
- Comprobar después: `php verificar_fichas.php`, `php verificar_claves.php` y
  `php verificar_render.php` (los tres en verde, sin huérfanos).

## 2. Qué quedó hecho (13–15 de octubre)

- **Auditoría ficha por ficha contra el PDF: completa.** Las 24 fichas están
  cotejadas. Las últimas: A35 (datos del paciente, investigador, ítem III.2),
  A37.0 (X/XI, ítem 53, regla de dosis documentadas en HIS, clasificación
  calculada) y B55 (tiempo de permanencia con unidad, dibujos ORL, rostros,
  silueta según el sexo y el mapa de lesiones en "ver").
- **Reglas de dosis** en A35, A33 y A37.0: la fecha de última dosis solo con
  alguna dosis marcada; dosis secuenciales.
- **Seguridad de datos en el servidor:**
  - Solo se guardan las tablas hijas que la ficha declara (`tablas_hijas`).
  - En muestras, solo las columnas declaradas.
  - Una persona existente ya no pierde los datos que pidió otra ficha (antes
    registrar un caso de A36 borraba el estado civil guardado por B57).
  - Lo que llega forjado para un dato que la ficha no pide se descarta.
- **O95:** el Anexo 2 son secciones condicionadas ("ver" y la validación ya
  respetan el anexo); el distrito de fallecimiento y de referencia se valida
  contra el padrón.
- **O95, datos de Anexo 2 fuera de las secciones de Anexo 2 (cerrado el 15/10,
  segunda vuelta):** 10 campos de "Datos del fallecimiento (Anexo 1)" se
  ocultaban con Anexo 1, pero igual se guardaban: los 7 de la tarjeta de
  identidad (grupo étnico, pueblo étnico, idioma, nivel educativo, estado
  civil, ocupación, tipo de seguro) y los 3 de "Datos ampliados del
  fallecimiento" (categoría del EE.SS., fecha y hora de ingreso, responsable
  de la atención). No hacía falta un POST forjado: bastaba marcar Anexo 2,
  llenar y volver a Anexo 1. Ahora dependen de `o95_tipo_de_ficha = ANEXO_2`
  en el manifiesto ("especificar otro idioma/seguro" caen en cadena).
  - Verificado con Playwright al registrar (Anexo 2 → Anexo 1, POST forjado y
    control positivo con Anexo 2) y al editar (Anexo 2 → Anexo 1 borra los
    datos), por la migración y por el cargador. El HTML de "nueva", "editar" y
    "ver" queda idéntico byte a byte.
  - Los valores grabados antes del arreglo en casos de Anexo 1 los borra la
    misma migración (verificado: borra solo esos campos y solo en casos que no
    son de Anexo 2).
- **O95, departamento y provincia del ubigeo** (fallecimiento y origen de la
  referencia): formatos nuevos `departamento` y `provincia`, y `dentro_de` en
  provincia y distrito (la clave del nivel de arriba). El servidor valida los
  tres contra el padrón y deriva el nivel de arriba del de abajo, así que un
  departamento o una provincia que no corresponden no se guardan; el error
  sale bajo el selector. "Ver" muestra el nombre en vez del id. Verificado con
  Playwright (coherente, dos POST forjados y un id inexistente) y la migración
  con datos sembrados.
- **O95, datos que dependen del lugar del fallecimiento y de la referencia:**
  los bloques se ocultaban solo en el navegador y lo escrito se guardaba igual
  (p. ej. el ubigeo con lugar = Domicilio). Ahora 26 campos declaran
  `depende_de` (lugar, tipo de EE.SS., ¿Referida?) y `reglas_campos`
  "mostrar" exige además Anexo 2 donde corresponde (categoría y fecha y hora
  de ingreso al EE.SS., detalle de la referencia). Con Sanidad PNP el ubigeo
  sigue guardándose (sale de la IPRESS).
  - "Especificar trayecto" no se guardaba nunca (`name=…_trayecto`): ahora
    usa el campo real, como "Especificar lugar"; solo viaja el visible.
  - "Fecha y hora de ingreso al EE.SS." (Anexo 2) bloqueaba el registro sin
    mensaje: el `datetime-local` mandaba fecha y hora a un FECHA. Motor
    nuevo: `con_hora` en FECHA (se guarda `AAAA-MM-DDTHH:MM`, "ver" muestra
    `dd/mm/aaaa HH:MM`); el error ya se ve bajo el campo, y el sustituto de
    la fecha de inicio de síntomas toma solo la fecha.
  - Verificado con Playwright: 6 escenarios al registrar (positivos por la
    interfaz y POST forjados), editar (Anexo 2 → Domicilio y No referida
    borra los datos), "ver" y "editar"; la migración con datos sembrados.
- **O95, fecha de inicio de síntomas:** la ficha no la pinta pero el
  servidor la exigía (la tomaba del primer FECHA lleno; sin ninguno, no se
  registraba y el aviso pedía un campo que no está en pantalla). Ajuste nuevo
  `nucleo_ajustes.fecha_inicio_sintomas_desde`: `caso.fecha_inicio_sintomas`
  sale de la fecha de fallecimiento, ahora obligatoria y con su error en
  pantalla. Lo que llegue en el POST para la genérica se ignora. Desde el
  16/10 acepta también una lista de campos FECHA o SI_NO_FECHA (toma la más
  temprana; un SI_NO_FECHA cuenta solo marcado Sí), se calcula después de
  validar (un campo oculto no cuenta) y el campo ya no tiene que ser
  obligatorio.
- **B26 (Parotiditis), bugs que perdían datos:**
  - El formulario repetía las tarjetas "Lugar probable de infección" y
    "Antecedentes de vacunación": 11 `campo_def` creados el 10/08 nunca se
    sumaron a la lista de claves que pintan los partials de B26, y el input
    genérico vacío (mismo `name`, más abajo) pisaba lo escrito arriba: se
    perdían dirección, ubigeo y localidad del lugar de infección, fecha de
    contacto con gestante, dosis, fecha y EE.SS. de la vacuna SPR y
    observaciones.
  - La fecha de inicio de síntomas salía dos veces; con la de "Cuadro
    clínico" sola no se registraba. Queda solo esa, y en "editar" ya trae la
    guardada (antes salía vacía).
  - Los radios Sí/No mandan `SI` y el servidor solo aceptaba `1` para un
    BOOLEANO: parótidas, hospitalización y vacunación SPR se guardaban "No"
    aunque se marcara Sí. El servidor ahora acepta `SI`.
  - 15 campos declaran `depende_de` (sus bloques se ocultaban solo en el
    navegador) y "¿Tuvo contacto con gestante?" es SELECT Sí/No/Ignorado (el
    BOOLEANO perdía "Ignorado").
  - El input de fecha de B26, que se pinta oculto en todas las fichas, va
    deshabilitado fuera de B26. Recorrido de las 24 fichas: sin `name`
    repetidos que lleguen al servidor (los de O95 son a propósito o de otra
    ficha).
- **"Ver" con `campos_notificacion`:** esos campos se leen en la tarjeta
  "Notificación", como en el formulario (Z21 ya no muestra "Registro" aparte;
  en A80 las fechas de notificación pasan a esa tarjeta).
- **"Ver", contactos por lugar (B26, B01, A37.0):** una línea por lugar
  ("Colegio: IE 123 · sanos 20 · enfermos 3") en vez de "Registrado (n
  ítems)"; aprobado por el usuario el 16/10.
- **"Ver" sin campos que no aplican:** los campos sueltos con `depende_de` o
  con una regla `mostrar` que no se cumple ya no salen con "—" (24 fichas;
  helper `camposOcultosDelCaso()`, mismas reglas que al guardar). Un dato
  guardado se muestra igual. Con todas las de una sección ocultas, la sección
  no se pinta. Comparado antes/después en todos los casos de la base: solo
  desaparecen campos vacíos.
- **B01:** un registro por tipo de muestra. Revisadas las demás candidatas:
  repiten tipo a propósito y no lo llevan.
- **Motor nuevo:** `indicacion` de campo (nota del papel antes del campo),
  `alguno_mayor_que` con casillas, reglas `mostrar` aplicadas hasta un punto
  fijo.

## 3. Pendiente — decisiones del usuario

No tocar sin una respuesta explícita.

1. **Clasificación duplicada — resuelta (16/10).** Ninguna ficha muestra ya
   el chip genérico "Clasificación del caso" junto a su propio campo. En las
   12 que lo tenían (A37.0 el 14/10; P35.0, A35, A33, B57, A95, A00, B04X,
   A97, B05, A80 y O95 el 16/10) el chip se ocultó y `caso.clasificacion` se
   calcula del campo propio con reglas `clasificar`, la misma equivalencia que
   aplicaba ficha.js. El usuario la aprobó ficha por ficha.
   - A35, A33, B57 y A95: el campo propio pasó a obligatorio, porque el chip
     exigía elegir Confirmado o Descartado.
   - Con el campo propio vacío: Sospechoso (P35.0, A37.0, A00, B04X, A97,
     B05), Probable en A80 (caso de PFA notificado) y Por determinar en O95.
   - A80: las 4 polio, "compatible" incluida, van a Confirmado. O95: manda la
     clasificación final; sin ella, la inicial. A97: "Síndrome febril" va a
     Sospechoso.
   - P35.0: "Infección congénita" queda en Sospechoso y el bloque de
     seguimiento de excreción viral depende de la clasificación propia
     (`bloques_condicionales.depende_de` acepta la clave de un SELECT).
2. **Fechas que podrían derivarse del campo propio de cada ficha.**
   - **Fecha de inicio de síntomas — resuelta (16/10).** Las 10 fichas que la
     piden con otro nombre la declaran en
     `nucleo_ajustes.fecha_inicio_sintomas_desde`, sin pedir nada nuevo ni
     volver obligatorio ningún campo: A35, A37.0, A97, B57 y B04X su "Fecha de
     inicio de síntomas"; A00 la de inicio de la diarrea; B01 la de inicio de
     la erupción dérmica; A95 la más temprana de los síntomas marcados Sí; B55
     solo la de la enfermedad mucosa (las fechas de las lesiones cutáneas no
     sirven: el mapa las rellena con la de hoy). P35.0 (congénita) la omite.
     Después, A80 (fecha de la deficiencia motora), B05 (inicio de la
     erupción) y A44 (inicio de la enfermedad): tampoco pintaban la genérica y
     el servidor tomaba la primera fecha llena de la ficha (en A80 y B05, una
     de notificación); sin ninguna, la ficha no se registraba. Se quitó la
     lista fija de CIE-10 del controlador y de la vista (queda solo B26, que
     la pinta en su partial), y "ver" ya no pinta la fila vacía. Ningún reporte usaba esa fecha (la semana
     epidemiológica sale de `fecha_notif`).
   - **Fecha de notificación — resuelta (16/10).** A37.0, B01, B26, A35, A33,
     A80 y P35.0 la pedían dos veces: la del núcleo en la tarjeta
     "Notificación" y su "Fecha de notificación EE.SS. a Red/Microred".
     Ahora declaran `nucleo_ajustes.fecha_notif_en`: la del núcleo
     (`caso.fecha_notif`: SE, edad, duplicados) se pinta en el sitio de la de
     la cadena, con su etiqueta, y el servidor guarda el mismo valor en ese
     campo; "ver" la muestra una sola vez. Las demás no tienen una fecha
     equivalente (A95/B57: conocimiento local; B05: identificación local;
     Y59.0: DIRESA a CDC) y siguen igual; O95 ya usaba la del núcleo. Z21 no
     se tocó: su "Fecha de reporte de la ficha" es otra fecha.
3. **Códigos de zona del PDF — resuelta (16/10).** Dato nuevo del domicilio
   `TIPO_ASENTAMIENTO` (`persona.tipo_asentamiento` y
   `anterior_tipo_asentamiento`): Urbanización, Villa, Cooperativa, Proyecto
   municipal de vivienda, PPJJ/AA.HH., Otro (los códigos del pie de A00).
   - A00: lo suma; su Urbano/Rural se llama "Zona de residencia", como en el
     papel (`nucleo_ajustes.etiquetas.tipo_zona`, nuevo campo ajustable).
   - A95 y B57: su "TIPO DE ZONA" va junto a "NOMBRE DE ZONA" (formato de
     dirección), así que es el tipo de asentamiento, en el domicilio actual y
     en el anterior; ya no preguntan Urbano/Rural (su papel no lo pide).
   - A37.0 y P35.0 no cambian: su papel dice "Tipo de zona: 1 = Urbano;
     2 = Periurbano; 3 = Rural", que es lo que ya tenían.
   - El tipo de vía sigue en texto libre (los códigos de A00 son un atajo del
     papel). "Ver" muestra el tipo de zona y el de asentamiento solo si la
     ficha los pide (la persona es compartida).
4. **Z21 — ya estaba resuelta (13/09; la hoja la arrastraba).** Aborto y
   Mortinato no son fichas propias: son la clasificación calculada de la ficha
   de la gestante (reglas `clasificar`, 4 categorías del registro de búsqueda
   activa de la pág. 15: Gestante con VIH, Aborto, Mortinato, Niño nacido
   expuesto al VIH). Sospechoso no es una opción de Z21 y "Tipo de registro"
   es obligatorio, así que todo caso queda clasificado. El cuadro está en
   Reportes ("Registro de Búsqueda Activa"). Comprobado de nuevo el 16/10.

5. **Abiertas al 21/10** (registros PNP, catálogos y cierre semanal):
   - **Definiciones de caso por enfermedad:** el usuario busca los textos en
     las fuentes del MINSA. Con ellas, validar los criterios de uso que hoy
     son borrador (`enfermedad.criterio` de A00 "sospecha de cólera o diarrea
     con deshidratación grave" y las indicaciones de diarrea aguda y
     disentería en `cie10_vigilancia`), en `add_registro_pnp.php`.
   - **Roles nuevos** ("Responsable de red", "Consulta"): el usuario lo
     consulta con el área. Hoy solo ADMIN y REGISTRADOR.
   - **Fecha de inicio del cierre semanal:** "Cumplimiento < 60 %" marca a
     las 82 IPRESS porque cuenta las semanas anteriores al cierre. Propuesto:
     una fecha en `config.php` desde la que se evalúa. Sin respuesta.
   - **Opcional:** conservar los datos de la persona al cambiar de ficha en
     Nueva ficha.
   - Resueltas el 21/10 con el área: descanso médico y fecha de alta
     (tarjeta "Observaciones adicionales (PNP)"), consolidado de EDA/IRA
     contado caso por caso, código RENIPRESS, "Difusión" = fecha de
     notificación y tipo de Dx P = probable.

6. **Vigilancia de IAAS (abierta 26/10):** anexos nuevos que manejará el
   área, en `docs/fuentes/IAAS anexos 4-11 (CDC-MINSA).pdf` (págs. 36-48 de
   la NTS N° 163-MINSA/2020/CDC; la norma completa la consiguió el usuario
   el 26/10). Es un módulo propio, no una ficha más: los indicadores
   necesitan denominadores que hoy no existen.
   - **Implementado (26/10):** grupo "IAAS" en el menú (Ronda diaria, Casos
     IAAS, Exposición laboral, Indicadores) y Catálogos > Parámetros IAAS.
     Migración `add_modulo_iaas.php`; código en `IaasNorma` (reglas de la
     norma), `IaasRonda`, `IaasCaso`, `IaasIndicadores` y los controladores
     `Iaas*Controller`. Probado en navegador (escritorio, celular y tema
     oscuro); los datos de prueba se borraron.
     - Cada IPRESS responde primero qué servicios tiene (Anexo 2). "Sin
       hospitalización" deja solo Exposición laboral e Indicadores.
     - Ronda: hoy por defecto, marca por dispositivo en un toque, "Confirmar
       sala" y aviso de días sin marcar con "Completar como sigue igual".
       "Inicia IAAS" crea la ficha por completar; sus días se marcan × hasta
       el fin del tratamiento y no suman. La vista del mes es la grilla del
       Anexo 4 (editable por celda, imprimible en horizontal) y, en
       gineco-obstetricia y cirugía, la planilla de los Anexos 6 y 7.
     - La ficha del Anexo 5 tiene tablas propias (`iaas_caso`, cultivos y
       antibiograma), no usa el motor de fichas: así no se mezcla con Fichas,
       la notificación semanal ni los reportes por SE. Se puede guardar
       incompleta; queda "completa" sola cuando tiene lo que pide la norma.
     - Cierre del mes por sala desde el día 1 del mes siguiente; un mes
       cerrado no deja editar la ronda. Solo el ADMIN lo reabre, con motivo.
   - **Supuestos a confirmar con el área** (decididos al implementar):
     - El día de la instalación cuenta como día de exposición; el del retiro,
       no. El egreso retira los dispositivos que seguían instalados.
     - Un paciente está en una sola sala a la vez: para pasarlo a otra se
       registra el egreso (transferido) y se lo agrega en la nueva.
     - La exposición laboral no guarda el nombre del trabajador (el papel
       tampoco lo pide), solo DNI/HC/autogenerado, edad y sexo.
   - **Resuelto con la NTS 163 (26/10):**
     - Las páginas que faltaban son los instructivos de los Anexos 4, 5, 6-7
       y 8. Los Anexos 1 a 3 son el ciclo de la vigilancia, la lista de
       eventos obligatorios por UPSS y los criterios de caso.
     - CVP, NPT y hemodiálisis: el "Factor de riesgo" del Anexo 4 es abierto
       (VM, CVC y CUP son ejemplos), así que sirve para los 6 dispositivos.
       El Anexo 2 fija qué UPSS vigila cada uno: CVP solo en UCI neonatal y
       neonatología; hemodiálisis solo en UCI adultos; CUP también en
       Medicina y Cirugía.
     - Las ISQ y las endometritis se cuentan en el mes del procedimiento, no
       en el de la infección (Anexo 3), y el "Total de días" del Anexo 4
       excluye los días con la IAAS en tratamiento (marca x).
     - Opciones del Anexo 8 (profesión, condición, servicio, profundidad,
       fluido, EPP, procedimiento) y del Anexo 5 (tipo de cultivo 1-4 + otro,
       hasta 2 microorganismos, clase de herida L/LC/C/I, ASA 1-5, índice de
       riesgo de ISQ de 0 a 3) en sus instructivos.
     - Las erratas del antibiograma y del Anexo 11 están en la norma
       original, no en la copia. La norma además se cita mal a sí misma: los
       indicadores están en el Anexo 10, no en el 9 (5.1.3).
     - Ámbito: obligatoria para las IPRESS de Sanidad PNP. La exposición
       laboral (Anexo 8) aplica a "todos los servicios", también sin
       hospitalización.
   - Flujo propuesto. Numeradores: ficha de IAAS (Anexo 5), una por
     infección, y registro de exposición laboral a sangre (Anexo 8), uno por
     evento. Denominadores: seguimiento de pacientes con dispositivo (Anexo 4,
     días-dispositivo), partos y cirugías por día (Anexos 6 y 7) y personal de
     salud por año (Anexo 9). Indicadores calculados (Anexo 10) y catálogo de
     microorganismos (Anexo 11) para la ficha.
   - Propuesto: en los Anexos 6 y 7 solo se ingresan partos y cirugías; las
     endometritis e ISQ se cuentan desde las fichas (como el consolidado
     EDA/IRA), para que no se contradigan.
   - **Decidido por el usuario (26/10):**
     - VIGÍA no reemplaza al aplicativo del CDC ni a otros sistemas: se
       registra en VIGÍA y de aquí sale el reporte para transcribir al CDC u
       otros sistemas.
     - Por ahora lo usan todas las IPRESS; se restringirá después. Para
       restringir sirve `establecimiento.categoria` (RENIPRESS): puestos,
       postas y policlínicos (I-1 a I-3) no tienen hospitalización, pero sí
       les aplica el Anexo 8.
     - Antibiograma: se carga tal como está en la norma (Cefepime dos veces,
       "Sulfaperazona/Sulfametoxazol").
     - Alcance: solo los anexos de la norma; no se intenta calzar con el
       aplicativo del CDC por ahora.
     - Anexo 4 con **marca diaria** por paciente y dispositivo, como el
       papel: da los días que excluyen la IAAS en tratamiento (x), los días
       por peso al nacer en neonatos y la continuidad entre meses (*).
   - **Aprobado por el usuario (26/10):**
     - "Horas t": tabla editable por tipo de cirugía, cargada con los
       valores de referencia NNIS/NHSN (cesárea 1 h; colecistectomía y
       hernioplastía 2 h; prótesis de cadera 3 h). Si el área los cambia,
       se ajustan antes del lanzamiento. Se guarda la duración en
       minutos y el índice se calcula al mostrarlo, así que cambiar t
       recalcula todo. Cuando haya un año de datos, VIGÍA puede proponer el
       P75 local. Ojo: el Anexo 7 no cuenta cirugías por índice de riesgo,
       así que las tasas no se pueden estratificar; el índice solo describe
       los casos.
     - Neonatos: capturar "Peso al nacer (g)" (el papel dice "Peso
       (neonato)", pero 5.1.2.1 manda usar el del nacimiento) en el Anexo 4 y
       en la ficha, y estratificar en 5 categorías solo en los reportes de
       UCI neonatal y neonatología.
   - Por decidir con el área:
     - **Consulta posterior — antibiograma:** ¿"Sulfaperazona/Sulfametoxazol"
       es Trimetoprim/Sulfametoxazol (o Cefoperazona/Sulbactam)? ¿Se quita
       el segundo Cefepime? Hoy se carga literalmente como en la norma; el
       cambio, si lo hay, es agregar o modificar un ítem del catálogo.
     - **Consulta posterior — personal de salud (Anexo 9):** la norma pide
       un total por año sin decir con qué corte, pero el personal cambia
       durante el año (ingresos de SERUMS, rotación de internos y
       residentes). ¿Se cuenta al inicio del año, un promedio, el máximo, o
       se actualiza en cada ingreso? ¿En qué condición va el SERUMS (no está
       entre las 6 del Anexo 9: ¿contratado u otro?)? Hoy hay un registro
       por año, editable, y el indicador 9 de todos los meses usa el último
       valor guardado. Si el área pide corte por mes, el cambio es pasar
       `iaas_personal` a año-mes y que cada mes tome el suyo.
     - Fuera del alcance por ahora, salvo que el área lo pida: notificación
       de brotes y de cepas resistentes en 24 h (VI y VII), estudio de
       prevalencia anual (5.1.5) y supervisión (IX).

7. **Próximo paso — solicitud de acceso desde el aplicativo (27/10).** Que
   las IPRESS pidan su usuario con un formulario en vez de correo o mensaje,
   y que el ADMIN apruebe o rechace. Se implementa **después** de la subida
   al servidor de prueba (28/10): el piloto arranca con el proceso actual.
   - Flujo: enlace "Solicitar acceso" en el login → formulario (DNI con
     RENIEC que completa los nombres, correo, teléfono, IPRESS de la lista,
     cargo, grado/CIP) → el solicitante confirma su correo con un enlace →
     la solicitud llega a Catálogos > Usuarios > Solicitudes (insignia en el
     menú) → Aprobar: crea el usuario (persona compartida, sin pisar datos)
     y le envía un enlace para crear su contraseña (`PasswordResetToken`,
     el mismo de "Olvidé mi contraseña") / Rechazar: con motivo, se le avisa.
   - Seguridad: solo se pide REGISTRADOR de una IPRESS (nunca ADMIN);
     **solo correos de dominios institucionales** (lista editable por el
     ADMIN; los administra otra entidad del Estado, que ya verificó a la
     persona); límite por IP, campo trampa y CSRF; respuesta siempre igual
     (no revela si el correo ya tiene cuenta); al aprobar se avisa si la
     persona ya existe y cuántos registradores activos tiene la IPRESS;
     solicitudes vencen a los 30 días y las rechazadas/vencidas se borran
     tras un plazo; queda quién aprobó o rechazó y cuándo. Mejora sobre hoy:
     el ADMIN ya no conoce ni envía contraseñas.
   - Envío de correo: una cuenta **Gmail nueva de Epidemiología** por SMTP
     (contraseña de aplicación, verificación en dos pasos; solo en
     `config.php` del servidor). `MailService` usa hoy `mail()` de PHP y hay
     que pasarlo a SMTP con TLS (sirve también para "Olvidé mi contraseña" y
     los avisos de la notificación semanal). Remitente con nombre claro
     ("VIGÍA SPNP · Epidemiología DIRSAPOL") y avisar a las IPRESS de
     antemano, para que no parezca phishing. A futuro: pedir a la entidad
     que administra los correos una cuenta institucional de envío (solo
     cambia la configuración).
   - No recomendado: que el Gmail *reciba* solicitudes por correo y el
     sistema las lea (el remitente se falsifica y es frágil).
   - **Falta del usuario antes de implementar:** (1) los dominios exactos de
     los correos institucionales; (2) prueba de envío desde la cuenta Gmail
     nueva a 2-3 correos institucionales (¿llegan a la bandeja o a spam?);
     (3) ¿se pide algún respaldo (memorando del jefe de la IPRESS) o basta
     con los datos y la llamada del ADMIN cuando dude?
8. **"Guardar borrador" en Nueva ficha (05/11).** El botón estaba desactivado y
   sin nada detrás, así que se ocultó (`app/Views/nueva/index.php`) hasta que
   funcione. Se retoma después de la capacitación a las IPRESS, según lo que
   pidan los registradores.
   - Plan: tabla aparte `ficha_borrador`, con lo enviado por el formulario en
     JSON y visible solo para quien lo creó; pantalla "Mis borradores"; reabrir
     por el camino que ya repinta el formulario cuando hay errores
     (`CasosController::crear()`), sin mostrar errores; borrar el borrador al
     registrar la ficha. Estimación: 3 a 5 días con pruebas de las 26 fichas.
   - Descartado: un estado más en `caso` (exige `persona_id` y `fecha_notif`, y
     un borrador podría colarse en reportes y en el cierre semanal) y guardarlo
     solo en el navegador (deja datos de pacientes en equipos compartidos).
   - A cuidar: el formulario usa `campo_<id>`, y el cargador regenera esos ids
     en REG-PNP y REG-FEB (guardar por clave o no ofrecer borrador ahí); conservar
     los vínculos (`caso_vinculado_id`, `caso_origen_id`).
   - **Falta decidir con Epidemiología:** (1) si los borradores pendientes solo
     avisan o impiden cerrar la semana (propuesta: aviso); (2) advertencia visible
     para los casos de notificación inmediata (propuesta: sí); (3) días de
     conservación (propuesta: 7).
   - Al activarlo: quitar el aviso de `app/Views/ayuda/registrador.php`.
9. **Día sin febriles (09/11).** El registro de febriles admite una negativa
   diaria: botón «Hoy no hubo febriles» en la hoja del día (`/febriles`), tabla
   `febriles_sin_casos` (establecimiento + fecha, se anula sin borrarse), punto
   de estado en cada día y aviso no bloqueante en «Cerrar la semana» con los
   días pendientes. Registrar o mover un febril a ese día anula la negativa
   sola (`CasosController::anularDiaSinFebriles()`).
   - **Decidido con Epidemiología (11/11), implementado:** (1) es obligatoria
     desde el 15/11/2026 (SE 46, `FebrilesSinCasos::OBLIGATORIA_DESDE`): la
     SE no se cierra con un día pendiente, ni antes del sábado; (2) IPRESS de
     nivel I (categoría I-1 a I-4): domingos y feriados nacionales figuran
     «sin atención» solos, y otro día se notifica con «No hubo atención»
     (`febriles_sin_casos.tipo`); nivel II y III reportan todos los días;
     (3) plazo hasta el día siguiente, después «fuera de plazo»; (4) cuadro
     «Febriles por día» en Notificación semanal (ADMIN y JEFE_RED), con Excel.
   - Los feriados están en `FebrilesSinCasos::feriado()` (fijos + Jueves y
     Viernes Santo). Si una ley agrega uno, se corrige ahí.
10. **Aviso de registros PNP excluidos (24/11) — hecho y SUBIDO al
    servidor el 25/11 (parche_a4bdf6d).** Con «Enfermedad: todas», Fichas, el Panel y Reportes ›
    Consolidado dejan fuera los registros PNP (REG-PNP, REG-FEB). Esa regla
    viene del 21/10 (`Caso::condicionesListado()`) y no se cambió. Un
    administrador no encontraba las 7 atenciones de DIRAVPOL de la SE 46
    (eran IRA y EDA de REG-PNP).
    - **Aviso:** ahora un aviso dice «No incluye N atenciones de registros
      PNP», con un enlace por registro que aplica ese filtro.
      - Funciones: `Caso::registrosPnpExcluidos()` y el parcial
        `app/Views/partials/aviso-registros-pnp.php`.
      - Respeta búsqueda, red, establecimiento, periodo y alcance del rol, y
        no cuenta anuladas.
      - En el Panel, el enlace lleva a Reportes, porque el JEFE_RED no entra
        a Fichas.
    - **Mapa de cumplimiento del Panel:** la ventanita de cada celda decía
      «sin fichas» aunque hubiera atenciones de registros PNP. Ahora agrega
      «· N atenciones de registros PNP» (`Tablero::cumplimiento()`). El color
      y el porcentaje no cambian: miden el **cierre de la SE** en
      Notificación semanal, no las fichas.
    - **Sin efecto en Notificación semanal:** ya contaba los registros PNP
      (fila propia por registro activo) y sigue igual.
    - **Cambio del 25/11 (pedido del usuario):** en **Fichas registradas**
      (pantalla y Excel), «Todas las enfermedades» incluye los registros PNP
      junto con las fichas MINSA (filtro `incluir_registros` de
      `Caso::condicionesListado()`), y ahí ya no se muestra el aviso. **El
      Panel y Reportes › Consolidado siguen dejándolos fuera, con el aviso**
      (las curvas y el corredor son de casos de fichas). También se quitó la
      regla `.listado-aviso` de `theme.css`, que ya no se usa, y se agregó una
      línea en la guía del registrador. Archivos adicionales:
      `app/Models/Caso.php`, `app/Controllers/CasosController.php`,
      `app/Views/fichas/index.php`, `public/css/theme.css` y
      `app/Views/ayuda/registrador.php`.
    - **Buscador de Notificación semanal (25/11):** en la pestaña principal
      y en la de febriles, escribir en «Buscar establecimiento o red» no
      filtraba hasta tocar el selector de redes. Ese selector con búsqueda
      agrega un segundo campo de texto, y con dos el navegador no envía el
      formulario con Enter. Ahora filtra al dejar de escribir y con Enter,
      igual que Fichas (`public/js/notificacion-semanal.js`, que ahora carga
      también `app/Views/notificacion/febriles.php`). Los catálogos filtran
      en vivo y no tenían el problema.
    - **Archivos para el servidor:** 10 en total, ninguno de base de datos,
      **sin migración**.
      - `app/Controllers/CasosController.php`
      - `app/Controllers/PanelController.php`
      - `app/Controllers/ReportesController.php`
      - `app/Models/Caso.php`
      - `app/Models/Tablero.php`
      - `app/Views/fichas/index.php`
      - `app/Views/panel/index.php`
      - `app/Views/reportes/index.php`
      - `app/Views/partials/aviso-registros-pnp.php` (nuevo)
      - `public/css/theme.css`
    - **Cómo subirlo:**
      - **Cuándo:** subirlo **cuando no haya registradores conectados**
        (fuera del horario de atención). Reemplazar `CasosController.php`
        mientras alguien guarda una ficha puede cortar ese registro.
      - **ZIP:** en la estación del 24/11 quedó
        `despliegue/actualizacion_2026-11-24.zip` (`despliegue/` no va a
        git). En otra estación, armarlo de nuevo con esos archivos y sus
        rutas, o con los que muestre `git diff --name-only 5ff140e HEAD -- app public`.
        **El próximo ZIP debe llevar todos los archivos cambiados el 24/11
        (estos 10), aunque se armen junto con cambios posteriores.** Si
        antes de subir se hacen más cambios, se suman al mismo ZIP; no se
        reemplaza esta lista. Para no omitir nada:
        `git diff --name-only 5ff140e HEAD -- app public sql config`, es decir,
        todo lo cambiado desde la última versión subida al servidor (16/11).
        Si hay migraciones `sql/add_*.sql`, aplicarlas en el servidor.
      - **Después de subir:** entrar como ADMIN y revisar el aviso en Fichas,
        Panel y Reportes, y la ventanita del mapa (p. ej. DIRAVPOL, SE 46).
11. **Sábanas de Epidemiología DIRSAPOL (24/11).** Generar desde VIGÍA el
    consolidado de EDA/IRA y el individual que el Área arma a mano en Excel.
    - El detalle completo (hojas, las 65 columnas con su origen en VIGÍA,
      volúmenes, tabla de equivalencias de unidades y macrorregiones, fases y
      estimación) está en `docs/propuesta-sabanas-dirsapol.md`.
    - **Fase 1, sábana individual: HECHA el 24/11, SUBIDA al
      servidor el 25/11.** Está en Reportes › Formatos › «Sábana individual», solo
      para ADMIN (`/reportes/sabana-individual`, `FormatoPnp::sabana()`).
      Sale por año o por rango de SE (puede cruzar de año), con filtro
      opcional de red o establecimiento. Muestra un resumen y una vista
      previa de 300 filas, y el Excel trae 43 columnas.
      - **Decisiones del usuario (24/11):**
        - Mismos datos que el Excel del Área pero con **formato limpio**:
          encabezados corregidos en una sola fila (A1, con filtro y la fila
          fija) y sin las columnas que siempre quedan vacías (AISLAMIENTO,
          OTRAS OBS 1–10, tipo de prueba, fechas de hospitalización).
        - **MES** se calcula del sábado que cierra la SE.
        - **Descansos médicos:** bastan los 2 de VIGÍA.
      - **Qué entra:** las mismas filas que el registro individual y el de
        VIH/SIDA. VIH va con iniciales. EDA, IRA, neumonía, SOB y asma no
        van uno por uno, porque se cuentan en el consolidado.
      - **Red y establecimiento** son los de VIGÍA hasta que exista la tabla
        de equivalencias (fase 3).
      - **Archivos para el servidor (sin migración), que se suman a los 10
        del punto 10:**
        - `app/Models/FormatoPnp.php`
        - `app/Controllers/ReportesController.php` (ya estaba en la lista)
        - `app/Views/reportes/sabana-individual.php` (nuevo)
        - `app/Views/reportes/index.php` (ya estaba en la lista)
        - `app/Views/ayuda/administrador.php`
        - `public/index.php` (dos rutas nuevas)
    - **Fase 2, sábana consolidada de EDA/IRA: HECHA el 25/11, SUBIDA
      al servidor el 25/11.** Está en Reportes › Formatos › «Sábana
      consolidada», solo para ADMIN (`/reportes/sabana-consolidada`,
      `ConsolidadoPnp::sabana()`), con los mismos filtros que la individual.
      - **Decisión del usuario (25/11):** sale de los registros de VIGÍA. Las
        IPRESS registran cada atención en REG-PNP y **no hay formulario de
        conteos**. El Excel del Área (revisado el 25/11) trae conteos
        agrupados, porque hoy llegan por correo; desde VIGÍA se arman
        contando los registros.
      - **Formato largo del Área:** una fila por SE × establecimiento ×
        condición × Dx × grupo de edad, con N.° de casos, hospitalizados,
        defunciones y «Cierre de la SE» (`notificacion_semanal.creado_en`,
        en lugar de la «fecha de correo»). Usa los mismos casos y grupos de
        edad que el consolidado semanal. Dx: DIARREA, DISENTERIA, COLERA, IRA,
        NEUMONIA, SOB, ASMA.
      - **Rendimiento:** un año del país son unos 66 000 registros. La consulta
        es liviana y se suma fila por fila. `Cie10Vigilancia::notificacionDe()`
        y `grupoConsolidado()` guardan en memoria el resultado por código (antes
        `notificacionDe()` hacía una consulta por llamada). La sábana individual
        deja fuera los registros colectivos en la consulta.
      - **Archivos para el servidor (sin migración), que se suman a los de
        arriba:**
        - `app/Models/ConsolidadoPnp.php`
        - `app/Models/Cie10Vigilancia.php`
        - `app/Views/reportes/sabana-consolidada.php` (nuevo)
        - `app/Views/partials/sabana-filtros.php` (nuevo)
        - Además, de nuevo: `FormatoPnp.php`, `ReportesController.php`,
          `sabana-individual.php`, `reportes/index.php`,
          `ayuda/administrador.php` y `public/index.php`.
    - **CIE-10 específico en listados (25/11), subido el 25/11.** Las
      fichas que eligen el diagnóstico en una opción (A97: A97.0/.1/.2,
      A92.0/.5 y U06.9; B05: B05/B06) mostraban solo el código de la ficha.
      `Caso::SQL_OPCION_CIE10` lee esa opción, y `diagnosticoDelCaso()` /
      `cie10DelCaso()` (antes `diagnosticoRegistroPnp()`) la usan en:
      - el listado de Fichas (pantalla y Excel, que suma la columna
        «Diagnóstico»);
      - el encabezado de ver y editar ficha;
      - la lista de inmediatas del Panel;
      - la dimensión «Diagnóstico (CIE-10)» del Consolidado.
      «Otras arbovirosis» y «Otras febriles eruptivas» siguen como A97 o B05.
      - **Panel (25/11):** «Enfermedades en vigilancia» y la curva separan
        A97 y B05 por diagnóstico (clave `?enfermedad=1:A97.1`;
        `?enfermedad=1` abre la primera). La fila de la ficha queda solo
        para los casos sin código específico («Dengue y arbovirosis ·
        otros»). La marca «Inmediata» y la lista de inmediatas siguen el
        código: A97.0 y A97.1 son semanales y A97.2 es inmediata. Archivos:
        `app/Models/Tablero.php`, `app/Controllers/PanelController.php` y
        las guías `ayuda/administrador.php` y `ayuda/jefe-red.php`.
      Archivos: `app/Core/ayudantes.php`, `app/Models/Caso.php`,
      `app/Models/Tablero.php`, `app/Models/Consolidado.php`,
      `app/Controllers/CasosController.php`, `app/Views/panel/index.php`,
      `app/Views/fichas/index.php`, `ver.php` y `editar.php`.
    - **Antes de la fase 3 falta decidir (§5 de ese documento):** quién
      valida la lista de 144 unidades del Área frente a los 82
      establecimientos de VIGÍA (tabla de equivalencias de macrorregiones).
    - Los Excel originales se borraron del proyecto porque tienen datos
      personales. Pedirlos de nuevo para probar y guardarlos fuera del
      proyecto.
12. **EDAs e IRAs: registro más claro y formato NOTI (26/11) — hecho y en
    producción desde el 27/11 (`parche_b568241`).** El 25/11 se analizó replicar los formularios de
    conteos de NOTI (CDC-MINSA). El 26/11 Epidemiología respondió que **sí
    necesita los datos del paciente** (se sigue registrando cada atención) y
    **aprobó el reporte para copiar a NOTI**. Además, el usuario contó que
    «EDA» llevaba a «EDA grave / cólera» y que el registro se titulaba «Otras
    enfermedades». El documento para la reunión es «EDAs e IRAs: registro en
    VIGÍA SPNP frente a NOTI» (Claude Docs).
    - **«Cambiar enfermedad»:**
      - **Grupo fijo arriba**, «EDA e IRA · Registro PNP»: los 6 códigos del
        listado que van al consolidado (diarrea aguda A09, disentería A03, IRA
        J00-J06, neumonía J12-J18, SOB J21, asma J45-J46), con palabras de
        búsqueda (`Cie10Vigilancia::edaIra()`, «eda», «ira»…). Ya no se
        repiten debajo de «EDA grave / cólera», que sigue mostrando su
        criterio.
      - **Búsqueda por inicio de palabra** (`ficha.js`, `filtrar()`): antes
        «eda» encontraba «enfermedad» y «ira» encontraba «respiratorio».
    - **Título del registro:** abierto desde un grupo (`?cie10=J00-J06`, que
      no es un código), se titula con el grupo («Infección respiratoria aguda
      (no neumonía)»); la pestaña y la ruta de arriba dicen «Nuevo registro ·
      <diagnóstico o grupo>». El grupo viaja en el campo oculto
      `grupo_registro`. Al entrar al «Diagnóstico CIE-10» vacío se despliegan
      los códigos del grupo (`/cie10/buscar?prefijos=`, `Cie10::delGrupo()`).
    - **«Registrar y agregar otra»** en el registro de otras enfermedades
      (`nucleo_ajustes.registrar_y_agregar_otra`, como P96 y febriles): el
      siguiente abre con el mismo establecimiento y fecha y, en EDA/IRA, con
      el mismo grupo. Migración `sql/migraciones/set_reg_pnp_agregar_otra.php`
      (ya aplicada en local) y manifiesto actualizado.
    - **«Neumonía grave» obligatoria de 2 meses a 4 años**
      (`CasosController::errorNeumoniaGraveSinDato()`, al crear y editar):
      sin ella la neumonía no tiene columna en NOTI ni en el consolidado. En
      menores de 2 meses toda neumonía es grave.
    - **Formato NOTI** en Reportes › Formatos (`/reportes/noti`,
      `ConsolidadoPnp::noti()`, ADMIN y REGISTRADOR): por establecimiento y
      SE, las tablas de EDAs (acuosa y disentérica por < 1a … >60 a: casos,
      hospitalizaciones, defunciones) y de IRAs (IRAS, neumonía no grave y
      grave, hosp., defunciones intra y extra, SOB/ASMA) con la misma forma
      que NOTI, una hoja por lugar probable de infección, más Excel e
      impresión. Avisa de neumonías sin gravedad y registros sin edad, con
      enlace para corregirlos. No incluye cólera (va en la notificación
      individual) ni IRA/SOB/asma de 5 años a más (NOTI no tiene casilla).
      Etnia y procedencia se completan en NOTI.
    - **Ajustes del 27/11:** abierto desde un grupo, el diagnóstico queda
      vacío (antes quedaba «A09», que no es del catálogo, y se rechazaba al
      grabar) y su lista empieza por el código del grupo; «Nueva ficha» sin
      enfermedad abre el registro de diarrea aguda; la **condición del
      paciente** ya no viene marcada Particular: hay que elegirla antes de
      grabar, y la búsqueda por DNI solo marca efectivo, en formación o
      derechohabiente.
    - **Para el servidor:**
      - Archivos: `app/Controllers/CasosController.php`,
        `app/Controllers/ReportesController.php`, `app/Core/ayudantes.php`,
        `app/Models/Cie10.php`,
        `app/Models/Cie10Vigilancia.php`, `app/Models/ConsolidadoPnp.php`,
        `app/Models/FormatoPnp.php`, `app/Views/ayuda/registrador.php`,
        `app/Views/nueva/index.php`, `app/Views/reportes/index.php`,
        `app/Views/reportes/noti.php` (nuevo), `public/css/theme.css`,
        `public/index.php` y `public/js/ficha.js` (14).
      - Después: probar «Cambiar enfermedad» con «eda» e «ira», un registro
        de IRA con «Registrar y agregar otra», grabar sin condición del
        paciente y Reportes › Formatos › NOTI.
      - **SQL en phpMyAdmin** (idempotente):
        `UPDATE enfermedad SET nucleo_ajustes = JSON_SET(COALESCE(nucleo_ajustes, '{}'), '$.registrar_y_agregar_otra', TRUE) WHERE cie10 = 'REG-PNP';`

13. **Diagnósticos no sujetos a vigilancia (10/12) — hecho y SUBIDO al servidor (10/12).**
    Hipertensión arterial y obesidad, para el control de cada establecimiento
    (plan y decisiones en `PLAN_DIAGNOSTICOS_NO_VIGILANCIA.md`). Un registro
    por atención en `caso`, enfermedad `REG-NOV` con
    `enfermedad.modalidad = 'SIN_VIGILANCIA'`, voluntario y sin plazos.
    - **Formulario:** se elige el diagnóstico y aparecen solo sus campos (HTA:
      presión, tipo de caso, tratamiento; obesidad: peso, talla, IMC y
      clasificación calculados, perímetro abdominal). La lista CIE-10 se
      acota al grupo (I10–I15, E66); el servidor rechaza un código de otro
      grupo y una diastólica mayor o igual que la sistólica, y recalcula el
      IMC. Edad obligatoria como en los registros PNP. Sin «Cambiar
      enfermedad» ni etiqueta de notificación.
    - **Pantalla `/otros-diagnosticos`** (menú «Otros diagnósticos»): lista por
      establecimiento, fechas y diagnóstico; pestaña Resumen (por mes, y por
      sexo y grupo de edad: atenciones y personas); historial del paciente
      (`?persona_id=`, también desde el registro); Excel e impresión. ADMIN
      todo, REGISTRADOR su establecimiento, JEFE_RED su red en solo lectura
      (rutas agregadas a `Auth::RUTAS_JEFE_RED`).
    - **Fuera de la vigilancia:** `Caso::condicionesListado()` (Fichas,
      Panel, Reportes, consolidado, contador de pendientes),
      `Enfermedad::activas()`/`activasConDefinicion()`/`deVigilancia()`,
      Notificación semanal (conteos y tardías) y `ResumenCatalogo`. REG-PNP
      rechaza I10–I15 y E66 con un aviso que lleva al módulo.
    - **Probado (10/12, Playwright):** validaciones, IMC en vivo y guardado,
      menor de 18 años, sin edad, «Registrar y agregar otra», lista, resumen,
      historial, Excel, exclusión en Fichas, Panel, Reportes y Notificación
      semanal, REG-PNP con I10, y accesos de REGISTRADOR y de dos jefes de red
      (propia y ajena) con usuarios temporales ya borrados.
    - **Para el servidor:**
      - Archivos: `app/Controllers/CasosController.php`,
        `app/Controllers/OtrosDiagnosticosController.php` (nuevo),
        `app/Controllers/ReportesController.php`, `app/Core/Auth.php`,
        `app/Core/ayudantes.php`, `app/Models/Caso.php`,
        `app/Models/DiagnosticoSinVigilancia.php` (nuevo),
        `app/Models/Enfermedad.php`, `app/Models/NotificacionSemanal.php`,
        `app/Models/ResumenCatalogo.php`, `app/Views/ayuda/jefe-red.php`,
        `app/Views/ayuda/registrador.php`, `app/Views/fichas/editar.php`,
        `app/Views/fichas/ver.php`, `app/Views/layouts/shell.php`,
        `app/Views/nueva/index.php`,
        `app/Views/otros-diagnosticos/index.php` (nuevo),
        `app/Views/partials/campos/texto.php`, `public/index.php` y
        `public/js/ficha.js`.
      - **SQL en phpMyAdmin, una sola vez y ANTES de subir los archivos:**
        `sql/migraciones/add_registro_sin_vigilancia_servidor.sql` (ALTER del
        ENUM, la enfermedad, sus catálogos, secciones y campos, resueltos por
        código y nombre, sin ids fijos; probado en una copia de la base:
        queda idéntico a `cargar_fichas`). La última consulta debe mostrar 3
        secciones, 11 campos y el catálogo Sí/No no nulo.
      - Después: registrar una HTA y una obesidad de prueba, ver la lista y
        el resumen, y anular los registros de prueba.

14. **¿Quitar el estado «En validación» de las fichas? (24/12) — por decidir.**
   El aplicativo de COVID del área de tecnología no lo tiene. Hoy su único
   efecto es bloquear la edición (la IPRESS envía a validación; solo ADMIN
   cierra o devuelve); los reportes, el Panel y Estadística de dengue no lo
   miran. Problemas: las IPRESS creen que es requisito para los reportes (58
   fichas A97 juntadas, reabiertas el 24/12); bloquea alta, clasificación
   final y laboratorio; una ficha en validación deja de figurar como
   «pendiente de clasificación final»; depende solo del ADMIN. La bitácora ya
   da la trazabilidad. Opciones: A) quitarla (botones, pestañas, tarjeta del
   Panel → «Sin clasificación final», permisos, guías, SQL que devuelva a
   Abierta con bitácora; la columna `estado` se queda); B) conservar solo
   «Cerrada», que da Epidemiología; C) dejarla sin bloquear el seguimiento.
   Trabajo estimado de A: unas horas, sin cambio de esquema. Antes de decidir:
   consulta de solo lectura en producción (en validación y cerradas por
   enfermedad) y qué hacer con las ya cerradas (reabrir o dejarlas solo para
   ADMIN).

## 4. Pendiente — técnico, sin decisión de por medio

- ~~**Reportes:** el orden y las columnas por clasificación solo conocen las 4
  genéricas; el filtro del listado de fichas también.~~ Resuelto el 16/10:
  `clasificacionesParaMostrar()` (las de la enfermedad filtrada o las 4
  genéricas, más las que traigan los datos, en el orden del catálogo) en la
  tabla y el Excel del reporte, la distribución del reporte y del panel, el
  agrupado por clasificación y el filtro del listado.
- ~~**Padrón RENIPRESS:** revisar categorías dudosas (Centro de Salud Mental
  Comunitario PNP figura I-2). A50 "Nivel del establecimiento" y O95 "Categoría
  del EE.SS." podrían tomarse del padrón.~~ Cerrado el 16/10:
  - El I-2 del Centro de Salud Mental Comunitario PNP es correcto (el usuario
    lo confirmó con la fuente oficial).
  - A50 "Nivel del establecimiento" es el del parto (cualquier EE.SS., escrito
    a mano): el padrón solo tiene las 82 IPRESS PNP, así que sigue capturado.
    Lo mismo la categoría del EE.SS. de la atención prenatal de O95.
  - O95, Anexo 2: si falleció en una IPRESS de Sanidad PNP, la categoría no se
    pedía ni se guardaba. Ahora el campo declara `"categoria_de_ipress"` y el
    servidor guarda `establecimiento.categoria` de la IPRESS elegida (después
    de las reglas; "ver" la muestra). MINSA/EsSalud/Privado la siguen
    capturando. Bases con casos: `set_o95_categoria_desde_ipress.php`.
- **Menores, de interfaz:** resueltos el 16/10.
  - ~~Hueco vertical en datos de la persona cuando una rama oculta Etnia y
    Residencia.~~ Una grilla `.fields` con todos sus hijos ocultos ya no ocupa
    lugar (theme.css); en Z21, rama del niño, eran 4 grillas vacías con su
    margen. En las 8 fichas revisadas no cambia nada.
  - ~~Falta estilo para `input[readonly]`.~~ Fondo gris y borde punteado, sin
    el realce al enfocar (no toca los selectores). Se nota sobre todo en
    Apellidos y Nombres con DNI, que se llenan con la búsqueda del documento.
  - ~~En P96 la edad muestra "0 años".~~ Bajo el año la edad se muestra en
    meses o días en el formulario, "ver" y el listado (todas las fichas sin
    edad con unidad). P96 la cuenta hasta la fecha de muerte
    (`nucleo_ajustes.edad_a_la_fecha`): un neonato que vivió 3 días, "3 días".
  - ~~Una persona sin documento no puede recibir uno después.~~ En "editar",
    una persona SIN_DOCUMENTO muestra el tipo y el número; guardado, ya no se
    cambia. Se rechaza un documento de otra persona registrada y un DNI que no
    tenga 8 dígitos.
  - ~~Falta un catálogo CIE-10 para el diagnóstico de P96.~~ Resuelto el 16/10:
    tabla `cie10` con el catálogo oficial del MINSA (ene. 2025, del Excel que
    entregó el usuario). Los TEXTO con `"formato": "cie10"` (P96, V99, B24)
    buscan por código o diagnóstico mientras se escribe, el servidor exige un
    código activo del catálogo y "ver" muestra el código con su descripción.
    Cotejo por sexo (16/10): los códigos que el catálogo reserva a MUJER u
    HOMBRE no se sugieren ni se aceptan al guardar si el paciente es del otro
    sexo (sin sexo no se restringe); el aviso sale también al escribir el
    código a mano o al cambiar el sexo.
- **Observaciones viejas de `PENDIENTES.md`** (revisadas el 16/10; las demás ya
  estaban resueltas):
  - ~~Z21: un niño se podía vincular a una madre con 0 nacidos vivos~~ (y a
    más niños que los declarados). Resuelto el 16/10: la búsqueda lo avisa y
    el servidor lo rechaza al guardar (también con el id forzado en el POST);
    al editar la madre, "N.° de nacidos vivos" no puede quedar por debajo de
    los niños vinculados. Las fichas anuladas no cuentan.
  - ~~Z21: el "Código de la madre" era una copia del día en que se guardó el
    niño.~~ Resuelto el 16/10: al guardar la ficha de la madre se recalculan
    los datos que copian sus fichas vinculadas (`vinculo_caso.copiar`; Z21 y
    A50).
  - ~~P96: registrar un caso en una semana notificada sin casos no avisaba.~~
    Resuelto el 16/10: aviso al registrar y en "ver" de la ficha, con enlace
    al listado semanal para anular la notificación (no se anula sola).
  - ~~B24 figuraba como "Notificación semanal"~~, pero la NTS 115 (6.1.4) fija
    periodicidad mensual para VIH/SIDA (semanal solo para gestantes y niños
    expuestos). Resuelto el 16/10 con el visto bueno del usuario:
    `enfermedad.tipo_notif` admite MENSUAL y B24 es mensual
    (`add_tipo_notif_mensual.php`; también editable en Catálogos >
    Enfermedades).
  - ~~Z21, listado de la pág. 15: "Observaciones" solo tenía dato en la rama
    del niño.~~ Resuelto el 16/10: cotejado con el PDF (la pág. 15 la pide en
    cada fila; en la ficha, pág. 16, es la última línea de la hoja). Pasa a
    una sección final "Observaciones" visible en las dos ramas
    (`set_z21_observaciones_ambas_ramas.php` para bases con casos).

- **Numeración de secciones con saltos (21/10):** `renumerarSeccionesSiguientes()`
  de `ficha.js` ya no cuenta tarjetas ocultas (19 de 26 fichas quedan
  seguidas). Siguen con saltos B01 (repite el 3), O95, Y59.0, Z21, A50 y B24,
  por secciones que aparecen según la rama o etapa elegida. Solo cosmético.

## 5. Cómo se ha trabajado (para mantener el criterio)

- Variaciones por ficha: como dato en `manifiesto_fichas.json`, no con
  `if ($cie10 === ...)` en código compartido.
- Antes de commitear, avisar si algo cambia en las fichas revisadas (A36, B26,
  A80, O95, B05, P35.0, B01, A95).
- Verificar en el navegador real (Playwright) con crear → ver → editar, una
  prueba negativa por POST con control positivo, y borrar los casos de prueba.
- Los casos de la base son de prueba.
- Push solo cuando el usuario lo pide.
