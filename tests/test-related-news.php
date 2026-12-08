<?php
/**
 * A SZEducate_Related_News tiszta logikájának (azonosító-normalizálás, kapcsolat-különbség,
 * Loop Grid post__in, Polylang-fordítások) és a "_related_news" virtuális láthatósági kulcs
 * önálló tesztje - nem kell hozzá WordPress.
 * Futtatás: php tests/test-related-news.php
 */
define( 'SZEDUCATE_RELATED_NEWS_TEST', true );
// A SZEducate_Elementor fájl a szokásos ABSPATH-védőt használja.
define( 'ABSPATH', __DIR__ . '/' );

// --- WordPress / Polylang / Elementor nélküli tesztkörnyezet: minimális pótlások ---
$GLOBALS['test_post_id']      = 0;
$GLOBALS['test_translations'] = null;
$GLOBALS['test_news_count']   = 0;

function get_the_ID() { return $GLOBALS['test_post_id']; }
function pll_get_post_translations( $id ) { return $GLOBALS['test_translations']; }

require __DIR__ . '/../includes/class-szeducate-related-news.php';

// A láthatóság-osztály a darabszámot a SZEducate_Related_News::count_published()-től kéri -
// ez a teszt a szabály-oldalt vizsgálja, ezért a DB-s lekérdezést itt nem futtatjuk: a
// valódi osztályt kiegészítő tesztdublőr nem lehetséges (már be van töltve), ezért a
// viselkedést a tiszta függvényeken és a get_rule_value() elágazásán át ellenőrizzük.
require __DIR__ . '/../includes/class-szeducate-elementor.php';

$failures = 0;
$count    = 0;

function check( $name, $got, $expected ) {
	global $failures, $count;
	$count++;
	if ( $got !== $expected ) {
		$failures++;
		echo "HIBA: $name (kapott: " . var_export( $got, true ) . ", elvárt: " . var_export( $expected, true ) . ")\n";
	}
}

// --- normalize_course_ids ---
check( 'nem tömb -> üres', SZEducate_Related_News::normalize_course_ids( 'x' ), array() );
check( 'üres tömb', SZEducate_Related_News::normalize_course_ids( array() ), array() );
check( 'számjegyes stringek egésszé', SZEducate_Related_News::normalize_course_ids( array( '12', '7' ) ), array( 12, 7 ) );
check( 'egész számok maradnak', SZEducate_Related_News::normalize_course_ids( array( 5, 9 ) ), array( 5, 9 ) );
check( 'duplikáció kiszűrve, sorrend marad', SZEducate_Related_News::normalize_course_ids( array( '3', '4', '3', 4 ) ), array( 3, 4 ) );
check( '0 és negatív eldobva', SZEducate_Related_News::normalize_course_ids( array( '0', '-5', 0, -2 ) ), array() );
check( 'részben számjegyes ("12abc") eldobva', SZEducate_Related_News::normalize_course_ids( array( '12abc', '1.5', ' 8', '9' ) ), array( 9 ) );
check( 'tömb / null / bool érték eldobva', SZEducate_Related_News::normalize_course_ids( array( array( 1 ), null, true, '4' ) ), array( 4 ) );

// --- plan_meta_changes ---
check( 'nincs változás', SZEducate_Related_News::plan_meta_changes( array( '1', '2' ), array( 1, 2 ) ), array( 'add' => array(), 'delete' => array() ) );
check( 'hozzáadás + törlés', SZEducate_Related_News::plan_meta_changes( array( '1', '2' ), array( 2, 3 ) ), array( 'add' => array( 3 ), 'delete' => array( 1 ) ) );
check( 'mind törlődik (üres új lista)', SZEducate_Related_News::plan_meta_changes( array( '4', '5' ), array() ), array( 'add' => array(), 'delete' => array( 4, 5 ) ) );
check( 'üres meglévőre minden hozzáadódik', SZEducate_Related_News::plan_meta_changes( array(), array( 6, 7 ) ), array( 'add' => array( 6, 7 ), 'delete' => array() ) );
check( 'false / null meglévő = üres', SZEducate_Related_News::plan_meta_changes( false, array( 1 ) ), array( 'add' => array( 1 ), 'delete' => array() ) );

