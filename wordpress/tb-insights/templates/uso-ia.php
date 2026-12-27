<?php
/**
 * Cuerpo de la declaración «Cómo usamos la IA» (art. 50 del Reglamento (UE) 2024/1689).
 * Se usa dentro del cuadro de diálogo de la página y en [tbi_uso_ia].
 * Texto fijo: se edita aquí. Pendiente de validación legal.
 * Los cambios respecto a la versión del 8/9/2026 llevan un comentario «CAMBIO».
 */
if (!defined('ABSPATH')) {
	exit;
}
$fecha = defined('TBI_USO_IA_FECHA') ? TBI_USO_IA_FECHA : '8 septiembre 2026';
$contact = tbi_contact();
?>
<p class="ins-dlg__meta"> Última actualización: <?php echo esc_html($fecha); ?> · Pendiente de validación legal </p>
<p> The Bridge Insights se elabora con un sistema automatizado basado en modelos de lenguaje. Lo contamos aquí con detalle, y no en una línea de letra pequeña, porque quien lee un análisis tiene derecho a saber cómo se ha hecho antes de decidir cuánto peso darle. El Reglamento (UE) 2024/1689 de inteligencia artificial nos obliga además a declararlo. </p>
<h3>Cómo se hace cada quincena</h3>
<!-- CAMBIO: de cinco a seis pasos; cita literal en la extracción, cálculo de variaciones por programa y comprobación automática independiente. -->
<p> El proceso es siempre el mismo y tiene seis pasos: </p>
<ul>
	<li><strong>Búsqueda.</strong> Un sistema automatizado rastrea las fuentes que vigilamos e identifica las publicaciones nuevas sobre mercado laboral tecnológico e inteligencia artificial. </li>
	<li><strong>Filtro.</strong> Descarta lo que no alcanza nuestro umbral de calidad editorial o queda fuera de ventana. Sobreviven institutos estadísticos, organismos internacionales, patronales y consultoras cuya metodología es pública. </li>
	<li><strong>Extracción.</strong> De cada informe que pasa el filtro saca las cifras relevantes, cada una con la frase literal de la fuente que la contiene, y las clasifica por vector de análisis y por ámbito geográfico, guardando el enlace al documento original. </li>
	<li><strong>Redacción.</strong> El mismo sistema escribe el contenido editorial del ciclo: el resumen del digest, los tres hallazgos destacados, el titular de portada y la lectura del dashboard. Las variaciones del dashboard no las calcula el modelo: las calcula un programa a partir de las lecturas publicadas. </li>
	<li><strong>Comprobación automática.</strong> Un segundo sistema, distinto del que ha escrito, abre cada fuente y comprueba que cada cifra está ahí y dice lo que el texto afirma. Un programa revisa además las reglas de estilo. Lo que no pasa estas comprobaciones vuelve a redacción o queda anotado para la revisión humana. </li>
	<li><strong>Revisión y publicación.</strong> Una persona de The Bridge lee el ciclo completo, con las anotaciones de la comprobación, y decide si sale. Hasta esa decisión, el contenido permanece sin publicar. </li>
</ul>
<p> Dicho sin rodeos: el texto que lees en esta sección, salvo la copy fija y las páginas legales, lo ha escrito una máquina y lo ha aprobado una persona. </p>
<h3>Las reglas que el sistema no puede saltarse</h3>
<p> Un modelo de lenguaje puede inventar una cifra con la misma soltura con la que reproduce una real. Por eso el sistema opera con restricciones que no dependen de su criterio: </p>
<ul>
	<li><strong>Ninguna cifra sin fuente.</strong> Todo número publicado procede de un informe identificado y enlazado. Si no hay fuente primaria, el dato no entra, aunque parezca correcto. </li>
	<!-- CAMBIO: regla nueva. -->
	<li><strong>Quien comprueba no es quien escribe.</strong> La verificación de las cifras la hace un sistema que no ha participado en la redacción, para que el trabajo no se corrija a sí mismo. </li>
	<li><strong>Las contradicciones se muestran, no se resuelven.</strong> Cuando dos fuentes solventes discrepan, publicamos ambas y lo explicamos, en lugar de quedarnos con la que encaja mejor en el relato. </li>
	<li><strong>Las series se actualizan al ritmo de quien las publica.</strong> El dashboard indica la fecha de cada lectura y señala aquellas cuya siguiente entrega ya debería haber salido, para que puedas distinguir un dato lento de un dato olvidado. </li>
	<li><strong>Los datos no se retocan.</strong> No redondeamos al alza, no reencuadramos series para que la tendencia se lea mejor, y no cambiamos el periodo de comparación para obtener una cifra más vistosa. </li>
