<?php
/**
 * Header & Footer Builder: Layout preview.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Layouts;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Layout_Preview.
 *
 * Draws a layout's tile in the Add New dialog from the layout's own file, so the tile can't drift from
 * what Create makes. It shows structure only: each element is a neutral shape and the logo is the word "Logo",
 * with no sample content.
 *
 * @since 4.11.132
 */
class Layout_Preview {

	const PARTS = array(
		Layouts::LOGO_PLACEHOLDER => self::LOGO_PART,
		Layouts::NAV_MENU_WIDGET  => 'menu',
		'button'                  => 'button',
		'text-editor'             => 'text',
		'social-icons'            => 'social',
		'premium-icon-list'       => 'list',
	);

	const OTHER_PART = 'other';

	const LOGO_PART = 'logo';

	const MARKS = array(
		'menu'   => 4,
		'social' => 3,
		'list'   => 3,
	);

	const DIRECTIONS = array( 'column', 'row' );

	const JUSTIFY = array( 'flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly' );

	const ALIGN = array( 'stretch', 'flex-start', 'center', 'flex-end' );

	/**
	 * Gets the tile's markup. It is decoration: the layout's name is the tile's text.
	 *
	 * @param string $document_type Document type.
	 * @param string $layout        Layout name.
	 * @return string
	 */
	public static function render( $document_type, $layout ) {
		return sprintf(
			'<span class="pa-header-footer-preview is-%s%s" aria-hidden="true">%s</span>',
			esc_attr( $document_type ),
			Layouts::PLAIN === $layout ? ' is-plain' : '',
			self::render_elements( Layouts::get_content( $document_type, $layout ) )
		);
	}

	/**
	 * Draws elements in their order.
	 *
	 * @param array $elements Elements.
	 * @return string
	 */
	private static function render_elements( $elements ) {
		return implode( '', array_map( array( self::class, 'render_element' ), $elements ) );
	}

	/**
	 * Draws a container as a box with its own direction and alignment, or a widget as a shape.
	 *
	 * @param array $element Element.
	 * @return string
	 */
	private static function render_element( $element ) {
		if ( isset( $element['widgetType'] ) ) {
			return self::render_part( self::PARTS[ $element['widgetType'] ] ?? self::OTHER_PART );
		}

		$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
		$children = isset( $element['elements'] ) && is_array( $element['elements'] ) ? $element['elements'] : array();

		return sprintf(
			'<span class="pa-header-footer-preview-box is-%s is-justify-%s is-align-%s%s">%s</span>',
			esc_attr( self::get_choice( $settings, 'flex_direction', self::DIRECTIONS ) ),
			esc_attr( self::get_choice( $settings, 'flex_justify_content', self::JUSTIFY ) ),
			esc_attr( self::get_choice( $settings, 'flex_align_items', self::ALIGN ) ),
			$children ? '' : ' is-empty',
			self::render_elements( $children )
		);
	}

	/**
	 * A container setting's value when it is one of the known choices, else Elementor's default, the first.
	 *
	 * @param array    $settings Container settings.
	 * @param string   $key      Setting.
	 * @param string[] $choices  Known values, the default first.
	 * @return string
	 */
	private static function get_choice( $settings, $key, $choices ) {
		return isset( $settings[ $key ] ) && in_array( $settings[ $key ], $choices, true ) ? $settings[ $key ] : $choices[0];
	}

	/**
	 * Draws a widget's shape; a menu, a list and social icons are a few marks, and the logo is the word "Logo".
	 *
	 * @param string $part One of PARTS, or OTHER_PART.
	 * @return string
	 */
	private static function render_part( $part ) {
		return sprintf(
			'<span class="pa-header-footer-preview-part is-%s">%s</span>',
			esc_attr( $part ),
			self::LOGO_PART === $part ? esc_html__( 'Logo', 'premium-addons-for-elementor' ) : str_repeat( '<i></i>', self::MARKS[ $part ] ?? 0 )
		);
	}
}
