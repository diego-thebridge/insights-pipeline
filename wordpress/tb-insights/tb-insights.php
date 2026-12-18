<?php
/**
 * Plugin Name: TB Insights
 * Description: Pinta The Bridge Insights en WordPress a partir de los JSON que publica el pipeline. Shortcodes: [tbi_insights], [tbi_hero], [tbi_hallazgos], [tbi_dashboard], [tbi_libreria], [tbi_callout].
 * Version: 0.1.0
 * Author: The Bridge
 * Requires PHP: 7.4
 *
 * Configuración en wp-config.php:
 *   define('TBI_DATA_URL', 'https://storage.googleapis.com/tb-insights-data/v1');
 *   define('TBI_SECRET', 'el-mismo-valor-que-WP_REVALIDATE_SECRET');
 */

if (!defined('ABSPATH')) {
	exit;
}

const TBI_VERSION = '0.1.0';
const TBI_TTL = 6 * HOUR_IN_SECONDS;  // red de seguridad: el pipeline avisa al publicar

function tbi_data_url() {
	return rtrim(defined('TBI_DATA_URL') ? TBI_DATA_URL : 'https://storage.googleapis.com/tb-insights-data/v1', '/');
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
			rocket_clean_post($id);                         // WP Rocket
		}
		if (function_exists('litespeed_purge_single_post')) {
			litespeed_purge_single_post($id);               // LiteSpeed
		}
		do_action('w3tc_flush_post', $id);                  // W3 Total Cache
		do_action('sg_cachepress_purge_url', get_permalink($id)); // SiteGround
	}
	if (class_exists('\Elementor\Plugin')) {
		\Elementor\Plugin::$instance->files_manager->clear_cache();
	}
	do_action('tbi_purge', $pages);
}

