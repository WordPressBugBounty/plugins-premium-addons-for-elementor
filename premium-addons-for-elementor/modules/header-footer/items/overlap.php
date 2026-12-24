<?php
/**
 * Header & Footer Builder: Overlap.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Items;

use Elementor\Core\Base\Document;
use PremiumAddons\Modules\Header_Footer\Admin\Row_Actions;
use PremiumAddons\Modules\Header_Footer\Frontend\Output;
use PremiumAddons\Modules\Header_Footer\Module;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Finds the live items of the same type that would show on the same pages at the same level,
 * and places an item above the ones the user chose to Replace.
 *
 * A page is shared when the Resolver gives both items the same level on it. Pages are counted as the site's
 * published posts and pages, term archives, post type archives, the homepage, the blog page, search results
 * and the 404 page. Pages no rule can name, such as author archives, are not counted.
 *
 * @since 4.11.132
 */
class Overlap {

	const ACTION = 'pa_header_footer_overlaps';

	// How long a publish waits for another publish of the same type to finish.
	const LOCK_WAIT_SECONDS = 5;

	/**
	 * Class object
	 *
	 * @var Overlap|null
	 */
	private static $instance = null;

	/**
	 * Items whose publish the editor save checked in this request, with the user's Replace choice.
	 *
	 * @var bool[] Item ID => true.
	 */
	private static $checked = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_request' ) );
	}

	/**
	 * Answers which live items the publish dialog's rows would overlap.
	 */
	public function handle_request() {
		Module::check_request();

		$item_id = isset( $_POST['item'] ) && is_string( $_POST['item'] ) ? absint( $_POST['item'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$rows    = isset( $_POST['rows'] ) && is_string( $_POST['rows'] ) ? json_decode( wp_unslash( $_POST['rows'] ), true ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked above; Rules::check() validates every field.
		$clean   = Rules::check( $item_id, Rules::rows_to_rules( $rows ) );

		if ( is_wp_error( $clean ) ) {
			wp_send_json_error( $clean->get_error_message(), $clean->get_error_data()['status'] );
		}

		wp_send_json_success( array( 'overlaps' => self::find( $item_id, get_post_meta( $item_id, Document::TYPE_META_KEY, true ), $clean ) ) );
	}

	/**
	 * The live items of the type that share pages at the same level with these rules.
	 *
	 * @param int    $item_id Item the rules belong to; never listed.
	 * @param string $type    Document type, such as Documents\Header::TYPE.
	 * @param array  $rules   Rules in the Rules::get() shape.
	 * @return array[] Each with the item's id, title, the number of shared pages, and the Show On places of these
	 *                 rules that share them.
	 */
	public static function find( $item_id, $type, $rules ) {
		$overlaps = array();

		foreach ( self::get_live_items( $type ) as $other_id => $other_rules ) {
			if ( (int) $item_id === $other_id ) {
				continue;
			}

			$pages = self::count_shared_pages( $rules, $other_rules );

			if ( $pages > 0 ) {
				$overlaps[] = array(
					'id'     => $other_id,
					'title'  => get_post_field( 'post_title', $other_id ),
					'pages'  => $pages,
					'places' => self::get_shared_places( $rules, $other_rules ),
				);
			}
		}

		return $overlaps;
	}

	/**
	 * The Show On places of the first rules that share pages with the second, as the dialog names them.
	 *
	 * @param array $first  Rules.
	 * @param array $second Rules.
	 * @return array[] Each with the place value and its chosen IDs.
	 */
	private static function get_shared_places( $first, $second ) {
		$places = array();

		foreach ( $first['show'] as $rule ) {
			if ( self::count_shared_pages( array( 'show' => array( $rule ) ) + $first, $second ) > 0 ) {
				$places[] = array(
					'place' => Rules::place_value( $rule ),
					'ids'   => isset( $rule['ids'] ) ? array_map( 'strval', $rule['ids'] ) : array(),
				);
			}
		}

		return $places;
	}

	/**
	 * The save-time check: every overlap must be one the user chose to Replace.
	 *
	 * @param int    $item_id     Item being published.
	 * @param string $type        Document type.
	 * @param array  $rules       Rules in the Rules::get() shape.
	 * @param int[]  $replace_ids Items the user chose to Replace.
	 * @return int[]|\WP_Error The overlapping items this one replaces, or the overlaps left.
	 */
	public static function check_save( $item_id, $type, $rules, $replace_ids ) {
		$overlaps = self::find( $item_id, $type, $rules );
		$left     = array_filter(
			$overlaps,
			function ( $overlap ) use ( $replace_ids ) {
				return ! in_array( $overlap['id'], $replace_ids, true );
			}
		);

		if ( ! $left ) {
			return array_column( $overlaps, 'id' );
		}

		$names = array_map(
			function ( $overlap ) {
				/* translators: 1: item title, 2: number of pages. */
				return sprintf( _n( '“%1$s” (%2$d page)', '“%1$s” (%2$d pages)', $overlap['pages'], 'premium-addons-for-elementor' ), $overlap['title'], $overlap['pages'] );
			},
			$left
		);

		return new \WP_Error(
			'pa_header_footer_overlap',
			/* translators: %s: list of items with their page counts. */
			sprintf( __( 'Another item already shows on the same pages at the same level: %s. Replace it there, or change where this one shows.', 'premium-addons-for-elementor' ), implode( ', ', $names ) ),
			array(
				'status'   => 409,
				'overlaps' => array_values( $left ),
			)
		);
	}

	/**
	 * Saves a change to an item that is or becomes live, while no other item of the type is published: checks the
	 * rules, lets the caller write, then places the item above the ones it replaces.
	 *
	 * @param int      $item_id       Item.
	 * @param string   $type          Document type.
	 * @param mixed    $rules         Rules as sent.
	 * @param int[]    $replace_ids   Items the user chose to Replace.
	 * @param string[] $live_statuses Statuses in which the item's stored rules were already checked: the same rules
	 *                                keep what was decided then, and only an item in one of them is placed.
	 * @param callable $save          Writes the change; returns whether it was saved.
	 * @return bool|\WP_Error What $save returned, or why the change is refused.
	 */
	public static function save_checked( $item_id, $type, $rules, $replace_ids, $live_statuses, $save ) {
		return Module::run_locked(
			Module::lock_name( 'pa_header_footer_', $type ),
			self::LOCK_WAIT_SECONDS,
			new \WP_Error( 'pa_header_footer_busy', __( 'Another header or footer is being published. Try again in a moment.', 'premium-addons-for-elementor' ), array( 'status' => 409 ) ),
			function () use ( $item_id, $type, $rules, $replace_ids, $live_statuses, $save ) {
				try {
					$replaced = self::check_change( $item_id, $type, $rules, $replace_ids, $live_statuses );

					if ( is_wp_error( $replaced ) ) {
						return $replaced;
					}

					self::set_checked( $item_id, true );

					$saved = $save();

					if ( $saved && $replaced && in_array( get_post_status( $item_id ), $live_statuses, true ) ) {
						self::place_above( $item_id, $replaced );
					}

					return $saved;
				} finally {
					self::set_checked( $item_id, false );
				}
			}
		);
	}

	/**
	 * Refuses rules that overlap a live item the user did not Replace.
	 *
	 * @param int      $item_id       Item.
	 * @param string   $type          Document type.
	 * @param mixed    $rules         Rules as sent.
	 * @param int[]    $replace_ids   Items the user chose to Replace.
	 * @param string[] $live_statuses See save_checked().
	 * @return int[]|\WP_Error The overlapping items this one replaces, or why the rules are refused.
	 */
	private static function check_change( $item_id, $type, $rules, $replace_ids, $live_statuses ) {
		$clean = Rules::check( $item_id, $rules );

		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		if ( in_array( get_post_status( $item_id ), $live_statuses, true ) && Rules::get( $item_id ) === $clean ) {
			return array();
		}

		return self::check_save( $item_id, $type, $clean, $replace_ids );
	}

	/**
	 * Whether a publish outside the editor, such as post.php or the AI change-status ability, would leave
	 * the item on the same pages at the same level as a live item. Those paths have no Replace choice.
	 *
	 * @param int $item_id Item about to be published.
	 * @return bool
	 */
	public static function blocks_publish( $item_id ) {
		// A live or scheduled item's rules were checked when it got that status, and a change to them is checked
		// where it is saved, so saving the item again, such as a rename, keeps its status.
		if ( isset( self::$checked[ $item_id ] ) || in_array( get_post_status( $item_id ), Row_Actions::LIVE_STATUSES, true ) ) {
			return false;
		}

		$type = get_post_meta( $item_id, Document::TYPE_META_KEY, true );

		return (bool) self::find( $item_id, $type, Rules::get( $item_id ) );
	}

	/**
	 * Records that the editor save checked the item's publish, so the save path filter does not refuse it again.
	 *
	 * @param int  $item_id Item.
	 * @param bool $checked Whether the check passed; false once the save is over.
	 */
	public static function set_checked( $item_id, $checked ) {
		if ( $checked ) {
			self::$checked[ $item_id ] = true;
		} else {
			unset( self::$checked[ $item_id ] );
		}
	}

	/**
	 * Places the item above the items it replaces, so it wins their shared pages and they return when it is removed.
	 *
	 * @param int   $item_id      Item.
	 * @param int[] $replaced_ids Items it replaces.
	 */
	public static function place_above( $item_id, $replaced_ids ) {
		$placed_at = time();

		foreach ( $replaced_ids as $replaced_id ) {
			$placed_at = max( $placed_at, Item_Index::get_placed_at( get_post( $replaced_id ) ) + 1 );
		}

		update_post_meta( $item_id, Item_Index::PLACED_AT_META_KEY, $placed_at );
	}

	/**
	 * Published and scheduled items of the type with their rules, read from the database. A scheduled item counts
	 * because cron's wp_publish_post() makes it live without the save filter. The cached index or this request's
	 * caches may predate a publish another request just finished.
	 *
	 * @param string $type Document type.
	 * @return array Item ID => rules.
	 */
	private static function get_live_items( $type ) {
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- must read past every cache.
		$ids = get_posts(
			array(
				'post_type'     => Post_Type::POST_TYPE,
				'post_status'   => array( 'publish', 'future' ),
				'lang'          => Translation::EVERY_LANGUAGE,
				'numberposts'   => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_numberposts -- a site has few items.
				'fields'        => 'ids',
				'cache_results' => false,
				'meta_key'      => Document::TYPE_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- few items.
				'meta_value'    => $type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- few items.
			)
		);

		$items = array();

		foreach ( $ids as $id ) {
			wp_cache_delete( $id, 'post_meta' );
			$items[ (int) $id ] = Rules::get( $id );
		}

		return $items;
	}

	/**
	 * How many pages both items would show on at the same level.
	 *
	 * @param array $first  Rules.
	 * @param array $second Rules.
	 * @return int
	 */
	private static function count_shared_pages( $first, $second ) {
		$tally = self::tally_pages(
			array( $first, $second ),
			function ( $page ) use ( $first, $second ) {
				return self::is_shared( $first, $second, $page ) ? 'shared' : null;
			}
		);

		return isset( $tally['shared'] ) ? $tally['shared'] : 0;
	}

	/**
	 * Counts the site's pages by what the callback answers for each. Pages are the ones the class comment lists.
	 *
	 * @param array[]  $rules_list Rules of every item the callback reads.
	 * @param callable $classify   Gets the places a page is; returns the key to count it under, or null to skip it.
	 * @return int[] Number of pages by key.
	 */
	public static function tally_pages( $rules_list, $classify ) {
		$tally = array();

		foreach ( self::describe_fixed_pages() as $page ) {
			self::add_pages( $tally, $classify( $page ), 1 );
		}

		$posts = self::get_named_posts( $rules_list );

		foreach ( Rules::get_post_types() as $post_type ) {
			self::tally_posts( $tally, $classify, $post_type, $posts );
		}

		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			if ( Rules::is_known_subtype( Rules::TERM, $taxonomy ) ) {
				self::tally_terms( $tally, $classify, $rules_list, $taxonomy );
			}
		}

		return $tally;
	}

	/**
	 * Adds pages to a tally under a key.
	 *
	 * @param int[]           $tally Number of pages by key.
	 * @param string|int|null $key   Key, or null to count nothing.
	 * @param int             $pages Number of pages.
	 */
	private static function add_pages( &$tally, $key, $pages ) {
		if ( null !== $key && $pages > 0 ) {
			$tally[ $key ] = ( isset( $tally[ $key ] ) ? $tally[ $key ] : 0 ) + $pages;
		}
	}

	/**
	 * Whether the Resolver gives both items the same level on the page.
	 *
	 * @param array $first  Rules.
	 * @param array $second Rules.
	 * @param array $page   Places the page is.
	 * @return bool
	 */
	private static function is_shared( $first, $second, $page ) {
		$level = Resolver::level( $first, $page );

		return null !== $level && Resolver::level( $second, $page ) === $level;
	}

	/**
	 * The pages that are no post and no term: search, 404, post type archives, and the homepage and blog page
	 * when they are not a static page.
	 *
	 * @return array[]
	 */
	private static function describe_fixed_pages() {
		$blog  = array(
			array( 'type' => 'blog' ),
			array(
				'type'    => Rules::ARCHIVE,
				'subtype' => 'post',
			),
		);
		$pages = array( array( array( 'type' => 'search' ) ), array( array( 'type' => 'not_found' ) ) );

		if ( ! self::get_front_page_id() ) {
			$pages[] = array_merge( array( array( 'type' => 'front_page' ) ), $blog );
		} elseif ( self::get_blog_page_id() ) {
			$pages[] = $blog;
		}

		foreach ( Rules::get_post_types() as $post_type ) {
			if ( 'post' !== $post_type && Rules::is_known_subtype( Rules::ARCHIVE, $post_type ) ) {
				$pages[] = array(
					array(
						'type'    => Rules::ARCHIVE,
						'subtype' => $post_type,
					),
				);
			}
		}

		return $pages;
	}

	/**
	 * Posts of one post type. Posts a rule names, by ID or by term, and the static homepage are checked
	 * one by one. Every other post matches the same rows, so one check covers them all.
	 *
	 * @param int[]      $tally     Number of pages by key.
	 * @param callable   $classify  See tally_pages().
	 * @param string     $post_type Post type.
	 * @param \WP_Post[] $posts     Published posts a rule names, and the homepage and blog page.
	 */
	private static function tally_posts( &$tally, $classify, $post_type, $posts ) {
		$named = 0;

		foreach ( $posts as $post ) {
			if ( $post->post_type !== $post_type ) {
				continue;
			}

			++$named;

			// The blog page shows the posts archive, which describe_fixed_pages() counts.
			if ( self::get_blog_page_id() !== $post->ID ) {
				self::add_pages( $tally, $classify( self::describe_post( $post ) ), 1 );
			}
		}

		$any_other = array(
			array(
				'type'    => Rules::SINGULAR,
				'subtype' => $post_type,
				'id'      => 0,
			),
		);

		$key = $classify( $any_other );

		if ( null !== $key ) {
			self::add_pages( $tally, $key, (int) wp_count_posts( $post_type )->publish - $named );
		}
	}

	/**
	 * Term archives of one taxonomy, the same way as posts.
	 *
	 * @param int[]    $tally      Number of pages by key.
	 * @param callable $classify   See tally_pages().
	 * @param array[]  $rules_list Rules of every item the callback reads.
	 * @param string   $taxonomy   Taxonomy.
	 */
	private static function tally_terms( &$tally, $classify, $rules_list, $taxonomy ) {
		$term_ids = self::get_named_ids( $rules_list, Rules::TERM, $taxonomy );
		$term_ids = $term_ids ? get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'include'    => $term_ids,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		) : array();

		foreach ( $term_ids as $term_id ) {
			self::add_pages( $tally, $classify( array( self::term_place( Rules::TERM, $taxonomy, $term_id ) ) ), 1 );
		}

		$key = $classify( array( self::term_place( Rules::TERM, $taxonomy, 0 ) ) );

		if ( null !== $key ) {
			$total = wp_count_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			);

			self::add_pages( $tally, $key, (int) $total - count( $term_ids ) );
		}
	}

	/**
	 * Published posts that a rule names by ID or by term, and the static homepage and blog page, whose pages
	 * are described apart.
	 *
	 * @param array[] $rules_list Rules of both items.
	 * @return \WP_Post[]
	 */
	private static function get_named_posts( $rules_list ) {
		$ids = array_filter( array( self::get_front_page_id(), self::get_blog_page_id() ) );

		foreach ( Rules::get_post_types() as $post_type ) {
			$ids = array_merge( $ids, self::get_named_ids( $rules_list, Rules::SINGULAR, $post_type ) );
		}

		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			$term_ids = self::get_named_ids( $rules_list, Rules::IN_TERM, $taxonomy );

			if ( $term_ids ) {
				$ids = array_merge( $ids, self::get_posts_in_terms( $taxonomy, $term_ids ) );
			}
		}

		if ( ! $ids ) {
			return array();
		}

		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- runs only on a publish check.
		return get_posts(
			array(
				'post_type'   => Rules::get_post_types(),
				'post_status' => 'publish',
				'include'     => array_unique( $ids ),
				'numberposts' => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_numberposts -- every named post is counted.
			)
		);
	}

	/**
	 * IDs of published posts that have one of the terms. Exact terms only, as the place matches.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int[]  $term_ids Term IDs.
	 * @return int[]
	 */
	private static function get_posts_in_terms( $taxonomy, $term_ids ) {
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- runs only on a publish check.
		return get_posts(
			array(
				'post_type'   => Rules::get_post_types(),
				'post_status' => 'publish',
				'fields'      => 'ids',
				'numberposts' => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_numberposts -- the overlap check counts every post in the term.
				'tax_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- runs only on a publish check.
					array(
						'taxonomy'         => $taxonomy,
						'terms'            => $term_ids,
						'include_children' => false,
					),
				),
			)
		);
	}

	/**
	 * IDs that the Show On and Exclude rows of one place choose, in any of the rules.
	 *
	 * @param array[] $rules_list Rules.
	 * @param string  $type       Rule type.
	 * @param string  $subtype    Post type or taxonomy.
	 * @return int[]
	 */
	private static function get_named_ids( $rules_list, $type, $subtype ) {
		$place = self::term_place( $type, $subtype, 0 );
		$ids   = array();

		foreach ( $rules_list as $rules ) {
			foreach ( Rules::LISTS as $list ) {
				foreach ( $rules[ $list ] as $row ) {
					if ( Rules::is_same_place( $row, $place ) && ! empty( $row['ids'] ) ) {
						$ids = array_merge( $ids, $row['ids'] );
					}
				}
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * The places a visitor sees on a single post, as the front end describes them.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	private static function describe_post( $post ) {
		$page = array( self::term_place( Rules::SINGULAR, $post->post_type, $post->ID ) );

		if ( self::get_front_page_id() === $post->ID ) {
			$page[] = array( 'type' => 'front_page' );
		}

		return array_merge( $page, Output::describe_terms_of( $post ) );
	}

	/**
	 * A place with a post type or taxonomy and one ID.
	 *
	 * @param string $type    Rule type.
	 * @param string $subtype Post type or taxonomy.
	 * @param int    $id      Post or term ID.
	 * @return array
	 */
	private static function term_place( $type, $subtype, $id ) {
		return array(
			'type'    => $type,
			'subtype' => $subtype,
			'id'      => $id,
		);
	}

	/**
	 * The static homepage, or 0 when the homepage lists the latest posts.
	 *
	 * @return int
	 */
	private static function get_front_page_id() {
		return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	}

	/**
	 * The page that lists the posts when the homepage is static, or 0.
	 *
	 * @return int
	 */
	private static function get_blog_page_id() {
		return self::get_front_page_id() ? (int) get_option( 'page_for_posts' ) : 0;
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Overlap
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
