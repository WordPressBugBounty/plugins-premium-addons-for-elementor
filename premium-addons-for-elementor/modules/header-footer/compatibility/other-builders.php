<?php
/**
 * Header & Footer Builder: Other header and footer plugins.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Compatibility;

use PremiumAddons\Modules\Header_Footer\Frontend\Output;
use PremiumAddons\Modules\Header_Footer\Items\Item_Index;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * What happens when another plugin also has a live header or footer. Ultimate Addons for Elementor and
 * Essential Addons have a public switch, so their part is turned off where ours shows. ElementsKit has none, so
 * the user is told once and resolves it there. Essential Addons is still named in the advisory, as its part keeps
 * showing on pages ours does not cover. Holds every read of those plugins' data.
 *
 * @since 4.11.132
 */
class Other_Builders {

	const ESSENTIAL_ADDONS = 'essential-addons';

	const CANVAS_TEMPLATE = 'elementor_canvas';

	const ELEMENTSKIT = 'elementskit';

	/**
	 * Class object
	 *
	 * @var Other_Builders|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_filter( 'hfe_header_enabled', array( $this, 'yield_uae_header' ) );
		add_filter( 'hfe_footer_enabled', array( $this, 'yield_uae_footer' ) );
		add_filter( 'eael/theme_builder/active_template_id', array( $this, 'yield_essential_addons' ), 10, 2 );
	}

	/**
	 * Turns off Ultimate Addons for Elementor's header on a page where ours shows.
	 *
	 * @param bool $enabled Whether its header is on for this page.
	 * @return bool
	 */
	public function yield_uae_header( $enabled ) {
		return self::replaces_on_this_page( Theme_State::HEADER ) ? false : $enabled;
	}

	/**
	 * Turns off Ultimate Addons for Elementor's footer on a page where ours shows.
	 *
	 * @param bool $enabled Whether its footer is on for this page.
	 * @return bool
	 */
	public function yield_uae_footer( $enabled ) {
		return self::replaces_on_this_page( Theme_State::FOOTER ) ? false : $enabled;
	}

	/**
	 * Turns off Essential Addons' Theme Builder header or footer on a page where ours shows. Its other template
	 * types, and its widgets inside our items, are left alone.
	 *
	 * @param int    $template_id Its template chosen for this page, or 0.
	 * @param string $type        Its template type, such as header.
	 * @return int
	 */
	public function yield_essential_addons( $template_id, $type ) {
		$is_part = in_array( $type, array( Theme_State::HEADER, Theme_State::FOOTER ), true );

		return $is_part && self::replaces_on_this_page( $type ) ? 0 : $template_id;
	}

	/**
	 * Whether ours is known to show for the part on this visitor page.
	 *
	 * An Elementor Canvas page prints none of ours, so the other plugin's part stays there. The template file is not
	 * chosen yet when they ask, so the page's own template setting is read.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return bool
	 */
	private static function replaces_on_this_page( $part ) {
		if ( is_admin() || ! did_action( 'wp' ) || self::is_canvas_page() ) {
			return false;
		}

		return null !== Output::get_instance()->get_item( $part );
	}

	/**
	 * @return bool Whether the page being viewed uses the Elementor Canvas template.
	 */
	private static function is_canvas_page() {
		return is_singular() && self::CANVAS_TEMPLATE === get_page_template_slug( get_queried_object_id() );
	}

	/**
	 * The one advisory for a part: another plugin's header or footer is live. Ours takes priority over Essential
	 * Addons'; ElementsKit's may show instead of ours or beside it.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return string Empty when no such plugin has a live one.
	 */
	public static function get_message( $part ) {
		$builder = self::get_live_builder( $part );

		if ( '' === $builder ) {
			return '';
		}

		$labels = self::get_labels( $builder );

		if ( self::ESSENTIAL_ADDONS === $builder ) {
			if ( Theme_State::FOOTER === $part ) {
				/* translators: %s: the plugin's admin screen, Essential Addons → Theme Builder. */
				$message = __( 'Essential Addons also has a published footer. On pages where both apply, the Premium Addons footer takes priority. Manage display conditions in %s.', 'premium-addons-for-elementor' );
			} else {
				/* translators: %s: the plugin's admin screen, Essential Addons → Theme Builder. */
				$message = __( 'Essential Addons also has a published header. On pages where both apply, the Premium Addons header takes priority. Manage display conditions in %s.', 'premium-addons-for-elementor' );
			}

			return sprintf( $message, $labels['screen'] );
		}

		if ( Theme_State::FOOTER === $part ) {
			/* translators: 1: plugin name. 2: the plugin's admin screen, such as Essential Addons → Theme Builder. */
			$message = __( '%1$s also has a published footer. It may show instead of yours, or beside it. Unpublish it in %2$s.', 'premium-addons-for-elementor' );
		} else {
			/* translators: 1: plugin name. 2: the plugin's admin screen, such as Essential Addons → Theme Builder. */
			$message = __( '%1$s also has a published header. It may show instead of yours, or beside it. Unpublish it in %2$s.', 'premium-addons-for-elementor' );
		}

		return sprintf( $message, $labels['name'], $labels['screen'] );
	}

