<?php
/**
 * Plugin Name: TB Insights
 * Description: Pinta The Bridge Insights en WordPress a partir de los JSON que publica el pipeline. Shortcodes: [tbi_insights], [tbi_hero], [tbi_hallazgos], [tbi_callout], [tbi_dashboard], [tbi_libreria], [tbi_metodologia], [tbi_uso_ia].
 * Version: 0.2.1
 * Author: The Bridge
 * Requires PHP: 7.4
 *
 * Configuración en wp-config.php:
 *   define('TBI_DATA_URL', 'https://storage.googleapis.com/tb-insights-data/v1');
 *   define('TBI_SECRET', 'el-mismo-valor-que-WP_REVALIDATE_SECRET');
 *   define('TBI_USO_IA_URL', '/insights/uso-de-ia/');   // página donde va [tbi_uso_ia]
 *   define('TBI_CONTACT', 'insights@thebridge.tech');
 */

if (!defined('ABSPATH')) {
	exit;
}

const TBI_VERSION = '0.2.1';
const TBI_TTL = 6 * HOUR_IN_SECONDS;  // red de seguridad: el pipeline avisa al publicar

const TBI_VECTORS = array(
	'V1 Demand'    => 'Demanda',
	'V2 Salaries'  => 'Salarios',
	'V3 AI Impact' => 'AI Impact',
	'V4 Training'  => 'Training',
);

function tbi_data_url() {
	return rtrim(defined('TBI_DATA_URL') ? TBI_DATA_URL : 'https://storage.googleapis.com/tb-insights-data/v1', '/');
}

function tbi_uso_ia_url() {
	return defined('TBI_USO_IA_URL') ? TBI_USO_IA_URL : '/insights/uso-de-ia/';
}

function tbi_contact() {
	return defined('TBI_CONTACT') ? TBI_CONTACT : 'insights@thebridge.tech';
}

/* --------------------------------------------------------------------------
 * Datos: caché con transient + última copia buena (si el bucket falla, la
 * página sigue mostrando el último ciclo en lugar de quedarse vacía).
 * ----------------------------------------------------------------------- */

function tbi_fetch($file, $force = false) {
	$key = 'tbi_' . md5($file);
	if (!$force) {
		$cached = get_transient($key);
		if (is_array($cached)) {
			return $cached;
		}
	}
	$res = wp_remote_get(tbi_data_url() . '/' . $file . '?t=' . time(), array('timeout' => 8));
	$data = null;
	if (!is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200) {
		$data = json_decode(wp_remote_retrieve_body($res), true);
	}
	if (is_array($data) && (($data['schema_version'] ?? '1') === '1')) {
		set_transient($key, $data, TBI_TTL);
		update_option('tbi_lastgood_' . md5($file), $data, false);
		return $data;
	}
	$fallback = get_option('tbi_lastgood_' . md5($file));
	return is_array($fallback) ? $fallback : null;
}

function tbi_latest() {
	static $data = null;
	if ($data === null) {
		$data = tbi_fetch('latest.json') ?: array();
	}
	return $data;
}

/* --------------------------------------------------------------------------
 * Endpoint de refresco: el pipeline lo llama al publicar.
 * POST /wp-json/tb-insights/v1/revalidate  con cabecera X-TBI-Secret
 * ----------------------------------------------------------------------- */

add_action('rest_api_init', function () {
	register_rest_route('tb-insights/v1', '/revalidate', array(
		'methods'             => 'POST',
		'permission_callback' => function (WP_REST_Request $req) {
			return defined('TBI_SECRET') && TBI_SECRET !== ''
				&& hash_equals(TBI_SECRET, (string) $req->get_header('x-tbi-secret'));
		},
		'callback'            => function () {
			$data = tbi_fetch('latest.json', true);
			if (!$data) {
				return new WP_REST_Response(array('ok' => false, 'error' => 'No se pudo leer latest.json'), 502);
			}
			tbi_purge_page_cache();
			return array('ok' => true, 'cycle' => $data['cycle']['cycle_date'] ?? null);
		},
	));
});

