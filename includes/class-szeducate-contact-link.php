<?php
if ( ! defined( 'ABSPATH' ) && ! defined( 'SZEDUCATE_CONTACT_LINK_TEST' ) ) {
	exit;
}

// Kapcsolattartó-adatok (e-mail, telefonszám) hivatkozássá alakítása + a "másolás a
// vágólapra" ikon. A Dynamic Tag-ek (Képzés Adat / Képzés Link-URL) használják közösen.
//
// Miért kell: az esc_url() a séma nélküli értékhez ("a@b.hu", "+36 30 123 4567") automatikusan
// "http://"-t fűz. Az Elementor "Előtte" (before) mezőjébe írt "mailto:" / "tel:" így
// "mailto:http://a@b.hu" / "tel:http://+3630..." lett, ami nem működő hivatkozás.
class SZEducate_Contact_Link {

	/**
	 * Egy érték besorolása: 'email' | 'tel' | 'url'.
	 * 'email' / 'tel' esetén a 'value' a SÉMA NÉLKÜLI, tisztított érték, a 'scheme' a hozzá
	 * való előtag. 'url' esetén a 'value' az eredeti (trimmelt) szöveg - azt az esc_url intézi.
	 *
	 * @param mixed $raw
	 * @return array{kind:string,value:string,scheme:string}
	 */
	public static function classify( $raw ) {
		$v = self::normalize( $raw );

		// Már sémával ellátott érték (mailto: / tel: / https: ...) - érintetlenül hagyjuk.
		if ( $v === '' || preg_match( '/^[a-z][a-z0-9+.\-]*:/i', $v ) ) {
			return array( 'kind' => 'url', 'value' => $v, 'scheme' => '' );
		}

		if ( filter_var( $v, FILTER_VALIDATE_EMAIL ) ) {
			return array( 'kind' => 'email', 'value' => $v, 'scheme' => 'mailto:' );
		}

		// Telefonszám: csak számjegy és a szokásos tagolók.
		$dashed = self::plain_dashes( $v );
		if ( preg_match( '/^\+?[\d\s().\/\-]+$/', $dashed ) ) {
			$tel = self::dialable( $dashed );
			if ( $tel !== '' ) {
				return array( 'kind' => 'tel', 'value' => $tel, 'scheme' => 'tel:' );
			}
		}

		return array( 'kind' => 'url', 'value' => $v, 'scheme' => '' );
	}

	/**
	 * Egy mező értéke hivatkozás(ok)ként. A szerkesztők egy mezőbe több címet / számot is
	 * írnak ("a@b.hu / c@d.hu", "0696613733;06203463626"), illetve szabad szöveget
	 * ("nincs link") - ezekből az esc_url() "http://..." kezdetű, sehova nem vivő
	 * hivatkozást gyártana.
	 *
	 * Az elemek a classify() kulcsai + 'text' (a megjelenítendő felirat). Ami nem hivatkozás,
	 * az egyetlen 'text' típusú elemként jön vissza: azt link nélkül kell kiírni.
	 *
	 * @param mixed $raw
	 * @return array<int,array{kind:string,value:string,scheme:string,text:string}>
	 */
	public static function parse_list( $raw ) {
		$v = self::normalize( $raw );
		if ( $v === '' ) return array();

		// Egyértelmű felsorolásjel: ilyenkor az egészet egyetlen számként értelmezni hiba lenne.
		$parts = preg_split( '/\s*[;,]\s*|\s+\/\s+/', $v, -1, PREG_SPLIT_NO_EMPTY );
		if ( count( $parts ) > 1 && ! self::is_url_like( $v ) ) {
			$items = self::classify_all( $parts );
			return $items ? $items : array( self::text_item( $v ) );
		}

		$single = self::classify( $v );
		if ( $single['kind'] !== 'url' ) {
			return array( $single + array( 'text' => $v ) );
		}
		if ( self::is_url_like( $v ) ) {
			return array( $single + array( 'text' => $v ) );
		}

		// A gondolatjel lehet számon belüli tagoló is ("613 - 537"), ezért csak akkor
		// választ szét, ha egyben nem volt értelmezhető, a részek viszont külön-külön igen.
		$items = self::classify_all( preg_split( '/\s*-\s+/', self::plain_dashes( $v ), -1, PREG_SPLIT_NO_EMPTY ) );
		return count( $items ) > 1 ? $items : array( self::text_item( $v ) );
	}

	/**
	 * Hivatkozásnak tekinthető-e az érték (séma, relatív útvonal vagy séma nélküli domain)?
	 *
	 * @param string $v
	 * @return bool
	 */
	private static function is_url_like( $v ) {
		return (bool) preg_match( '#^(?:(?:https?:)?//[^\s/]+\.[^\s/]+|(?:mailto|tel):.|[/\#?]|[a-z0-9\-]+(?:\.[a-z0-9\-]+)+(?:[/?\#:]|$))#i', $v );
	}

