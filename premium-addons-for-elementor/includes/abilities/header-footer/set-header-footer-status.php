<?php
/**
 * Set Header or Footer Status.
 *
 * Publishes a Premium Addons header or footer, or switches it to draft.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\Abilities\HeaderFooter;

use PremiumAddons\Includes\Abilities\Contracts\Ability_Handler;
use PremiumAddons\Modules\Header_Footer\Items\Item_Status;
use PremiumAddons\Modules\Header_Footer\Items\Replacement;
use PremiumAddons\Modules\Header_Footer\Admin\Row_Actions;
use PremiumAddons\Modules\Header_Footer\Compatibility\Theme_State;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Ability handler.
 *
 * @since 4.11.132
 */
class Set_Header_Footer_Status implements Ability_Handler {

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'set-header-footer-status';
	}

	/**
	 * Get the ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'Set Header or Footer Status', 'premium-addons-for-elementor' ),
			'description'         => __( 'Publishes a Premium Addons header or footer, or switches a live one to draft, with the editor\'s checks. Use this, not premium-addons-change-post-status, for these items. Publishing needs a show row (see premium-addons-set-header-footer-rules). If it would show on the same pages as another live item, the answer is a 409 listing the overlaps: show them to the user and ask before sending again with their IDs in replace_ids. Switching to draft answers with what visitors see instead. Asking for the status it already has changes nothing and says so.', 'premium-addons-for-elementor' ),
			'category'            => 'pa-page-post-management',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'item_id', 'status' ),
				'properties'           => array(
					'item_id'     => array(
						'type'        => 'integer',
						'description' => __( 'The header or footer ID.', 'premium-addons-for-elementor' ),
					),
					'status'      => array(
						'type'        => 'string',
						'enum'        => array( 'publish', 'draft' ),
						'description' => __( 'The new status.', 'premium-addons-for-elementor' ),
					),
					'replace_ids' => Item_Access::replace_ids_schema(),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'item_id'     => array(
						'type'        => 'integer',
						'description' => __( 'The header or footer ID.', 'premium-addons-for-elementor' ),
					),
					'status'      => array(
						'type'        => 'string',
						'description' => __( 'The status after the change.', 'premium-addons-for-elementor' ),
					),
					'label'       => array(
						'type'        => 'string',
						'description' => __( 'The status as the list shows it, such as Live.', 'premium-addons-for-elementor' ),
					),
					'message'     => array(
						'type'        => 'string',
						'description' => __( 'Set when the item already had this status, so nothing changed.', 'premium-addons-for-elementor' ),
					),
					'replacement' => array(
						'type'        => 'string',
						'description' => __( 'When switched to draft: what shows instead on the pages it showed on.', 'premium-addons-for-elementor' ),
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
		$status  = isset( $input['status'] ) ? $input['status'] : '';
		$result  = array( 'item_id' => $item_id );

		if ( ! in_array( $status, array( 'publish', 'draft' ), true ) ) {
			return new \WP_Error( 'premium_addons_invalid_status', __( 'Status must be publish or draft.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		if ( get_post_status( $item_id ) === $status ) {
			return $this->describe( $item_id, array_merge( $result, array( 'message' => $this->get_unchanged_message( $item_id, $status ) ) ) );
		}

		if ( 'draft' === $status ) {
			// Said before the change: it describes the pages the item shows on while live.
			$result['replacement'] = Replacement::describe( $item_id );
			$changed               = Row_Actions::to_draft( $item_id );
		} else {
			$changed = Row_Actions::publish( $item_id, Item_Access::get_replace_ids( $input ) );
		}

		if ( is_wp_error( $changed ) ) {
			return Item_Access::to_ability_error( $changed );
		}

		return $this->describe( $item_id, $result );
	}

	/**
	 * The answer: the item's status now, after what the call reported.
	 *
	 * @param int   $item_id Item.
	 * @param array $result  What the call reported.
	 * @return array
	 */
	private function describe( $item_id, $result ) {
		$post = get_post( $item_id );

		return array_merge(
			$result,
			array(
				'status' => $post->post_status,
				'label'  => Item_Status::get( $post )['label'],
			)
		);
	}

	/**
	 * Says that a repeated request changed nothing.
	 *
	 * @param int    $item_id Item.
	 * @param string $status  The status it already has.
	 * @return string
	 */
	private function get_unchanged_message( $item_id, $status ) {
		$is_footer = Theme_State::FOOTER === Item_Status::get_part( $item_id );

		if ( 'draft' === $status ) {
			return $is_footer
				? __( 'This footer is already a draft. No changes were needed.', 'premium-addons-for-elementor' )
				: __( 'This header is already a draft. No changes were needed.', 'premium-addons-for-elementor' );
		}

		return $is_footer
			? __( 'This footer is already published. No changes were needed.', 'premium-addons-for-elementor' )
			: __( 'This header is already published. No changes were needed.', 'premium-addons-for-elementor' );
	}
}
