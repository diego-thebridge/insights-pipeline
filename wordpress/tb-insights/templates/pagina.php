<?php
/**
 * Página completa de The Bridge Insights. Es la maqueta que estaba publicada en
 * thebridge.tech/insights (widget HTML de Elementor), con los datos fijos
 * sustituidos por los del JSON del pipeline. Las clases y el CSS son los suyos.
 *
 * Variables: $c (ciclo), $metrics, $pubs (publicaciones), $new (uids nuevos, como claves).
 */
if (!defined('ABSPATH')) {
	exit;
}
$arrow_right = '<svg class="tb-btn__arrow" viewBox="0 0 32 32" fill="none" aria-hidden="true" focusable="false"><path d="M25.9977 15.8139L18.7627 23.6277L17.4893 22.4701L22.8722 16.6821H6V14.9746H22.8722L17.4893 9.18655L18.7627 8L25.9977 15.8139Z" fill="currentColor"></path></svg>';
$lr = $c['live_readout'] ?? array();
$n_pubs = count($pubs);
$n_new = count($new);
$findings = $c['findings'] ?? array();
$vectors = array_map('tbi_vector_short', $c['vectors_covered'] ?? array());
?>
<div id="tb-landing" class="tb-landing-content">
<!-- The Bridge Insights · plugin TB Insights · ciclo <?php echo esc_html($c['cycle_date']); ?> -->
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Inter+Tight:ital,wght@0,400..700;1,400..700&display=swap" rel="stylesheet">
<div class="ins-page"><div>

<section class="tb-pp-sp tb-pp-sp--full tb-lp-hero tb-lp-hero--noform">
	<img class="tb-pp-sp__bg" src="<?php echo esc_url(tbi_hero_image()); ?>" alt="Torres de oficinas de cristal vistas desde abajo" loading="eager" width="872" height="1163" fetchpriority="high">
	<div class="tb-pp-sp__veil" aria-hidden="true"></div>
	<div class="tb-pp-sp__in"><div class="tb-pp-sp__text">
		<span class="tb-pill tb-pill--web tb-pill--filled-white tb-pp-sp__when"><i aria-hidden="true"></i>The Bridge Insights · quincena <?php echo esc_html($c['issue']); ?></span>
		<h1 class="tb-pp-sp__title"><?php echo esc_html(tbi_headline_text($c['thesis_headline'])); ?></h1>
		<p class="tb-pp-sp__lead"><?php echo esc_html($c['hero_note']); ?></p>
		<div class="tb-pp-sp__ctas">
			<a class="tb-btn tb-btn--primary" href="#digest">Lee el digest de esta quincena<?php echo $arrow_right; ?></a>
			<a class="tb-btn tb-btn--secondary-inverse" href="#suscribete">Suscríbete al digest</a>
		</div>
	</div></div>
	<div class="tb-pp-sp__bar"><ul class="tb-pp-sp__card">
		<li><span class="tb-pp-reco__ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 3v18h18M7 15l4-4 3 3 5-6"></path></svg></span>
			<span><b><?php echo esc_html(trim(($lr['value'] ?? '') . ($lr['value_accent'] ?? ''))); ?></b><?php echo esc_html(($lr['label'] ?? '') . (!empty($lr['source']) ? ' (' . $lr['source'] . ')' : '')); ?></span></li>
		<li><span class="tb-pp-reco__ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 5h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zM3 10h18M8 3v4M16 3v4"></path></svg></span>
			<span><b>Cada quincena</b>Leemos, filtramos y sintetizamos los informes que definen el mercado laboral tecnológico</span></li>
		<li><span class="tb-pp-reco__ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0 0 12 3z"></path></svg></span>
			<span><b>Una tesis por ciclo</b>Cuatro vectores: demanda, salarios, impacto de la IA y formación</span></li>
		<li><span class="tb-pp-reco__ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 15a5 5 0 1 0 0-10 5 5 0 0 0 0 10zM8.5 13.5 7 21l5-3 5 3-1.5-7.5"></path></svg></span>
			<span><b>Una fuente citable</b><?php echo esc_html($n_pubs); ?> publicaciones en la librería, cada cifra con su enlace</span></li>
	</ul></div>
</section>

<main id="contenido">

