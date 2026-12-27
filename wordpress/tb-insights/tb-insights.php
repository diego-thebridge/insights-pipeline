<?php
/**
 * Plugin Name: TB Insights
 * Description: Pinta la página de The Bridge Insights (la maqueta publicada en thebridge.tech/insights) con los datos del JSON que publica el pipeline. Shortcodes: [tbi_insights] (página completa) y [tbi_uso_ia] (declaración de uso de IA, para una página aparte).
 * Version: 0.3.0
 * Author: The Bridge
 * Requires PHP: 7.4
 *
 * Configuración en wp-config.php:
 *   define('TBI_DATA_URL', 'https://storage.googleapis.com/tb-insights-data/v1');
 *   define('TBI_SECRET', 'el-mismo-valor-que-WP_REVALIDATE_SECRET');
 * Opcionales:
 *   define('TBI_USO_IA_FECHA', 'enero 2027');          // fecha de la declaración de uso de IA
 *   define('TBI_USO_IA_URL', '/insights/uso-de-ia/');  // enlace sin JavaScript a la declaración
 *   define('TBI_CONTACT', 'insights@thebridge.tech');
 *   define('TBI_HUBSPOT_FORM', '20d7d4f1-197f-418e-97c6-c780cf6c3f1d');
 *   define('TBI_HERO_IMAGE', 'https://thebridge.tech/wp-content/uploads/2026/12/insights-hero.webp');
 */

if (!defined('ABSPATH')) {
	exit;
}

const TBI_VERSION = '0.3.0';
const TBI_TTL = 6 * HOUR_IN_SECONDS;  // red de seguridad: el pipeline avisa al publicar

const TBI_VECTORS = array(
	'V1 Demand'    => 'Demanda',
	'V2 Salaries'  => 'Salarios',
	'V3 AI Impact' => 'AI Impact',
	'V4 Training'  => 'Training',
);

