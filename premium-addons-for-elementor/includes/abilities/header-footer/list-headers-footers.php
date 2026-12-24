<?php
/**
 * List Headers & Footers.
 *
 * Lists the Premium Addons headers and footers with their status and where they show.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\Abilities\HeaderFooter;

use Elementor\Core\Base\Document;
use Elementor\Plugin;
use PremiumAddons\Includes\Abilities\Contracts\Ability_Handler;
use PremiumAddons\Modules\Header_Footer\Items\Item_Status;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
use PremiumAddons\Modules\Header_Footer\Compatibility\Theme_State;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Ability handler.
 *
 * @since 4.11.132
 */
class List_Headers_Footers implements Ability_Handler {

	// A site has few headers and footers; this keeps one call bounded all the same.
	const MAX_ITEMS = 100;

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'list-headers-footers';
	}

	/**
	 * Get the ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'List Headers & Footers', 'premium-addons-for-elementor' ),
			'description'         => sprintf(
				/* translators: %d: maximum number of items returned. */
				__( 'Lists the Premium Addons Header & Footer Builder items (up to %d, newest first) with their status, where each shows, and the place keys that premium-addons-set-header-footer-rules accepts. A translation shows where its original does.', 'premium-addons-for-elementor' ),
				self::MAX_ITEMS
			),
			'category'            => 'pa-page-post-management',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'default'              => (object) array(),
				'properties'           => array(
					'type' => array(
						'type'        => 'string',
						'enum'        => array( Theme_State::HEADER, Theme_State::FOOTER ),
						'description' => __( 'List only headers or only footers. Leave out for both.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'items'  => array(
						'type'        => 'array',
						'description' => __( 'Items with id, title, type, status, state, label, reason, shows_on, rows, original_id and edit_url.', 'premium-addons-for-elementor' ),
						'items'       => array( 'type' => 'object' ),
					),
					'places' => array(
						'type'        => 'object',
						'description' => __( 'Place keys and their names, for the place of a rule row.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'permission_callback' => array( Item_Access::class, 'can_manage' ),
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		);
	}

	/**
	 * Execute the ability.
	 *
	 * @param array|null $input Ability input.
	 * @return array
	 */
	public function execute( $input = null ) {
		$unavailable = Item_Access::guard_builder();

		if ( $unavailable ) {
			return $unavailable;
		}

		$input = is_array( $input ) ? $input : array();
		$parts = Theme_State::TYPES;
		$types = isset( $input['type'], $parts[ $input['type'] ] ) ? array( $parts[ $input['type'] ] ) : array_values( $parts );

		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- filters stay off so every language's items are listed.
		$posts = get_posts(
			array(
				'post_type'              => Post_Type::POST_TYPE,
				'post_status'            => 'any',
				'numberposts'            => self::MAX_ITEMS,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Elementor keeps the document type in meta only; a site has few items.
					array(
						'key'     => Document::TYPE_META_KEY,
						'value'   => $types,
						'compare' => 'IN',
					),
				),
			)
		);

		return array(
			'items'  => array_map( array( $this, 'describe_item' ), $posts ),
			'places' => Rules::get_place_options(),
		);
	}

	/**
	 * One item as the list shows it.
	 *
	 * @param \WP_Post $post Item.
	 * @return array
	 */
	private function describe_item( $post ) {
		$status      = Item_Status::get( $post );
		$original_id = Translation::original_id( $post->ID );
		$rules       = Rules::get( $original_id );
		$document    = Plugin::$instance->documents->get( $post->ID );

		return array(
			'id'          => $post->ID,
			'title'       => Rules::get_chosen_title( Rules::SINGULAR, $post->ID ),
			'type'        => Item_Status::get_part( $post->ID ),
			'status'      => $post->post_status,
			'state'       => $status['state'],
			'label'       => $status['label'],
			'reason'      => $status['reason'],
			'shows_on'    => Item_Status::shows_on( $rules ),
			'rows'        => Rules::rules_to_rows( $rules ),
			'original_id' => $original_id,
			'edit_url'    => $document ? $document->get_edit_url() : '',
		);
	}
}