<section id="digest" class="ins-sec"><div class="ins-wrap">
	<div class="ins-reveal tb-wb-head"><div>
		<span class="tb-pill tb-pill--web tb-pill--filled-white">Digest</span>
		<h2 class="tb-wb-head__title">Tres hallazgos y una tesis</h2>
	</div>
	<p class="tb-wb-head__lead">En este ciclo, <?php echo esc_html($n_new); ?> <?php echo $n_new === 1 ? 'publicación nueva pasó' : 'publicaciones nuevas pasaron'; ?> el filtro de frescura y tier. Los hallazgos seleccionados cubren los vectores <?php echo esc_html(tbi_join($vectors)); ?>.</p></div>
	<div class="ins-slot">
		<p class="ins-headline ins-reveal" data-paint><?php
			foreach (preg_split('/\s+/u', trim((string) $c['most_important_delta'])) as $w) {
				echo '<span>' . esc_html($w) . '</span> ';
			}
		?></p>
		<div class="ins-grid3">
		<?php foreach ($findings as $i => $f) : $pid = tbi_pub_id($f['publication_uid'] ?? ''); ?>
			<article class="ins-card ins-finding ins-reveal" style="--d:<?php echo (int) $i * 90; ?>ms">
				<span class="tb-wb-tag tb-wb-tag--grey"><?php echo esc_html(tbi_vector_short($f['vector']) . ' · ' . tbi_vector($f['vector'])); ?></span>
				<p class="ins-finding__stat"><?php echo esc_html($f['stat']); ?></p>
				<p class="ins-finding__unit"><?php echo esc_html($f['stat_unit']); ?></p>
				<h3 class="ins-finding__title"><?php echo esc_html($f['finding']); ?></h3>
				<p class="ins-finding__body"><?php echo esc_html($f['body']); ?></p>
				<p class="ins-finding__src">Fuente · <?php if ($pid && isset($pubs_by_id[$pid])) : ?><a href="#pub-<?php echo esc_attr($pid); ?>" data-pub="<?php echo esc_attr($pid); ?>"><?php echo esc_html($f['source_label']); ?></a><?php else : ?><a href="<?php echo esc_url($f['source_url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($f['source_label']); ?></a><?php endif; ?></p>
			</article>
		<?php endforeach; ?>
		</div>
		<aside class="ins-concl ins-reveal" aria-labelledby="ins-concl-t">
			<div class="ins-concl__head">
				<span class="tb-pill tb-pill--web tb-pill--outline-inverse">Conclusiones</span>
				<h3 class="ins-concl__title" id="ins-concl-t"><?php echo esc_html($c['callout']['tag'] ?? 'Las conclusiones de The Bridge'); ?></h3>
			</div>
			<div class="ins-concl__text"><?php
				foreach (preg_split('/\n\s*\n|\n/', (string) ($c['callout']['text'] ?? '')) as $p) {
					if (trim($p) !== '') {
						echo '<p>' . esc_html(trim($p)) . '</p>';
					}
				}
			?></div>
		</aside>
	</div>
</div></section>

<section id="dashboard" class="ins-sec ins-dark"><div class="ins-wrap">
	<div class="ins-reveal tb-wb-head tb-wb-head--dark"><div>
		<span class="tb-pill tb-pill--web tb-pill--outline-inverse">Living dashboard · <?php echo count($metrics); ?> métricas</span>
		<h2 class="tb-wb-head__title">Los números que vigilamos</h2>
	</div>
	<p class="tb-wb-head__lead">Cada serie se refresca al ritmo al que publica su fuente, no al de nuestro ciclo. El delta compara con la última lectura publicada de la misma serie, no con el ciclo anterior.</p></div>
	<div class="ins-slot">
		<div class="ins-filters ins-reveal" role="group" aria-label="Filtrar métricas por vector">
			<button type="button" class="ins-chip is-on" data-v="all" aria-pressed="true">Todas</button>
			<?php foreach (TBI_VECTORS as $k => $name) : ?>
			<button type="button" class="ins-chip" data-v="<?php echo esc_attr(strtolower(tbi_vector_short($k))); ?>" aria-pressed="false"><?php echo esc_html(tbi_vector_short($k) . ' · ' . $name); ?></button>
			<?php endforeach; ?>
		</div>
		<div class="ins-card ins-card--flat ins-table-wrap ins-reveal"><table class="ins-table">
			<caption class="ins-sr">Métricas del living dashboard</caption>
			<thead><tr><th scope="col">Vector</th><th scope="col">Métrica</th><th scope="col" class="num">Último</th><th scope="col" class="num">Anterior</th><th scope="col" class="num">Δ</th><th scope="col">Fuente</th><th scope="col">Fecha</th></tr></thead>
			<tbody>
			<?php foreach ($metrics as $m) : $v = tbi_vector_short($m['vector']); ?>
				<tr data-v="<?php echo esc_attr(strtolower($v)); ?>">
					<td data-l="Vector"><span class="tb-wb-tag tb-wb-tag--grey"><?php echo esc_html($v); ?></span></td>
					<th scope="row" class="ins-metric"><?php echo esc_html($m['name']); ?></th>
					<td class="num" data-l="Último"><b><?php echo esc_html(tbi_fmt($m['last'], $m['unit'])); ?></b></td>
					<td class="num prev" data-l="Anterior"><?php echo esc_html(tbi_fmt($m['prev'], $m['unit'])); ?></td>
					<td class="num" data-l="Δ"><?php echo tbi_delta_html($m); ?></td>
					<td class="src" data-l="Fuente"><?php echo esc_html($m['source']); ?></td>
					<td class="date" data-l="Fecha"><?php echo esc_html(tbi_short_date($m['date'])); ?><?php if (!empty($m['overdue'])) : ?><span class="ins-overdue">Pendiente de nueva edición</span><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table></div>
		<p class="ins-foot ins-reveal"><b>Metodología ·</b> Δ = diferencia absoluta entre la lectura actual y la inmediatamente anterior publicada de la misma serie por el mismo publisher. Unidades preservadas (pp = puntos porcentuales, % = porcentaje relativo). Series rolling 4-quarter cuando el publisher no declara YoY directo. Un guion en Δ significa que la serie tiene una sola lectura, no que no haya variado. Las series cuya siguiente entrega ya debería haber salido aparecen marcadas como pendientes.</p>
	</div>
