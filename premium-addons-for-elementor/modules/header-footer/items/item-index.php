<?php
/**
 * Header & Footer Builder: Item Index.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Items;

use Elementor\Core\Base\Document;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * The published items of each type with their rules, kept in one autoloaded option, so a visitor page reads
 * them with no query. The option exists only while an item is published and is rebuilt by every change that can
 * alter it, so a missing option means nothing is published: a site that does not use the builder stores nothing
 * and pays no query.
 *
 * @since 4.11.132
 */
class Item_Index {

	const OPTION = 'pa_header_footer_index';

	// When the item was placed, as a Unix time (GMT). The newest wins a tie.
	const PLACED_AT_META_KEY = '_pa_header_footer_placed_at';

	// Turning these on or off changes what shows, so it counts as an items change.
	const WATCHED_PLUGINS = array(
		'elementor-pro/elementor-pro.php',
		'sitepress-multilingual-cms/sitepress.php',
		'polylang/polylang.php',
		'polylang-pro/polylang.php',
	);

	const PRO_THEME_TEMPLATE_TYPES = array( 'header', 'footer' );

	const PRO_CONDITIONS_META_KEY = '_elementor_conditions';

	const PRO_TEMPLATE_POST_TYPE = 'elementor_library';

	/**
	 * Class object
	 *
	 * @var Item_Index|null
	 */
	private static $instance = null;

	/**
	 * Whether this request already announced a change. One request announces once.
	 *
	 * @var bool
	 */
	private static $announced = false;

