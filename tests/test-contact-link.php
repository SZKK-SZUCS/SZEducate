<?php
/**
 * A SZEducate_Contact_Link::classify (e-mail / telefonszám / URL felismerés) önálló tesztje - nem kell hozzá WordPress.
 * Futtatás: php tests/test-contact-link.php
 */
define( 'SZEDUCATE_CONTACT_LINK_TEST', true );
require __DIR__ . '/../includes/class-szeducate-contact-link.php';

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

function c( $v ) {
	return SZEducate_Contact_Link::classify( $v );
}

// --- e-mail ---
check( 'e-mail', c( 'kapcsolat@sze.hu' ), array( 'kind' => 'email', 'value' => 'kapcsolat@sze.hu', 'scheme' => 'mailto:' ) );
check( 'e-mail körüli szóköz', c( "  kapcsolat@sze.hu \n" ), array( 'kind' => 'email', 'value' => 'kapcsolat@sze.hu', 'scheme' => 'mailto:' ) );
check( 'e-mail + jel', c( 'nev+tag@sze.hu' )['kind'], 'email' );

// --- telefonszám ---
check( 'nemzetközi, szóközökkel', c( '+36 30 123 4567' ), array( 'kind' => 'tel', 'value' => '+36301234567', 'scheme' => 'tel:' ) );
check( 'kötőjeles', c( '+36-30-123-4567' )['value'], '+36301234567' );
check( 'helyi, zárójeles körzet', c( '(06) 96 503 400' ), array( 'kind' => 'tel', 'value' => '0696503400', 'scheme' => 'tel:' ) );
check( 'helyi: a + nem kerül elé', c( '06 30 123 4567' )['value'], '06301234567' );
check( 'körzettel, előtag nélkül: +36 kerül elé', c( '96/503-400' )['value'], '+3696503400' );
check( '36-tal kezdődő teljes szám: + kerül elé', c( '36 (96) 613-750' )['value'], '+3696613750' );
check( '36-tal kezdődő mobil', c( '36303289665' )['value'], '+36303289665' );
check( 'Budapest', c( '36 1 234 5678' )['value'], '+3612345678' );
check( 'egri körzet (36) nem országhívó', c( '36/123-456' )['value'], '+3636123456' );
check( 'gondolatjeles tagolás', c( '36 (96) 613 – 537' )['value'], '+3696613537' );
check( 'nem törhető szóköz a végén', c( "36 (96) 566-624\xC2\xA0" )['value'], '+3696566624' );
check( 'nem törhető szóköz az e-mail előtt', c( "\xC2\xA0marti@sze.hu" )['value'], 'marti@sze.hu' );
check( 'mellék', c( '06-96/503-400/3330' )['value'], '0696503400,3330' );
check( 'mellék, előtag nélkül', c( '96/503-400/3330' )['value'], '+3696503400,3330' );
check( 'perjellel tagolt mobil nem mellék', c( '06/20/3463/626' )['value'], '06203463626' );
check( 'külföldi szám változatlan', c( '+43 1 2345678' )['value'], '+4312345678' );
check( 'nemzetközi 00', c( '0036/96/613-700' )['value'], '003696613700' );
check( 'túl rövid szám nem telefon', c( '12345' )['kind'], 'url' );

// --- URL / egyéb: érintetlenül marad ---
check( 'https URL', c( 'https://example.com/a' ), array( 'kind' => 'url', 'value' => 'https://example.com/a', 'scheme' => '' ) );
check( 'már mailto:', c( 'mailto:a@b.hu' )['kind'], 'url' );
check( 'már tel:', c( 'tel:+3630' )['kind'], 'url' );
check( 'séma nélküli domain marad url', c( 'www.sze.hu' )['kind'], 'url' );
check( 'üres', c( '' ), array( 'kind' => 'url', 'value' => '', 'scheme' => '' ) );
check( 'null', c( null ), array( 'kind' => 'url', 'value' => '', 'scheme' => '' ) );
check( 'tömb', c( array( 'a' ) )['kind'], 'url' );
check( 'betűs szöveg nem telefon', c( '+36 hívjon' )['kind'], 'url' );

// --- több érték egy mezőben, szabad szöveg ---
function l( $v ) {
	$out = array();
	foreach ( SZEducate_Contact_Link::parse_list( $v ) as $i ) {
		$out[] = $i['kind'] === 'text' ? 'szöveg:' . $i['text'] : $i['scheme'] . $i['value'];
	}
	return $out;
}
check( 'egy e-mail', l( 'a@sze.hu' ), array( 'mailto:a@sze.hu' ) );
check( 'két e-mail perjellel', l( 'jakab.erzsebet@sze.hu / sportdiplomacia@sze.hu' ), array( 'mailto:jakab.erzsebet@sze.hu', 'mailto:sportdiplomacia@sze.hu' ) );
check( 'két e-mail kötőjellel', l( 'halasz.monika@sze.hu - marti@sze.hu' ), array( 'mailto:halasz.monika@sze.hu', 'mailto:marti@sze.hu' ) );
check( 'két szám pontosvesszővel', l( '0696613733;06203463626' ), array( 'tel:0696613733', 'tel:06203463626' ) );
check( 'két szám perjellel', l( '0696613733 / 06203463626' ), array( 'tel:0696613733', 'tel:06203463626' ) );
check( 'két szám kötőjellel', l( '36 (96) 503 330- 36 (96) 503 406' ), array( 'tel:+3696503330', 'tel:+3696503406' ) );
check( 'egy szám, belső gondolatjel', l( '36 (96) 613 – 537' ), array( 'tel:+3696613537' ) );
check( 'a felirat az eredeti szöveg', SZEducate_Contact_Link::parse_list( '36 (96) 613-750' )[0]['text'], '36 (96) 613-750' );
check( 'e-mail + szám', l( 'a@sze.hu; 06 96 613 733' ), array( 'mailto:a@sze.hu', 'tel:0696613733' ) );
check( 'szabad szöveg', l( 'nincs mintatanterv link' ), array( 'szöveg:nincs mintatanterv link' ) );
check( 'csillag', l( '*' ), array( 'szöveg:*' ) );
check( 'felsorolás, de nem elérhetőség', l( 'titkárság; 06 96 613 733' ), array( 'szöveg:titkárság; 06 96 613 733' ) );
check( 'https URL', l( 'https://ttr.sze.hu/a,b;c' ), array( 'https://ttr.sze.hu/a,b;c' ) );
check( 'szóközös fájlnév az URL-ben', l( 'https://felveteli.sze.hu/images/Képzési terv - 1.pdf' ), array( 'https://felveteli.sze.hu/images/Képzési terv - 1.pdf' ) );
check( 'séma nélküli domain', l( 'www.sze.hu/kepzes' ), array( 'www.sze.hu/kepzes' ) );
check( 'relatív hivatkozás', l( '/kapcsolat/' ), array( '/kapcsolat/' ) );
check( 'üres lista', l( '  ' ), array() );
check( 'tömb', l( array( 'a' ) ), array() );

echo $failures ? "\n$failures HIBA / $count ellenőrzés\n" : "OK - $count ellenőrzés\n";
exit( $failures ? 1 : 0 );