</div></section>

<section id="libreria" class="ins-sec"><div class="ins-wrap">
	<div class="ins-reveal tb-wb-head"><div>
		<span class="tb-pill tb-pill--web tb-pill--filled-white">Librería de la industria</span>
		<h2 class="tb-wb-head__title">La fuente detrás de cada tesis</h2>
	</div>
	<p class="tb-wb-head__lead">Espejo público de nuestra base de Notion: <?php echo esc_html($n_pubs); ?> publicaciones vigentes, <?php echo esc_html($n_new); ?> <?php echo $n_new === 1 ? 'añadida' : 'añadidas'; ?> esta quincena. Filtra por vector, publisher y tier, o busca por título o país.</p></div>
	<div class="ins-slot">
		<div class="ins-card ins-libbar ins-reveal">
			<label class="ins-search"><span class="ins-sr">Buscar en la librería</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg><input type="search" data-f="q" placeholder="Buscar por título, publisher o país"></label>
			<label class="ins-sel"><span class="ins-sr">Publisher</span><select data-f="p"><option value="">Publisher · todos</option>
				<?php foreach (tbi_publishers($pubs) as $p) : ?><option><?php echo esc_html($p); ?></option><?php endforeach; ?>
			</select></label>
			<label class="ins-sel"><span class="ins-sr">Vector</span><select data-f="v"><option value="">Vector · todos</option>
				<?php foreach (TBI_VECTORS as $k => $name) : ?><option value="<?php echo esc_attr(strtolower(tbi_vector_short($k))); ?>"><?php echo esc_html(tbi_vector_short($k) . ' · ' . $name); ?></option><?php endforeach; ?>
			</select></label>
			<label class="ins-sel"><span class="ins-sr">Tier</span><select data-f="tier"><option value="">Tier · todos</option><option value="A">Tier A</option><option value="B">Tier B</option></select></label>
		</div>
		<p class="ins-libmeta"><span data-count></span><span data-page></span></p>
		<div class="ins-card ins-liblist" data-list aria-live="polite"></div>
		<div class="ins-pager">
			<button type="button" class="tb-btn tb-btn--secondary tb-btn--sm" data-prev>Anterior</button><span data-showing></span>
			<button type="button" class="tb-btn tb-btn--secondary tb-btn--sm" data-next>Siguiente<svg class="tb-btn__arrow" aria-hidden="true" focusable="false" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M25.9977 15.8139L18.7627 23.6277L17.4893 22.4701L22.8722 16.6821H6V14.9746H22.8722L17.4893 9.18655L18.7627 8L25.9977 15.8139Z" fill="currentColor"></path></svg></button>
		</div>
		<noscript><ul><?php foreach ($pubs as $p) : ?><li><a href="<?php echo esc_url($p['url']); ?>"><?php echo esc_html($p['title']); ?></a></li><?php endforeach; ?></ul></noscript>
	</div>
</div></section>

