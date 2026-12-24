<?php
/**
 * Header & Footer Builder: Advisories.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Compatibility;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * The advisory checks shown before a first publish and kept in the list. They never block publishing.
 *
 * @since 4.11.132
 */
class Advisories {

	/**
	 * Every advisory for a header or a footer, keyed by check.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return string[]
	 */
	public static function get( $part ) {
		return array_filter(
			array(
				'theme' => self::theme_message( $part ),
				'pro'   => self::pro_message( $part ),
				'other' => Other_Builders::get_message( $part ),
			)
		);
	}

	/**
	 * The theme can't show a custom header or footer.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return string Empty when the theme can show it.
	 */
	public static function theme_message( $part ) {
		if ( Theme_State::can_show( $part ) ) {
			return '';
		}

		return Theme_State::FOOTER === $part
			? __( 'This theme can\'t show a custom footer. Visitors keep the theme\'s footer. You can still publish.', 'premium-addons-for-elementor' )
			: __( 'This theme can\'t show a custom header. Visitors keep the theme\'s header. You can still publish.', 'premium-addons-for-elementor' );
	}

	/**
	 * Elementor Pro's Theme Builder has its own header or footer for some pages. Ours takes its place where
	 * ours applies, so the user is told where to change Elementor Pro's pages.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return string Empty when Elementor Pro can't show its own one, such as on block themes.
	 */
	public static function pro_message( $part ) {
		if ( ! Elementor_Pro::live_template_ids( $part ) ) {
			return '';
		}

		return Theme_State::FOOTER === $part
			? __( 'Elementor Pro also has a published footer. On pages where both apply, the Premium Addons footer takes priority. Manage the Elementor Pro footer’s display conditions in Elementor → Theme Builder.', 'premium-addons-for-elementor' )
			: __( 'Elementor Pro also has a published header. On pages where both apply, the Premium Addons header takes priority. Manage the Elementor Pro header’s display conditions in Elementor → Theme Builder.', 'premium-addons-for-elementor' );
	}
}