	/**
	 * The list's advisory while one of our items of the type is live, or an empty string.
	 *
	 * @param string $type Document type, such as Documents\Header::TYPE.
	 * @return string
	 */
	public static function get_list_message( $type ) {
		return Item_Index::get_items( $type ) ? self::get_message( Theme_State::get_part( $type ) ) : '';
	}

	/**
	 * The first plugin named in the advisory that has a live header or footer. One is named at a time, so the user
	 * reads one advisory. Essential Addons comes last: ours takes priority over it, so a plugin we can't turn off
	 * is the one to name.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return string One of the builder constants, or an empty string.
	 */
	public static function get_live_builder( $part ) {
		if ( ! in_array( $part, array( Theme_State::HEADER, Theme_State::FOOTER ), true ) ) {
			return '';
		}

		if ( self::elementskit_has_live( $part ) ) {
			return self::ELEMENTSKIT;
		}

		return self::essential_addons_has_live( $part ) ? self::ESSENTIAL_ADDONS : '';
	}

	/**
	 * The plugin's name and the admin screen where its templates are unpublished.
	 *
	 * @param string $builder One of the builder constants.
	 * @return string[]
	 */
	private static function get_labels( $builder ) {
		$labels = array(
			self::ESSENTIAL_ADDONS => array(
				'name'   => 'Essential Addons',
				'screen' => __( 'Essential Addons → Theme Builder', 'premium-addons-for-elementor' ),
			),
			self::ELEMENTSKIT      => array(
				'name'   => 'ElementsKit',
				'screen' => __( 'ElementsKit → Header Footer', 'premium-addons-for-elementor' ),
			),
		);

		return $labels[ $builder ];
	}

	/**
	 * Essential Addons shows a published Theme Builder template of the type unless it is switched off or has no
	 * conditions.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return bool
	 */
	private static function essential_addons_has_live( $part ) {
		return self::has_published(
			'ea_theme_builder',
			array(
				array(
					'key'   => '_ea_template_type',
					'value' => $part,
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => '_ea_template_active',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_ea_template_active',
						'value'   => 'no',
						'compare' => '!=',
					),
				),
				self::has_list( '_ea_template_conditions' ),
			)
		);
	}

	/**
	 * ElementsKit shows a published template of the type while its activation is on.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return bool
	 */
	private static function elementskit_has_live( $part ) {
		return self::has_published(
			'elementskit_template',
			array(
				array(
					'key'   => 'elementskit_template_activation',
					'value' => 'yes',
				),
				array(
					'key'   => 'elementskit_template_type',
					'value' => $part,
				),
			)
		);
	}

	/**
	 * Whether another plugin has a published template of its type with the meta. Never while that plugin, or its
	 * header and footer module, is off: its post type is then not registered, and its templates show nowhere.
	 *
	 * The database does the matching and stops at the first template, so a large library costs no more than a
	 * small one. WordPress caches the query for the rest of the request.
	 *
	 * @param string $post_type  The plugin's template post type.
	 * @param array  $meta_query Meta the template must have.
	 * @return bool
	 */
	private static function has_published( $post_type, $meta_query ) {
		if ( ! post_type_exists( $post_type ) ) {
			return false;
		}

		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- filters stay off so every language's templates count; WordPress still caches the query.
		$ids = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
				'meta_query'             => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the other plugins keep a template's type, activation and conditions in meta only.
			)
		);

		return ! empty( $ids );
	}

	/**
	 * A meta clause for a list with at least one entry. Essential Addons saves an empty list as an empty array,
	 * which WordPress stores serialized.
	 *
	 * @param string $meta_key Meta key.
	 * @return array
	 */
	private static function has_list( $meta_key ) {
		return array(
			'key'     => $meta_key,
			'value'   => array( '', maybe_serialize( array() ) ),
			'compare' => 'NOT IN',
		);
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Other_Builders
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
