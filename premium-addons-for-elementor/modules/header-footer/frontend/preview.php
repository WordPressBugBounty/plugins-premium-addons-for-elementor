<?php
/**
 * Header & Footer Builder: Preview on a page.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Frontend;

use Elementor\Core\Base\Document;
use Elementor\Plugin;
use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Modules\Header_Footer\Documents;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Items\Resolver;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;
use PremiumAddons\Modules\Header_Footer\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Elementor's Preview button opens a real page that shows the user's latest draft of one header or
 * footer in place of the live one. The link works only for the logged-in user it was made for, and only with the
 * builder's permission; for anyone else the page is the live page.
 *
 * @since 4.11.132
 */
class Preview {

	const ITEM_ARG = 'pa_hf_preview';

	const NONCE_ARG = 'pa_hf_preview_nonce';

	// Followed by the item ID, so a link for one item never previews another.
	const NONCE_ACTION = 'pa-header-footer-preview-';

	// Elementor writes a trashed item's content nowhere a preview should show.
	const HIDDEN_STATUSES = array( 'trash', 'auto-draft' );

	/**
	 * Class object
	 *
	 * @var Preview|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_filter( 'elementor/document/urls/wp_preview', array( __CLASS__, 'filter_document_url' ), 10, 2 );
		add_action( 'send_headers', array( __CLASS__, 'keep_out_of_page_caches' ) );
	}

	/**
	 * Points Elementor's Preview button at the page a header or footer shows on. Elementor saves a draft first.
	 *
	 * @param string   $url      Elementor's preview link.
	 * @param Document $document Document being edited.
	 * @return string
	 */
	public static function filter_document_url( $url, $document ) {
		return $document instanceof Documents\Document_Base ? self::get_url( $document->get_main_id() ) : $url;
	}

	/**
	 * The preview link of an item for the current user: the first page its rules match, or the homepage,
	 * in the item's own language. A translation is placed by its original's rules.
	 *
	 * @param int $item_id Item.
	 * @return string
	 */
	public static function get_url( $item_id ) {
		$language = Translation::get_language( $item_id );
		$previous = Translation::switch_language( $language );

		try {
			$page_url = self::get_page_url( Rules::get( Translation::original_id( $item_id ) ), $language );
		} finally {
			Translation::switch_language( $previous );
		}

		return add_query_arg(
			array(
				self::ITEM_ARG  => (int) $item_id,
				self::NONCE_ARG => wp_create_nonce( self::NONCE_ACTION . (int) $item_id ),
			),
			$page_url
		);
	}

