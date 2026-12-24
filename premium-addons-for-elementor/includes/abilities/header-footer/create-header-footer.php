<?php
/**
 * Create Header or Footer.
 *
 * Creates a Premium Addons header or footer draft from a ready layout.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\Abilities\HeaderFooter;

use PremiumAddons\Includes\Abilities\Contracts\Ability_Handler;
use PremiumAddons\Modules\Header_Footer\Documents\Footer;
use PremiumAddons\Modules\Header_Footer\Documents\Header;
use PremiumAddons\Modules\Header_Footer\Layouts\Layouts;
use PremiumAddons\Modules\Header_Footer\Module;
use PremiumAddons\Modules\Header_Footer\Admin\New_Item;
use PremiumAddons\Modules\Header_Footer\Compatibility\Theme_State;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Ability handler.
 *
 * @since 4.11.132
 */
class Create_Header_Footer implements Ability_Handler {

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'create-header-footer';
	}

	/**
	 * Get the ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'Create Header or Footer', 'premium-addons-for-elementor' ),
			'description'         => __( 'Creates a Premium Addons Header & Footer Builder header or footer from a ready layout, as the Add New dialog does, and turns on the Premium Addons widgets the layout needs. It is not an Elementor Pro theme template (use premium-addons-create-elementor-template for those). The item starts as a draft that shows nowhere: set where it shows with premium-addons-set-header-footer-rules, then publish it with premium-addons-set-header-footer-status.', 'premium-addons-for-elementor' ) . $this->describe_layouts(),
			'category'            => 'pa-page-post-management',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'type', 'layout' ),
				'properties'           => array(
					'type'   => array(
						'type'        => 'string',
						'enum'        => array( Theme_State::HEADER, Theme_State::FOOTER ),
						'description' => __( 'Whether to create a header or a footer.', 'premium-addons-for-elementor' ),
					),
					'layout' => array_merge(
						array(
							'type'        => 'string',
							'description' => __( 'A layout of the chosen type.', 'premium-addons-for-elementor' ),
						),
						$this->get_layout_enum()
					),
					'title'  => array(
						'type'        => 'string',
						'description' => __( 'Title. Leave out for "Header" or "Footer".', 'premium-addons-for-elementor' ),
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'        => array(
						'type'        => 'integer',
						'description' => __( 'The new draft\'s ID.', 'premium-addons-for-elementor' ),
					),
					'status'    => array(
						'type'        => 'string',
						'description' => __( 'Always draft.', 'premium-addons-for-elementor' ),
					),
					'edit_url'  => array(
						'type'        => 'string',
						'description' => __( 'The Elementor editor URL.', 'premium-addons-for-elementor' ),
					),
					'turned_on' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => __( 'Names of the widgets this layout turned on.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'permission_callback' => array( Item_Access::class, 'can_manage' ),
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => false,
					// verify-ignore: destructive -- it only turns on widgets the layout needs, as the Add New dialog does, and lists them in turned_on.
					'destructive' => false,
					'idempotent'  => false,
				),
			),
		);
	}

	/**
	 * Execute the ability.
	 *
	 * @param array|null $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute( $input = null ) {
		$unavailable = Item_Access::guard_builder();

		if ( $unavailable ) {
			return $unavailable;
		}

		$types = Theme_State::TYPES;
		$type  = isset( $input['type'] ) ? sanitize_key( $input['type'] ) : '';

		$result = New_Item::create_from_layout(
			isset( $types[ $type ] ) ? $types[ $type ] : '',
			isset( $input['layout'] ) ? sanitize_key( $input['layout'] ) : '',
			isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : ''
		);

		if ( is_wp_error( $result ) ) {
			return Item_Access::to_ability_error( $result );
		}

		return array(
			'id'        => $result['id'],
			'status'    => get_post_status( $result['id'] ),
			'edit_url'  => $result['edit_url'],
			'turned_on' => $result['turned_on'],
		);
	}

	/**
	 * The layouts as the schema's enum, where the builder runs (see describe_layouts()).
	 *
	 * @return array
	 */
	private function get_layout_enum() {
		if ( ! Module::is_supported() ) {
			return array();
		}

		return array( 'enum' => array_values( array_unique( array_merge( Layouts::LAYOUTS[ Header::TYPE ], Layouts::LAYOUTS[ Footer::TYPE ] ) ) ) );
	}

	/**
	 * Names the layouts. The layout list loads Elementor's document classes, so it is read only where the builder runs.
	 *
	 * @return string
	 */
	private function describe_layouts() {
		if ( ! Module::is_supported() ) {
			return '';
		}

		return ' ' . sprintf(
			/* translators: 1: header layout names, 2: footer layout names. */
			__( 'Header layouts: %1$s. Footer layouts: %2$s.', 'premium-addons-for-elementor' ),
			implode( ', ', Layouts::LAYOUTS[ Header::TYPE ] ),
			implode( ', ', Layouts::LAYOUTS[ Footer::TYPE ] )
		);
	}
}
