<?php
/**
 * Lead source: where a visitor came from, shown with each entry.
 *
 * The browser part (assets/js/attribution.js) only stores and sends a source after marketing consent.
 *
 * @package Custom_Form_Builder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CFB_Source {

	const META  = '_cfb_source';
	const TYPES = array( 'utm', 'organic', 'social', 'referral', 'direct' );
	const KEYS  = array( 'type', 'source', 'medium', 'campaign', 'term', 'content', 'referrer', 'entry' );

	private static $instance = null;

	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		// On every page: the visitor often lands on another page than the one with the form.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( $this, 'script_tag' ), 10, 2 );
	}

	public static function is_enabled() {
		return (bool) apply_filters( 'bakery_forms_source_enabled', true );
	}

	public function enqueue() {
		if ( self::is_enabled() ) {
			wp_enqueue_script( 'cfb-source', BAKERY_FORMS_URL . 'assets/js/attribution.js', array(), BAKERY_FORMS_VERSION, true );
		}
	}

	/**
	 * The script checks consent itself and removes its cookie when consent is withdrawn, so
	 * Cookiebot's automatic blocking has to leave it alone.
	 */
	public function script_tag( $tag, $handle ) {
		return $handle === 'cfb-source' ? str_replace( '<script ', '<script data-cookieconsent="ignore" ', $tag ) : $tag;
	}

	/**
	 * Source from the current submission. Always an array when the feature is on; type "unknown" without data.
	 *
	 * @return array
	 */
	public static function from_request() {
		if ( ! self::is_enabled() ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification -- the submit handlers check the nonce first.
		$raw = isset( $_POST['cfb_source'] ) && is_array( $_POST['cfb_source'] ) ? wp_unslash( $_POST['cfb_source'] ) : array();
		$out = array();
		foreach ( self::KEYS as $key ) {
			$value = isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? sanitize_text_field( $raw[ $key ] ) : '';
			if ( $value !== '' ) {
				$out[ $key ] = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 100 ) : substr( $value, 0, 100 );
			}
		}
		if ( ! isset( $out['type'] ) || ! in_array( $out['type'], self::TYPES, true ) ) {
			return array( 'type' => 'unknown' );
		}
		return $out;
	}

	public static function save( $entry_id, $source ) {
		if ( ! empty( $source ) ) {
			update_post_meta( $entry_id, self::META, wp_slash( $source ) );
		}
	}

	/** @return array Empty for entries from before this feature. */
	public static function get( $entry_id ) {
		$source = get_post_meta( $entry_id, self::META, true );
		return is_array( $source ) ? $source : array();
	}

	private static function is_dutch( $lang = '' ) {
		return ( $lang !== '' ? $lang : substr( get_user_locale(), 0, 2 ) ) === 'nl';
	}

	/**
	 * Readable origin, such as "Google Ads", "Organic: Google" or "Direct".
	 *
	 * @param array  $source Stored source.
	 * @param string $lang   'nl', 'en' or '' for the language of the current user.
	 * @return string Empty when nothing was recorded.
	 */
	public static function label( $source, $lang = '' ) {
		if ( empty( $source['type'] ) ) {
			return '';
		}
		$nl     = self::is_dutch( $lang );
		$name   = isset( $source['source'] ) ? $source['source'] : '';
		$medium = strtolower( isset( $source['medium'] ) ? $source['medium'] : '' );
		$nice   = array( 'linkedin' => 'LinkedIn', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'duckduckgo' => 'DuckDuckGo' );
		$shown  = isset( $nice[ strtolower( $name ) ] ) ? $nice[ strtolower( $name ) ] : ucfirst( $name );
		switch ( $source['type'] ) {
			case 'utm':
				if ( in_array( $medium, array( 'cpc', 'ppc', 'paidsearch' ), true ) && in_array( strtolower( $name ), array( 'google', 'bing' ), true ) ) {
					$label = $shown . ' Ads';
				} else {
					$label = ( $nl ? 'Campagne: ' : 'Campaign: ' ) . $shown;
				}
				break;
			case 'organic':
				$label = ( $nl ? 'Organisch: ' : 'Organic: ' ) . $shown;
				break;
			case 'social':
				$label = 'Social: ' . $shown;
				break;
			case 'referral':
				$label = ( $nl ? 'Andere site: ' : 'Referral: ' ) . $name;
				break;
			case 'direct':
				$label = 'Direct';
				break;
			default:
				$label = $nl ? 'Onbekend' : 'Unknown';
		}
		return (string) apply_filters( 'bakery_forms_source_label', $label, $source );
	}

	public static function heading( $lang = '' ) {
		return self::is_dutch( $lang ) ? 'Bron' : 'Source';
	}

	/**
	 * Label => value rows for the entry details.
	 *
	 * @return array
	 */
	public static function rows( $source, $lang = '' ) {
		$label = self::label( $source, $lang );
		if ( $label === '' ) {
			return array();
		}
		$nl    = self::is_dutch( $lang );
		$rows  = array( self::heading( $lang ) => $label );
		$names = array(
			'campaign' => $nl ? 'Campagne' : 'Campaign',
			'medium'   => 'Medium',
			'term'     => $nl ? 'Zoekterm' : 'Term',
			'content'  => $nl ? 'Advertentie' : 'Content',
			'referrer' => $nl ? 'Kwam van' : 'Referrer',
			'entry'    => $nl ? 'Eerste pagina' : 'Entry page',
		);
		foreach ( $names as $key => $name ) {
			if ( ! empty( $source[ $key ] ) ) {
				$rows[ $name ] = $source[ $key ];
			}
		}
		return $rows;
	}
}
