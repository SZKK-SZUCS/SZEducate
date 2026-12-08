<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Egy videó-hivatkozásból lejátszható markupot állít elő. A "SZEducate Képzés Videó"
// widget és a Repeater widget "Kártyák (szerepekkel)" elrendezésének lejátszó-gombja
// KÖZÖSEN használja, hogy a két hely ugyanúgy értelmezze a YouTube / Vimeo / közvetlen
// videófájl hivatkozásokat.
class SZEducate_Video_Embed {

	// Előbb a WP beépített oEmbed szolgáltatói (YouTube, Vimeo, Dailymotion, ...), majd
	// közvetlen videófájl natív <video>-ként. Ha egyik sem, üres stringet ad (a hívó
	// ilyenkor egyszerű hivatkozást tehet ki).
	public static function player_html( $url ) {
		$url = trim( (string) $url );
		if ( $url === '' ) {
			return '';
		}

		$oembed = self::oembed_cached( $url );
		if ( $oembed !== '' ) {
			// Az oEmbed-kimenet megbízható szolgáltatói iframe - de a biztonság kedvéért
			// engedjük át egy szűk kses-en (iframe + a szokásos attribútumai).
			return wp_kses( $oembed, array(
				'iframe' => array(
					'src' => array(), 'width' => array(), 'height' => array(), 'title' => array(),
					'frameborder' => array(), 'allow' => array(), 'allowfullscreen' => array(),
					'loading' => array(), 'referrerpolicy' => array(), 'sandbox' => array(),
					'class' => array(), 'style' => array(),
				),
			) );
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, array( 'mp4', 'webm', 'ogv', 'ogg', 'mov', 'm4v' ), true ) ) {
			return '<video controls playsinline preload="metadata" src="' . esc_url( $url ) . '"></video>';
		}

		return '';
	}

	// A wp_oembed_get() minden hívásnál külső HTTP-kérés, a WP maga nem gyorsítótárazza
	// (csak a [embed] shortcode teszi). Egy kártyás oldalon sok videó-URL is lehet, ezért
	// tranziensben tartjuk: a találatot egy napig, a sikertelen feloldást egy óráig (hogy
	// egy elérhetetlen szolgáltató ne lassítsa minden oldalbetöltést).
	private static function oembed_cached( $url ) {
		$key    = 'szeducate_oe_' . md5( $url );
		$cached = get_transient( $key );
		if ( $cached !== false ) {
			return (string) $cached;
		}

		$html = wp_oembed_get( $url, array( 'width' => 1280 ) );
		$html = is_string( $html ) ? $html : '';
		set_transient( $key, $html, $html !== '' ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
		return $html;
	}
}
