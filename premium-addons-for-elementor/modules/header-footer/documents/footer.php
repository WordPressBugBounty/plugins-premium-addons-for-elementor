<?php
/**
 * Header & Footer Builder: Footer Document.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Footer.
 *
 * @since 4.11.132
 */
class Footer extends Document_Base {

	const TYPE = 'pa-footer';

	/**
	 * Get Title.
	 *
	 * @return string
	 */
	public static function get_title() {
		return __( 'Footer', 'premium-addons-for-elementor' );
	}

	/**
	 * Get Plural Title.
	 *
	 * @return string
	 */
	public static function get_plural_title() {
		return __( 'Footers', 'premium-addons-for-elementor' );
	}

	/**
	 * Get Panel Widget Names.
	 *
	 * @return string[]
	 */
	protected static function get_panel_widget_names() {
		return array( 'premium-site-logo', 'text-editor', 'premium-nav-menu', 'social-icons', 'icon-list', 'button' );
	}
}