function tbi_opt($const, $default) {
	return defined($const) ? constant($const) : $default;
}
function tbi_data_url() {
	return rtrim(tbi_opt('TBI_DATA_URL', 'https://storage.googleapis.com/tb-insights-data/v1'), '/');
}
function tbi_uso_ia_url() {
	return tbi_opt('TBI_USO_IA_URL', '/insights/uso-de-ia/');
}
function tbi_contact() {
	return tbi_opt('TBI_CONTACT', 'insights@thebridge.tech');
}
function tbi_hubspot_form() {
	return tbi_opt('TBI_HUBSPOT_FORM', '20d7d4f1-197f-418e-97c6-c780cf6c3f1d');
}
function tbi_hero_image() {
	return tbi_opt('TBI_HERO_IMAGE', 'https://thebridge.tech/wp-content/uploads/2026/12/insights-hero.webp');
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
 * Formato (el mismo que usaba la página publicada)
 * ----------------------------------------------------------------------- */

const TBI_MESES = array('ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sept', 'oct', 'nov', 'dic');

function tbi_vector($v) {
	return TBI_VECTORS[$v] ?? $v;
}

function tbi_vector_short($v) {
	return strtok((string) $v, ' ');  // 'V1 Demand' → 'V1'
}

function tbi_join($items) {
	$items = array_values($items);
	if (count($items) < 2) {
		return implode('', $items);
	}
	$last = array_pop($items);
	return implode(', ', $items) . ' y ' . $last;
}

function tbi_headline_text($spans) {
	$t = '';
	foreach ((array) $spans as $s) {
		$t .= $s['text'] ?? '';
	}
	return trim(preg_replace('/\s+/u', ' ', $t));
}

function tbi_short_date($iso) {
	$p = explode('-', substr((string) $iso, 0, 10));
	return count($p) === 3 ? ((int) $p[2]) . ' ' . TBI_MESES[(int) $p[1] - 1] . ' ' . $p[0] : '';
}

function tbi_number($n) {
	$abs = abs((float) $n);
	$dec = (floor($abs) == $abs) ? 0 : (round($abs * 10) == $abs * 10 ? 1 : 2);
	return number_format($abs, $dec, ',', '.');
}

/** Valor con su unidad: «+27 pp», «−6,4%», «$132.500», «69M». Null → «–». */
function tbi_fmt($n, $unit, $signed = null) {
	if ($n === null) {
		return '–';
	}
	$signed = $signed ?? ($unit === 'pp');
	$sign = $n < 0 ? '−' : ($signed && $n > 0 ? '+' : '');
	$num = tbi_number($n);
	switch ($unit) {
		case 'pp':
			return $sign . $num . ' pp';
		case '%':
			return $sign . $num . '%';
		case 'USD':
			return $sign . '$' . $num;
		case 'M':
			return $sign . $num . 'M';
	}
	return $sign . $num;
}

function tbi_delta_html($m) {
	if ($m['delta'] === null) {
		return '<span class="ins-delta" title="una sola lectura">–<span class="ins-sr"> (una sola lectura)</span></span>';
	}
	$d = (float) $m['delta'];
	$unit = $m['unit_delta'] === '%' ? '%' : (in_array($m['unit'], array('pp', '%'), true) ? 'pp' : $m['unit']);
	$text = tbi_fmt($d, $unit, true);
	if ($d == 0) {
		return '<span class="ins-delta" title="sin cambios">' . esc_html($text) . '<span class="ins-sr"> (sin cambios)</span></span>';
	}
	$up = $d > 0;
	$path = $up
		? 'M16.6531 25.9977H14.9457V9.09661L9.15761 14.5084L8 13.2351L15.8139 6L23.6277 13.2351L22.4412 14.5084L16.6531 9.09661V25.9977Z'
		: 'M16.6531 6.00032H14.9457V22.9014L9.15761 17.4896L8 18.763L15.8139 25.998L23.6277 18.763L22.4412 17.4896L16.6531 22.9014V6.00032Z';
	$word = $up ? 'sube' : 'baja';
	return '<span class="ins-delta" title="' . $word . '"><svg class="ins-ico" aria-hidden="true" focusable="false" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="' . $path . '" fill="currentColor"></path></svg>'
		. esc_html($text) . '<span class="ins-sr"> (' . $word . ')</span></span>';
}

function tbi_pub_id($uid) {
	return $uid ? sanitize_title(str_replace(':', '-', $uid)) : '';
}

function tbi_publishers($pubs) {
	$list = array_unique(array_map(function ($p) { return $p['publisher']; }, $pubs));
	sort($list, SORT_NATURAL | SORT_FLAG_CASE);
	return $list;
}

/* --------------------------------------------------------------------------
 * Shortcodes
 * ----------------------------------------------------------------------- */

add_action('wp_enqueue_scripts', function () {
	wp_register_style('tbi', plugins_url('assets/insights.css', __FILE__), array(), TBI_VERSION);
	wp_register_script('tbi', plugins_url('assets/insights.js', __FILE__), array(), TBI_VERSION, true);
});

function tbi_insights() {
	$d = tbi_latest();
	if (empty($d['cycle'])) {
		return '<p>El último ciclo de Insights no está disponible en este momento.</p>';
	}
	wp_enqueue_style('tbi');
	wp_enqueue_script('tbi');

	$c = $d['cycle'];
	$metrics = $d['metrics'] ?? array();
	$pubs = $d['publications'] ?? array();
	$new = array_flip($c['publications_new'] ?? array());
	$pubs_by_id = array();
	$pubs_js = array();
	foreach ($pubs as $p) {
		$id = tbi_pub_id($p['uid']);
		$pubs_by_id[$id] = true;
		$pubs_js[] = array(
			'id'   => $id,
			't'    => $p['title'],
			'u'    => $p['url'],
			'p'    => $p['publisher'],
			'v'    => array_map(function ($v) { return strtolower(tbi_vector_short($v)); }, $p['vectors']),
			'tier' => $p['tier'],
			'g'    => $p['country_scope'] ?? array(),
			'd'    => substr((string) $p['publication_date'], 0, 10),
			'pdf'  => $p['pdf_url'] ?? '',
		);
	}

	ob_start();
	include __DIR__ . '/templates/pagina.php';
	return ob_get_clean();
}

/** La declaración completa, para una página aparte (enlace sin JavaScript). */
function tbi_uso_ia() {
	wp_enqueue_style('tbi');
	ob_start();
	echo '<div id="tb-landing" class="tb-landing-content"><div class="ins-page"><section class="ins-sec"><div class="ins-wrap"><div class="ins-dlg__body" style="max-width:760px">';
	echo '<h1 class="tb-wb-head__title">Cómo usamos la IA</h1>';
	include __DIR__ . '/templates/uso-ia.php';
	echo '</div></div></section></div></div>';
	return ob_get_clean();
}

add_shortcode('tbi_insights', 'tbi_insights');
add_shortcode('tbi_uso_ia', 'tbi_uso_ia');
