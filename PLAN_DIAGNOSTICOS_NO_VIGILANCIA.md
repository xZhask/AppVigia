# Plan: Diagnósticos no sujetos a vigilancia (hipertensión y obesidad)

> **Ejecutado el 10/12/2026** y probado en local. Lo hecho y lo que falta
> para el servidor está en HOJA_DE_RUTA §3, punto 13.

Acordado el 02/12/2026. Para ejecutar desde otra estación de trabajo: este
archivo, la HOJA_DE_RUTA y el código bastan; no hace falta la conversación
en que se decidió.

## 0. Antes de empezar

1. `git pull` en `main`. El último commit de este plan debe estar.
2. Si la base local de esa estación no está al día, sincronizarla. Ver
   «Sincronizar BD entre PCs» en la memoria o en la §1 de la HOJA_DE_RUTA:
   esquema, migraciones y `cargar_fichas --apply`. Desde el 26/11 se
   agregaron dos migraciones idempotentes:
   - `sql/migraciones/set_reg_pnp_agregar_otra.php`
   - `sql/migraciones/set_reg_pnp_unidades_edad.php`

## 1. Pendiente: subir el último commit al servidor web

El servidor está al día hasta `b568241`. Falta el commit `f250365`: bajo
«Cerrar SE», en Notificación semanal, una línea dice qué falta para cerrar
(días de febriles, motivo del cierre tardío o la confirmación). Llega a
GitHub junto con este plan, pero **no se armó el ZIP ni se subió**. Es independiente de este
plan, así que puede subirse antes.

- Armar el parche:
  `git archive -o despliegue/parche_f250365.zip f250365 $(git diff --name-only b568241 f250365 -- app public)`
- 2 archivos, **sin SQL**: `app/Views/notificacion/registrador.php` y
  `public/js/notificacion-semanal.js`.
- No se probó dentro de la app (Laragon estaba apagado), solo el script con
  una página que reproduce el formulario. Después de subirlo, revisar en
  Notificación semanal una semana vencida sin cerrar. Con el motivo vacío,
  bajo el botón debe decir «Escribe el motivo del cierre tardío.»; con
  motivo y confirmación, el botón se habilita y el mensaje desaparece.
- Al confirmarlo, anotar en el encabezado de la HOJA_DE_RUTA que el
  servidor está al día hasta `f250365`.

## 2. Qué se pide y qué se decidió

Algunos establecimientos piden registrar **hipertensión arterial** y
**obesidad**. No son de vigilancia epidemiológica: no se notifican ni se
les hace seguimiento epidemiológico. Es un registro para el propio control
de cada establecimiento.

Decisiones tomadas:

- **Entrada propia en el menú**, junto a «Registro de febriles». El título
  de la pantalla será «Diagnósticos no sujetos a vigilancia». En el menú
  puede ir abreviado («Otros diagnósticos»).
- **Un solo módulo** para todos estos diagnósticos, no uno por enfermedad.
  Al registrar se elige el diagnóstico y aparecen solo sus campos. Agregar
  otro más adelante (diabetes, dislipidemia) debe ser configuración más
  sus campos, sin una pantalla nueva.
- **Registro por atención (opción A)**, como febriles. Cada control es un
  registro. El historial del paciente se ve juntando sus registros. **No**
  se hace un padrón de pacientes crónicos.
- **Voluntario**: sin plazos, sin «día sin casos», sin avisos y sin cierre
  semanal.
- **Reportes**: listado por establecimiento y periodo, con Excel e
  impresión. Conteos por mes, sexo y grupo de edad.
- **Fuera de vigilancia**: no entra en Notificación semanal, consolidado,
  sábanas DIRSAPOL, NOTI, Panel epidemiológico, el listado de fichas ni
  «Cambiar enfermedad».

## 3. Diseño propuesto

### 3.1 Modelo de datos: reutilizar `caso` con una modalidad nueva

Los registros PNP ya son filas de `caso` con
`enfermedad.modalidad = 'REGISTRO'`. Reutilizar ese motor da gratis los
datos de la persona, la condición del paciente, la edad híbrida, los
campos dinámicos del manifiesto, Ver/Editar/Anular y «Registrar y agregar
otra».

- Ampliar el ENUM: `enfermedad.modalidad` pasa a
  `enum('FICHA','REGISTRO','SIN_VIGILANCIA')`. Agregar una migración en
  `sql/migraciones/` y actualizar `sql/01_esquema_actual.sql`.
- Una enfermedad nueva en el manifiesto (`manifiesto_fichas.json`), con
  código propio, por ejemplo `cie10 = 'REG-NOV'` (la constante va en
  `Cie10Vigilancia`, como `REGISTRO_FEBRILES`), y modalidad
  `SIN_VIGILANCIA`. Copiar de `REG-FEB` los `nucleo_omitidos`,
  `nucleo_incluidos` (`n_historia_clinica`), `unidades_edad` y
  `nucleo_ajustes` (`registrar_y_agregar_otra`,
  `etiquetas.fecha_notif = "Fecha de atención"`, `cie10_dx_desde`).
