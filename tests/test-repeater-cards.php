<?php
/**
 * A Repeater widget "Kártyák (szerepekkel)" elrendezésének (render_role_cards) és az `image`
 * almező kimenetének önálló tesztje - nem kell hozzá WordPress / Elementor: a szükséges
 * WP-függvényeket és az Elementor osztályokat minimálisan pótolja.
 *
 * FONTOS korlát: a wp_kses itt csak egy egyszerű pótlás (nem a valódi szűrő), ezért a
 * kses-viselkedést ez a teszt nem bizonyítja; a markup-szerkezetet, a szerep-leképezést, az
 * üres-sor szabályokat, az escape-elést és a link / gomb / videó ágakat ellenőrzi.
 * Futtatás: php tests/test-repeater-cards.php
 */
// --- Elementor pótlások ---
namespace Elementor {
	class Controls_Manager {
		const TAB_CONTENT = 'content'; const TAB_STYLE = 'style'; const SELECT = 'select';
		const SWITCHER = 'switcher'; const TEXT = 'text'; const NUMBER = 'number'; const HEADING = 'heading';
		const RAW_HTML = 'raw'; const COLOR = 'color'; const SLIDER = 'slider'; const DIMENSIONS = 'dimensions';
		const CHOOSE = 'choose';
	}
	class Group_Control_Typography { public static function get_type() { return 'typography'; } }
	class Group_Control_Border { public static function get_type() { return 'border'; } }
	class Group_Control_Box_Shadow { public static function get_type() { return 'box_shadow'; } }
	class Widget_Base {
		public $controls = array();
		public function __call( $n, $a ) {
			if ( in_array( $n, array( 'add_control', 'add_responsive_control' ), true ) ) {
				$this->controls[ $a[0] ] = isset( $a[1] ) ? $a[1] : array();
			}
		}
		public function call_register_controls() { $this->register_controls(); }
	}
	class Editor { public $edit = false; public function is_edit_mode() { return $this->edit; } }
	class Plugin { public static $instance; public $editor; }
}

