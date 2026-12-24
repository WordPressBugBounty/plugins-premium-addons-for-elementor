<?php
/**
 * Header & Footer Builder: Post Type.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Items;

use Elementor\Core\Base\Document;
use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Modules\Header_Footer\Documents;
use PremiumAddons\Modules\Header_Footer\Module;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Post_Type.
 *
 * @since 4.11.132
 */
class Post_Type {

	const POST_TYPE = 'pa_header_footer';

	const OPEN_STATUSES = array( 'draft', 'auto-draft', 'trash' );

	/**
	 * Class object
	 *
	 * @var Post_Type|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'wp_insert_post_data', array( $this, 'keep_as_draft' ), PHP_INT_MAX, 2 );
		add_filter( 'request', array( $this, 'refuse_front_end_request' ) );
		add_action( 'elementor/template-library/before_get_source_data', array( $this, 'refuse_template_request' ) );
		add_filter( 'handle_bulk_actions-edit-elementor_library', array( $this, 'refuse_template_bulk_action' ), 1, 3 );
		add_filter( 'elementor/frontend/builder_content_data', array( $this, 'refuse_draft_content' ), 10, 2 );
	}

	/**
	 * Registers the post type.
	 *
	 * The preview inside Elementor's editor needs publicly_queryable. With map_meta_cap on,
	 * WordPress would treat the capability as "edit this post" on the whole site.
	 */
	public function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Theme Builder', 'premium-addons-for-elementor' ),
					'singular_name' => __( 'Header or Footer', 'premium-addons-for-elementor' ),
				),
				'public'              => false,
				'publicly_queryable'  => true,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'author', 'revisions', 'elementor' ),
				// A site-wide part outlives its author: deleting the user without reassigning keeps it, live or not.
				'delete_with_user'    => false,
				'map_meta_cap'        => false,
				'capabilities'        => array(
					'edit_post'          => Module::CAPABILITY,
					'read_post'          => Module::CAPABILITY,
					'delete_post'        => Module::CAPABILITY,
					'edit_posts'         => Module::CAPABILITY,
					'edit_others_posts'  => Module::CAPABILITY,
					'delete_posts'       => Module::CAPABILITY,
					'read_private_posts' => Module::CAPABILITY,
					'create_posts'       => 'do_not_allow',
					'publish_posts'      => Module::CAPABILITY,
				),
			)
		);
	}

	/**
	 * Keeps an item a draft, on every path that saves it, when it has no Show On place or would go live on the
	 * same pages at the same level as a live item.
	 *
	 * The editor refuses such a publish with a message first. wp_publish_post() and set_post_type() skip this
	 * filter; the render check and the resolver still keep an item with no place hidden, and the tie order
	 * picks one of two overlapping items.
	 *
	 * @param array $data    Post data about to be saved.
	 * @param array $postarr Post data as sent, with the item ID.
	 * @return array
	 */
	public function keep_as_draft( $data, $postarr ) {
		if ( self::POST_TYPE !== $data['post_type'] || in_array( $data['post_status'], self::OPEN_STATUSES, true ) ) {
			return $data;
		}

		$post_id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;

		// A translation shows where its original does, so it needs no place of its own.
		if ( Translation::is_translation( $post_id ) ) {
			return $data;
		}

		if ( ! Rules::has_show_rule( Rules::get( $post_id ) ) || ( self::goes_live( $data['post_status'] ) && Overlap::blocks_publish( $post_id ) ) ) {
			$data['post_status'] = 'draft';
		}

		return $data;
	}

	/**
	 * Whether a status makes the item live now or, when scheduled, later without another save.
	 *
	 * @param string $status Post status.
	 * @return bool
	 */
	private static function goes_live( $status ) {
		return in_array( $status, array( 'publish', 'future' ), true );
	}

	/**
	 * Answers "not found" to front-end requests from users without access.
	 *
	 * @param array $query_vars Query variables of the request.
	 * @return array
	 */
	public function refuse_front_end_request( $query_vars ) {
		$requested_types = isset( $query_vars['post_type'] ) ? (array) $query_vars['post_type'] : array();

		if ( in_array( self::POST_TYPE, $requested_types, true ) && ! Admin_Helper::check_user_can( Module::CAPABILITY ) ) {
			return array( 'error' => '404' );
		}

		return $query_vars;
	}

	/**
	 * Refuses to load a header or footer as a template for users without access.
	 *
	 * Elementor's own check lets any user it serves read an unpublished one. A revision holds the same content.
	 *
	 * @param array $args Template request.
	 */
	public function refuse_template_request( $args ) {
		$is_local = isset( $args['source'] ) && 'local' === $args['source'];

		if ( $is_local && $this->is_header_footer( absint( $args['template_id'] ) ) && ! Admin_Helper::check_user_can( Module::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this item.', 'premium-addons-for-elementor' ), 403 );
		}
	}

	/**
	 * Renders nothing for an unpublished header or footer to users without access.
	 *
	 * Elementor Pro's template shortcode renders any ID without checking its status.
	 *
	 * @param array $data    Elementor content.
	 * @param int   $post_id Item being rendered.
	 * @return array
	 */
	public function refuse_draft_content( $data, $post_id ) {
		if ( $this->is_header_footer( $post_id ) && 'publish' !== get_post_status( $post_id ) && ! Admin_Helper::check_user_can( Module::CAPABILITY ) ) {
			return array();
		}

		return $data;
	}

	/**
	 * Whether the item, or the item a revision belongs to, is a header or footer.
	 *
	 * @param int $post_id Item or revision ID.
	 * @return bool
	 */
	public function is_header_footer( $post_id ) {
		$parent_id = wp_is_post_revision( $post_id );

		return self::POST_TYPE === get_post_type( $parent_id ? $parent_id : $post_id );
	}

	/**
	 * The document type of a header or footer, or '' when the post is neither.
	 *
	 * @param int $post_id Post.
	 * @return string Documents\Header::TYPE, Documents\Footer::TYPE or ''.
	 */
	public static function get_item_type( $post_id ) {
		if ( self::POST_TYPE !== get_post_type( $post_id ) ) {
			return '';
		}

		$type = get_post_meta( $post_id, Document::TYPE_META_KEY, true );

		return in_array( $type, array( Documents\Header::TYPE, Documents\Footer::TYPE ), true ) ? $type : '';
	}

	/**
	 * Refuses Elementor's template bulk actions, such as export, on a header or footer for users without access.
	 *
	 * Runs before Elementor's export, which checks no item.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $action      Bulk action.
	 * @param int[]  $post_ids    Selected items.
	 * @return string
	 */
	public function refuse_template_bulk_action( $redirect_to, $action, $post_ids ) {
		foreach ( $post_ids as $post_id ) {
			$this->refuse_template_request(
				array(
					'source'      => 'local',
					'template_id' => $post_id,
				)
			);
		}

		return $redirect_to;
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Post_Type
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