- **Alternativa descartada:** una tabla aparte. Aislaría mejor, pero
  obligaría a rehacer la persona, la edad y los formularios. Si la
  auditoría del punto 3.4 resulta inmanejable, reconsiderarla antes de
  seguir.

**Riesgo principal:** muchas consultas leen `caso` sin mirar la modalidad.
Cada una debe excluir `SIN_VIGILANCIA` (punto 3.4). Hacer esa auditoría
**antes** de crear la enfermedad.

### 3.2 Diagnóstico y campos

- **Diagnóstico en dos pasos:**
  1. Un SELECT «Diagnóstico» con un catálogo nuevo: Hipertensión arterial
     (`HTA`) y Obesidad (`OBESIDAD`).
  2. El código CIE-10 específico, restringido a los prefijos del grupo:
     HTA `I10, I11, I12, I13, I15`; obesidad `E66`.

  Va a `caso.cie10_dx` mediante `cie10_dx_desde`. La lista por prefijos
  ya existe para EDA/IRA y se puede reutilizar: `Cie10::delGrupo()`,
  `/cie10/buscar?prefijos=` y `data-prefijos-dx` en
  `nueva/index.php` y `ficha.js`. El servidor debe rechazar un código
  fuera del grupo elegido.
- **Campos por diagnóstico** (`depende_de` sobre el SELECT de diagnóstico;
  validar la lista con quien lo solicitó antes de cerrarla):

  | Diagnóstico | Campos | Notas |
  |---|---|---|
  | Hipertensión | Presión sistólica (mmHg), presión diastólica (mmHg), caso nuevo o conocido, recibe tratamiento (Sí/No) | Enteros. Validar rangos razonables (sistólica 60–300, diastólica 30–200) y sistólica > diastólica |
  | Obesidad | Peso (kg), talla (cm), IMC, clasificación, perímetro abdominal (cm) | Peso con decimales (`"decimales": true`). IMC = peso / (talla/100)², calculado y no editable. Clasificación calculada: 30–34,9 obesidad I; 35–39,9 obesidad II; ≥40 obesidad III |

  Para los calculados, revisar el mecanismo de campos calculados que ya
  existe (`aplicarCamposCalculados` en `ficha.js`, usado por el código
  de B24) y el de `reglas_campos` «clasificar». El servidor debe
  recalcular, no confiar en el POST.
- La **edad** ya es obligatoria en los registros (`errorRegistroSinEdad()`
  en `CasosController`), pero hoy mira `modalidad === 'REGISTRO'`.
  Extenderla a `SIN_VIGILANCIA` y poner `unidades_edad` a la enfermedad
  nueva.

### 3.3 Pantalla y menú

- Ruta propia, por ejemplo `/otros-diagnosticos`, calcada de `/febriles`:
  `ReportesController::febriles()`, la vista `reportes/febriles.php`,
  `FormatoPnp::febriles()` y la entrada de menú en
  `app/Views/layouts/shell.php` (líneas 45–57 y 188).
- Filtros: establecimiento (solo para quien no es registrador), año,
  semana o rango, y diagnóstico (todos, HTA u obesidad).
- Tabla: fecha de atención, H. C., paciente, DNI, edad, sexo, condición,
  diagnóstico (código y descripción) y los campos propios.
- Botón «Registrar» que abre `/casos/nuevo?enfermedad_id=<REG-NOV>`.
- Excel (LibroXlsx) e impresión.
- **Sin** la franja de días ni «Hoy no hubo…», que son de
  `FebrilesSinCasos`.
- **Historial del paciente:** desde un registro, un enlace a los demás
  registros de la misma persona en este módulo, ordenados por fecha. En
  HTA se ve la evolución de la presión; en obesidad, la del peso y el IMC.
- **Conteos:** un resumen por mes, sexo y grupo de edad (0–11, 12–17,
  18–29, 30–59, 60+), con Excel. Puede ser una pestaña de la misma
  pantalla.
- **Accesos:** iguales que febriles. ADMIN ve todo; REGISTRADOR, su
  establecimiento. JEFE_RED, solo lectura de su red: agregar las rutas a
  su lista cerrada (ver «Contraseña y rol de red» en la HOJA_DE_RUTA).
- **Nueva ficha tras grabar:** al guardar, el registro debe volver a esta
  pantalla, no a una ficha, como febriles vuelve a `/febriles?...`
  (buscar en `CasosController` cómo lo hace REG-FEB).

### 3.4 Exclusión de la vigilancia (auditoría obligatoria)

Revisar cada consulta a `caso` y a `enfermedad` en estos archivos y
excluir `SIN_VIGILANCIA` donde corresponda:

- [ ] `app/Models/Caso.php`: el listado de fichas. La pestaña
  «Todas» hoy incluye los REGISTRO (líneas ~82–88); los de
  `SIN_VIGILANCIA` no deben aparecer ahí.
- [ ] `app/Models/NotificacionSemanal.php` (`fichasPorEnfermedad` y el
  conteo por establecimiento) y `NotificacionSemanalController` (línea
  ~76, `Enfermedad::activas()`): no deben aparecer en el resumen ni
  contarse como fichas.
