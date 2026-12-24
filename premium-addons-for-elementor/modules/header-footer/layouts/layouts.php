<?php
/**
 * Header & Footer Builder: Layouts.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Layouts;

use Elementor\Plugin;
use PremiumAddons\Includes\Helpers\Element_Transfer;
use PremiumAddons\Modules\Header_Footer\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Layouts.
 *
 * Each layout is an Elementor export file in layouts/<document type>/<layout>.json.
 * Its logo is a placeholder that becomes the logo element when the layout loads,
 * its sample links hold placeholders that become their translated names and the homepage address,
 * and its welcome text holds a placeholder that becomes a line naming the site.
 * Its Nav Menu starts with the site's menu.
 *
 * @since 4.11.132
 */
class Layouts {

	const LOGO_PLACEHOLDER = 'pa-logo-placeholder';

	const SITE_LOGO_WIDGET = 'premium-site-logo';

	// The header's script finds a layout's logo image by this class.
	const LOGO_CLASS = 'pa-hf-logo';

	// Without a width, Elementor's placeholder image fills the row and makes the header or footer very tall.
	const LOGO_WIDTH = 150;

	const HOME_URL_PLACEHOLDER = 'pa-home-url';

	const WELCOME_PLACEHOLDER = 'pa-welcome-text';

	const NAV_MENU_WIDGET = 'premium-nav-menu';

	const NAV_MENU_SETTING = 'pa_nav_menus';

	const PLAIN = 'plain';

	// In the order the Add New dialog offers them; the first is the one it preselects.
	const LAYOUTS = array(
		Documents\Header::TYPE => array( 'classic', 'toprow', 'centered', 'plain' ),
		Documents\Footer::TYPE => array( 'simple', 'brand', 'plain' ),
	);

	/**
	 * Gets the names people see for a document type's layouts.
	 *
	 * @param string $document_type Document type.
	 * @return array Name by layout, one for each of LAYOUTS.
	 */
	public static function get_labels( $document_type ) {
		$labels = array(
			Documents\Header::TYPE => array(
				'classic'  => __( 'Logo left, menu right', 'premium-addons-for-elementor' ),
				'toprow'   => __( 'Two rows with a top bar', 'premium-addons-for-elementor' ),
				'centered' => __( 'Centered logo', 'premium-addons-for-elementor' ),
				'plain'    => __( 'Plain header', 'premium-addons-for-elementor' ),
			),
			Documents\Footer::TYPE => array(
				'simple' => __( 'Logo and menu in one row', 'premium-addons-for-elementor' ),
				'brand'  => __( 'Logo with link columns', 'premium-addons-for-elementor' ),
				'plain'  => __( 'Plain footer', 'premium-addons-for-elementor' ),
			),
		);

		return $labels[ $document_type ] ?? array();
	}

	/**
	 * Gets a layout's elements, ready to save into a new header or footer.
	 *
	 * @param string $document_type Document type.
	 * @param string $layout        Layout name.
	 * @return array Elements, or an empty array for an unknown layout.
	 */
	public static function get_elements( $document_type, $layout ) {
		$content = self::get_content( $document_type, $layout );

		if ( ! $content ) {
			return array();
		}

		$menu_id  = Starting_Menu::get_menu_id( $document_type );
		$elements = Plugin::$instance->db->iterate_data(
			$content,
			function ( $element ) use ( $menu_id ) {
				$widget = $element['widgetType'] ?? '';

				if ( self::NAV_MENU_WIDGET === $widget && $menu_id ) {
					$element['settings'] = array_merge( (array) $element['settings'], array( self::NAV_MENU_SETTING => (string) $menu_id ) );
				}

				if ( self::LOGO_PLACEHOLDER === $widget ) {
					return self::logo_element();
				}

				$element['settings'] = self::without_inactive_globals( (array) $element['settings'] );

				return $element;
			}
		);

		return Element_Transfer::regenerate_ids( self::with_site_values( $elements ) );
	}

	/**
	 * Drops a layout's references to Elementor's global colors or fonts when the site has turned those
	 * defaults off in Elementor's settings, so the new header or footer takes the theme's styles as the
	 * site's other Elementor content does.
	 *
	 * @param array $settings Element settings.
	 * @return array
	 */
	private static function without_inactive_globals( $settings ) {
		if ( empty( $settings['__globals__'] ) ) {
			return $settings;
		}

		$kits_manager = Plugin::$instance->kits_manager;
		$is_active    = array(
			'globals/colors'     => $kits_manager->is_custom_colors_enabled(),
			'globals/typography' => $kits_manager->is_custom_typography_enabled(),
		);

		$settings['__globals__'] = array_filter(
			$settings['__globals__'],
			function ( $reference ) use ( $is_active ) {
				return $is_active[ strtok( (string) $reference, '?' ) ] ?? true;
			}
		);

		if ( ! $settings['__globals__'] ) {
			unset( $settings['__globals__'] );
		}

		return $settings;
	}

