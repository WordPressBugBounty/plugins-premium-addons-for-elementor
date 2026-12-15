<?php
/**
 * Rename Custom Widget.
 *
 * Changes a custom widget's name without creating a revision.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\Abilities\CustomWidgets;

use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Includes\Abilities\Contracts\Ability_Handler;
use PremiumAddons\Includes\CustomWidgets\Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Ability handler.
 */
class Rename_Custom_Widget implements Ability_Handler {

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'rename-custom-widget';
	}

	/**
	 * Get ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'Rename Custom Widget', 'premium-addons-for-elementor' ),
			'description'         => __( 'Renames a custom widget on the dashboard and in the Elementor panel right away, with no new revision or publish step.', 'premium-addons-for-elementor' ),
			'category'            => 'pa-custom-widgets',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'widget_id', 'title' ),
				'properties'           => array(
					'widget_id' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'The stable ID returned by premium-addons/create-custom-widget or premium-addons/list-custom-widgets.', 'premium-addons-for-elementor' ),
					),
					'title'     => array(
						'type'        => 'string',
						'minLength'   => 1,
						'maxLength'   => 80,
						'description' => __( 'The new name. Confirm it with the user before calling. Only the name changes: the slug, widget type, and code stay the same, so pages using the widget keep working. Use this instead of premium-addons/update-custom-widget for a name-only change.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'             => array(
						'type'        => 'integer',
						'description' => __( 'Stable custom widget ID.', 'premium-addons-for-elementor' ),
					),
					'title'          => array(
						'type'        => 'string',
						'description' => __( 'The saved new name.', 'premium-addons-for-elementor' ),
					),
					'previous_title' => array(
						'type'        => 'string',
						'description' => __( 'The name before this change.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'permission_callback' => function () {
				return Admin_Helper::check_user_can( 'manage_options' );
			},
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		);
	}

	/**
	 * Rename the widget record.
	 *
	 * @param array|null $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute( $input = null ) {
		if ( ! isset( $input['widget_id'] ) || ! is_numeric( $input['widget_id'] ) ) {
			return new \WP_Error( 'premium_addons_missing_widget_id', __( 'Provide the ID of the custom widget to rename.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		if ( ! isset( $input['title'] ) || ! is_string( $input['title'] ) ) {
			return new \WP_Error( 'premium_addons_missing_title', __( 'Provide the new widget title as a string.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		$renamed = Manager::rename_widget( absint( $input['widget_id'] ), $input['title'] );

		if ( is_wp_error( $renamed ) ) {
			return $renamed;
		}

		return array(
			'id'             => absint( $input['widget_id'] ),
			'title'          => $renamed['title'],
			'previous_title' => $renamed['previous_title'],
		);
	}
}
