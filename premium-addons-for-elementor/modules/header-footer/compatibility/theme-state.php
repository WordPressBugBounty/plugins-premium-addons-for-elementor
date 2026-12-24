<?php
/**
 * Header & Footer Builder: Theme state.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Compatibility;

use PremiumAddons\Modules\Header_Footer\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Whether the active theme lets a header and a footer show: works, or can't show.
 *
 * @since 4.11.132
 */
class Theme_State {

	const WORKS = 'works';

	const CANT_SHOW = 'cant_show';

	const HEADER = 'header';

	const FOOTER = 'footer';

	const TYPES = array(
		self::HEADER => Documents\Header::TYPE,
		self::FOOTER => Documents\Footer::TYPE,
	);

	/**
	 * Each part's answer for this request, keyed by site, theme and part, as rows and outputs ask many times.
	 *
	 * @var bool[]
	 */
	private static $can_show = array();

	/**
	 * The theme line: one state when header and footer agree, otherwise each part's state.
	 *
	 * @return string|string[] self::WORKS or self::CANT_SHOW, or both parts' states keyed by self::HEADER and self::FOOTER.
	 */
	public static function get() {
		$states = array();

		foreach ( array( self::HEADER, self::FOOTER ) as $part ) {
			$states[ $part ] = self::can_show( $part ) ? self::WORKS : self::CANT_SHOW;
		}

		return 1 === count( array_unique( $states ) ) ? $states[ self::HEADER ] : $states;
	}

	/**
	 * Whether a header or a footer can replace the theme's own.
	 *
	 * @param string $part self::HEADER or self::FOOTER.
	 * @return bool
	 */
	public static function can_show( $part ) {
		if ( ! in_array( $part, array( self::HEADER, self::FOOTER ), true ) ) {
			return false;
		}

		$key = get_current_blog_id() . '|' . get_stylesheet() . '|' . $part;

		if ( ! isset( self::$can_show[ $key ] ) ) {
			self::$can_show[ $key ] = wp_is_block_theme() ? self::block_theme_has_part( $part ) : self::classic_theme_has_part( $part );
		}

		return self::$can_show[ $key ];
	}

	/**
	 * Block themes are replaced at their template parts in the part's area.
	 *
	 * @param string $part self::HEADER or self::FOOTER.
	 * @return bool
	 */
	private static function block_theme_has_part( $part ) {
		return ! empty( get_block_templates( array( 'area' => $part ), 'wp_template_part' ) );
	}

	/**
	 * Classic themes are replaced at the standard header and footer calls, which load header.php and footer.php.
	 * WordPress's theme-compat fallback means the theme has no file of its own.
	 *
	 * @param string $part self::HEADER or self::FOOTER.
	 * @return bool
	 */
	private static function classic_theme_has_part( $part ) {
		$located = locate_template( $part . '.php' );

		return '' !== $located && 0 !== strpos( wp_normalize_path( $located ), wp_normalize_path( ABSPATH . WPINC . '/theme-compat/' ) );
	}

	/**
	 * The part a document type shows as.
	 *
	 * @param string $type Documents\Header::TYPE or Documents\Footer::TYPE.
	 * @return string self::HEADER or self::FOOTER.
	 */
	public static function get_part( $type ) {
		return Documents\Footer::TYPE === $type ? self::FOOTER : self::HEADER;
	}
}