<section id="metodo" class="ins-sec ins-dark"><div class="ins-wrap">
	<div class="ins-reveal tb-wb-head tb-wb-head--dark"><div>
		<span class="tb-pill tb-pill--web tb-pill--outline-inverse">Cómo lo hacemos</span>
		<h2 class="tb-wb-head__title">Una metodología repetible y auditable</h2>
	</div>
	<p class="tb-wb-head__lead">Una tesis por ciclo, cuatro vectores y una fuente citable para cada cifra.</p></div>
	<div class="ins-slot"><div class="ins-method ins-reveal">
		<div class="ins-card ins-method__text">
			<p>Un sistema automatizado, construido sobre modelos de lenguaje, lee cada dos semanas las fuentes que vigilamos, indexa las publicaciones nuevas y descarta lo que no sea <b>Tier A o B</b> publicado en los últimos 15 días. Ese mismo sistema redacta el digest, los tres hallazgos y el titular de cada quincena. Ningún dato entra a la página sin una URL externa verificable.</p>
			<!-- CAMBIO: párrafo nuevo sobre la comprobación independiente. -->
			<p>Un segundo sistema, independiente del que escribe, abre cada fuente y comprueba que la cifra está ahí y dice lo que el texto afirma. Lo que no cuadra queda anotado para la revisión humana.</p>
			<p>Clasificamos cada publicación por <b>vector</b> (V1 Demanda, V2 Salarios, V3 AI Impact, V4 Training) y por <b>scope geográfico</b>. Lo que medimos en el dashboard son series declaradas por los propios publishers, no agregados nuestros.</p>
			<p>Cuando una fuente contradice otra, las dejamos ambas y lo explicamos en el digest. No hay síntesis editorial sin contraste.</p>
		</div>
		<div class="ins-card ins-method__ai">
			<span class="tb-wb-tag tb-wb-tag--grey">Uso de IA</span>
			<p>Conviene decirlo claro: el texto de esta página está generado con IA. Las cifras, las fuentes y los enlaces son reales y verificables uno a uno, que es lo único que no delegamos, y cada quincena una persona de The Bridge revisa el ciclo antes de publicarlo. La responsabilidad editorial es nuestra.</p>
			<p>Si encuentras un error, escríbenos a <a href="mailto:<?php echo esc_attr(tbi_contact()); ?>"><?php echo esc_html(tbi_contact()); ?></a> y lo corregimos en el ciclo siguiente.</p>
			<a class="tb-btn tb-btn--dark" href="<?php echo esc_url(tbi_uso_ia_url()); ?>" data-dialog="ins-dlg-ia" aria-haspopup="dialog">Cómo usamos la IA, en detalle<?php echo $arrow_right; ?></a>
		</div>
	</div></div>
</div></section>

<section id="suscribete" class="ins-band"><div class="ins-wrap ins-band__in">
	<div class="ins-band__text">
		<span class="tb-pill tb-pill--web tb-pill--outline-inverse">Suscríbete</span>
		<h2 class="ins-band__title">Recibe el digest cada dos semanas</h2>
		<p class="ins-band__lead">Un email cada dos semanas con la tesis, las tres lecturas que la sostienen y los PDFs citables. Sin ruido.</p>
	</div>
	<div class="ins-sub">
		<div class="ins-hs" id="ins-hs-form"></div>
		<script charset="utf-8" src="https://js.hsforms.net/forms/embed/v2.js" data-no-optimize="1" data-no-defer="1" nowprocket></script>
		<script data-no-optimize="1" data-no-defer="1" nowprocket>(function(){var n=0;function go(){if(window.hbspt&&hbspt.forms){hbspt.forms.create({portalId:"5965645",formId:"<?php echo esc_js(tbi_hubspot_form()); ?>",region:"na1",target:"#ins-hs-form",css:""});}else if(n++<50){setTimeout(go,200);}}go();})();</script>
	</div>
</div></section>

</main>

<dialog class="ins-dlg" id="ins-dlg-ia" aria-labelledby="ins-dlg-ia-t">
	<div class="ins-dlg__head"><h2 class="ins-dlg__title" id="ins-dlg-ia-t">Cómo usamos la IA</h2><button type="button" class="tb-btn tb-btn--secondary tb-btn--sm" data-close>Cerrar</button></div>
	<div class="ins-dlg__body"><?php include __DIR__ . '/uso-ia.php'; ?></div>
</dialog>

</div></div>
<script data-no-optimize="1" data-no-defer="1" nowprocket>window.TBI_PUBS = <?php echo wp_json_encode($pubs_js); ?>;</script>
</div>