	/**
	 * Gets a layout as its file defines it, with its placeholders still in place.
	 *
	 * @param string $document_type Document type.
	 * @param string $layout        Layout name.
	 * @return array Elements, or an empty array for an unknown layout.
	 */
	public static function get_content( $document_type, $layout ) {
		if ( ! self::is_known( $document_type, $layout ) ) {
			return array();
		}

		$data = wp_json_file_decode( __DIR__ . "/{$document_type}/{$layout}.json", array( 'associative' => true ) );

		return empty( $data['content'] ) ? array() : $data['content'];
	}

	/**
	 * Whether a document type has the layout.
	 *
	 * @param mixed $document_type Document type.
	 * @param mixed $layout        Layout name.
	 * @return bool
	 */
	private static function is_known( $document_type, $layout ) {
		return is_string( $document_type ) && isset( self::LAYOUTS[ $document_type ] ) && in_array( $layout, self::LAYOUTS[ $document_type ], true );
	}

	/**
	 * Fills the placeholders that take a value from the site: sample links go to the homepage and are named
	 * in the site's language, and the welcome text names the site.
	 *
	 * @param array $elements Elements.
	 * @return array
	 */
	private static function with_site_values( $elements ) {
		$values = array_merge(
			self::get_sample_link_names(),
			array(
				self::HOME_URL_PLACEHOLDER => home_url( '/' ),
				self::WELCOME_PLACEHOLDER  => self::get_welcome_text(),
			)
		);

		array_walk_recursive(
			$elements,
			function ( &$value ) use ( $values ) {
				if ( is_string( $value ) && isset( $values[ $value ] ) ) {
					$value = $values[ $value ];
				}
			}
		);

		return $elements;
	}

	/**
	 * Names of the sample links, by the placeholder that holds each in a layout's file.
	 *
	 * @return string[]
	 */
	private static function get_sample_link_names() {
		return array(
			'pa-link-about'    => __( 'About', 'premium-addons-for-elementor' ),
			'pa-link-services' => __( 'Services', 'premium-addons-for-elementor' ),
			'pa-link-contact'  => __( 'Contact', 'premium-addons-for-elementor' ),
			'pa-link-blog'     => __( 'Blog', 'premium-addons-for-elementor' ),
			'pa-link-faq'      => __( 'FAQ', 'premium-addons-for-elementor' ),
			'pa-link-support'  => __( 'Support', 'premium-addons-for-elementor' ),
			'pa-link-privacy'  => __( 'Privacy Policy', 'premium-addons-for-elementor' ),
			'pa-link-terms'    => __( 'Terms', 'premium-addons-for-elementor' ),
			'pa-link-cookies'  => __( 'Cookies', 'premium-addons-for-elementor' ),
		);
	}

	/**
	 * The top bar's starting text, as Text Editor content.
	 *
	 * @return string
	 */
	private static function get_welcome_text() {
		$site_title = trim( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );

		if ( '' === $site_title ) {
			return sprintf( '<p>%s</p>', esc_html__( 'Welcome', 'premium-addons-for-elementor' ) );
		}

		/* translators: %s: Site title. */
		return sprintf( '<p>%s</p>', esc_html( sprintf( __( 'Welcome to %s', 'premium-addons-for-elementor' ), $site_title ) ) );
	}

	/**
	 * The element every layout shows as its logo: the Site Logo widget once Premium Addons Free offers it, an
	 * image to replace until then. Either one shrinks with a shrinking header.
	 *
	 * @return array
	 */
	private static function logo_element() {
		if ( Layout_Widgets::is_free_widget( self::SITE_LOGO_WIDGET ) ) {
			return self::widget_element(
				self::SITE_LOGO_WIDGET,
				array(
					'logo_source'    => 'site',
					'logo_show_text' => 'no_logo',
				)
			);
		}

		return self::widget_element(
			'image',
			array(
				'_css_classes' => self::LOGO_CLASS,
				'width'        => array(
					'unit'  => 'px',
					'size'  => self::LOGO_WIDTH,
					'sizes' => array(),
				),
			)
		);
	}

	/**
	 * @param string $widget_type Widget type name.
	 * @param array  $settings    Widget settings.
	 * @return array
	 */
	private static function widget_element( $widget_type, $settings ) {
		return array(
			'id'         => '',
			'elType'     => 'widget',
			'widgetType' => $widget_type,
			'settings'   => $settings,
			'elements'   => array(),
		);
	}
}
