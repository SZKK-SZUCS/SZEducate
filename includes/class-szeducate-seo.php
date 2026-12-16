<?php
if ( ! defined( 'ABSPATH' ) && ! defined( 'SZEDUCATE_SEO_TEST' ) ) {
	exit;
}

// Alap SEO a Kliens oldalon, SEO-bővítmény NÉLKÜLI webhelyekre (fk.sze.hu): a képzésoldalak
// meta description-t kapnak a képzés saját adataiból, és a webtérképből kimarad az
// Elementor lebegőgomb önálló "oldala". Ha valódi SEO-bővítmény fut, a leírást nem írjuk
// (két különböző description rosszabb, mint egy), a webtérkép-szűrő pedig hatástalan, mert
// azok saját webtérképet adnak.
class SZEducate_Seo {

	// A Google a találati listában kb. 155-160 karaktert mutat - ennél hosszabbat levág.
	const MAX_LENGTH = 155;

	// Elsőbbségi sorrend: a rövid bemutatás erre a célra készült; a hosszabb leírások csak
	// tartalékok, a CTA-szöveg (felhívás) a legutolsó, mert az nem a képzést írja le.
	const SOURCE_FIELDS = array( 'kepzes_rovid_bemutatasa', 'leiras', 'leiras_osszefoglalas', 'cta_szoveg' );

	public function init() {
		add_action( 'wp_head', array( $this, 'print_meta_description' ), 1 );
		add_filter( 'wp_sitemaps_post_types', array( $this, 'filter_sitemap_post_types' ) );
	}

	public function print_meta_description() {
		if ( ! is_singular( 'sz_course' ) || self::seo_plugin_active() ) {
			return;
		}
		$data        = SZEducate_Client::get_course_data_for_post( get_queried_object_id() );
		$description = self::build_description( $data );
		if ( '' === $description ) {
			return;
		}
		echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
	}

	// Az Elementor lebegőgombja (e-floating-buttons) nyilvános post típus, ezért a WP
	// webtérképe önálló oldalként listázza - pedig csak egy minden oldalra beúszó elem.
	public function filter_sitemap_post_types( $post_types ) {
		unset( $post_types['e-floating-buttons'] );
		return $post_types;
	}

	public static function seo_plugin_active() {
		return defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'AIOSEO_VERSION' );
	}

	// ------------------------------------------------------------------
	// Tiszta logika (WordPress nélkül tesztelhető: tests/test-seo.php)
	// ------------------------------------------------------------------

	// Az első nem üres forrásmezőből egyszerű szöveg, MAX_LENGTH karakterre szóhatáron vágva.
	public static function build_description( $course_data ) {
		if ( ! is_array( $course_data ) ) {
			return '';
		}
		foreach ( self::SOURCE_FIELDS as $key ) {
			if ( empty( $course_data[ $key ] ) || ! is_string( $course_data[ $key ] ) ) {
				continue;
			}
			$text = self::to_plain_text( $course_data[ $key ] );
			if ( '' !== $text ) {
				return self::truncate( $text, self::MAX_LENGTH );
			}
		}
		return '';
	}

	public static function to_plain_text( $html ) {
		// A blokkszintű címkék helyére szóköz, különben a bekezdések összetapadnának
		// ("...véget.Második bekezdés").
		$html = preg_replace( '#<(br|/p|/div|/li|/h[1-6]|/td|/tr)[^>]*>#i', ' ', $html );
		$text = strip_tags( $html );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// A WYSIWYG gyakran nem törhető szóközt (U+00A0) tesz a szöveg közé.
		$text = preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );
		return trim( $text );
	}

	public static function truncate( $text, $max ) {
		if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
			return $text;
		}
		// A "…" is beleszámít a hosszba.
		$cut        = mb_substr( $text, 0, $max - 1, 'UTF-8' );
		$last_space = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
		// Ha nincs értelmes szóhatár (egyetlen óriási szó), inkább a szó közepén vágunk.
		if ( false !== $last_space && $last_space > $max / 2 ) {
			$cut = mb_substr( $cut, 0, $last_space, 'UTF-8' );
		}
		return rtrim( $cut, " \t,;:-–" ) . '…';
	}
}
