<?php
// Guía de Estadística DIRSAPOL (2026-12-19). Sin datos reales ni capturas.
$guiaTitulo = 'Guía de Estadística';
$guiaDescripcion = 'Cómo consultar la estadística diaria de dengue de las IPRESS';
$guiaFecha = '21/12/2026';
$indice = [
    'alcance-est'   => ['Qué puede hacer', []],
    'ingreso-est'   => ['Ingresar al sistema', []],
    'periodo-est'   => ['Elegir el periodo', []],
    'cifras-est'    => ['Qué se cuenta', []],
    'diario-est'    => ['Reporte diario por IPRESS', []],
    'descargas-est' => ['Descargas', []],
    'problemas-est' => ['Problemas frecuentes', []],
];
require __DIR__ . '/_inicio.php';
?>
      <section class="guia-seccion" id="alcance-est" data-bloque>
        <h2>Qué puede hacer <?= $ir('/estadistica-dengue', 'Abrir') ?></h2>
        <p>Como parte de Estadística DIRSAPOL, usted ve cuántos casos de dengue registran las IPRESS de todo el país, cada día o en el periodo que elija. Las cifras salen de las fichas de dengue que las IPRESS ya llenan en VIGÍA SPNP: no se les pide ningún registro adicional.</p>
        <div class="guia-tabla-marco"><table class="guia-tabla">
          <thead><tr><th>Puede</th><th>No puede</th></tr></thead>
          <tbody>
            <tr>
              <td>
                <ul>
                  <li>Ver casos, personas y tipos de dengue por día, semana o periodo</li>
                  <li>Ver qué IPRESS reportaron cada día y cuáles no</li>
                  <li>Descargar las cifras en Excel</li>
                  <li>Descargar la base nominal con los datos de los pacientes</li>
                </ul>
              </td>
              <td>
                <ul>
                  <li>Abrir, registrar ni editar fichas</li>
                  <li>Ver otras enfermedades</li>
                  <li>Usar el Panel, Reportes o la notificación semanal</li>
                </ul>
              </td>
            </tr>
          </tbody>
        </table></div>
      </section>

      <section class="guia-seccion" id="ingreso-est" data-bloque>
        <h2>Ingresar al sistema</h2>
        <ol class="guia-pasos">
          <li>Abra la dirección del sistema que le indicó el Área de Epidemiología.</li>
          <li>Escriba su <b>DNI</b> y su <b>Contraseña</b>, y pulse <b>Ingresar</b>. Entrará directo a <b>Estadística de dengue</b>.</li>
          <li>La primera vez, cambie la contraseña con el ícono de la llave, junto a su nombre, al pie del menú lateral. Debe tener al menos 8 caracteres y no puede ser su DNI.</li>
        </ol>
      </section>

      <section class="guia-seccion" id="periodo-est" data-bloque>
        <h2>Elegir el periodo</h2>
        <p>Use los botones <b>Hoy</b>, <b>Últimos 7 días</b>, <b>Últimos 30 días</b>, <b>Mes actual</b> o <b>Año</b>, o escriba las fechas en <b>Desde</b> y <b>Hasta</b> y pulse <b>Aplicar</b>. Puede limitar la consulta a una <b>macrorregión / red</b> o a un <b>establecimiento</b>.</p>
        <p>El día de cada caso es su <b>fecha de notificación</b>: la fecha en que la IPRESS notificó la ficha, no la de inicio de síntomas.</p>
      </section>

      <section class="guia-seccion" id="cifras-est" data-bloque>
        <h2>Qué se cuenta</h2>
        <div class="guia-tabla-marco"><table class="guia-tabla">
          <thead><tr><th>Cifra</th><th>Qué significa</th></tr></thead>
          <tbody>
            <tr><td>Casos</td><td>Fichas de dengue registradas en el periodo (lo que en estadística serían las atenciones). No incluye los descartados</td></tr>
            <tr><td>Personas</td><td>Pacientes distintos entre esos casos (los atendidos). Una persona con dos fichas cuenta como 2 casos y 1 persona</td></tr>
            <tr><td>Tipos de dengue</td><td>Sin signos de alarma (A97.0), con signos de alarma (A97.1) y dengue grave (A97.2), según lo que eligió la IPRESS en la ficha</td></tr>
            <tr><td>Descartados</td><td>Se muestran aparte, como dato. No suman en casos ni en personas</td></tr>
            <tr><td>Hospitalizados, referidos, fallecidos</td><td>Lo que la IPRESS marcó en la sección «Evolución de casos graves y egreso» de la ficha. La letalidad es fallecidos entre casos</td></tr>
          </tbody>
        </table></div>
        <p>La ficha de dengue también notifica chikungunya, zika y otras arbovirosis: esas no entran en esta estadística.</p>
        <div class="guia-alerta"><?= $icoInfo ?><div><b>Febriles con dengue sin ficha.</b> Si una IPRESS anotó dengue en el registro de febriles y todavía no llenó la ficha, aparece un aviso con cuántos son. No suman en los casos hasta que la IPRESS llene la ficha.</div></div>
      </section>

      <section class="guia-seccion" id="diario-est" data-bloque>
        <h2>Reporte diario por IPRESS</h2>
        <p>El cuadro muestra cada IPRESS y cada día del periodo (hasta los últimos 31 días):</p>
        <ul>
          <li><b>Un número:</b> las fichas de dengue registradas ese día, de cualquier clasificación.</li>
          <li><b>0:</b> la IPRESS marcó que ese día no tuvo casos de dengue. Con una línea de color, lo marcó fuera de plazo (después del día siguiente o, en nivel I, del siguiente día con atención).</li>
          <li><b>— (raya):</b> sin atención. Solo IPRESS de nivel I: los domingos y feriados nacionales salen así solos, igual que los días que la IPRESS avisó «No hubo atención» en su registro de febriles, y no cuentan como «sin reporte». Si ese día hubo una ficha, se muestra la ficha.</li>
          <li><b>· (punto):</b> sin reporte. La IPRESS no registró fichas ni marcó «sin casos».</li>
        </ul>
        <p>Marcar «sin casos» es voluntario para las IPRESS, así que «sin reporte» no significa que hubo casos: solo que no se informó. Arriba del cuadro verá cuántas IPRESS están en cada estado hoy.</p>
      </section>

      <section class="guia-seccion" id="descargas-est" data-bloque>
        <h2>Descargas</h2>
        <ul>
          <li><b>Excel de cifras:</b> indicadores, casos por IPRESS, IPRESS por día, tendencia y febriles sin ficha. No trae datos de pacientes.</li>
          <li><b>Seguimiento de pacientes:</b> botón <b>Seguimiento de pacientes</b>. Una fila por paciente con ficha de dengue notificada en el periodo (90 días por defecto), con un buscador por apellidos, nombres, DNI, CIP o código de ficha, y filtros por red, situación de hoy y clasificación. La situación sigue la misma regla que el reporte diario. Bajo la IPRESS que notificó figura dónde estuvo hospitalizado. Al hacer clic en un paciente se abre su línea de tiempo: inicio de síntomas, notificación, hospitalización, UCI, altas, defunción, cambios de clasificación (con fecha y usuario) y la hospitalización registrada por otro establecimiento. Los pacientes con más de una ficha se marcan para revisar si son duplicados; la casilla <b>Solo con más de una ficha</b> los lista. Los internados hace <b>más de 10 días sin fecha de alta</b> llevan un aviso en rojo y se listan con la situación «Internados hace más de 10 días sin alta» (o con el aviso de la cabecera): suele ser un alta que la IPRESS no anotó, sobre todo si el paciente estuvo en un hospital que no usa VIGÍA; confirme con la IPRESS que notificó. A esa IPRESS también le aparece el aviso en su Panel. Del mismo modo, los pacientes con una ficha que sigue en <b>«Probable» más de 14 días después de notificada</b> llevan su aviso y se listan con la situación «Probables hace más de 14 días»: pida a la IPRESS el resultado de laboratorio y que confirme o descarte el caso; a ella también le aparece en su Panel.</li>
          <li><b>Reporte diario (Comandancia General):</b> botón <b>Reporte diario</b>. A una fecha de corte (hoy, por defecto), lista con nombres a los efectivos y derechohabientes con dengue que están <b>hospitalizados</b> (sin fecha de alta; los referidos siguen en la lista) o en <b>tratamiento ambulatorio</b> (la IPRESS marcó Sí y no anotó el alta de ese tratamiento; si además estuvo hospitalizado, figura como ambulatorio solo antes del internamiento o después del alta del hospital), y aparte los <b>fallecidos</b> del año. Mientras no haya fecha de alta, la columna dice «Sin fecha de alta registrada». Los no hospitalizados cuya ficha no responde «¿Recibe tratamiento ambulatorio?» y que iniciaron síntomas en los últimos 30 días figuran como ambulatorios con «Sin dato de tratamiento ambulatorio: completar la ficha». Alumnos y cadetes figuran cada uno con su condición. Se descarga en Excel o con <b>Imprimir / PDF</b> (en el diálogo de impresión elija «Guardar como PDF»). Ambas quedan registradas.</li>
          <li><b>Confirmados recientes:</b> botón <b>Confirmados recientes</b>. Lista las fichas de dengue que hoy están en «Confirmado», con la <b>fecha y hora en que se confirmaron</b> y quién lo hizo, la más reciente primero (últimos 30 días por defecto). Si la ficha pasó de probable a confirmado, vale la fecha de ese cambio; si se registró ya confirmada, la de su registro. Tiene buscador, filtro por red y descarga en Excel (queda registrada, como la base nominal).</li>
          <li><b>Base nominal (Excel):</b> una fila por ficha de dengue, con nombre, DNI, CIP, sexo, edad, condición, grado, unidad, tipo de dengue, clasificación, autóctono o importado (nacional o internacional), vacuna contra el dengue (si la recibió, dosis y año) y evolución. La vacuna queda en blanco en las fichas que no la registraron. Incluye los descartados.</li>
        </ul>
        <div class="guia-alerta"><?= $icoAviso ?><div><b>La base nominal tiene datos personales y de salud</b>, protegidos por la Ley 29733. Cada descarga queda registrada con su nombre, la fecha y los filtros. Úsela solo para su función y no la comparta.</div></div>
      </section>

      <section class="guia-seccion" id="problemas-est" data-bloque>
        <h2>Problemas frecuentes</h2>
        <div class="guia-tabla-marco"><table class="guia-tabla">
          <thead><tr><th>Qué pasa</th><th>Qué hacer</th></tr></thead>
          <tbody>
            <tr><td>Aparece «No tienes acceso a esta sección»</td><td>Su rol solo incluye la estadística de dengue. Vuelva con el menú lateral</td></tr>
            <tr><td>Una cifra no coincide con la de la IPRESS</td><td>Revise la fecha: aquí cuenta la de notificación. Si sigue sin coincidir, avise al Área de Epidemiología</td></tr>
            <tr><td>Un caso sale con el tipo equivocado</td><td>Lo corrige la IPRESS en su ficha; la estadística se actualiza sola</td></tr>
            <tr><td>«DNI o contraseña incorrectos»</td><td>Revise el número y si está activado Bloq Mayús. Tras 5 fallos, espere unos 15 minutos</td></tr>
          </tbody>
        </table></div>
        <div class="guia-alerta"><?= $icoAviso ?><div><b>Si aparece un error del sistema</b>, anote el <b>código</b> que muestra, por ejemplo E-00042, y envíelo al Área de Epidemiología junto con lo que estaba haciendo.</div></div>
      </section>

<?php require __DIR__ . '/_fin.php'; ?>
