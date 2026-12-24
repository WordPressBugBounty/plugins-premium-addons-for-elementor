<?php
/**
 * Header & Footer Builder: Header Document.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Header.
 *
 * @since 4.11.132
 */
class Header extends Document_Base {

	const TYPE = 'pa-header';

	/**
	 * Get Title.
	 *
	 * @return string
	 */
	public static function get_title() {
		return __( 'Header', 'premium-addons-for-elementor' );
	}

	/**
	 * Get Plural Title.
	 *
	 * @return string
	 */
	public static function get_plural_title() {
		return __( 'Headers', 'premium-addons-for-elementor' );
	}

	/**
	 * Get Panel Widget Names.
	 *
	 * @return string[]
	 */
	protected static function get_panel_widget_names() {
		return array( 'premium-site-logo', 'button', 'image', 'premium-nav-menu', 'social-icons', 'icon', 'premium-search-form', 'premium-mini-cart' );
	}
}
