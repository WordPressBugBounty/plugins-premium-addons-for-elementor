<?php
/**
 * Header & Footer Builder: Search control.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Editor;

use Elementor\Control_Select2;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Chooses pages or terms for a "Where it shows" row, searched page by page through the Header & Footer search.
 *
 * @since 4.11.132
 */
class Search_Control extends Control_Select2 {

	const TYPE = 'premium-header-footer-search';

	/**
	 * Returns the type of the control
	 */
	public function get_type() {
		return self::TYPE;
	}

	/**
	 * Adds place_titles: names of the stored chosen items, by place value and ID.
	 *
	 * @return array
	 */
	protected function get_default_settings() {
		return array_merge( parent::get_default_settings(), array( 'place_titles' => array() ) );
	}
}