	/**
	 * The item this request previews, or 0 when the request is no preview or is refused. The code and the
	 * permission are checked before anything is read about the item.
	 *
	 * @return int
	 */
	public static function get_item_id() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce is verified here.
		$item_id = isset( $_GET[ self::ITEM_ARG ] ) ? absint( wp_unslash( $_GET[ self::ITEM_ARG ] ) ) : 0;
		$nonce   = isset( $_GET[ self::NONCE_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::NONCE_ARG ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$is_allowed = $item_id
			&& is_user_logged_in()
			&& wp_verify_nonce( $nonce, self::NONCE_ACTION . $item_id )
			&& Admin_Helper::check_user_can( Module::CAPABILITY );

		return $is_allowed && self::is_previewable( $item_id ) ? $item_id : 0;
	}

	/**
	 * The item of one type this request previews, or 0.
	 *
	 * @param string $type Documents\Header::TYPE or Documents\Footer::TYPE.
	 * @return int
	 */
	public static function get_item_id_of_type( $type ) {
		$item_id = self::get_item_id();

		return $item_id && Post_Type::get_item_type( $item_id ) === $type ? $item_id : 0;
	}

	/**
	 * The post that holds the current user's latest draft of an item: their autosave of a live item, or the item.
	 *
	 * @param int $item_id Item.
	 * @return int
	 */
	public static function get_latest_draft_id( $item_id ) {
		$document = Plugin::$instance->documents->get_doc_or_auto_save( $item_id, get_current_user_id() );

		return $document ? (int) $document->get_post()->ID : (int) $item_id;
	}

	/**
	 * Tells page caches not to store a preview: it shows one user's draft.
	 */
	public static function keep_out_of_page_caches() {
		if ( ! self::get_item_id() ) {
			return;
		}

		nocache_headers();

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the constant page-cache plugins read.
		}

		do_action( 'litespeed_control_set_nocache', 'header or footer preview' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's hook.
	}

	/**
	 * Whether the post is a header or footer that still exists outside the Trash.
	 *
	 * @param int $item_id Item.
	 * @return bool
	 */
	private static function is_previewable( $item_id ) {
		return '' !== Post_Type::get_item_type( $item_id ) && ! in_array( get_post_status( $item_id ), self::HIDDEN_STATUSES, true );
	}

	/**
	 * The first page the rules match, or the homepage when they name none, in the language.
	 *
	 * @param array       $rules    Rules in the Rules::get() shape.
	 * @param string|null $language Language code, or null when the site has one language.
	 * @return string
	 */
	private static function get_page_url( $rules, $language ) {
		foreach ( $rules['show'] as $row ) {
			$page = self::get_page_of( $row, $language );

			if ( $page && null !== Resolver::level( $rules, array( $page['place'] ) ) ) {
				return $page['url'];
			}
		}

		return self::in_language( home_url( '/' ), $language );
	}

	/**
	 * A page's address in the language, or as it is when the site has one language.
	 *
	 * @param string      $url      Address with no language in it.
	 * @param string|null $language Language code, or null.
	 * @return string
	 */
	private static function in_language( $url, $language ) {
		return $language && '' !== $url ? Translation::url_in_language( $url, $language ) : $url;
	}

	/**
	 * One page a Show On row covers: its place in the rule row shape, and its address. Null when the row has no
	 * page yet, such as a post type with nothing published.
	 *
	 * @param array       $row      Show On row.
	 * @param string|null $language Language code, or null when the site has one language.
	 * @return array|null { place: array, url: string }
	 */
	private static function get_page_of( $row, $language ) {
		$subtype = isset( $row['subtype'] ) ? $row['subtype'] : '';
		$id      = empty( $row['ids'] ) ? 0 : (int) $row['ids'][0];

		switch ( $row['type'] ) {
			case Rules::ENTIRE_SITE:
			case 'front_page':
				$place = array( 'type' => 'front_page' );
				$url   = self::in_language( home_url( '/' ), $language );
				break;
			case 'blog':
				$url = self::in_language( (string) get_post_type_archive_link( 'post' ), $language );
				break;
			case 'search':
				$url = self::in_language( get_search_link(), $language );
				break;
			case 'not_found':
				$url = add_query_arg( 'error', '404', self::in_language( home_url( '/' ), $language ) );
				break;
			case Rules::SINGULAR:
				$id  = $id ? $id : self::get_newest_post_id( array( 'post_type' => $subtype ) );
				$url = $id ? get_permalink( self::version_of( $row['type'], $subtype, $id, $language ) ) : '';
				break;
			case Rules::ARCHIVE:
				$url = self::in_language( (string) get_post_type_archive_link( $subtype ), $language );
				break;
			case Rules::TERM:
				$id  = $id ? $id : self::get_first_term_id( $subtype );
				$url = $id ? get_term_link( self::version_of( $row['type'], $subtype, $id, $language ), $subtype ) : '';
				break;
			case Rules::IN_TERM:
				$post_id   = self::get_newest_post_id( self::in_term_query( $subtype, $id ) );
				$post_type = $post_id ? get_post_type( $post_id ) : '';
				$url       = $post_id ? get_permalink( self::version_of( Rules::SINGULAR, $post_type, $post_id, $language ) ) : '';
				break;
			default:
				$url = '';
		}

		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}

		return array(
			'place' => isset( $place ) ? $place : array_filter(
				array(
					'type'    => $row['type'],
					'subtype' => $subtype,
					'id'      => $id,
				)
			),
			'url'   => $url,
		);
	}

	/**
	 * The page or term in the language, or the one given when it has no version there or the site has one language.
	 *
	 * @param string      $rule_type Rule type, which says whether the ID is a post's or a term's.
	 * @param string      $subtype   Post type or taxonomy.
	 * @param int         $id        Post or term ID.
	 * @param string|null $language  Language code, or null.
	 * @return int
	 */
	private static function version_of( $rule_type, $subtype, $id, $language ) {
		return $language ? Translation::in_language( $rule_type, $subtype, $id, $language ) : (int) $id;
	}

	/**
	 * Query arguments for the posts that have a term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $term_id  Term.
	 * @return array
	 */
	private static function in_term_query( $taxonomy, $term_id ) {
		$taxonomy_object = get_taxonomy( $taxonomy );

		return array(
			'post_type' => $taxonomy_object ? $taxonomy_object->object_type : 'post',
			'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one post, only when the editor builds its preview link.
				array(
					'taxonomy'         => $taxonomy,
					'terms'            => $term_id,
					'include_children' => false,
				),
			),
		);
	}

	/**
	 * The newest published post a query finds, or 0.
	 *
	 * @param array $query Query arguments.
	 * @return int
	 */
	private static function get_newest_post_id( $query ) {
		$posts = new \WP_Query(
			$query + array(
				'post_status'         => 'publish',
				'posts_per_page'      => 1,
				'fields'              => 'ids',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);

		return $posts->posts ? (int) $posts->posts[0] : 0;
	}

	/**
	 * The first term of a taxonomy that has posts, or 0.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return int
	 */
	private static function get_first_term_id( $taxonomy ) {
		$term_ids = get_terms(
			array(
				'taxonomy' => $taxonomy,
				'number'   => 1,
				'fields'   => 'ids',
			)
		);

		return is_array( $term_ids ) && $term_ids ? (int) $term_ids[0] : 0;
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Preview
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
