<?php
/**
 * Header & Footer Builder: Translation.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Compatibility;

use PremiumAddons\Modules\Header_Footer\Items\Item_Index;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Headers and footers are translated with WPML's or Polylang's own workflow. The rules live on the
 * original item, and its translation for the language being viewed is what shows. Every call to a
 * language plugin is here. WPML reads the post type from wpml-config.xml.
 *
 * @since 4.11.132
 */
class Translation {

	/**
	 * The `lang` query argument that asks Polylang for every language. Without it Polylang shows a query only
	 * the language being viewed, even with filters suppressed.
	 */
	const EVERY_LANGUAGE = '';

	// Kept off translations, so only the original is ever chosen for a page.
	const ORIGINAL_ONLY_META_KEYS = array( Rules::META_KEY, Item_Index::PLACED_AT_META_KEY );

	/**
	 * Class object
	 *
	 * @var Translation|null
	 */
	private static $instance = null;

	/**
	 * Whether a header or footer has no language in Polylang, once it is known for this request.
	 *
	 * @var bool|null
	 */
	private static $has_item_without_language = null;

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_filter( 'pll_get_post_types', array( $this, 'make_translatable_in_polylang' ), 10, 2 );
		add_filter( 'pll_copy_post_metas', array( $this, 'keep_rules_on_the_original' ) );
	}

	/**
	 * Translates headers and footers in Polylang with no setting to turn on, so the setting is not listed.
	 *
	 * @param string[] $post_types  Translated post types, name => name.
	 * @param bool     $is_settings Whether Polylang is listing the post types a user can choose.
	 * @return string[]
	 */
	public function make_translatable_in_polylang( $post_types, $is_settings = false ) {
		if ( $is_settings ) {
			unset( $post_types[ Post_Type::POST_TYPE ] );
		} else {
			$post_types[ Post_Type::POST_TYPE ] = Post_Type::POST_TYPE;
		}

		return $post_types;
	}

	/**
	 * Stops Polylang from copying an original's rules to its translations.
	 *
	 * @param string[] $meta_keys Meta keys Polylang copies or keeps in sync.
	 * @return string[]
	 */
	public function keep_rules_on_the_original( $meta_keys ) {
		return array_values( array_diff( (array) $meta_keys, self::ORIGINAL_ONLY_META_KEYS ) );
	}

	/**
	 * Whether the item is a translation of another item. Never, when no language plugin is active.
	 *
	 * @param int $item_id Item.
	 * @return bool
	 */
	public static function is_translation( $item_id ) {
		return self::original_id( $item_id ) !== (int) $item_id;
	}

	/**
	 * The item whose rules place this item: the item itself when it has a place or no other language version,
	 * or else the version that has one. The site's default language does not decide it, so changing that
	 * language moves nothing. With no place in any version, it is the default-language version, as it was
	 * before any version had one.
	 *
	 * @param int $item_id Item.
	 * @return int
	 */
	public static function original_id( $item_id ) {
		$item_id  = (int) $item_id;
		$versions = self::versions( $item_id, Post_Type::POST_TYPE, false );

		if ( count( $versions ) < 2 || self::has_a_place( $item_id ) ) {
			return $item_id;
		}

		$in_default_language = self::source_id( Rules::SINGULAR, Post_Type::POST_TYPE, $item_id );
		$with_a_place        = array_filter( $versions, array( __CLASS__, 'has_a_place' ) );

		if ( $with_a_place ) {
			return in_array( $in_default_language, $with_a_place, true ) ? $in_default_language : min( $with_a_place );
		}

		// A language plugin can still list a version that was deleted for good.
		return get_post_status( $in_default_language ) ? $in_default_language : $item_id;
	}

	/**
	 * Whether the item has a Show On place of its own.
	 *
	 * @param int $item_id Item.
	 * @return bool
	 */
	private static function has_a_place( $item_id ) {
		return Rules::has_show_rule( Rules::get( $item_id ) );
	}

	/**
	 * The item's version in the language being viewed, or the item itself when it has none or no language
	 * plugin is active. Linked versions show wherever any of them is placed, each in its own language.
	 *
	 * @param int $item_id Item.
	 * @return int
	 */
	public static function for_current_language( $item_id ) {
		return self::translate( $item_id, Post_Type::POST_TYPE, false, null );
	}

	/**
	 * The language of a post, or null when it has none or no language plugin is active.
	 *
	 * @param int $post_id Post.
	 * @return string|null
	 */
	public static function get_language( $post_id ) {
		$language = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post_id ) : null;

		if ( ! $language ) {
			$details  = apply_filters( 'wpml_post_language_details', null, $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$language = is_array( $details ) && isset( $details['language_code'] ) ? $details['language_code'] : null;
		}

		return is_string( $language ) && '' !== $language ? $language : null;
	}

	/**
	 * The site's other languages an item could have a version in, by code. None when the item has no
	 * language or no language plugin is active.
	 *
	 * @param int $item_id Item.
	 * @return string[] Language names by language code.
	 */
	public static function get_other_languages( $item_id ) {
		$own = self::get_language( $item_id );

		if ( null === $own ) {
			return array();
		}

		$names = self::get_language_names();

		unset( $names[ $own ] );

		return $names;
	}

	/**
	 * Whether Polylang is active and a header or footer has no language, so it can't be translated. Polylang
	 * leaves content made before it was set up without one; WPML gives every item a language.
	 *
	 * @return bool
	 */
	public static function has_item_without_language() {
		if ( null === self::$has_item_without_language ) {
			self::$has_item_without_language = self::is_polylang_active() && (bool) array_filter( self::get_item_ids(), array( __CLASS__, 'has_no_polylang_language' ) );
		}

		return self::$has_item_without_language;
	}

	/**
	 * Whether Polylang is active with its languages set up.
	 *
	 * @return bool
	 */
	private static function is_polylang_active() {
		return function_exists( 'pll_default_language' ) && function_exists( 'pll_get_post_language' ) && pll_default_language();
	}

	/**
	 * Whether Polylang has no language for the post.
	 *
	 * @param int $post_id Post.
	 * @return bool
	 */
	private static function has_no_polylang_language( $post_id ) {
		return ! pll_get_post_language( $post_id );
	}

	/**
	 * Every header and footer outside the Trash, in every language. The query loads their terms at once, which
	 * is where Polylang keeps the language.
	 *
	 * @return int[]
	 */
	private static function get_item_ids() {
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- runs once per list view; filters stay off so every language is read.
		$items = get_posts(
			array(
				'post_type'              => Post_Type::POST_TYPE,
				'lang'                   => self::EVERY_LANGUAGE,
				'post_status'            => 'any',
				'numberposts'            => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_numberposts -- every item is checked; a site has few.
				'update_post_meta_cache' => false,
			)
		);

		return wp_list_pluck( $items, 'ID' );
	}

	/**
	 * The item's version in a language, in any status including the Trash, or 0 when it has none.
	 *
	 * @param int    $item_id  Item.
	 * @param string $language Language code.
	 * @return int
	 */
	public static function get_version( $item_id, $language ) {
		$version_id = self::translate( $item_id, Post_Type::POST_TYPE, false, $language );

		return (int) $item_id !== $version_id && self::get_language( $version_id ) === $language ? $version_id : 0;
	}

	/**
	 * Gives a new item its language and makes it the version of another item in that language.
	 *
	 * @param int    $new_id    The new item.
	 * @param int    $source_id The item it is a version of.
	 * @param string $language  Language code.
	 * @return bool Whether the language plugin now answers with the new item for that language.
	 */
	public static function link( $new_id, $source_id, $language ) {
		if ( self::is_polylang_active() ) {
			pll_set_post_language( $new_id, $language );
			pll_save_post_translations( array_merge( (array) pll_get_post_translations( $source_id ), array( $language => (int) $new_id ) ) );
		} else {
			$element_type = 'post_' . Post_Type::POST_TYPE;
			$group_id     = apply_filters( 'wpml_element_trid', null, $source_id, $element_type ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

			if ( $group_id ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				do_action(
					'wpml_set_element_language_details',
					array(
						'element_id'           => (int) $new_id,
						'element_type'         => $element_type,
						'trid'                 => $group_id,
						'language_code'        => $language,
						'source_language_code' => self::get_language( $source_id ),
					)
				);
			}
		}

		return self::get_version( $source_id, $language ) === (int) $new_id;
	}

	/**
	 * The item a language plugin's own "add translation" link starts from: Polylang names the item, WPML
	 * names the group and the language to translate from.
	 *
	 * @param int    $item_id  Item named by the link, or 0.
	 * @param int    $group_id WPML's group of versions, or 0.
	 * @param string $language Language of the version to start from.
	 * @return int Item ID, or 0.
	 */
	public static function get_link_source( $item_id, $group_id, $language ) {
		if ( $item_id || ! $group_id ) {
			return (int) $item_id;
		}

		$versions = apply_filters( 'wpml_get_element_translations', null, $group_id, 'post_' . Post_Type::POST_TYPE ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		return is_array( $versions ) && isset( $versions[ $language ]->element_id ) ? (int) $versions[ $language ]->element_id : 0;
	}

	/**
	 * Makes WPML answer for a language until it is switched back. WPML gives the address of a page in the
	 * language being viewed, whichever version is asked for.
	 *
	 * @param string|null $language Language code, or null to change nothing.
	 * @return string|null The language to switch back to, or null when nothing was switched.
	 */
	public static function switch_language( $language ) {
		if ( ! $language || ! has_action( 'wpml_switch_language' ) ) {
			return null;
		}

		$previous = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		do_action( 'wpml_switch_language', $language ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		return is_string( $previous ) ? $previous : null;
	}

	/**
	 * The post or term in a language, or the same ID when it has no translation there.
	 *
	 * @param string $rule_type Rule type, which says whether the ID is a post's or a term's.
	 * @param string $subtype   Post type or taxonomy.
	 * @param int    $id        Post or term ID.
	 * @param string $language  Language code.
	 * @return int
	 */
	public static function in_language( $rule_type, $subtype, $id, $language ) {
		return self::translate( $id, $subtype, in_array( $rule_type, Rules::TERM_TYPES, true ), $language );
	}

	/**
	 * A page's address in a language. Each language plugin has its own way to put a language in an address.
	 *
	 * @param string $url      Address with no language in it.
	 * @param string $language Language code.
	 * @return string
	 */
	public static function url_in_language( $url, $language ) {
		if ( self::is_polylang_active() ) {
			$home          = home_url( '/' );
			$language_home = self::get_polylang_home( $language );

			// Polylang names the language in a query argument when it cannot put it in the path or the domain.
			if ( false !== strpos( $language_home, '?' ) || 0 !== strpos( $url, $home ) ) {
				return add_query_arg( 'lang', $language, $url );
			}

			return trailingslashit( $language_home ) . substr( $url, strlen( $home ) );
		}

		return (string) apply_filters( 'wpml_permalink', $url, $language ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	/**
	 * A language's home address in Polylang, without the page that is its static front page.
	 *
	 * @param string $language Language code.
	 * @return string
	 */
	private static function get_polylang_home( $language ) {
		$links = function_exists( 'PLL' ) && isset( PLL()->links ) ? PLL()->links : null;

		// Polylang's home address ends with the front page's own path when a static front page is translated and
		// its redirect setting is off. Its search address is the language's home with nothing after it.
		return $links && method_exists( $links, 'get_home_url' ) ? $links->get_home_url( $language, true ) : pll_home_url( $language );
	}

	/**
	 * The places of a page, with each place that names a page or term repeated for its other language versions.
	 * A rule holds one ID per page, saved in the default language of that time, so it matches the page in every
	 * language whichever language is the site's default now.
	 *
	 * @param array $places Places the page is, in the rule row shape with one ID.
	 * @return array
	 */
	public static function places_in_every_language( $places ) {
		$every_language = array();

		foreach ( $places as $place ) {
			$every_language[] = $place;

			if ( ! isset( $place['id'], $place['subtype'] ) ) {
				continue;
			}

			$is_term = in_array( $place['type'], Rules::TERM_TYPES, true );

			foreach ( array_diff( self::versions( $place['id'], $place['subtype'], $is_term ), array( (int) $place['id'] ) ) as $version_id ) {
				$every_language[] = array_merge( $place, array( 'id' => $version_id ) );
			}
		}

		return $every_language;
	}

	/**
	 * The post or term and its versions in the site's other languages. Only itself with no language plugin.
	 *
	 * @param int    $id      Post or term ID.
	 * @param string $subtype Post type or taxonomy.
	 * @param bool   $is_term Whether the ID is a term's.
	 * @return int[]
	 */
	private static function versions( $id, $subtype, $is_term ) {
		$versions = array( (int) $id );

		foreach ( self::get_languages() as $language ) {
			$versions[] = self::translate( $id, $subtype, $is_term, $language );
		}

		return array_values( array_unique( $versions ) );
	}

	/**
	 * The codes of the site's languages, or none when no language plugin is active.
	 *
	 * @return string[]
	 */
	private static function get_languages() {
		return array_map( 'strval', array_keys( self::get_language_names() ) );
	}

	/**
	 * The site's languages as the language plugin names them, by code. None when no language plugin is active.
	 *
	 * @return string[]
	 */
	private static function get_language_names() {
		$codes = function_exists( 'pll_languages_list' ) ? (array) pll_languages_list() : array();

		if ( $codes ) {
			$names = (array) pll_languages_list( array( 'fields' => 'name' ) );

			return count( $names ) === count( $codes ) ? array_combine( $codes, $names ) : array_combine( $codes, $codes );
		}

		// WPML leaves out the languages the viewed page has no translation in unless told to keep them.
		$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$names     = array();

		foreach ( is_array( $languages ) ? $languages : array() as $code => $language ) {
			$names[ $code ] = isset( $language['native_name'] ) && '' !== $language['native_name'] ? (string) $language['native_name'] : (string) $code;
		}

		return $names;
	}

	/**
	 * A page or term ID in the site's default language, or the same ID when it has no translation there
	 * or no language plugin is active.
	 *
	 * @param string $rule_type Rule type, which says whether the ID is a post's or a term's.
	 * @param string $subtype   Post type or taxonomy.
	 * @param int    $id        Post or term ID.
	 * @return int
	 */
	public static function source_id( $rule_type, $subtype, $id ) {
		$default_language = self::get_default_language();

		if ( ! $default_language ) {
			return (int) $id;
		}

		return self::translate( $id, $subtype, in_array( $rule_type, Rules::TERM_TYPES, true ), $default_language );
	}

	/**
	 * The site's default language, or null when no language plugin is active.
	 *
	 * @return string|null
	 */
	private static function get_default_language() {
		$language = function_exists( 'pll_default_language' ) ? pll_default_language() : null;

		if ( ! $language ) {
			$language = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		}

		return is_string( $language ) && '' !== $language ? $language : null;
	}

	/**
	 * The post or term in a language, or the same ID when it has no translation there.
	 *
	 * @param int         $id       Post or term ID.
	 * @param string      $subtype  Post type or taxonomy.
	 * @param bool        $is_term  Whether the ID is a term's.
	 * @param string|null $language Language code, or null for the language being viewed.
	 * @return int
	 */
	private static function translate( $id, $subtype, $is_term, $language ) {
		$translated = 0;

		if ( $is_term && function_exists( 'pll_get_term' ) ) {
			$translated = pll_get_term( $id, (string) $language );
		} elseif ( ! $is_term && function_exists( 'pll_get_post' ) ) {
			$translated = pll_get_post( $id, (string) $language );
		}

		if ( ! $translated ) {
			// The third argument makes WPML answer with the same ID when there is no translation.
			$translated = apply_filters( 'wpml_object_id', $id, $subtype, true, $language ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		}

		return $translated ? (int) $translated : (int) $id;
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Translation
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
