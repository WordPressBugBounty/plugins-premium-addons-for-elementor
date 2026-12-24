<?php
/**
 * Header & Footer Builder: Layout widgets.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Layouts;

use Elementor\Modules\ElementManager\Options as Element_Manager;
use Elementor\Plugin;
use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Includes\Abilities\Helpers;
use PremiumAddons\Includes\Addons_Integration;
use PremiumAddons\Includes\Helper_Functions;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Layout_Widgets.
 *
 * Turns on the Premium Addons widgets a layout needs, through the dashboard's own widget settings.
 *
 * @since 4.11.132
 */
class Layout_Widgets {

	/**
	 * Adds the widgets of every header and footer, drafts included, to the widgets Disable Unused Widgets keeps on.
	 *
	 * Elementor's usage data skips drafts and non-public post types, so without this a
	 * new layout's widgets would read as unused and be turned off.
	 *
	 * @param string[] $widget_names Widget names in use.
	 * @return string[]
	 */
	public static function add_used_widgets( $widget_names ) {
		$items = get_posts( // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- filters stay off so a language plugin can't hide items in other languages.
			array(
				'fields'         => 'ids',
				'post_type'      => Post_Type::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_posts_per_page -- an item left out would have its widgets turned off; sites have few headers and footers.
			)
		);

		foreach ( $items as $item_id ) {
			$document = Plugin::$instance->documents->get( $item_id );

			if ( $document ) {
				$widget_names = array_merge( $widget_names, Helpers::collect_widget_types( $document->get_elements_data() ) );
			}
		}

		return array_unique( $widget_names );
	}

	/**
	 * Turns on the Premium Addons widgets a layout needs.
	 *
	 * @param string     $document_type Document type.
	 * @param string     $layout        Layout name.
	 * @param array|null $elements      The layout's elements when the caller already built them.
	 * @return array|\WP_Error {
	 *     @type string[] $turned_on Settings keys this call turned on.
	 * }
	 */
	public static function turn_on( $document_type, $layout, $elements = null ) {
		if ( ! Admin_Helper::check_user_can( Module::CAPABILITY ) ) {
			return new \WP_Error( 'pa_header_footer_forbidden', __( 'Sorry, you are not allowed to create headers and footers.', 'premium-addons-for-elementor' ), array( 'status' => 403 ) );
		}

		$elements = null === $elements ? Layouts::get_elements( $document_type, $layout ) : $elements;

		if ( empty( $elements ) ) {
			return new \WP_Error( 'pa_header_footer_unknown_layout', __( 'This layout does not exist.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		$keys = self::get_settings_keys( Helpers::collect_widget_types( $elements ) );

		if ( is_wp_error( $keys ) ) {
			return $keys;
		}

		$saved = Admin_Helper::update_elements_settings( array_fill_keys( self::keys_not_on( $keys, Admin_Helper::get_enabled_elements() ), true ) );

		if ( ! empty( $saved['unknown'] ) ) {
			return new \WP_Error( 'pa_header_footer_widgets_not_saved', __( 'The widgets this layout needs could not be turned on.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		return array( 'turned_on' => wp_list_pluck( $saved['updated'], 'key' ) );
	}

	/**
	 * Registers widgets turned on in this request. Elementor registered the widgets at the start of the request,
	 * and it drops an unregistered widget from the data it saves.
	 *
	 * @param string[] $keys Settings keys from turn_on().
	 */
	public static function register( $keys ) {
		foreach ( $keys as $key ) {
			$class = Helper_Functions::get_widget_class_name( $key );

			if ( $class ) {
				Addons_Integration::get_instance()->load_widget_files( $class );
				Plugin::$instance->widgets_manager->register( new $class() );
			}
		}
	}

	/**
	 * Gets the dashboard titles of Premium Addons widgets.
	 *
	 * @param string[] $keys Settings keys.
	 * @return string[] Titles of the known keys, each once.
	 */
	public static function get_titles( $keys ) {
		$titles = array();

		foreach ( Admin_Helper::get_elements_list()['cat-1']['elements'] as $element ) {
			if ( isset( $element['key'], $element['title'] ) && in_array( $element['key'], $keys, true ) ) {
				$titles[ $element['key'] ] = $element['title'];
			}
		}

		return array_values( $titles );
	}

	/**
	 * Gets the settings keys of the Premium Addons widgets among the given widgets, once every widget is known to be ready.
	 *
	 * @param string[] $widget_types Widget type names.
	 * @return string[]|\WP_Error Settings keys, or the first widget that can't be ready.
	 */
	private static function get_settings_keys( $widget_types ) {
		$keys = array();

		foreach ( $widget_types as $widget_type ) {
			$info = self::get_element_entry( $widget_type );

			if ( ! self::is_ready( $widget_type, $info ) ) {
				return new \WP_Error(
					'pa_header_footer_widget_unavailable',
					/* translators: %s: widget type name. */
					sprintf( __( 'This layout needs the %s widget, which is not available on this site.', 'premium-addons-for-elementor' ), $widget_type ),
					array( 'status' => 409 )
				);
			}

			if ( $info ) {
				$keys[] = $info['key'];
			}
		}

		return $keys;
	}

	/**
	 * Whether a widget can render on this site once its Premium Addons setting is on.
	 *
	 * A widget turned off in Elementor's Element Manager is never registered, whatever its Premium Addons setting says.
	 *
	 * @param string     $widget_type Widget type name.
	 * @param array|null $info        Its Premium Addons element entry, or null for any other widget.
	 * @return bool
	 */
	private static function is_ready( $widget_type, $info ) {
		if ( Element_Manager::is_element_disabled( $widget_type ) ) {
			return false;
		}

		return $info ? ! self::needs_missing_pro( $info ) : (bool) Plugin::$instance->widgets_manager->get_widget_types( $widget_type );
	}

	/**
	 * Gets a Premium Addons widget's entry in the dashboard's elements list.
	 *
	 * Admin_Helper::get_info_by_key() warns on entries without a name, so the lookup goes through the names list, which keeps the list's indexes.
	 *
	 * @param string $widget_type Widget type name.
	 * @return array|null The entry, or null for a widget that is not a Premium Addons widget.
	 */
	private static function get_element_entry( $widget_type ) {
		$index = array_search( $widget_type, Admin_Helper::get_pa_elements_names(), true );

		return false === $index ? null : Admin_Helper::get_elements_list()['cat-1']['elements'][ $index ];
	}

	/**
	 * Whether Premium Addons Free itself offers a widget, so a layout can rely on it without Premium Addons Pro.
	 *
	 * @param string $widget_type Widget type name.
	 * @return bool
	 */
	public static function is_free_widget( $widget_type ) {
		$info = self::get_element_entry( $widget_type );

		return null !== $info && empty( $info['is_pro'] );
	}

	/**
	 * Whether a Premium Addons widget needs Premium Addons Pro, which is inactive.
	 *
	 * @param array $info Element entry from the dashboard's elements list.
	 * @return bool
	 */
	private static function needs_missing_pro( $info ) {
		return ! empty( $info['is_pro'] ) && ! Helper_Functions::check_papro_version();
	}

	/**
	 * Gets the keys that are not on in the given widget settings.
	 *
	 * @param string[] $keys     Settings keys.
	 * @param array    $settings Widget settings, key => bool.
	 * @return string[]
	 */
	private static function keys_not_on( $keys, $settings ) {
		return array_values( array_diff( $keys, array_keys( array_filter( $settings ) ) ) );
	}
}