// --- resolve_loop_ids ---
check( 'kapcsolt hírek, nincs saját post__in', SZEducate_Related_News::resolve_loop_ids( array( 10, 11 ), array() ), array( 10, 11 ) );
check( 'nincs kapcsolt hír -> [0] (nem "minden hír")', SZEducate_Related_News::resolve_loop_ids( array(), array() ), array( 0 ) );
check( 'saját Include-lal metszet', SZEducate_Related_News::resolve_loop_ids( array( 10, 11, 12 ), array( 11, 99 ) ), array( 11 ) );
check( 'üres metszet -> [0]', SZEducate_Related_News::resolve_loop_ids( array( 10 ), array( 99 ) ), array( 0 ) );
check( 'post__in nem tömb (pl. "") -> nincs metszés', SZEducate_Related_News::resolve_loop_ids( array( 10 ), '' ), array( 10 ) );

// --- course_ids_with_translations (Polylang) ---
$GLOBALS['test_translations'] = array( 'hu' => 10, 'en' => 20 );
check( 'Polylang: képzés + fordításai', SZEducate_Related_News::course_ids_with_translations( 10 ), array( 10, 20 ) );
$GLOBALS['test_translations'] = array( 'hu' => 10 );
check( 'Polylang: nincs fordítás, nincs duplikáció', SZEducate_Related_News::course_ids_with_translations( 10 ), array( 10 ) );
$GLOBALS['test_translations'] = false;
check( 'Polylang: nem tömb válasz -> csak a képzés', SZEducate_Related_News::course_ids_with_translations( 10 ), array( 10 ) );
check( 'érvénytelen ID -> üres', SZEducate_Related_News::course_ids_with_translations( 0 ), array() );

// --- A virtuális "_related_news" kulcs a láthatósági szabályokban ---
$el       = new SZEducate_Elementor();
$matches  = new ReflectionMethod( 'SZEducate_Elementor', 'sz_rule_matches' );
$matches->setAccessible( true );
$rule = function ( $value, $rule, $target = '' ) use ( $el, $matches ) {
	return $matches->invoke( $el, $value, $rule, $target );
};

check( 'kulcs-név', SZEducate_Elementor::RELATED_NEWS_KEY, '_related_news' );
// get_rule_value: 0 hír = '' (üres), >0 = darabszám szövegként. A DB-s számlálót itt a
// nem-virtuális ág ellenőrzésével és a szabály-oldali szemantikával fedjük le.
$value = new ReflectionMethod( 'SZEducate_Elementor', 'get_rule_value' );
$value->setAccessible( true );
check( 'nem virtuális kulcs a course_data-ból', $value->invoke( $el, 'szak', array( 'szak' => 'Gépész' ) ), 'Gépész' );
check( 'hiányzó nem virtuális kulcs = üres', $value->invoke( $el, 'nincs', array() ), '' );
$GLOBALS['test_post_id'] = 0;
check( 'virtuális kulcs képzés-oldal nélkül = üres (nem hiba)', $value->invoke( $el, '_related_news', array() ), '' );

check( '0 hír ("") -> ÜRES igaz', $rule( '', 'empty' ), true );
check( '0 hír ("") -> NEM ÜRES hamis', $rule( '', 'not_empty' ), false );
check( '3 hír ("3") -> ÜRES hamis (a szekció látszik)', $rule( '3', 'empty' ), false );
check( '3 hír ("3") -> NEM ÜRES igaz', $rule( '3', 'not_empty' ), true );
check( '3 hír ("3") -> IGAZ', $rule( '3', 'is_true' ), true );
check( '0 hír ("") -> IGAZ hamis', $rule( '', 'is_true' ), false );
check( '3 hír -> EGYENLŐ 3', $rule( '3', 'equals', '3' ), true );

if ( $failures > 0 ) {
	echo "\n$failures / $count teszt BUKOTT.\n";
	exit( 1 );
}
echo "Minden teszt rendben ($count).\n";
