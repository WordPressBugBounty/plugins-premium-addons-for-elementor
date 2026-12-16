<?php
/**
 * Import Custom Widget.
 *
 * Fetches custom widgets from a transfer URL made by premium-addons/export-custom-widget
 * on another site and stores each one as a test revision here. Never publishes.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\Abilities\CustomWidgets;

use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Includes\Abilities\Contracts\Ability_Handler;
use PremiumAddons\Includes\Abilities\Helpers;
use PremiumAddons\Includes\CustomWidgets\Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Ability handler.
 */
class Import_Custom_Widget implements Ability_Handler {

	/**
	 * Get the short ability name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'import-custom-widget';
	}

	/**
	 * Get ability registration arguments.
	 *
	 * @return array
	 */
	public function get_registration_args() {
		return array(
			'label'               => __( 'Import Custom Widgets', 'premium-addons-for-elementor' ),
			'description'         => __( 'Copies custom widgets from another site as unpublished drafts to preview in the editor. Needs Premium Addons Pro.', 'premium-addons-for-elementor' ),
			'category'            => 'pa-custom-widgets',
			'input_schema'        => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'transfer_url' ),
				'properties'           => array(
					'transfer_url'     => array(
						'type'        => 'string',
						'description' => __( 'The transfer_url returned by premium-addons/export-custom-widget on the source site. Before the first import, tell the user which site the link comes from (its address) and which widgets it holds, and import only links from sites the user trusts. A refused import leaves the link usable until it expires, so you can retry after the user decides.', 'premium-addons-for-elementor' ),
					),
					'replace_existing' => array(
						'type'        => 'boolean',
						'default'     => false,
						'description' => __( 'When a widget with the same slug already exists on this site, save the copy as a new test revision of that widget. Its published revision and title stay as they are. Only set this to true after the user confirms replacing the widgets listed in the conflict error.', 'premium-addons-for-elementor' ),
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'widgets'     => array(
						'type'        => 'array',
						'description' => __( 'The imported widgets.', 'premium-addons-for-elementor' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'id'            => array(
									'type'        => 'integer',
									'description' => __( 'Custom widget ID on this site.', 'premium-addons-for-elementor' ),
								),
								'title'         => array(
									'type'        => 'string',
									'description' => __( 'Widget title on this site.', 'premium-addons-for-elementor' ),
								),
								'type'          => array(
									'type'        => 'string',
									'description' => __( 'Elementor widget type key.', 'premium-addons-for-elementor' ),
								),
								'test_revision' => array(
									'type'        => 'integer',
									'description' => __( 'Test revision that holds the imported code.', 'premium-addons-for-elementor' ),
								),
								'action'        => array(
									'type'        => 'string',
									'enum'        => array( 'created', 'updated' ),
									'description' => __( 'created for a new widget, updated when an existing widget got a new test revision.', 'premium-addons-for-elementor' ),
								),
								'dynamic'       => array(
									'type'        => 'boolean',
									'description' => __( 'Whether the widget shows site content.', 'premium-addons-for-elementor' ),
								),
							),
						),
					),
					'source_site' => array(
						'type'        => 'string',
						'description' => __( 'Address of the site the widgets were exported from.', 'premium-addons-for-elementor' ),
					),
					'next_step'   => array(
						'type'        => 'string',
						'description' => __( 'What to do before visitors see the imported widgets.', 'premium-addons-for-elementor' ),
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
					'open_world'  => true,
				),
			),
		);
	}

	/**
	 * Check every widget, then store each one as a test revision.
	 *
	 * @param array|null $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute( $input = null ) {
		$pro_block = Helpers::guard_widget_transfer();

		if ( $pro_block ) {
			return $pro_block;
		}

		$authoring_block = Manager::get_authoring_block();

		if ( $authoring_block ) {
			return $authoring_block;
		}

		if ( empty( $input['transfer_url'] ) || ! is_string( $input['transfer_url'] ) ) {
			return new \WP_Error( 'premium_addons_missing_transfer_url', __( 'Provide the transfer_url returned by premium-addons/export-custom-widget.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		$transfer_url     = esc_url_raw( $input['transfer_url'] );
		$replace_existing = ! empty( $input['replace_existing'] );

		// Not consumed yet: a refused import must leave the link usable for the retry.
		$transfer = $this->fetch_transfer( $transfer_url, false );

		if ( is_wp_error( $transfer ) ) {
			return $transfer;
		}

		$widgets     = array_values( $transfer[ Export_Custom_Widget::KIND ] );
		$source_site = isset( $transfer['source']['site_url'] ) && is_string( $transfer['source']['site_url'] ) ? esc_url_raw( $transfer['source']['site_url'] ) : '';

		$targets    = array();
		$conflicts  = array();
		$seen_slugs = array();

		foreach ( $widgets as $widget ) {
			$error = $this->check_widget( $widget );

			if ( $error ) {
				return $error;
			}

			if ( isset( $seen_slugs[ $widget['slug'] ] ) ) {
				return new \WP_Error( 'premium_addons_invalid_manifest', __( 'The transfer holds the same custom widget twice. Nothing was imported.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
			}

			$seen_slugs[ $widget['slug'] ] = true;

			$existing_id = Manager::get_id_by_slug( $widget['slug'] );

			$targets[] = $existing_id;

			if ( $existing_id ) {
				$conflicts[] = array(
					'id'    => $existing_id,
					'title' => get_the_title( $existing_id ),
					'type'  => 'pa-custom-' . $widget['slug'],
				);
			}
		}

		if ( $conflicts && ! $replace_existing ) {
			return new \WP_Error(
				'premium_addons_invalid_slug',
				sprintf(
					/* translators: 1: list of conflicting widgets, 2: source site address. */
					__( 'These custom widgets already exist on this site: %1$s. The copies come from %2$s. Nothing was imported. Ask the user whether to replace them; if they agree, call again with replace_existing set to true. Replacing adds a new test revision and keeps the published revision and title.', 'premium-addons-for-elementor' ),
					implode(
						', ',
						array_map(
							function ( $conflict ) {
								return sprintf( '"%1$s" (%2$s, ID %3$d)', $conflict['title'], $conflict['type'], $conflict['id'] );
							},
							$conflicts
						)
					),
					$source_site
				),
				array(
					'status'      => 409,
					'conflicts'   => $conflicts,
					'source_site' => $source_site,
				)
			);
		}

		if ( is_wp_error( $this->fetch_transfer( $transfer_url, true ) ) ) {
			return new \WP_Error( 'premium_addons_transfer_data_unavailable', __( 'The transfer link expired or was used while importing. Nothing was imported. Export the widgets again on the source site.', 'premium-addons-for-elementor' ), array( 'status' => 410 ) );
		}

		$imported = array();

		foreach ( $widgets as $index => $widget ) {
			$source = array(
				'title' => $widget['title'],
				'slug'  => $widget['slug'],
				'php'   => $widget['php'],
				'css'   => $widget['css'],
				'js'    => $widget['js'],
			);

			$result = $targets[ $index ] ? Manager::update_draft( $targets[ $index ], $source ) : Manager::create_draft( $source );

			$widget_id = $targets[ $index ] ? $targets[ $index ] : $result;
			$stored    = is_wp_error( $result ) ? $result : Manager::get_revision_source( $widget_id );

			if ( is_wp_error( $stored ) ) {
				return $this->get_partial_import_error( $stored, $imported );
			}

			$imported[] = array(
				'id'            => (int) $widget_id,
				'title'         => $stored['title'],
				'type'          => $stored['type'],
				'test_revision' => $stored['revision'],
				'action'        => $targets[ $index ] ? 'updated' : 'created',
				'dynamic'       => $stored['dynamic'],
			);
		}

		return array(
			'widgets'     => $imported,
			'source_site' => $source_site,
			'next_step'   => __( 'Ask an administrator or editor to preview each widget\'s test revision in Elementor (Premium Addons category). Publish with premium-addons/publish-custom-widget only after an administrator explicitly confirms. Until then, visitors see the previous published revision, if any.', 'premium-addons-for-elementor' ),
		);
	}

	/**
	 * Report a write failure after the link was used up, naming the widgets already stored.
	 *
	 * @param \WP_Error $error    Write failure.
	 * @param array     $imported Widgets stored before the failure.
	 * @return \WP_Error
	 */
	private function get_partial_import_error( $error, $imported ) {
		return new \WP_Error(
			$error->get_error_code(),
			sprintf(
				/* translators: 1: error message, 2: number of widgets already imported. */
				__( '%1$s The transfer link is used up; %2$d widget(s) were already imported (listed in this error\'s data). Export the rest again on the source site.', 'premium-addons-for-elementor' ),
				$error->get_error_message(),
				count( $imported )
			),
			array_merge( (array) $error->get_error_data(), array( 'imported' => $imported ) )
		);
	}

	/**
	 * Fetch a custom widget transfer.
	 *
	 * @param string $transfer_url Signed transfer URL.
	 * @param bool   $consume      Whether to use up the single-use link.
	 * @return array|\WP_Error
	 */
	private function fetch_transfer( $transfer_url, $consume ) {
		$transfer = Helpers::fetch_transfer_payload( $transfer_url, $consume, Export_Custom_Widget::KIND );

		if ( is_wp_error( $transfer ) ) {
			return $this->get_fetch_error( $transfer );
		}

		if ( ! isset( $transfer['kind'] ) || Export_Custom_Widget::KIND !== $transfer['kind'] ) {
			return $this->get_wrong_link_error();
		}

		return $transfer;
	}

	/**
	 * Give the shared fetch errors a status, and name the likely mix-up when the link holds no widgets.
	 *
	 * @param \WP_Error $error Fetch error.
	 * @return \WP_Error
	 */
	private function get_fetch_error( $error ) {
		$code = $error->get_error_code();

		// A page-copy link from export-elements has no custom_widgets key, so the shared check reports it as an invalid manifest.
		if ( 'premium_addons_invalid_manifest' === $code ) {
			return $this->get_wrong_link_error();
		}

		$status = 'premium_addons_invalid_transfer_url' === $code ? 400 : 502;

		return new \WP_Error( $code, $error->get_error_message(), array( 'status' => $status ) );
	}

	/**
	 * Error for a link that holds no custom widgets.
	 *
	 * @return \WP_Error
	 */
	private function get_wrong_link_error() {
		return new \WP_Error( 'premium_addons_invalid_manifest', __( 'This link holds no custom widgets. A page copy link from premium-addons/export-elements goes to premium-addons/import-elements; to copy custom widgets, export them with premium-addons/export-custom-widget on the source site. A link from an older Premium Addons version is refused the same way.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
	}

	/**
	 * Run the create checks on one transferred widget, with errors that name it.
	 *
	 * @param mixed $widget Transferred widget.
	 * @return \WP_Error|null
	 */
	private function check_widget( $widget ) {
		foreach ( array( 'title', 'slug', 'php', 'css', 'js' ) as $field ) {
			if ( ! is_array( $widget ) || ! isset( $widget[ $field ] ) || ! is_string( $widget[ $field ] ) ) {
				return new \WP_Error( 'premium_addons_invalid_manifest', __( 'The transfer holds a malformed custom widget. Nothing was imported.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
			}
		}

		$title = sanitize_text_field( $widget['title'] );

		$is_valid = '' !== $title && 80 >= strlen( $widget['title'] ) && '' !== trim( $widget['php'] )
			&& 40 >= strlen( $widget['slug'] ) && preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $widget['slug'] );

		if ( ! $is_valid ) {
			/* translators: %s: widget title. */
			return new \WP_Error( 'premium_addons_invalid_manifest', sprintf( __( 'The transferred custom widget "%s" has an invalid title or slug. Nothing was imported.', 'premium-addons-for-elementor' ), $title ), array( 'status' => 400 ) );
		}

		$php_source = Manager::validate_source( $widget, $widget['slug'] );

		if ( is_wp_error( $php_source ) ) {
			return new \WP_Error(
				$php_source->get_error_code(),
				/* translators: 1: widget title, 2: validation message. */
				sprintf( __( 'Custom widget "%1$s" was refused, so nothing was imported: %2$s', 'premium-addons-for-elementor' ), $title, $php_source->get_error_message() ),
				$php_source->get_error_data()
			);
		}

		return null;
	}
}