/* --------------------------------------------------------------------------
 * Render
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

function tbi_date($iso) {
	$ts = strtotime((string) $iso);
	return $ts ? date_i18n('j \d\e F \d\e Y', $ts) : '';
}

function tbi_wrap($inner, $mod = '') {
	tbi_assets();
	return '<div class="tbi' . ($mod ? ' tbi--' . esc_attr($mod) : '') . '">' . $inner . '</div>';
}

function tbi_empty() {
	return tbi_wrap('<p class="tbi-empty">El último ciclo de Insights no está disponible en este momento.</p>');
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

const TBI_VECTORS = array(
	'V1 Demand'    => 'Demanda',
	'V2 Salaries'  => 'Salarios',
	'V3 AI Impact' => 'Impacto IA',
	'V4 Training'  => 'Formación',
);

function tbi_vector($v) {
	return TBI_VECTORS[$v] ?? $v;
}

function tbi_hero() {
	$d = tbi_latest();
	if (empty($d['cycle'])) {
		return tbi_empty();
	}
	$c = $d['cycle'];
	$lr = $c['live_readout'] ?? array();
	$h = '<section class="tbi-hero">';
	$h .= '<p class="tbi-kicker">Quincena ' . tbi_e($c['issue']) . ' · ' . tbi_e(tbi_date($c['cycle_date'])) . '</p>';
	$h .= '<h1 class="tbi-headline">' . tbi_render_headline($c['thesis_headline']) . '</h1>';
	$h .= '<p class="tbi-hero-note">' . tbi_e($c['hero_note']) . '</p>';
	if (!empty($lr['value'])) {
		$h .= '<div class="tbi-readout"><span class="tbi-readout-label">' . tbi_e($lr['label']) . '</span>'
			. '<span class="tbi-readout-value">' . tbi_e($lr['value']) . '<span class="tbi-accent">' . tbi_e($lr['value_accent'] ?? '') . '</span></span>'
			. '<span class="tbi-source">' . tbi_e($lr['source']) . '</span></div>';
	}
	$h .= '</section>';
	return tbi_wrap($h, 'dark');
}

function tbi_hallazgos() {
	$d = tbi_latest();
	if (empty($d['cycle']['findings'])) {
		return tbi_empty();
	}
	$h = '<section class="tbi-findings">';
	foreach ($d['cycle']['findings'] as $f) {
		$h .= '<article class="tbi-finding">'
			. '<p class="tbi-vector">' . tbi_e(tbi_vector($f['vector'])) . '</p>'
			. '<p class="tbi-stat">' . tbi_e($f['stat']) . '</p>'
			. '<p class="tbi-stat-unit">' . tbi_e($f['stat_unit']) . '</p>'
			. '<h3 class="tbi-finding-title">' . tbi_e($f['finding']) . '</h3>'
			. '<p class="tbi-body">' . tbi_e($f['body']) . '</p>'
			. '<p class="tbi-source"><a href="' . esc_url($f['source_url']) . '" target="_blank" rel="noopener">' . tbi_e($f['source_label']) . '</a></p>'
			. '</article>';
	}
	$h .= '</section>';
	return tbi_wrap($h, 'dark');
}

function tbi_callout() {
	$d = tbi_latest();
	$c = $d['cycle']['callout'] ?? null;
	if (!$c) {
		return '';
	}
	$h = '<aside class="tbi-callout"><p class="tbi-callout-tag">' . tbi_e($c['tag']) . '</p>'
		. '<p class="tbi-callout-text">' . tbi_e($c['text']) . '</p></aside>';
	return tbi_wrap($h, 'dark');
}

function tbi_fmt($n, $unit) {
	if ($n === null) {
		return '—';
	}
	$num = number_format_i18n((float) $n, (floor($n) == $n) ? 0 : 1);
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

function tbi_dashboard() {
	$d = tbi_latest();
	if (empty($d['metrics'])) {
		return tbi_empty();
	}
	$h = '<section class="tbi-dashboard"><h2 class="tbi-h2">Dashboard vivo</h2><div class="tbi-metrics">';
	foreach ($d['metrics'] as $m) {
		$delta = '';
		if ($m['delta'] !== null) {
			$sign = $m['delta'] > 0 ? '+' : '';
			$du = $m['unit_delta'] ?: ($m['unit'] === 'pp' || $m['unit'] === '%' ? ' pp' : '');
			$delta = '<span class="tbi-delta">Δ ' . $sign . tbi_e(number_format_i18n((float) $m['delta'], 1)) . tbi_e($du === '%' ? '%' : $du) . '</span>';
		}
		$h .= '<div class="tbi-metric' . (!empty($m['overdue']) ? ' is-overdue' : '') . '">'
			. '<p class="tbi-vector">' . tbi_e(tbi_vector($m['vector'])) . '</p>'
			. '<p class="tbi-metric-name">' . tbi_e($m['name']) . '</p>'
			. '<p class="tbi-metric-value">' . tbi_e(tbi_fmt($m['last'], $m['unit'])) . ' ' . $delta . '</p>'
			. '<p class="tbi-source">' . tbi_e($m['source']) . ' · ' . tbi_e(tbi_date($m['date']))
			. (!empty($m['overdue']) ? ' · <span class="tbi-overdue">pendiente de nueva edición</span>' : '') . '</p>'
			. '</div>';
	}
	$h .= '</div></section>';
	return tbi_wrap($h, 'dark');
}

function tbi_libreria($atts) {
	$a = shortcode_atts(array('limit' => 200), $atts);
	$d = tbi_latest();
	if (empty($d['publications'])) {
		return tbi_empty();
	}
	$h = '<section class="tbi-library" data-tbi-library><h2 class="tbi-h2">Librería</h2>'
		. '<div class="tbi-filters" role="group" aria-label="Filtrar por vector"><button type="button" class="is-active" data-filter="">Todo</button>';
	foreach (TBI_VECTORS as $k => $label) {
		$h .= '<button type="button" data-filter="' . esc_attr($k) . '">' . tbi_e($label) . '</button>';
	}
	$h .= '<button type="button" data-filter="tier-A">Solo Tier A</button></div><ul class="tbi-pubs">';
	foreach (array_slice($d['publications'], 0, (int) $a['limit']) as $p) {
		$tags = array_merge($p['vectors'], array('tier-' . $p['tier']));
		$h .= '<li class="tbi-pub" id="pub-' . esc_attr(sanitize_title($p['uid'])) . '" data-tags="' . esc_attr(implode('|', $tags)) . '">'
			. '<p class="tbi-pub-meta">' . tbi_e($p['publisher']) . ' · ' . tbi_e(tbi_date($p['publication_date'])) . ' · Tier ' . tbi_e($p['tier']) . '</p>'
			. '<a class="tbi-pub-title" href="' . esc_url($p['url']) . '" target="_blank" rel="noopener">' . tbi_e($p['title']) . '</a>'
			. '<p class="tbi-pub-abstract">' . tbi_e($p['abstract']) . '</p></li>';
	}
	$h .= '</ul></section>';
	return tbi_wrap($h, 'dark');
}

function tbi_insights() {
	return tbi_hero() . tbi_hallazgos() . tbi_callout() . tbi_dashboard() . tbi_libreria(array());
}

add_shortcode('tbi_insights', 'tbi_insights');
add_shortcode('tbi_hero', 'tbi_hero');
add_shortcode('tbi_hallazgos', 'tbi_hallazgos');
add_shortcode('tbi_callout', 'tbi_callout');
add_shortcode('tbi_dashboard', 'tbi_dashboard');
add_shortcode('tbi_libreria', 'tbi_libreria');