	/** Csak akkor ad vissza listát, ha MINDEN rész e-mail vagy telefonszám. */
	private static function classify_all( array $parts ) {
		$items = array();
		foreach ( $parts as $part ) {
			$item = self::classify( $part );
			if ( $item['kind'] === 'url' ) return array();
			$items[] = $item + array( 'text' => trim( $part ) );
		}
		return $items;
	}

	private static function text_item( $v ) {
		return array( 'kind' => 'text', 'value' => '', 'scheme' => '', 'text' => $v );
	}

	/** Szélek levágása úgy, hogy az Excelből / Wordből átjött láthatatlan szóközök se zavarjanak. */
	private static function normalize( $raw ) {
		if ( ! is_string( $raw ) && ! is_int( $raw ) && ! is_float( $raw ) ) return '';
		$v     = (string) $raw;
		$clean = preg_replace(
			array( '/[\x{00A0}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]/u', '/[\x{00AD}\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u' ),
			array( ' ', '' ),
			$v
		);
		return trim( is_string( $clean ) ? $clean : $v ); // null: hibás UTF-8
	}

	private static function plain_dashes( $v ) {
		$out = preg_replace( '/[\x{2010}-\x{2015}\x{2212}]/u', '-', $v );
		return is_string( $out ) ? $out : $v;
	}

	/**
	 * Tárcsázható alak a "tel:" hivatkozáshoz, vagy '' ha az érték nem lehet telefonszám.
	 *
	 * A mezőben többnyire "36 (96) 613-750" vagy "(96) 613-560" áll. Ezek a "+36" / "06"
	 * előtag nélkül nem hívhatók, ezért a hiányzó országhívót mi pótoljuk.
	 *
	 * @param string $v Csak számjegyet és tagolókat tartalmazó szöveg.
	 * @return string
	 */
	private static function dialable( $v ) {
		// "06-96/503-400/3330": a teljes szám utáni perjeles rész a mellék. A vessző a
		// tárcsázóban rövid szünet, utána a telefon a melléket is beüti.
		if ( preg_match( '#^(.+/.+)/(\d{3,5})$#', $v, $m ) && in_array( strlen( self::national( $m[1] ) ), array( 8, 9 ), true ) ) {
			return self::dialable( $m[1] ) . ',' . $m[2];
		}

		$digits = preg_replace( '/\D/', '', $v );
		$len    = strlen( $digits );
		if ( $len < 6 || $len > 15 ) return ''; // 15 jegy az E.164 felső határa
		if ( $v[0] === '+' ) return '+' . $digits;
		if ( $digits[0] === '0' ) return $digits;

		$national = self::national( $v );
		return in_array( strlen( $national ), array( 8, 9 ), true ) ? '+36' . $national : $digits;
	}

	/** A szám az országhívó (+36 / 36) és a belföldi előtag (06) nélkül. */
	private static function national( $v ) {
		$digits = preg_replace( '/\D/', '', $v );
		if ( strpos( $digits, '06' ) === 0 ) return substr( $digits, 2 );
		// A "36" önmagában körzetszám is lehet (Eger), ezért csak teljes hossznál országhívó.
		if ( strpos( $digits, '36' ) === 0 && strlen( $digits ) >= 10 ) return substr( $digits, 2 );
		return $digits;
	}

	/**
	 * A "másolás" ikon HTML-je. Szándékosan <span> (nem <button>/<svg>): a legtöbb Elementor
	 * widget wp_kses_post-on engedi át a dinamikus tartalmat, ami a <button>-t / <svg>-t
	 * kidobná. Az ikont a CSS rajzolja, a billentyűzet-elérhetőséget (tabindex) a JS adja.
	 *
	 * @param string $text A vágólapra kerülő szöveg.
	 * @return string
	 */
	public static function copy_button( $text ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		if ( $text === '' ) return '';

		self::enqueue_assets();

		return '<span class="szeducate-copy" role="button" data-szeducate-copy="' . esc_attr( $text ) . '"'
			. ' title="Másolás a vágólapra" aria-label="Másolás a vágólapra"></span>';
	}

	private static function enqueue_assets() {
		// Utólag, a renderelés közben is sorba állítható: a WP a láblécben írja ki.
		wp_enqueue_style( 'szeducate-copy', SZEDUCATE_PLUGIN_URL . 'assets/copy-button.css', array(), SZEDUCATE_VERSION );
		wp_enqueue_script( 'szeducate-copy', SZEDUCATE_PLUGIN_URL . 'assets/copy-button.js', array(), SZEDUCATE_VERSION, true );
	}
}