/**
 * Vacía la caché de las páginas que usan los shortcodes. Cubre los plugins de
 * caché más comunes; si usáis otro, engancha tu purga al hook 'tbi_purge'.
 */
function tbi_purge_page_cache() {
	$pages = get_posts(array('post_type' => 'page', 's' => '[tbi_', 'fields' => 'ids', 'numberposts' => 20));
	$pages = array_merge($pages, get_posts(array('post_type' => 'page', 'meta_key' => '_elementor_data', 'meta_compare' => 'LIKE', 'meta_value' => 'tbi_', 'fields' => 'ids', 'numberposts' => 20)));
	foreach (array_unique($pages) as $id) {
		clean_post_cache($id);
		if (function_exists('rocket_clean_post')) {
			rocket_clean_post($id);                                // WP Rocket
		}
		if (function_exists('litespeed_purge_single_post')) {
			litespeed_purge_single_post($id);                      // LiteSpeed
		}
		do_action('w3tc_flush_post', $id);                         // W3 Total Cache
		do_action('sg_cachepress_purge_url', get_permalink($id));  // SiteGround
	}
	if (class_exists('\Elementor\Plugin')) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	do_action('tbi_purge', $pages);
}

/* --------------------------------------------------------------------------
 * Utilidades de render
 * ----------------------------------------------------------------------- */

add_action('wp_enqueue_scripts', function () {
	wp_register_style('tbi', plugins_url('assets/tb-insights.css', __FILE__), array(), TBI_VERSION);
	wp_register_script('tbi', plugins_url('assets/tb-insights.js', __FILE__), array(), TBI_VERSION, true);
});

function tbi_assets() {
	wp_enqueue_style('tbi');
	wp_enqueue_script('tbi');
}

function tbi_e($v) {
	return esc_html((string) $v);
}

function tbi_date($iso, $format = 'j \d\e F \d\e Y') {
	$ts = strtotime((string) $iso);
	return $ts ? date_i18n($format, $ts) : '';
}

function tbi_wrap($inner, $mod = 'dark', $id = '') {
	tbi_assets();
	return '<div class="tbi tbi--' . esc_attr($mod) . '"' . ($id ? ' id="' . esc_attr($id) . '"' : '') . '>' . $inner . '</div>';
}

function tbi_empty() {
	return tbi_wrap('<p class="tbi-empty">El último ciclo de Insights no está disponible en este momento.</p>');
}

function tbi_vector($v) {
	return TBI_VECTORS[$v] ?? $v;
}

function tbi_vector_short($v) {
	return strtok((string) $v, ' ');  // 'V1 Demand' → 'V1'
}

function tbi_render_headline($spans) {
	$out = '';
	foreach ((array) $spans as $s) {
		$text = nl2br(esc_html($s['text'] ?? ''));
		$em = $s['emphasis'] ?? 'none';
		if ($em === 'accent') {
			$out .= '<em class="tbi-accent">' . $text . '</em>';
		} elseif ($em === 'underline') {
			$out .= '<span class="tbi-underline">' . $text . '</span>';
		} else {
			$out .= $text;
		}
	}
	return $out;
}

function tbi_num($n, $decimals = null) {
	if ($n === null) {
		return '–';
	}
	$d = $decimals ?? ((floor($n) == $n) ? 0 : 1);
	return number_format_i18n((float) $n, $d);
}

function tbi_fmt($n, $unit) {
	if ($n === null) {
		return '–';
	}
	$num = tbi_num($n);
	switch ($unit) {
		case '%':
			return $num . '%';
		case 'pp':
			return $num . ' pp';
		case 'USD':
			return '$' . $num;
		case 'M':
			return $num . ' M';
	}
	return $num;
}

function tbi_template($name, $vars = array()) {
	ob_start();
	extract($vars, EXTR_SKIP);
	include __DIR__ . '/templates/' . $name . '.php';
	return ob_get_clean();
}

/* --------------------------------------------------------------------------
 * Secciones
 * ----------------------------------------------------------------------- */

