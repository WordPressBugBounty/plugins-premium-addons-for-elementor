<?php
/**
 * Header & Footer abilities: access checks.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\Abilities\HeaderFooter;

use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Includes\Abilities\Helpers;
use PremiumAddons\Modules\Header_Footer\Module;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Items\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * The builder's own access rule for its abilities: its capability, and for an item, that it is a header or footer.
 *
 * @since 4.11.132
 */
class Item_Access {

	/**
	 * The builder's error codes as the abilities' canonical codes. Anything else is a backend failure.
	 */
	const ERROR_CODES = array(
		'pa_header_footer_not_found'          => 'premium_addons_invalid_item_id',
		'pa_header_footer_translation_rules'  => 'premium_addons_invalid_item_id',
		'pa_header_footer_unknown_type'       => 'premium_addons_invalid_type',
		'pa_header_footer_unknown_layout'     => 'premium_addons_invalid_layout',
		'pa_header_footer_invalid_rules'      => 'premium_addons_invalid_rows',
		'pa_header_footer_no_place'           => 'premium_addons_missing_rows',
		'pa_header_footer_overlap'            => 'premium_addons_missing_replace_ids',
		'pa_header_footer_not_live'           => 'premium_addons_invalid_status',
		'pa_header_footer_in_trash'           => 'premium_addons_invalid_status',
		'pa_header_footer_container_off'      => 'premium_addons_not_initialized',
		'pa_header_footer_widget_unavailable' => 'premium_addons_not_initialized',
	);

	/**
	 * Refuses the call when the site cannot run the builder: the abilities are listed on every site.
	 *
	 * @return \WP_Error|null
	 */
	public static function guard_builder() {
		$elementor_error = Helpers::guard_elementor();

		if ( $elementor_error ) {
			return $elementor_error;
		}

		if ( Module::is_supported() ) {
			return null;
		}

		return new \WP_Error(
			'premium_addons_not_initialized',
			sprintf(
				/* translators: %s: minimum Elementor version. */
				__( 'The Theme Builder needs Elementor %s or newer.', 'premium-addons-for-elementor' ),
				Module::MINIMUM_ELEMENTOR_VERSION
			),
			array( 'status' => 503 )
		);
	}

	/**
	 * A builder refusal under the abilities' canonical code, with its message and data kept.
	 *
	 * @param \WP_Error $error Builder error.
	 * @return \WP_Error
	 */
	public static function to_ability_error( $error ) {
		$code = $error->get_error_code();

		if ( 0 === strpos( $code, 'premium_addons_' ) ) {
			return $error;
		}

		return new \WP_Error(
			isset( self::ERROR_CODES[ $code ] ) ? self::ERROR_CODES[ $code ] : 'premium_addons_header_footer_data_unavailable',
			$error->get_error_message() . self::describe_overlap_ids( $error->get_error_data() ),
			$error->get_error_data()
		);
	}

	/**
	 * Names the overlapping items' IDs in the message: MCP clients get the message without the error data.
	 *
	 * @param mixed $data Error data.
	 * @return string
	 */
	private static function describe_overlap_ids( $data ) {
		if ( empty( $data['overlaps'] ) ) {
			return '';
		}

		return ' ' . sprintf(
			/* translators: %s: comma-separated item IDs. */
			__( 'Overlapping item IDs, to send in replace_ids only after the user agrees to replace them: %s.', 'premium-addons-for-elementor' ),
			implode( ', ', wp_list_pluck( $data['overlaps'], 'id' ) )
		);
	}

	/**
	 * Whether the current user may manage headers and footers.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return Admin_Helper::check_user_can( Module::CAPABILITY );
	}

	/**
	 * Refuses an item_id that is not a header or footer. Checked in execute(): core drops a permission callback's error.
	 *
	 * @param array|null $input Ability input with item_id.
	 * @return \WP_Error|null
	 */
	public static function get_item_error( $input ) {
		return '' === Post_Type::get_item_type( self::get_item_id( $input ) ) ? self::to_ability_error( Rules::not_found() ) : null;
	}

	/**
	 * The item ID of the input.
	 *
	 * @param array|null $input Ability input.
	 * @return int
	 */
	public static function get_item_id( $input ) {
		return is_array( $input ) && isset( $input['item_id'] ) ? absint( $input['item_id'] ) : 0;
	}

	/**
	 * Item IDs the caller chose to Replace.
	 *
	 * @param array|null $input Ability input.
	 * @return int[]
	 */
	public static function get_replace_ids( $input ) {
		return is_array( $input ) && isset( $input['replace_ids'] ) ? wp_parse_id_list( $input['replace_ids'] ) : array();
	}

	/**
	 * The schema of replace_ids, shared by the abilities that may meet an overlap.
	 *
	 * @return array
	 */
	public static function replace_ids_schema() {
		return array(
			'type'        => 'array',
			'items'       => array( 'type' => 'integer' ),
			'description' => __( 'Live items to replace on the pages this item shares with them. Send only IDs from the overlaps of an earlier 409 answer, and only after the user agreed to replace them.', 'premium-addons-for-elementor' ),
		);
	}

	/**
	 * The schema of a "Where it shows" row.
	 *
	 * @return array
	 */
	public static function row_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'list', 'place' ),
			'properties'           => array(
				'list'  => array(
					'type'        => 'string',
					'enum'        => Rules::LISTS,
					'description' => __( 'show: the item shows on this place. except: it does not, even where a show row matches.', 'premium-addons-for-elementor' ),
				),
				'place' => array(
					'type'        => 'string',
					'description' => __( 'A place key from the places that premium-addons-list-headers-footers returns, such as entire_site or singular:page.', 'premium-addons-for-elementor' ),
				),
				'ids'   => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'description' => __( 'Chosen post or term IDs for a singular, term or in_term place; empty means all of them.', 'premium-addons-for-elementor' ),
				),
			),
		);
	}
}
