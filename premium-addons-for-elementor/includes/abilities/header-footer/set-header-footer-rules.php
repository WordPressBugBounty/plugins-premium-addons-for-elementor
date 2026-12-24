<?php
/**
 * Set Header or Footer Rules.
 *
 * Sets where a Premium Addons header or footer shows.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\Abilities\HeaderFooter;

use PremiumAddons\Includes\Abilities\Contracts\Ability_Handler;
use PremiumAddons\Modules\Header_Footer\Items\Item_Status;
use PremiumAddons\Modules\Header_Footer\Admin\Row_Actions;
use PremiumAddons\Modules\Header_Footer\Items\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Ability handler.
 *
 * @since 4.11.132
 */
class Set_Header_Footer_Rules implements Ability_Handler {

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'set-header-footer-rules';
	}

	/**
	 * Get the ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'Set Header or Footer Rules', 'premium-addons-for-elementor' ),
			'description'         => __( 'Replaces the "Where it shows" rows of a Premium Addons header or footer, with the list\'s checks. A live item must keep a show row. If the rows would show a live item on the same pages as another live item, the answer is a 409 listing the overlaps: show them to the user and ask before sending again with their IDs in replace_ids. A translation has no rows of its own; change its original instead.', 'premium-addons-for-elementor' ),
			'category'            => 'pa-page-post-management',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'item_id', 'rows' ),
				'properties'           => array(
					'item_id'     => array(
						'type'        => 'integer',
						'description' => __( 'The header or footer ID.', 'premium-addons-for-elementor' ),
					),
					'rows'        => array(
						'type'        => 'array',
						'items'       => Item_Access::row_schema(),
						'description' => __( 'Every row the item keeps; rows left out are removed.', 'premium-addons-for-elementor' ),
					),
					'replace_ids' => Item_Access::replace_ids_schema(),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'item_id'  => array(
						'type'        => 'integer',
						'description' => __( 'The header or footer ID.', 'premium-addons-for-elementor' ),
					),
					'rows'     => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'object' ),
						'description' => __( 'The rows as saved.', 'premium-addons-for-elementor' ),
					),
					'shows_on' => array(
						'type'        => 'string',
						'description' => __( 'Summary of where it shows.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'permission_callback' => array( Item_Access::class, 'can_manage' ),
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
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

		$item_error = Item_Access::get_item_error( $input );

		if ( $item_error ) {
			return $item_error;
		}

		$item_id = Item_Access::get_item_id( $input );

		$saved = Row_Actions::save_rules( $item_id, isset( $input['rows'] ) ? $input['rows'] : null, Item_Access::get_replace_ids( $input ) );

		if ( is_wp_error( $saved ) ) {
			return Item_Access::to_ability_error( $saved );
		}

		$rules = Rules::get( $item_id );

		return array(
			'item_id'  => $item_id,
			'rows'     => Rules::rules_to_rows( $rules ),
			'shows_on' => Item_Status::shows_on( $rules ),
		);
	}
}