function tbi_hero($atts = array()) {
	$a = shortcode_atts(array('readout' => 'no'), $atts);
	$d = tbi_latest();
	if (empty($d['cycle'])) {
		return tbi_empty();
	}
	$c = $d['cycle'];
	$h = '<section class="tbi-hero">';
	$h .= '<p class="tbi-kicker">Quincena ' . tbi_e($c['issue']) . ' · ' . tbi_e(tbi_date($c['cycle_date'])) . '</p>';
	$h .= '<h1 class="tbi-headline">' . tbi_render_headline($c['thesis_headline']) . '</h1>';
	$h .= '<p class="tbi-hero-note">' . tbi_e($c['hero_note']) . '</p>';
	$lr = $c['live_readout'] ?? array();
	if ($a['readout'] === 'si' && !empty($lr['value'])) {
		$h .= '<div class="tbi-readout"><span class="tbi-readout-label">' . tbi_e($lr['label']) . '</span>'
			. '<span class="tbi-readout-value">' . tbi_e($lr['value']) . '<span class="tbi-accent">' . tbi_e($lr['value_accent'] ?? '') . '</span></span>'
			. '<span class="tbi-source">' . tbi_e($lr['source']) . '</span></div>';
	}
	$h .= '</section>';
	return tbi_wrap($h, 'dark', 'tbi-hero');
}

function tbi_hallazgos() {
	$d = tbi_latest();
	if (empty($d['cycle']['findings'])) {
		return tbi_empty();
	}
	$c = $d['cycle'];
	$n_new = count($c['publications_new'] ?? array());
	$vectors = array_map('tbi_vector_short', $c['vectors_covered'] ?? array());
	$last = array_pop($vectors);
	$vlist = $vectors ? implode(', ', $vectors) . ' y ' . $last : $last;

	$h = '<section class="tbi-digest"><p class="tbi-kicker">Digest</p><h2 class="tbi-h2">Tres hallazgos y una tesis</h2>';
	$h .= '<p class="tbi-intro">En este ciclo, ' . tbi_e($n_new) . ' ' . ($n_new === 1 ? 'publicación nueva pasó' : 'publicaciones nuevas pasaron')
		. ' el filtro de frescura y tier. Los hallazgos seleccionados cubren los vectores ' . tbi_e($vlist) . '.</p>';
	if (!empty($c['digest_summary'])) {
		$h .= '<ul class="tbi-summary">';
		foreach ($c['digest_summary'] as $line) {
			$h .= '<li>' . tbi_e($line) . '</li>';
		}
		$h .= '</ul>';
	}
	$h .= '<div class="tbi-findings">';
	foreach ($c['findings'] as $f) {
		$h .= '<article class="tbi-finding">'
			. '<p class="tbi-vector">' . tbi_e(tbi_vector_short($f['vector']) . ' · ' . tbi_vector($f['vector'])) . '</p>'
			. '<p class="tbi-stat">' . tbi_e($f['stat']) . '</p>'
			. '<p class="tbi-stat-unit">' . tbi_e($f['stat_unit']) . '</p>'
			. '<h3 class="tbi-finding-title">' . tbi_e($f['finding']) . '</h3>'
			. '<p class="tbi-body">' . tbi_e($f['body']) . '</p>'
			. '<p class="tbi-source">Fuente · <a href="' . esc_url($f['source_url']) . '" target="_blank" rel="noopener">' . tbi_e($f['source_label']) . '</a></p>'
			. '</article>';
	}
	$h .= '</div></section>';
	return tbi_wrap($h, 'dark', 'tbi-digest');
}

function tbi_callout() {
	$d = tbi_latest();
	$c = $d['cycle']['callout'] ?? null;
	if (!$c) {
		return '';
	}
	$paras = '';
	foreach (preg_split('/\n\s*\n|\n/', (string) $c['text']) as $p) {
		if (trim($p) !== '') {
			$paras .= '<p class="tbi-callout-text">' . tbi_e($p) . '</p>';
		}
	}
	$h = '<aside class="tbi-callout"><p class="tbi-kicker">Conclusiones</p><h3 class="tbi-callout-tag">' . tbi_e($c['tag']) . '</h3>' . $paras . '</aside>';
	return tbi_wrap($h, 'dark');
}