	/**
	 * Rebuilds in this request, so a rebuild that another one overtook does not store its stale result.
	 *
	 * @var int
	 */
	private static $flushes = 0;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'on_meta_change' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'on_meta_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'on_meta_change' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'on_post_deleted' ), 10, 2 );
		add_action( 'delete_term', array( $this, 'on_term_deleted' ), 10, 3 );
		add_action( 'switch_theme', array( __CLASS__, 'flush_when_live' ) );
		add_action( 'activated_plugin', array( $this, 'on_plugin_toggle' ) );
		add_action( 'deactivated_plugin', array( $this, 'on_plugin_toggle' ) );
		add_action( 'before_delete_post', array( $this, 'on_pro_template_change' ) );
	}

	/**
	 * Published items of one type, in tie order: item ID => rules in the Rules::get() shape.
	 *
	 * @param string $type Document type, such as Documents\Header::TYPE.
	 * @return array
	 */
	public static function get_items( $type ) {
		$index = self::get_index();

		return isset( $index[ $type ] ) ? $index[ $type ] : array();
	}

	/**
	 * Rebuilds the index and announces the change. Also for the priority order.
	 *
	 * One save touches the status and several meta keys; they are announced once.
	 */
	public static function flush() {
		self::rebuild();

		if ( ! self::$announced ) {
			self::$announced = true;
			do_action( 'pa_header_footer_items_changed' );
		}
	}

	/**
	 * Flushes for a change outside the builder, such as a theme switch, only while an item is live:
	 * without one, the change can't alter what visitors see of the builder.
	 */
	public static function flush_when_live() {
		if ( self::has_items() ) {
			self::flush();
		}
	}

	/**
	 * Whether any header or footer is published.
	 *
	 * @return bool
	 */
	public static function has_items() {
		return array() !== self::get_index();
	}

	/**
	 * Reads the published items again and stores them, or removes the option when none is published.
	 * Also on plugin activation: items may have changed while the plugin was off.
	 */
	public static function rebuild() {
		// Activated without Elementor, the item types can't be read; the stored index stays as it was.
		if ( ! class_exists( Document::class ) ) {
			return;
		}

		global $wpdb;

		$rebuilds         = ++self::$flushes;
		$wpdb->last_error = '';
		$index            = self::build();

		// A failed read looks like "nothing published"; keeping the stored index keeps the site's headers.
		if ( self::$flushes !== $rebuilds || '' !== $wpdb->last_error ) {
			return;
		}

		if ( array() === $index ) {
			delete_option( self::OPTION );
			return;
		}

		update_option( self::OPTION, $index, true );

		// update_option() keeps the autoload of an unchanged value, and the index is read from autoloaded options only.
		wp_set_option_autoload( self::OPTION, true );
	}

	/**
	 * The stored index, empty when the option is missing.
	 *
	 * Read from the autoloaded options only: asking get_option() for a missing option queries it, and on a site
	 * with nothing published the option is always missing.
	 *
	 * @return array
	 */
	private static function get_index() {
		$autoloaded = wp_load_alloptions();
		$index      = isset( $autoloaded[ self::OPTION ] ) ? maybe_unserialize( $autoloaded[ self::OPTION ] ) : array();

		return is_array( $index ) ? $index : array();
	}

	/**
	 * Reads every published item and its rules: one query for the items, one for their meta. Runs only on a change.
	 * Items are stored in tie order: newest placed first, or newest published when never placed,
	 * then the higher ID, so the order never depends on the query.
	 *
	 * @return array
	 */
	private static function build() {
		$index = array();

		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- the option is the cache; filters stay off so every language is indexed.
		$items = get_posts(
			array(
				'post_type'              => Post_Type::POST_TYPE,
				'lang'                   => Translation::EVERY_LANGUAGE,
				'post_status'            => 'publish',
				'numberposts'            => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_numberposts -- every published item is needed; a site has few, and this runs only on a rebuild.
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_term_cache' => false,
			)
		);

		$placed_at = array();

		foreach ( $items as $item ) {
			$placed_at[ $item->ID ] = self::get_placed_at( $item );
		}

		usort(
			$items,
			function ( $first, $second ) use ( $placed_at ) {
				return array( $placed_at[ $second->ID ], $second->ID ) <=> array( $placed_at[ $first->ID ], $first->ID );
			}
		);

		foreach ( $items as $item ) {
			$type = get_post_meta( $item->ID, Document::TYPE_META_KEY, true );

			if ( $type ) {
				$index[ $type ][ $item->ID ] = Rules::get( $item->ID );
			}
		}

		return $index;
	}

	/**
	 * When the item was placed, or its publish date when it never was.
	 *
	 * @param \WP_Post $item Item.
	 * @return int Unix time (GMT).
	 */
	public static function get_placed_at( $item ) {
		$placed_at = (int) get_post_meta( $item->ID, self::PLACED_AT_META_KEY, true );

		return $placed_at > 0 ? $placed_at : (int) get_post_time( 'U', true, $item );
	}

	/**
	 * Publish, update, unpublish, trash and restore of a published item or Elementor Pro header or footer template.
	 * Saves that stay unpublished can't change what visitors see. The first publish of an item, on any path,
	 * sets "placed at".
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Item or template.
	 */
	public function on_status_change( $new_status, $old_status, $post ) {
		if ( ! in_array( 'publish', array( $new_status, $old_status ), true ) ) {
			return;
		}

		if ( Post_Type::POST_TYPE === $post->post_type ) {
			if ( 'publish' === $new_status ) {
				add_post_meta( $post->ID, self::PLACED_AT_META_KEY, time(), true );
			}

			self::flush();
		} elseif ( $this->is_pro_theme_template( $post->ID ) ) {
			self::flush_when_live();
		}
	}

	/**
	 * A rule or type change on a published item, or a conditions change on an Elementor Pro theme template.
	 *
	 * @param int|int[] $meta_id   Meta ID.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 */
	public function on_meta_change( $meta_id, $object_id, $meta_key ) {
		if ( in_array( $meta_key, array( Rules::META_KEY, Document::TYPE_META_KEY, self::PLACED_AT_META_KEY ), true ) && $this->is_published_item( $object_id ) ) {
			self::flush();
		} elseif ( self::PRO_CONDITIONS_META_KEY === $meta_key && $this->is_pro_theme_template( $object_id ) ) {
			self::flush_when_live();
		}
	}

	/**
	 * A published item, or a page or post a rule names, is deleted for good.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Deleted post.
	 */
	public function on_post_deleted( $post_id, $post ) {
		$is_published_item = Post_Type::POST_TYPE === $post->post_type && 'publish' === $post->post_status;

		if ( $is_published_item || self::is_named( Rules::SINGULAR, $post->post_type, $post_id ) ) {
			self::flush();
		}
	}

	/**
	 * A term a rule names is deleted.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public function on_term_deleted( $term_id, $tt_id, $taxonomy ) {
		if ( self::is_named( Rules::TERM, $taxonomy, $term_id ) || self::is_named( Rules::IN_TERM, $taxonomy, $term_id ) ) {
			self::flush();
		}
	}

	/**
	 * Elementor Pro, WPML or Polylang turned on or off.
	 *
	 * @param string $plugin Plugin basename.
	 */
	public function on_plugin_toggle( $plugin ) {
		if ( in_array( $plugin, self::WATCHED_PLUGINS, true ) ) {
			self::flush_when_live();
		}
	}

	/**
	 * A published Elementor Pro header or footer theme template deleted without going to the Trash.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_pro_template_change( $post_id ) {
		if ( 'publish' === get_post_status( $post_id ) && $this->is_pro_theme_template( $post_id ) ) {
			self::flush_when_live();
		}
	}

	/**
	 * Whether the post is an Elementor Pro header or footer theme template.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function is_pro_theme_template( $post_id ) {
		return self::PRO_TEMPLATE_POST_TYPE === get_post_type( $post_id )
			&& in_array( get_post_meta( $post_id, Document::TYPE_META_KEY, true ), self::PRO_THEME_TEMPLATE_TYPES, true );
	}

	/**
	 * Whether the post is a published header or footer.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function is_published_item( $post_id ) {
		return Post_Type::POST_TYPE === get_post_type( $post_id ) && 'publish' === get_post_status( $post_id );
	}

	/**
	 * Whether any published item's Show On or Exclude rows choose this ID.
	 *
	 * @param string $type    Rule type.
	 * @param string $subtype Post type or taxonomy.
	 * @param int    $id      Post or term ID.
	 * @return bool
	 */
	private static function is_named( $type, $subtype, $id ) {
		$place = array(
			'type'    => $type,
			'subtype' => $subtype,
		);

		foreach ( self::get_index() as $items ) {
			foreach ( $items as $rules ) {
				foreach ( Rules::LISTS as $list ) {
					foreach ( $rules[ $list ] as $row ) {
						if ( Rules::is_same_place( $row, $place ) && ! empty( $row['ids'] ) && in_array( (int) $id, $row['ids'], true ) ) {
							return true;
						}
					}
				}
			}
		}

		return false;
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Item_Index
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
