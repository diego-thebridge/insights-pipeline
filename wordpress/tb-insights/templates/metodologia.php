<?php
/** Sección «Cómo lo hacemos». Texto fijo: se edita aquí. Variables: $uso_ia_url, $contact. */
if (!defined('ABSPATH')) {
	exit;
}
?>
<section class="tbi-method">
	<p class="tbi-kicker">Cómo lo hacemos</p>
	<h2 class="tbi-h2">Una metodología repetible y auditable</h2>
	<p class="tbi-intro">Una tesis por ciclo, cuatro vectores y una fuente citable para cada cifra.</p>
	<div class="tbi-method-grid">
		<p>Un sistema automatizado, construido sobre modelos de lenguaje, lee cada dos semanas las fuentes que vigilamos, indexa las publicaciones nuevas y descarta lo que no sea Tier A o B publicado en los últimos 15 días. Ese mismo sistema redacta el digest, los tres hallazgos y el titular de cada quincena. Ningún dato entra a la página sin una URL externa verificable.</p>
		<p>Un segundo sistema, independiente del que escribe, abre cada fuente y comprueba que la cifra está ahí y dice lo que el texto afirma. Lo que no cuadra queda anotado para la revisión humana.</p>
		<p>Clasificamos cada publicación por vector (V1 Demanda, V2 Salarios, V3 AI Impact, V4 Training) y por scope geográfico. Lo que medimos en el dashboard son series declaradas por los propios publishers, no agregados nuestros.</p>
		<p>Cuando una fuente contradice otra, las dejamos ambas y lo explicamos en el digest. No hay síntesis editorial sin contraste.</p>
	</div>
	<div class="tbi-ai-note">
		<p class="tbi-kicker">Uso de IA</p>
		<p>Conviene decirlo claro: el texto de esta página está generado con IA. Las cifras, las fuentes y los enlaces son reales y verificables uno a uno, que es lo único que no delegamos, y cada quincena una persona de The Bridge revisa el ciclo antes de publicarlo. La responsabilidad editorial es nuestra.</p>
		<p>Si encuentras un error, escríbenos a <a href="mailto:<?php echo esc_attr($contact); ?>"><?php echo esc_html($contact); ?></a> y lo corregimos en el ciclo siguiente. <a href="<?php echo esc_url($uso_ia_url); ?>">Cómo usamos la IA, en detalle</a></p>
	</div>
</section>