- [ ] `app/Models/Tablero.php` (Panel): ya filtra `modalidad !== 'FICHA'`
  en una parte (línea ~152); revisar las demás, como la línea ~309.
- [ ] `app/Models/ConsolidadoPnp.php` (consolidado y NOTI) y
  `app/Models/FormatoPnp.php` (sábanas): filtran por código o por
  `'REGISTRO'`; confirmar que no entren.
- [ ] `ListadoMuerteFetalNeonatal.php`, `RegistroBusquedaActivaVih.php`,
  `ResumenCatalogo.php` y `FebrilesSinCasos.php`: confirmar.
- [ ] `app/Models/Enfermedad.php`: `activasConDefinicion()` alimenta
  «Cambiar enfermedad» y la Nueva ficha; `activas()` alimenta la
  Notificación semanal. Ninguna debe devolver la enfermedad nueva, o sus
  consumidores deben filtrarla.
- [ ] `app/Views/reportes/index.php` y `ReportesController`: los
  selectores de enfermedad de los reportes de vigilancia.
- [ ] `CasosController`: los `=== 'REGISTRO'` y `=== 'FICHA'` (líneas
  ~328, 666, 2199, 2359, 2377). Decidir caso por caso si
  `SIN_VIGILANCIA` se comporta como registro (edad, «agregar otra») o
  queda fuera («Pasar a ficha MINSA» no aplica).
- [ ] Importación masiva (`ImportacionController`): que no acepte la
  enfermedad nueva, o que lo haga a propósito.
- [ ] `grep -rn "modalidad" app` al final, para no dejar ninguno.

### 3.5 El registro de otras enfermedades debe rechazar estos diagnósticos

En el registro PNP de vigilancia (`REG-PNP`), un diagnóstico I10–I15 o E66
debe rechazarse con un aviso que lleve al módulo nuevo: «La hipertensión y
la obesidad no son de vigilancia: regístrelas en Diagnósticos no sujetos a
vigilancia.» Ver cómo `errorCie10ConFicha()` rechaza hoy los códigos con
ficha MINSA. Revisar también que la ventana «Cambiar enfermedad» no los
ofrezca.

## 4. Orden de trabajo sugerido

1. Subir `f250365` al servidor (punto 1), si aún no se hizo.
2. Auditoría del punto 3.4: listar las consultas y decidir cada una,
   **sin** crear todavía la enfermedad.
3. Migración del ENUM, la enfermedad nueva en el manifiesto, el catálogo
   de diagnósticos y los campos. Cargar con `cargar_fichas` (primero sin
   `--apply`; nunca usar `--apply`/`--force` «para probar»).
4. Validaciones del servidor (grupo y código, rangos, IMC recalculado y
   edad) y el rechazo en REG-PNP.
5. Pantalla, menú, Excel, historial y conteos.
6. Exclusiones del punto 3.4.
7. Guía del registrador (`app/Views/ayuda/registrador.php`), con una
   sección nueva. Revisar también la del jefe de red si se le da acceso.
8. Verificación (punto 5) y HOJA_DE_RUTA: agregar un punto en la §3 con
   los archivos y el SQL del servidor.

## 5. Verificación (Playwright y datos de prueba)

- Registrar HTA y obesidad con y sin datos obligatorios: el IMC y la
  clasificación se calculan, la presión fuera de rango se rechaza y el
  código fuera del grupo se rechaza.
- «Registrar y agregar otra» vuelve con el mismo establecimiento y fecha.
- El registro aparece en la pantalla nueva, su Excel y el historial del
  paciente.
- El mismo registro **no** aparece en el listado de fichas («Todas»),
  Notificación semanal (ni en el conteo), Panel, Reportes de vigilancia,
  consolidado, sábanas, NOTI ni «Cambiar enfermedad».
- En REG-PNP, I10 o E66 se rechazan con el aviso.
- Accesos: ADMIN, REGISTRADOR (solo su establecimiento) y JEFE_RED (solo
  lectura, su red).
- Borrar los datos de prueba **por código o documento de prueba**, nunca
  por `max(id)`.

## 6. Servidor (cPanel sin consola)

Se actualiza con un ZIP de archivos y SQL en phpMyAdmin; ahí no corre
`cargar_fichas`. Habrá que entregar en SQL plano:

- El `ALTER TABLE enfermedad MODIFY modalidad ENUM(...)`.
- Los `INSERT` de la enfermedad, sus secciones, campos (`seccion_def`,
  `campo_def`) y el catálogo del diagnóstico, con los mismos id que en
  local o resueltos por código o clave, nunca por id fijo.

Una forma segura es generar el SQL desde la base local ya cargada, con
`mysqldump --column-statistics=0 --no-create-info --where=...` de esas
filas, y revisarlo antes de entregarlo.

## 7. Fuera de este plan, todavía pendiente

- Sábanas DIRSAPOL, fase 3 (tabla de equivalencias de macrorregiones):
  espera que Epidemiología decida quién valida la lista de unidades.
