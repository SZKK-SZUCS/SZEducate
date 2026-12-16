<?php
/**
 * A SZEducate_Seo tiszta logikájának (meta description összeállítás, webtérkép-szűrő)
 * önálló tesztje - nem kell hozzá WordPress.
 * Futtatás: php tests/test-seo.php
 */
define( 'SZEDUCATE_SEO_TEST', true );

require __DIR__ . '/../includes/class-szeducate-seo.php';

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

// --- build_description: forrásmező-sorrend ---
check( 'nem tömb -> üres', SZEducate_Seo::build_description( null ), '' );
check( 'nincs forrásmező -> üres', SZEducate_Seo::build_description( array( 'kar' => 'AK' ) ), '' );
check(
	'rövid bemutatás az első',
	SZEducate_Seo::build_description( array( 'leiras' => 'Hosszú leírás', 'kepzes_rovid_bemutatasa' => 'Rövid bemutatás' ) ),
	'Rövid bemutatás'
);
check(
	'üres / csak HTML mező átugorva',
	SZEducate_Seo::build_description( array( 'kepzes_rovid_bemutatasa' => '<p>&nbsp;</p>', 'leiras' => '<p>A leírás</p>' ) ),
	'A leírás'
);
check(
	'nem szöveg mező átugorva',
	SZEducate_Seo::build_description( array( 'kepzes_rovid_bemutatasa' => array( 'x' ), 'cta_szoveg' => 'Jelentkezz' ) ),
	'Jelentkezz'
);

// --- to_plain_text ---
check( 'bekezdések nem tapadnak össze', SZEducate_Seo::to_plain_text( '<p>Első.</p><p>Második.</p>' ), 'Első. Második.' );
check( 'entitás és nbsp', SZEducate_Seo::to_plain_text( 'A&nbsp;&amp;&nbsp;B &quot;C&quot;' ), 'A & B "C"' );
check( 'unicode nbsp és sortörés', SZEducate_Seo::to_plain_text( "A\u{00A0}\u{00A0}B\n\nC<br>D" ), 'A B C D' );

// --- truncate ---
check( 'rövid szöveg változatlan', SZEducate_Seo::truncate( 'Rövid szöveg', 155 ), 'Rövid szöveg' );
$long = str_repeat( 'képzés ', 40 );
$cut  = SZEducate_Seo::truncate( trim( $long ), 155 );
check( 'hossz legfeljebb 155', mb_strlen( $cut, 'UTF-8' ) <= 155, true );
check( 'szóhatáron vág + ellipszis', $cut, rtrim( mb_substr( trim( str_repeat( 'képzés ', 22 ) ), 0, 153 ) ) . '…' );
check( 'egyetlen óriásszó is vágódik', mb_strlen( SZEducate_Seo::truncate( str_repeat( 'á', 300 ), 155 ), 'UTF-8' ), 155 );
check( 'vessző nem marad az ellipszis előtt', SZEducate_Seo::truncate( 'aaaa bbbb, cccc dddd', 12 ), 'aaaa bbbb…' );

// --- webtérkép ---
$seo = new SZEducate_Seo();
check(
	'e-floating-buttons kimarad, a többi marad',
	array_keys( $seo->filter_sitemap_post_types( array( 'post' => 1, 'page' => 1, 'e-floating-buttons' => 1, 'sz_course' => 1 ) ) ),
	array( 'post', 'page', 'sz_course' )
);

echo "$count ellenőrzés, $failures hiba\n";
exit( $failures ? 1 : 0 );