namespace {

define( 'ABSPATH', __DIR__ . '/' );
// A widget a SZEDUCATE_PLUGIN_DIR-ből tölti be a Kliens-osztályt (valódi adatbázis-kapcsolattal) és
// a videó-segédet: ideiglenes könyvtárba tesszük a Kliens-pótlást + a valódi videó-segédet.
$sz_tmp = sys_get_temp_dir() . '/szeducate-test-' . getmypid() . '/';
mkdir( $sz_tmp . 'includes', 0777, true );
copy( dirname( __DIR__ ) . '/includes/class-szeducate-video-embed.php', $sz_tmp . 'includes/class-szeducate-video-embed.php' );
file_put_contents( $sz_tmp . 'includes/class-szeducate-client.php', "<?php
class SZEducate_Client { public static function get_course_data_for_post( \$id ) { return \$GLOBALS['t_course']; } }
" );
register_shutdown_function( function () use ( $sz_tmp ) {
	@unlink( $sz_tmp . 'includes/class-szeducate-video-embed.php' );
	@unlink( $sz_tmp . 'includes/class-szeducate-client.php' );
	@rmdir( $sz_tmp . 'includes' );
	@rmdir( $sz_tmp );
} );
define( 'SZEDUCATE_PLUGIN_DIR', $sz_tmp );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );

\Elementor\Plugin::$instance         = new \Elementor\Plugin();
\Elementor\Plugin::$instance->editor = new \Elementor\Editor();

// --- WP pótlások ---
$GLOBALS['t_post_id']    = 77;
$GLOBALS['t_schema']     = '[]';
$GLOBALS['t_course']     = array();
$GLOBALS['t_oembed']     = '';
$GLOBALS['t_transients'] = array();

function get_option( $k, $d = false ) { return 'szeducate_local_schema' === $k ? $GLOBALS['t_schema'] : $d; }
function get_the_ID() { return $GLOBALS['t_post_id']; }
function get_post_type( $id = 0 ) { return 'sz_course'; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $u ) {
	$u = trim( (string) $u );
	if ( '' === $u || preg_match( '/^\s*(javascript|data|vbscript):/i', $u ) ) { return ''; }
	return htmlspecialchars( $u, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( $u ) { return esc_url( $u ) === '' ? '' : trim( (string) $u ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_kses( $s, $allowed ) { return (string) $s; } // pótlás: NEM a valódi szűrő
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function home_url() { return 'https://wp-test.example.org'; }
function sanitize_html_class( $c ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function get_transient( $k ) { return isset( $GLOBALS['t_transients'][ $k ] ) ? $GLOBALS['t_transients'][ $k ] : false; }
function set_transient( $k, $v, $e ) { $GLOBALS['t_transients'][ $k ] = $v; return true; }
function wp_oembed_get( $url, $args = array() ) { return $GLOBALS['t_oembed']; }

require __DIR__ . '/../includes/widgets/class-szeducate-repeater-widget.php';

$failures = 0;
$count    = 0;
function check( $name, $cond ) {
	global $failures, $count;
	$count++;
	if ( ! $cond ) { $failures++; echo "HIBA: $name\n"; }
}

$subs = array(
	array( 'key' => 'kep',    'label' => 'Kép',    'type' => 'image' ),
	array( 'key' => 'cim',    'label' => 'Cím',    'type' => 'text' ),
	array( 'key' => 'alcim',  'label' => 'Alcím',  'type' => 'text' ),
	array( 'key' => 'szoveg', 'label' => 'Szöveg', 'type' => 'richtext' ),
	array( 'key' => 'url',    'label' => 'URL',    'type' => 'url' ),
	array( 'key' => 'gomb',   'label' => 'Gomb',   'type' => 'text' ),
	array( 'key' => 'video',  'label' => 'Videó',  'type' => 'url' ),
);
$GLOBALS['t_schema'] = json_encode( array( array( 'fields' => array( array( 'key' => 'projektek', 'label' => 'Projektek', 'type' => 'repeater', 'sub_fields' => $subs ) ) ) ) );

$widget = new SZEducate_Repeater_Widget();
$rm = new ReflectionMethod( $widget, 'render_role_cards' );
$rm->setAccessible( true );
$rid = new ReflectionMethod( $widget, 'role_control_id' );
$rid->setAccessible( true );

// A szerep-leképezést a widget-beállításokból olvassa; itt a vezérlő-azonosítókkal adjuk meg.
$settings = function ( $map, $extra = array() ) use ( $rid, $widget ) {
	$s = array( 'layout' => 'role_cards' );
	foreach ( $map as $role => $key ) { $s[ $rid->invoke( $widget, $role, 'projektek' ) ] = $key; }
	return array_merge( $s, $extra );
};
$render = function ( $settings ) use ( $rm, $widget, $subs ) {
	ob_start();
	$rm->invoke( $widget, $settings, 'projektek', $subs );
	return ob_get_clean();
};

$full_map = array( 'image' => 'kep', 'title' => 'cim', 'subtitle' => 'alcim', 'text' => 'szoveg', 'link' => 'url', 'button' => 'gomb', 'video' => 'video' );

// --- Vezérlők: minden repeaterhez + szerephez külön vezérlő, feltételhez kötve ---
$widget->call_register_controls();
$ctl = $widget->controls[ $rid->invoke( $widget, 'image', 'projektek' ) ] ?? null;
check( 'szerep-vezérlő létrejön a repeaterhez', is_array( $ctl ) );
check( 'szerep-vezérlő feltétele: layout + repeater', isset( $ctl['condition']['layout'] ) && 'role_cards' === $ctl['condition']['layout'] && 'projektek' === $ctl['condition']['repeater_field_key'] );
check( 'szerep-vezérlő opciói az almezőkből', isset( $ctl['options']['cim'] ) && isset( $ctl['options']['kep'] ) && isset( $ctl['options'][''] ) );
check( 'az alapértelmezett elrendezés a régi táblázat', 'table' === $widget->controls['layout']['default'] );
check( 'a régi "cards" érték megmaradt', isset( $widget->controls['layout']['options']['cards'] ) && isset( $widget->controls['layout']['options']['role_cards'] ) );

// --- Üres repeater: nincs kimenet ---
$GLOBALS['t_course'] = array( 'projektek' => array() );
check( 'üres repeater = nincs kimenet', '' === $render( $settings( $full_map ) ) );
$GLOBALS['t_course'] = array();
check( 'hiányzó repeater = nincs kimenet', '' === $render( $settings( $full_map ) ) );
$GLOBALS['t_course'] = array( 'projektek' => array() );
check( 'üres repeater + empty_text', false !== strpos( $render( $settings( $full_map, array( 'empty_text' => 'Nincs adat' ) ) ), 'Nincs adat' ) );
check( 'szerep nélkül nincs kimenet', '' === $render( $settings( array() ) ) );

// --- Üres sor nem renderel, a kitöltött igen ---
$GLOBALS['t_course'] = array( 'projektek' => array(
	array( 'kep' => '', 'cim' => '', 'alcim' => '', 'szoveg' => '', 'url' => 'https://a.hu', 'gomb' => 'Tovább', 'video' => '' ),
	array( 'kep' => 'https://x.hu/a.jpg', 'cim' => 'Első <b>projekt</b>', 'alcim' => 'Alcím', 'szoveg' => '<p>Leírás</p>', 'url' => 'https://a.hu/p', 'gomb' => '', 'video' => '' ),
) );
$out = $render( $settings( $full_map, array( 'role_button_fixed' => 'Tovább' ) ) );
check( 'csak link + gomb a sorban: nem kártya', 1 === substr_count( $out, '<article' ) );
// A CSS / JS oldalanként (kérésenként) egyszer íródik ki - az első kártyás kimenetben van.
check( 'alap CSS + szkript kiírva, 0 specificitású :where()', false !== strpos( $out, '<style id="szeducate-cards-css">' ) && false !== strpos( $out, ':where(.szeducate-card)' ) && false !== strpos( $out, '<script id="szeducate-cards-js">' ) );
check( 'carousel: reduced-motion kezelés a CSS-ben és a JS-ben', false !== strpos( $out, '@media (prefers-reduced-motion:reduce)' ) && false !== strpos( $out, "(prefers-reduced-motion: reduce)" ) );
check( 'BEM osztályok', false !== strpos( $out, 'class="szeducate-cards szeducate-cards--grid"' ) && false !== strpos( $out, 'szeducate-card__title' ) && false !== strpos( $out, 'szeducate-card__img' ) && false !== strpos( $out, 'szeducate-card__btn' ) );
check( 'kép lazy + esc_url', false !== strpos( $out, '<img class="szeducate-card__img" src="https://x.hu/a.jpg"' ) && false !== strpos( $out, 'loading="lazy"' ) );
check( 'alt a címből, címkék nélkül', false !== strpos( $out, 'alt="Első projekt"' ) );
check( 'cím escape-elve (nincs nyers <b>)', false !== strpos( $out, 'Első &lt;b&gt;projekt&lt;/b&gt;' ) );
check( 'fix gomb felirat, ha a sorban üres', false !== strpos( $out, '>Tovább</a>' ) );
check( 'külső link új lapon, noopener', false !== strpos( $out, 'target="_blank" rel="noopener noreferrer"' ) );
check( 'szöveg kses-es ágon át', false !== strpos( $out, '<div class="szeducate-card__text">' ) );

// --- Link gomb-felirat nélkül: a cím lesz a link ---
$GLOBALS['t_course'] = array( 'projektek' => array( array( 'cim' => 'Cím', 'url' => 'https://wp-test.example.org/belso', 'gomb' => '' ) ) );
$out = $render( $settings( array( 'title' => 'cim', 'link' => 'url', 'button' => 'gomb' ) ) );
check( 'felirat nélkül a cím link', false !== strpos( $out, '<a href="https://wp-test.example.org/belso">Cím</a>' ) );
check( 'saját oldal link: nincs target', false === strpos( $out, 'target=' ) );
check( 'gomb nincs felirat nélkül', false === strpos( $out, 'szeducate-card__btn' ) );

// --- Gomb felirat link nélkül: nincs gomb ---
$GLOBALS['t_course'] = array( 'projektek' => array( array( 'cim' => 'Cím', 'url' => '', 'gomb' => 'Tovább' ) ) );
$out = $render( $settings( array( 'title' => 'cim', 'link' => 'url', 'button' => 'gomb' ) ) );
check( 'link nélkül nincs gomb', false === strpos( $out, 'szeducate-card__btn' ) );

// --- Veszélyes URL-ek ---
$GLOBALS['t_course'] = array( 'projektek' => array( array( 'kep' => 'javascript:alert(1)', 'cim' => 'X', 'url' => 'javascript:alert(2)', 'gomb' => 'Go' ) ) );
$out = $render( $settings( array( 'image' => 'kep', 'title' => 'cim', 'link' => 'url', 'button' => 'gomb' ) ) );
check( 'javascript: kép-URL nem kerül ki', false === strpos( $out, 'javascript:' ) && false === strpos( $out, '<img' ) );
check( 'javascript: link nem kerül ki', false === strpos( $out, 'javascript:' ) && false === strpos( $out, 'szeducate-card__btn' ) );

// --- Videó: lejátszó-gomb + <template>, csak ha van lejátszható markup ---
$GLOBALS['t_oembed'] = '<iframe src="https://www.youtube.com/embed/abc" width="1280" height="720"></iframe>';
$GLOBALS['t_course'] = array( 'projektek' => array( array( 'cim' => 'Videós', 'video' => 'https://youtu.be/abc' ) ) );
$out = $render( $settings( array( 'title' => 'cim', 'video' => 'video' ) ) );
check( 'videó: lejátszó-gomb', false !== strpos( $out, 'szeducate-card__play' ) );
check( 'videó: iframe csak <template>-ben', preg_match( '#<template class="szeducate-card__player">.*<iframe.*</template>#s', $out ) === 1 && 1 === substr_count( $out, '<iframe' ) );
check( 'videó: csak-videó média-osztály', false !== strpos( $out, 'szeducate-card__media--video-only' ) );
$GLOBALS['t_oembed'] = '';
$GLOBALS['t_transients'] = array();
$GLOBALS['t_course'] = array( 'projektek' => array( array( 'cim' => 'Nincs lejátszó', 'video' => 'https://pelda.hu/oldal' ) ) );
$out = $render( $settings( array( 'title' => 'cim', 'video' => 'video' ) ) );
check( 'nem lejátszható videó-URL: nincs gomb', false === strpos( $out, 'szeducate-card__play' ) );
$GLOBALS['t_course'] = array( 'projektek' => array( array( 'cim' => 'Fájl', 'video' => 'https://pelda.hu/a.mp4' ) ) );
$out = $render( $settings( array( 'title' => 'cim', 'video' => 'video' ) ) );
check( 'közvetlen .mp4: natív <video> a template-ben', false !== strpos( $out, '<video controls' ) && false !== strpos( $out, 'szeducate-card__play' ) );

// --- Carousel jelölők ---
$GLOBALS['t_course'] = array( 'projektek' => array( array( 'cim' => 'A' ), array( 'cim' => 'B' ), array( 'cim' => 'C' ), array( 'cim' => 'D' ) ) );
$out = $render( $settings( array( 'title' => 'cim' ), array( 'role_mode' => 'carousel', 'role_autoplay' => 'yes', 'role_arrows' => 'yes', 'role_first_delay' => 3, 'role_interval' => 2 ) ) );
check( 'carousel: osztály + adatok (3 mp / 2 mp)', false !== strpos( $out, 'szeducate-cards--carousel' ) && false !== strpos( $out, 'data-autoplay="1" data-first-delay="3000" data-interval="2000"' ) );
check( 'carousel: Előző / Következő gomb', false !== strpos( $out, 'szeducate-cards__arrow--prev' ) && false !== strpos( $out, 'szeducate-cards__arrow--next' ) );
check( 'a CSS / JS nem íródik ki másodszor', false === strpos( $out, '<style id="szeducate-cards-css">' ) );
$out = $render( $settings( array( 'title' => 'cim' ), array( 'role_mode' => 'carousel', 'role_autoplay' => '', 'role_arrows' => '' ) ) );
check( 'carousel: autoplay kikapcsolva, nyilak nélkül', false !== strpos( $out, 'data-autoplay="0"' ) && false === strpos( $out, 'szeducate-cards__arrow--prev"' ) );
$out = $render( $settings( array( 'title' => 'cim' ) ) );
check( 'rács módban nincs carousel-adat és nyíl', false === strpos( $out, 'data-autoplay' ) && false === strpos( $out, 'szeducate-cards__nav' ) );

// --- Szerkesztő: mintakártyák adat nélkül ---
\Elementor\Plugin::$instance->editor->edit = true;
$GLOBALS['t_course'] = array( 'projektek' => array() );
$out = $render( $settings( $full_map ) );
check( 'szerkesztő: mintakártyák + jelzés', 3 === substr_count( $out, '<article' ) && false !== strpos( $out, 'Mintakártyák' ) );
$out = $render( $settings( array() ) );
check( 'szerkesztő: szerep nélkül útmutató', false !== strpos( $out, 'Rendeld hozzá' ) );
\Elementor\Plugin::$instance->editor->edit = false;

// --- Táblázat / régi kártya: az `image` almező cellája ---
$cell = new ReflectionMethod( $widget, 'render_cell_value' );
$cell->setAccessible( true );
$img_def = array( 'key' => 'kep', 'type' => 'image' );
check( 'image cella: <img lazy>', false !== strpos( $cell->invoke( $widget, 'https://x.hu/k.png', $img_def, 'Alt szöveg' ), 'loading="lazy"' ) );
check( 'image cella: alt', false !== strpos( $cell->invoke( $widget, 'https://x.hu/k.png', $img_def, 'Alt szöveg' ), 'alt="Alt szöveg"' ) );
check( 'image cella: üres alt alapból', false !== strpos( $cell->invoke( $widget, 'https://x.hu/k.png', $img_def ), 'alt=""' ) );
check( 'image cella: üres érték = üres', '' === $cell->invoke( $widget, '', $img_def ) );
check( 'image cella: nem string / veszélyes = üres', '' === $cell->invoke( $widget, array( 'x' ), $img_def ) && '' === $cell->invoke( $widget, 'javascript:alert(1)', $img_def ) );
check( 'meglévő típusok változatlanok (text)', 'a &amp; b' === $cell->invoke( $widget, 'a & b', array( 'key' => 'x', 'type' => 'text' ) ) );

$ra = new ReflectionMethod( $widget, 'row_alt' );
$ra->setAccessible( true );
check( 'row_alt: első szöveges almező', 'Cím' === $ra->invoke( $widget, array( 'kep' => 'u', 'cim' => 'Cím' ), $subs ) );
check( 'row_alt: nincs szöveg = üres', '' === $ra->invoke( $widget, array( 'kep' => 'u' ), $subs ) );

if ( $failures > 0 ) {
	echo "\n$failures / $count teszt BUKOTT.\n";
	exit( 1 );
}
echo "Minden teszt rendben ($count).\n";

} // namespace
