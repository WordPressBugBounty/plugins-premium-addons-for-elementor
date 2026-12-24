<?php
/**
 * Header & Footer Builder: Page and term search.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Editor;

use Elementor\Plugin;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
use PremiumAddons\Modules\Header_Footer\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Finds the pages, posts and terms a "Where it shows" row can name, one page of results at a time.
 *
 * @since 4.11.132
 */
class Search {

	const ACTION = 'pa_header_footer_search';

	const PER_PAGE = 20;

	// Before Elementor prints the templates of its controls, at 10.
	const BEFORE_TEMPLATES_PRIORITY = 9;

	// Only these rule types take chosen IDs.
	const SEARCHABLE_TYPES = array( Rules::SINGULAR, Rules::TERM, Rules::IN_TERM );

	// What WP_Query lists in wp-admin by default: everything but trash and auto-drafts. Password-protected posts are included.
	const POST_STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Class object
	 *
	 * @var Search|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_request' ) );
		add_action( 'elementor/controls/register', array( $this, 'register_control' ) );
		add_filter( 'pa_editor_controls_settings', array( $this, 'add_control_settings' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'skip_control_template' ) );
	}

	/**
	 * Registers the search control of the "Where it shows" rows.
	 *
	 * @param \Elementor\Controls_Manager $controls_manager Controls manager.
	 */
	public function register_control( $controls_manager ) {
		$controls_manager->register( new Search_Control() );
	}

	/**
	 * Adds what the search control's editor view needs to ask for results.
	 *
	 * @param array $settings Settings of the editor's control handlers.
	 * @return array
	 */
	public function add_control_settings( $settings ) {
		$settings['header_footer'] = array(
			'action'          => self::ACTION,
			'nonce'           => wp_create_nonce( Module::NONCE ),
			'place_separator' => Rules::PLACE_SEPARATOR,
		);

		return $settings;
	}

	/**
	 * Keeps the search control's template out of the editor's page source. Its editor view uses the identical
	 * Select2 template. Limiting the control to header and footer pages instead would break its rows when the
	 * editor switches from a page to a header without a reload.
	 */
	public function skip_control_template() {
		add_action( 'wp_footer', array( $this, 'unregister_control' ), self::BEFORE_TEMPLATES_PRIORITY );
	}

	/**
	 * Unregisters the search control for the rest of the editor page, whose control settings are printed by now.
	 */
	public function unregister_control() {
		Plugin::$instance->controls_manager->unregister( Search_Control::TYPE );
	}

	/**
	 * Answers the search request with one page of IDs and titles.
	 */
	public function handle_request() {
		Module::check_request();

		$page = self::posted_text( 'page' );

		$result = self::find(
			sanitize_key( (string) self::posted_text( 'type' ) ),
			sanitize_key( (string) self::posted_text( 'subtype' ) ),
			sanitize_text_field( (string) self::posted_text( 'search' ) ),
			null === $page ? 1 : $page
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message(), $result->get_error_data()['status'] );
		}

		wp_send_json_success( $result );
	}

	/**
	 * One page of the posts or terms of a place that match the search.
	 *
	 * @param string     $type    Rule type: singular, term or in_term.
	 * @param string     $subtype Post type or taxonomy.
	 * @param string     $search  Search text; empty lists all.
	 * @param int|string $page    Page number, from 1.
	 * @return array|\WP_Error Items with id and title, and whether more follow.
	 */
	public static function find( $type, $subtype, $search, $page ) {
		if ( ! in_array( $type, self::SEARCHABLE_TYPES, true ) || ! Rules::is_known_subtype( $type, $subtype ) ) {
			return self::invalid( __( 'Unknown place.', 'premium-addons-for-elementor' ) );
		}

		$page = is_int( $page ) || ( is_string( $page ) && ctype_digit( $page ) ) ? (int) $page : 0;

		if ( $page < 1 ) {
			return self::invalid( __( 'Unknown results page.', 'premium-addons-for-elementor' ) );
		}

		$offset = ( $page - 1 ) * self::PER_PAGE;

		// One extra result tells whether a next page exists, without counting every match.
		$items = in_array( $type, Rules::TERM_TYPES, true )
			? self::find_terms( $subtype, $search, $offset, self::PER_PAGE + 1 )
			: self::find_posts( $subtype, $search, $offset, self::PER_PAGE + 1 );

		return array(
			'items' => array_slice( $items, 0, self::PER_PAGE ),
			'more'  => count( $items ) > self::PER_PAGE,
		);
	}

	/**
	 * Posts of the post type whose title matches, by title.
	 *
	 * @param string $post_type Post type.
	 * @param string $search    Search text.
	 * @param int    $offset    Results to skip.
	 * @param int    $limit     Results to return.
	 * @return array[]
	 */
	private static function find_posts( $post_type, $search, $offset, $limit ) {
		$query = new \WP_Query(
			array(
				'post_type'              => $post_type,
				'post_status'            => self::POST_STATUSES,
				'perm'                   => 'editable',
				's'                      => $search,
				'search_columns'         => array( 'post_title' ),
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'posts_per_page'         => $limit,
				'offset'                 => $offset,
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return array_map(
			function ( $post ) {
				return array(
					'id'    => $post->ID,
					'title' => wp_specialchars_decode( $post->post_title, ENT_QUOTES ),
				);
			},
			$query->posts
		);
	}

	/**
	 * Terms of the taxonomy whose name matches, by name.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $search   Search text.
	 * @param int    $offset   Results to skip.
	 * @param int    $limit    Results to return.
	 * @return array[]
	 */
	private static function find_terms( $taxonomy, $search, $offset, $limit ) {
		$terms = get_terms(
			array(
				'taxonomy'               => $taxonomy,
				'search'                 => $search,
				'hide_empty'             => false,
				'orderby'                => 'name',
				'order'                  => 'ASC',
				'number'                 => $limit,
				'offset'                 => $offset,
				'update_term_meta_cache' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		return array_map(
			function ( $term ) {
				return array(
					'id'    => $term->term_id,
					'title' => wp_specialchars_decode( $term->name, ENT_QUOTES ),
				);
			},
			$terms
		);
	}

	/**
	 * A posted text value, or null when it is missing or not text.
	 *
	 * @param string $key Request key.
	 * @return string|null
	 */
	private static function posted_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- handle_request() checks the nonce first and sanitizes each value for its use.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : null;
	}

	/**
	 * A refused search.
	 *
	 * @param string $message Why.
	 * @return \WP_Error
	 */
	private static function invalid( $message ) {
		return new \WP_Error( 'pa_header_footer_invalid_search', $message, array( 'status' => 400 ) );
	}

	/**
	 * The place values whose rows take chosen pages or terms.
	 *
	 * @param string[] $places Place values, as Rules::get_place_options() lists them.
	 * @return string[]
	 */
	public static function get_searchable_places( $places ) {
		return array_values(
			array_filter(
				$places,
				function ( $place ) {
					return in_array( strtok( $place, Rules::PLACE_SEPARATOR ), self::SEARCHABLE_TYPES, true );
				}
			)
		);
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Search
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
