<?php
/**
 * Header & Footer Builder: Starting menu.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Layouts;

use PremiumAddons\Modules\Header_Footer\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Starting_Menu.
 *
 * Chooses the menu a new header or footer starts with. Menus with no items are never chosen.
 *
 * @since 4.11.132
 */
class Starting_Menu {

	const MAIN_LOCATIONS = array( 'primary', 'main', 'header', 'menu-1' );

	const FOOTER_LOCATIONS = array( 'footer' );

	/**
	 * Gets the menu for a new header or footer: the theme's main menu, else the first menu with items.
	 *
	 * @param string $document_type Document type.
	 * @return int Menu ID, or 0 when no menu has items.
	 */
	public static function get_menu_id( $document_type ) {
		$assigned = array_filter( get_nav_menu_locations(), array( __CLASS__, 'has_items' ) );
		$wanted   = Documents\Footer::TYPE === $document_type ? array_merge( self::FOOTER_LOCATIONS, self::MAIN_LOCATIONS ) : self::MAIN_LOCATIONS;

		foreach ( $wanted as $location ) {
			if ( isset( $assigned[ $location ] ) ) {
				return (int) $assigned[ $location ];
			}
		}

		if ( $assigned ) {
			return (int) reset( $assigned );
		}

		foreach ( wp_get_nav_menus() as $menu ) {
			if ( $menu->count > 0 ) {
				return (int) $menu->term_id;
			}
		}

		return 0;
	}

	/**
	 * Whether a menu exists and has items.
	 *
	 * @param int $menu_id Menu ID.
	 * @return bool
	 */
	private static function has_items( $menu_id ) {
		$menu = wp_get_nav_menu_object( $menu_id );

		return $menu && $menu->count > 0;
	}
}