function tbi_vector_filters($label) {
	$h = '<div class="tbi-filters" role="group" aria-label="' . esc_attr($label) . '"><button type="button" class="is-active" data-vector="">Todas</button>';
	foreach (TBI_VECTORS as $k => $name) {
		$h .= '<button type="button" data-vector="' . esc_attr($k) . '">' . tbi_e(tbi_vector_short($k) . ' · ' . $name) . '</button>';
	}
	return $h . '</div>';
}

function tbi_dashboard() {
	$d = tbi_latest();
	if (empty($d['metrics'])) {
		return tbi_empty();
	}
	$m_all = $d['metrics'];
	$h = '<section class="tbi-dashboard" data-tbi-dashboard>'
		. '<p class="tbi-kicker">Living dashboard · ' . count($m_all) . ' métricas</p>'
		. '<h2 class="tbi-h2">Los números que vigilamos</h2>'
		. '<p class="tbi-intro">Cada serie se refresca al ritmo al que publica su fuente, no al de nuestro ciclo. El delta compara con la última lectura publicada de la misma serie, y las series cuya siguiente entrega ya debería haber salido aparecen marcadas.</p>'
		. tbi_vector_filters('Filtrar métricas por vector')
		. '<div class="tbi-metrics">';
	foreach ($m_all as $m) {
		$delta = '';
		if ($m['delta'] !== null) {
			$dir = $m['delta'] > 0 ? 'up' : ($m['delta'] < 0 ? 'down' : 'flat');
			$word = array('up' => 'sube', 'down' => 'baja', 'flat' => 'sin cambios')[$dir];
			$arrow = array('up' => '▲', 'down' => '▼', 'flat' => '■')[$dir];
			$du = $m['unit_delta'] ?: (in_array($m['unit'], array('pp', '%'), true) ? ' pp' : '');
			$sign = $m['delta'] > 0 ? '+' : '';
			$delta = '<span class="tbi-delta tbi-delta--' . $dir . '"><span aria-hidden="true">' . $arrow . '</span> '
				. tbi_e($sign . tbi_num($m['delta'], 1) . ($du === '%' ? '%' : $du))
				. ' <span class="tbi-sr">(' . $word . ')</span></span>';
		}
		$h .= '<div class="tbi-metric' . (!empty($m['overdue']) ? ' is-overdue' : '') . '" data-vector="' . esc_attr($m['vector']) . '">'
			. '<p class="tbi-vector">' . tbi_e(tbi_vector_short($m['vector'])) . '</p>'
			. '<p class="tbi-metric-name">' . tbi_e($m['name']) . '</p>'
			. '<p class="tbi-metric-value">' . tbi_e(tbi_fmt($m['last'], $m['unit'])) . '</p>'
			. $delta
			. '<p class="tbi-source">' . tbi_e($m['source']) . ' · ' . tbi_e(tbi_date($m['date'], 'M Y'))
			. (!empty($m['overdue']) ? '<br><span class="tbi-overdue">Pendiente de nueva edición</span>' : '') . '</p>'
			. '</div>';
	}
	$h .= '</div></section>';
	return tbi_wrap($h, 'dark', 'tbi-dashboard');
}

