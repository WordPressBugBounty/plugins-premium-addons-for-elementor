<?php
/**
 * Header & Footer Builder: Elementor Pro check.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Compatibility;

use PremiumAddons\Modules\Header_Footer\Frontend\Output;
use PremiumAddons\Modules\Header_Footer\Items\Item_Index;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Elementor Pro's Theme Builder next to ours: on a page where our header or footer shows, Elementor Pro's of the same
 * part does not; elsewhere it shows as before. Holds every Elementor Pro call.
 *
 * @since 4.11.132
 */
class Elementor_Pro {

	const FORCE_TEMPLATE_ARG = 'theme_template_id';

	/**
	 * Class object
	 *
	 * @var Elementor_Pro|null
	 */
	private static $instance = null;

	/**
	 * Template file WordPress includes for the current request.
	 *
	 * @var string
	 */
	private static $template = '';

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_filter( 'template_include', array( __CLASS__, 'record_template' ), PHP_INT_MAX );
		// After other changes to the ID, such as WPML's translated template.
		add_filter( 'elementor/theme/get_location_templates/template_id', array( __CLASS__, 'hide_where_ours_shows' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Takes Elementor Pro's header or footer templates out of its choice on a page where ours of the part shows.
	 * Elementor Pro then prints none there, loads none of their files, and doesn't take over the theme's header
	 * or footer for it.
	 *
	 * Elementor Pro asks for each template once per request and keeps the answer. Before the main query has run,
	 * ours is not known, so its templates are left alone.
	 *
	 * @param int    $template_id Elementor Pro template that can show in the location.
	 * @param string $location    Elementor Pro theme location, such as header.
	 * @return int The template, or 0 where ours shows: Elementor Pro finds no template behind it.
	 */
	public static function hide_where_ours_shows( $template_id, $location = '' ) {
		if ( ! in_array( $location, array( Theme_State::HEADER, Theme_State::FOOTER ), true ) || is_admin() || ! self::main_query_ran() ) {
			return $template_id;
		}

		return null === Output::get_instance()->get_item( $location ) ? $template_id : 0;
	}

	/**
	 * Whether WordPress has run the page's main query. Elementor Pro's pagination fix on pre_handle_404 makes it
	 * choose its header and footer there, before the wp action, on archives and paged posts when the theme has
	 * no locations of its own.
	 *
	 * @return bool
	 */
	private static function main_query_ran() {
		return did_action( 'wp' ) || did_filter( 'pre_handle_404' );
	}

	/**
	 * Whether Elementor Pro shows its own header or footer on this page whatever ours does, so ours stays off: it
	 * shows a template whatever its conditions say when one is forced for a preview, or when this is the template's
	 * own page, as in its editor (conditions-manager.php, get_theme_templates_ids()).
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return bool
	 */
	public static function shows_own( $part ) {
		$theme_builder = self::theme_builder();

		if ( ! $theme_builder || ! method_exists( $theme_builder, 'get_document' ) ) {
			return false;
		}

		$forced = apply_filters( 'elementor_pro/theme_builder/force_template_id', null, $part ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores -- Elementor Pro's hook, read as Elementor Pro reads it.

		if ( null === $forced && isset( $_GET[ self::FORCE_TEMPLATE_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only which template Elementor Pro shows.
			$forced = absint( wp_unslash( $_GET[ self::FORCE_TEMPLATE_ARG ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$own_page = is_singular( Item_Index::PRO_TEMPLATE_POST_TYPE ) ? get_queried_object_id() : 0;

		foreach ( array( $forced, $own_page ) as $template_id ) {
			$document = $template_id ? $theme_builder->get_document( $template_id ) : null;

			if ( $document && method_exists( $document, 'get_location' ) && $part === $document->get_location() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Records the template file WordPress includes.
	 *
	 * @param string $template Template file.
	 * @return string The same template file.
	 */
	public static function record_template( $template ) {
		self::$template = (string) $template;

		return $template;
	}

	/**
	 * The template file WordPress includes for this request, or an empty string before it is chosen.
	 *
	 * @return string
	 */
	public static function get_recorded_template() {
		return self::$template;
	}

	/**
	 * The published Elementor Pro templates that can show as the header or footer on some page, on any request.
	 * Block themes have none: Elementor Pro shows no header or footer there.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return int[]
	 */
	public static function live_template_ids( $part ) {
		if ( ! in_array( $part, array( Theme_State::HEADER, Theme_State::FOOTER ), true ) || wp_is_block_theme() ) {
			return array();
		}

		$conditions_manager = self::conditions_manager();
		$cache              = $conditions_manager ? $conditions_manager->get_cache() : null;

		if ( ! $cache || ! method_exists( $cache, 'get_by_location' ) ) {
			return array();
		}

		$ids = array();

		foreach ( (array) $cache->get_by_location( $part ) as $template_id => $conditions ) {
			if ( 'publish' === get_post_status( $template_id ) && self::has_include_condition( (array) $conditions ) ) {
				$ids[] = (int) $template_id;
			}
		}

		return $ids;
	}

	/**
	 * Whether Elementor Pro's conditions name a page to show on. Exclude conditions alone show nowhere.
	 *
	 * @param string[] $conditions Elementor Pro condition strings, such as include/general.
	 * @return bool
	 */
	private static function has_include_condition( $conditions ) {
		foreach ( $conditions as $condition ) {
			if ( is_string( $condition ) && 0 === strpos( $condition, 'include/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Elementor Pro's conditions manager, or null when Elementor Pro, its Theme Builder or the API is missing.
	 *
	 * @return \ElementorPro\Modules\ThemeBuilder\Classes\Conditions_Manager|null
	 */
	private static function conditions_manager() {
		$theme_builder = self::theme_builder();

		if ( ! $theme_builder || ! method_exists( $theme_builder, 'get_conditions_manager' ) ) {
			return null;
		}

		$conditions_manager = $theme_builder->get_conditions_manager();

		return $conditions_manager && method_exists( $conditions_manager, 'get_cache' ) ? $conditions_manager : null;
	}

	/**
	 * Elementor Pro's Theme Builder module, or null when Elementor Pro or its Theme Builder is missing.
	 *
	 * @return \ElementorPro\Modules\ThemeBuilder\Module|null
	 */
	private static function theme_builder() {
		if ( ! class_exists( '\ElementorPro\Plugin' ) ) {
			return null;
		}

		$modules_manager = \ElementorPro\Plugin::instance()->modules_manager;

		return $modules_manager ? $modules_manager->get_modules( 'theme-builder' ) : null;
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Elementor_Pro
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
