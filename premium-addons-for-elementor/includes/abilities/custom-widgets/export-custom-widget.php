<?php
/**
 * Export Custom Widget.
 *
 * Packages custom widgets for a copy to another site and returns a short-lived
 * signed transfer URL. The widget source never goes back to the AI client.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\Abilities\CustomWidgets;

use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Includes\Abilities\Contracts\Ability_Handler;
use PremiumAddons\Includes\Abilities\Helpers;
use PremiumAddons\Includes\Abilities\Transfer\Transfer_Controller;
use PremiumAddons\Includes\Abilities\Transfer\Transfer_Signer;
use PremiumAddons\Includes\Abilities\Transfer\Transfer_Store;
use PremiumAddons\Includes\CustomWidgets\Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Ability handler.
 */
class Export_Custom_Widget implements Ability_Handler {

	/**
	 * Transfer kind read by premium-addons/import-custom-widget.
	 */
	const KIND = 'custom_widgets';

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'export-custom-widget';
	}

	/**
	 * Get ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'Export Custom Widgets for Copy', 'premium-addons-for-elementor' ),
			'description'         => __( 'Packages custom widgets so they can be copied to another site. Needs Premium Addons Pro.', 'premium-addons-for-elementor' ),
			'category'            => 'pa-custom-widgets',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'widget_ids' ),
				'properties'           => array(
					'widget_ids' => array(
						'type'        => 'array',
						'minItems'    => 1,
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'description' => __( 'Custom widget IDs from premium-addons/list-custom-widgets. Each widget travels with its published revision, or its test revision when it was never published. One unknown ID fails the whole export.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'output_schema'       => array(
				'type'        => 'object',
				'description' => __( 'The signed transfer reference. The widget code is never returned; it stays on this site until the destination fetches it.', 'premium-addons-for-elementor' ),
				'properties'  => array(
					'transfer_url' => array(
						'type'        => 'string',
						'description' => __( 'Signed, single-use URL to hand to premium-addons/import-custom-widget on the destination site, where the widgets land as test revisions to preview and publish. It does not work with premium-addons/import-elements.', 'premium-addons-for-elementor' ),
					),
					'expires_at'   => array(
						'type'        => 'integer',
						'description' => __( 'Unix timestamp the transfer URL stops working at. Tell the user when it expires.', 'premium-addons-for-elementor' ),
					),
					'summary'      => array(
						'type'        => 'array',
						'description' => __( 'The packaged widgets.', 'premium-addons-for-elementor' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'title'    => array(
									'type'        => 'string',
									'description' => __( 'Widget title.', 'premium-addons-for-elementor' ),
								),
								'type'     => array(
									'type'        => 'string',
									'description' => __( 'Elementor widget type key. It stays the same on the destination.', 'premium-addons-for-elementor' ),
								),
								'revision' => array(
									'type'        => 'integer',
									'description' => __( 'Revision number that was packaged.', 'premium-addons-for-elementor' ),
								),
								'dynamic'  => array(
									'type'        => 'boolean',
									'description' => __( 'Whether the widget shows site content, so importing it needs Premium Addons Pro on the destination.', 'premium-addons-for-elementor' ),
								),
							),
						),
					),
				),
			),
			'permission_callback' => function () {
				return Admin_Helper::check_user_can( 'manage_options' );
			},
			'meta'                => array(
				// Don't want Angie to see this.
				'show_in_rest' => false,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
			),
		);
	}

	/**
	 * Package the widgets and return a signed transfer URL.
	 *
	 * @param array|null $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute( $input = null ) {
		$pro_block = Helpers::guard_widget_transfer();

		if ( $pro_block ) {
			return $pro_block;
		}

		$widget_ids = ! empty( $input['widget_ids'] ) && is_array( $input['widget_ids'] ) ? array_unique( array_map( 'absint', $input['widget_ids'] ) ) : array();

		if ( empty( $widget_ids ) ) {
			return new \WP_Error( 'premium_addons_missing_widget_ids', __( 'Provide at least one custom widget ID.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		$widgets = array();
		$summary = array();

		// All-or-nothing: a partial export would hide the bad ID until the import.
		foreach ( $widget_ids as $widget_id ) {
			$source = Manager::get_revision_source( $widget_id, Manager::get_published_revision( $widget_id ) );

			if ( is_wp_error( $source ) ) {
				if ( 'premium_addons_invalid_widget_id' === $source->get_error_code() ) {
					/* translators: %d: custom widget ID. */
					return new \WP_Error( 'premium_addons_invalid_widget_id', sprintf( __( 'No custom widget with ID %d exists. Nothing was exported.', 'premium-addons-for-elementor' ), $widget_id ), array( 'status' => 404 ) );
				}

				return $source;
			}

			$widgets[] = array(
				'slug'     => $source['slug'],
				// The stored title: the display filters turn quotes and "&" into entities, which would grow it past the import's length limit.
				'title'    => get_post_field( 'post_title', $widget_id, 'raw' ),
				'php'      => $source['php'],
				'css'      => $source['css'],
				'js'       => $source['js'],
				'revision' => $source['revision'],
				'dynamic'  => $source['dynamic'],
			);

			$summary[] = array(
				'title'    => $source['title'],
				'type'     => $source['type'],
				'revision' => $source['revision'],
				'dynamic'  => $source['dynamic'],
			);
		}

		// Widgets are not under "content", so a widget link pasted into import-elements is refused as an invalid manifest.
		$token = Transfer_Store::put(
			array(
				'pa_transfer_version' => Helpers::TRANSFER_VERSION,
				'source'              => array(
					'site_url'          => get_site_url(),
					'pafe_version'      => PREMIUM_ADDONS_VERSION,
					'elementor_version' => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '',
					'exported_at'       => time(),
				),
				'kind'                => self::KIND,
				'custom_widgets'      => $widgets,
			)
		);

		if ( '' === $token ) {
			return new \WP_Error( 'premium_addons_transfer_data_unavailable', __( 'The selected custom widgets could not be packaged for transfer.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		$expires_at = time() + Transfer_Store::ttl();

		return array(
			'transfer_url' => add_query_arg(
				array(
					'token' => $token,
					'exp'   => $expires_at,
					'sig'   => Transfer_Signer::sign( $token, $expires_at ),
				),
				rest_url( Transfer_Controller::REST_NAMESPACE . Transfer_Controller::REST_ROUTE )
			),
			'expires_at'   => $expires_at,
			'summary'      => $summary,
		);
	}
}