function tbi_libreria($atts = array()) {
	$a = shortcode_atts(array('por_pagina' => 10), $atts);
	$d = tbi_latest();
	if (empty($d['publications'])) {
		return tbi_empty();
	}
	$pubs = $d['publications'];
	$new = array_flip($d['cycle']['publications_new'] ?? array());
	$publishers = array_unique(array_map(function ($p) { return $p['publisher']; }, $pubs));
	sort($publishers, SORT_NATURAL | SORT_FLAG_CASE);

	$h = '<section class="tbi-library" data-tbi-library data-per-page="' . (int) $a['por_pagina'] . '">'
		. '<p class="tbi-kicker">Librería de la industria</p>'
		. '<h2 class="tbi-h2">La fuente detrás de cada tesis</h2>'
		. '<p class="tbi-intro">Espejo público de nuestra base de publicaciones: ' . count($pubs) . ' publicaciones vigentes, '
		. count($new) . ' añadidas esta quincena. Filtra por vector, publisher y tier, o busca por título.</p>'
		. '<div class="tbi-library-controls">'
		. '<label class="tbi-field"><span>Buscar en la librería</span><input type="search" data-search placeholder="Título, publisher o tema"></label>'
		. '<label class="tbi-field"><span>Publisher</span><select data-publisher><option value="">Todos</option>';
	foreach ($publishers as $pub) {
		$h .= '<option value="' . esc_attr($pub) . '">' . tbi_e($pub) . '</option>';
	}
	$h .= '</select></label><label class="tbi-field"><span>Vector</span><select data-vector-select><option value="">Todos</option>';
	foreach (TBI_VECTORS as $k => $name) {
		$h .= '<option value="' . esc_attr($k) . '">' . tbi_e(tbi_vector_short($k) . ' · ' . $name) . '</option>';
	}
	$h .= '</select></label><label class="tbi-field"><span>Tier</span><select data-tier><option value="">Todos</option><option value="A">A</option><option value="B">B</option><option value="C">C</option></select></label>'
		. '</div><p class="tbi-count" data-count aria-live="polite"></p><ul class="tbi-pubs">';
	foreach ($pubs as $p) {
		$is_new = isset($new[$p['uid']]);
		$search = strtolower($p['title'] . ' ' . $p['publisher'] . ' ' . $p['abstract']);
		$h .= '<li class="tbi-pub" id="pub-' . esc_attr(sanitize_title($p['uid'])) . '"'
			. ' data-publisher="' . esc_attr($p['publisher']) . '"'
			. ' data-vectors="' . esc_attr(implode('|', $p['vectors'])) . '"'
			. ' data-tier="' . esc_attr($p['tier']) . '"'
			. ' data-search="' . esc_attr($search) . '">'
			. '<p class="tbi-pub-meta">' . ($is_new ? '<span class="tbi-badge">Nueva</span>' : '')
			. tbi_e($p['publisher']) . ' · ' . tbi_e(tbi_date($p['publication_date'])) . ' · Tier ' . tbi_e($p['tier'])
			. ' · ' . tbi_e(implode(', ', array_map('tbi_vector_short', $p['vectors']))) . '</p>'
			. '<a class="tbi-pub-title" href="' . esc_url($p['url']) . '" target="_blank" rel="noopener">' . tbi_e($p['title']) . '</a>'
			. '<p class="tbi-pub-abstract">' . tbi_e($p['abstract']) . '</p></li>';
	}
	$h .= '</ul><nav class="tbi-pager" aria-label="Paginación de la librería"><button type="button" data-prev>Anterior</button><span data-page></span><button type="button" data-next>Siguiente</button></nav></section>';
	return tbi_wrap($h, 'dark', 'tbi-libreria');
}

function tbi_metodologia() {
	return tbi_wrap(tbi_template('metodologia', array('uso_ia_url' => tbi_uso_ia_url(), 'contact' => tbi_contact())), 'dark', 'tbi-metodologia');
}

function tbi_uso_ia() {
	return tbi_wrap(tbi_template('uso-ia', array('contact' => tbi_contact())), 'light', 'tbi-uso-ia');
}

function tbi_insights() {
	return tbi_hero() . tbi_hallazgos() . tbi_callout() . tbi_dashboard() . tbi_libreria() . tbi_metodologia();
}

add_shortcode('tbi_insights', 'tbi_insights');
add_shortcode('tbi_hero', 'tbi_hero');
add_shortcode('tbi_hallazgos', 'tbi_hallazgos');
add_shortcode('tbi_callout', 'tbi_callout');
add_shortcode('tbi_dashboard', 'tbi_dashboard');
add_shortcode('tbi_libreria', 'tbi_libreria');
add_shortcode('tbi_metodologia', 'tbi_metodologia');
add_shortcode('tbi_uso_ia', 'tbi_uso_ia');