</ul>
<h3>Qué no hacemos con IA</h3>
<!-- CAMBIO: la versión del subdominio decía «no hay analítica ni cookies de seguimiento». En thebridge.tech eso no es cierto (Google Tag Manager), así que se remite a la política del sitio. Revisar con legal. -->
<p> No generamos datos sintéticos ni estimaciones propias que puedan confundirse con mediciones. No producimos imágenes, gráficos ni citas de personas con IA. No usamos la IA para analizar ni perfilar a quienes leen esta sección; el uso de cookies en thebridge.tech se explica en la <a href="/politica-privacidad-y-cookies">política de privacidad y cookies</a>. Y no usamos IA para redactar estas páginas legales. </p>
<h3>Los límites, dichos por nosotros</h3>
<p> Un sistema así tiene puntos débiles conocidos, y preferimos nombrarlos: </p>
<ul>
	<li> Un modelo puede <strong>malinterpretar el matiz de un informe</strong>: confundir intención declarada con hecho consumado, o tratar como equivalentes dos series que miden cosas distintas. La comprobación automática reduce este riesgo, pero también la hace un modelo. </li>
	<li> La <strong>selección de fuentes acarrea un sesgo</strong>. Vigilamos más fuentes anglosajonas y españolas que de otros mercados, y las que publican con frecuencia mensual pesan más en el relato que las anuales, simplemente porque aparecen más. </li>
	<!-- CAMBIO: límite nuevo. -->
	<li> Algunas fuentes no se dejan leer de forma automática. Cuando eso ocurre, la comprobación se hace contra la versión oficial que sí se puede leer (un resumen o una nota de prensa del propio organismo) y queda anotado para la revisión humana. </li>
	<li> La revisión humana <strong>comprueba la coherencia y el encuadre</strong>, y verifica los datos destacados contra su fuente. No es una auditoría estadística de cada informe citado. </li>
</ul>
<p> Nada de esto excusa un error. Lo decimos para que sepas qué tipo de fallo es plausible aquí, y con qué ojo conviene leernos. </p>
<h3>Quién responde</h3>
<p> La responsabilidad editorial de todo lo publicado en esta sección es de <strong>The Bridge</strong>. Que el borrador lo escriba un sistema automático no traslada esa responsabilidad a nadie más, ni al proveedor de los modelos ni a las fuentes citadas. Si algo está mal publicado aquí, el error es nuestro. </p>
<h3>Errores y correcciones</h3>
<p> Si encuentras un dato incorrecto, una cita mal atribuida o un enlace que no sostiene lo que decimos, escríbenos a <a href="mailto:<?php echo esc_attr($contact); ?>"><?php echo esc_html($contact); ?></a>. Corregimos en el ciclo siguiente. Cuando el error afecte a la conclusión de un análisis, no lo sustituimos en silencio: dejamos constancia de qué decía antes y qué dice ahora. </p>
<h3>Marco normativo</h3>
<p> Esta declaración responde al artículo 50 del Reglamento (UE) 2024/1689 sobre inteligencia artificial, que exige informar de que un contenido publicado ha sido generado artificialmente. Lo declaramos aunque el contenido pasa por revisión humana y editorial bajo nuestra responsabilidad, porque nos parece que la excepción prevista en la norma no es motivo suficiente para no contarlo. </p>
<h3>Cambios en esta declaración</h3>
<p> Este texto describe cómo funciona el sistema hoy, no cómo nos gustaría que funcionase. Si cambiamos el proceso, actualizamos esta página y su fecha de última actualización antes de publicar el primer ciclo elaborado de otra forma. </p>
