<?php
/**
 * Header & Footer Builder: Rules.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Items;

use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Includes\Helpers\Query_Helper;
use PremiumAddons\Modules\Header_Footer\Editor\Search;
use PremiumAddons\Modules\Header_Footer\Module;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Where a header or footer shows: its Show On and Exclude rows.
 * Every rule change, from any screen, goes through save().
 *
 * @since 4.11.132
 */
class Rules {

	const META_KEY = '_pa_header_footer_rules';

	const LISTS = array( 'show', 'except' );

	const ENTIRE_SITE = 'entire_site';

	// Places with no post type, taxonomy or IDs.
	const PLACES = array( self::ENTIRE_SITE, 'front_page', 'blog', 'search', 'not_found' );

	// Public, but not places visitors browse.
	const EXCLUDED_SUBTYPES = array( 'elementor_library', 'e-floating-buttons', 'post_format' );

	const SINGULAR = 'singular';

	const ARCHIVE = 'archive';

	const TERM = 'term';

	// Single items that have one of the chosen terms. Exact terms only, so rows always list IDs.
	const IN_TERM = 'in_term';

	// Types whose IDs are term IDs.
	const TERM_TYPES = array( self::TERM, self::IN_TERM );

	// Joins a rule type and its post type or taxonomy into one place value.
	const PLACE_SEPARATOR = ':';

	/**
	 * The item's rules, or empty rules.
	 *
	 * @param int $post_id Item.
	 * @return array
	 */
	public static function get( $post_id ) {
		$rules = get_post_meta( $post_id, self::META_KEY, true );

		return is_array( $rules ) ? $rules : self::empty_rules();
	}

	/**
	 * Whether the rules name a place to show on. Without one, the item may not be published.
	 *
	 * @param mixed $rules Rules in the get() shape.
	 * @return bool
	 */
	public static function has_show_rule( $rules ) {
		return ! empty( $rules['show'] );
	}

	/**
	 * Checks the whole change, then saves it in one write. A refused change saves nothing.
	 *
	 * @param int   $post_id Item.
	 * @param mixed $rules   Rules as sent: show and except rows.
	 * @return array|\WP_Error The saved rules, or why the change was refused.
	 */
	public static function save( $post_id, $rules ) {
		$clean = self::check( $post_id, $rules );

		if ( ! is_wp_error( $clean ) ) {
			update_post_meta( $post_id, self::META_KEY, wp_slash( $clean ) );
		}

		return $clean;
	}

	/**
	 * Checks a whole change as save() does, and writes nothing.
	 *
	 * @param int   $post_id Item.
	 * @param mixed $rules   Rules as sent: show and except rows.
	 * @return array|\WP_Error The rules as they would be saved, or why the change is refused.
	 */
	public static function check( $post_id, $rules ) {
		if ( ! Admin_Helper::check_user_can( Module::CAPABILITY ) ) {
			return new \WP_Error( 'pa_header_footer_forbidden', __( 'Sorry, you are not allowed to change where this item shows.', 'premium-addons-for-elementor' ), array( 'status' => 403 ) );
		}

		if ( Post_Type::POST_TYPE !== get_post_type( $post_id ) ) {
			return self::not_found();
		}

		return self::clean( $rules, self::get( $post_id ) );
	}

	/**
	 * The refusal for a post that is not a header or footer.
	 *
	 * @return \WP_Error
	 */
	public static function not_found() {
		return new \WP_Error( 'pa_header_footer_not_found', __( 'This header or footer does not exist.', 'premium-addons-for-elementor' ), array( 'status' => 404 ) );
	}

	/**
	 * Stored rules as editor rows.
	 *
	 * @param array $rules Stored rules.
	 * @return array[]
	 */
	public static function rules_to_rows( $rules ) {
		$rows = array();

		foreach ( self::LISTS as $list ) {
			foreach ( $rules[ $list ] as $rule ) {
				$rows[] = array(
					'list'  => $list,
					'place' => self::place_value( $rule ),
					'ids'   => isset( $rule['ids'] ) ? array_map( 'strval', $rule['ids'] ) : array(),
				);
			}
		}

		return $rows;
	}

	/**
	 * Titles of the stored chosen pages and terms, by place value and ID, so the rows show names before any search.
	 *
	 * @param array $rules Stored rules.
	 * @return array
	 */
	public static function get_chosen_titles( $rules ) {
		$titles = array();

		foreach ( self::LISTS as $list ) {
			foreach ( $rules[ $list ] as $rule ) {
				foreach ( isset( $rule['ids'] ) ? $rule['ids'] : array() as $id ) {
					$titles[ self::place_value( $rule ) ][ $id ] = self::get_chosen_title( $rule['type'], $id );
				}
			}
		}

		return $titles;
	}

	/**
	 * The name of a chosen page or term. A deleted one stays in its row, marked as missing.
	 *
	 * @param string $type Rule type.
	 * @param int    $id   Post or term ID.
	 * @return string
	 */
	public static function get_chosen_title( $type, $id ) {
		if ( in_array( $type, self::TERM_TYPES, true ) ) {
			$term  = get_term( $id );
			$title = $term instanceof \WP_Term ? $term->name : null;
		} else {
			$post  = get_post( $id );
			$title = $post ? $post->post_title : null;
		}

		if ( null === $title ) {
			/* translators: %d: ID of a deleted page or term. */
			return sprintf( __( 'Missing (#%d)', 'premium-addons-for-elementor' ), $id );
		}

		return '' !== $title ? wp_specialchars_decode( $title, ENT_QUOTES ) : '#' . $id;
	}

	/**
	 * Editor rows as rules. A field the editor left out because it equals its default gets that default.
	 * save() or check() checks the result.
	 *
	 * @param mixed $rows Rows as sent.
	 * @return mixed
	 */
	public static function rows_to_rules( $rows ) {
		if ( ! is_array( $rows ) ) {
			return $rows;
		}

		$rules = array_fill_keys( self::LISTS, array() );

		foreach ( $rows as $row ) {
			$list  = isset( $row['list'] ) && is_string( $row['list'] ) ? $row['list'] : self::LISTS[0];
			$place = isset( $row['place'] ) && is_string( $row['place'] ) ? $row['place'] : self::ENTIRE_SITE;
			$rule  = self::split_place( $place );

			if ( in_array( $rule['type'], Search::SEARCHABLE_TYPES, true ) ) {
				$rule['ids'] = empty( $row['ids'] ) ? array() : $row['ids'];
			}

			$rules[ $list ][] = $rule;
		}

		return $rules;
	}

	/**
	 * A place value as a rule type and, when it has one, a post type or taxonomy.
	 *
	 * @param string $place Place value.
	 * @return array
	 */
	public static function split_place( $place ) {
		$parts = explode( self::PLACE_SEPARATOR, $place, 2 );
		$rule  = array( 'type' => $parts[0] );

		if ( isset( $parts[1] ) ) {
			$rule['subtype'] = $parts[1];
		}

		return $rule;
	}

	/**
	 * The place value of a rule, as get_place_options() lists it.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function place_value( $rule ) {
		return isset( $rule['subtype'] ) ? $rule['type'] . self::PLACE_SEPARATOR . $rule['subtype'] : $rule['type'];
	}

	/**
	 * Rules with no place.
	 *
	 * @return array
	 */
	private static function empty_rules() {
		return array_fill_keys( self::LISTS, array() );
	}

	/**
	 * Checks and normalizes a whole change.
	 *
	 * @param mixed $rules  Rules as sent.
	 * @param array $stored Rules saved now.
	 * @return array|\WP_Error
	 */
	private static function clean( $rules, $stored ) {
		if ( ! is_array( $rules ) || array_diff( array_keys( $rules ), self::LISTS ) ) {
			return self::bad_format();
		}

		$clean = array();

		foreach ( self::LISTS as $list ) {
			$rows = isset( $rules[ $list ] ) ? $rules[ $list ] : array();

			if ( ! is_array( $rows ) ) {
				return self::bad_format();
			}

			$clean_rows = array();

			foreach ( $rows as $row ) {
				$clean_row = self::clean_row( $row, $stored[ $list ] );

				if ( is_wp_error( $clean_row ) ) {
					return $clean_row;
				}

				$clean_rows = self::merge_row( $clean_rows, $clean_row );
			}

			$clean[ $list ] = array_values( $clean_rows );
		}

		return $clean;
	}

	/**
	 * Checks one row: a known place, a known post type or taxonomy, and existing IDs.
	 *
	 * @param mixed $row         Row as sent.
	 * @param array $stored_rows Rows of the same list saved now.
	 * @return array|\WP_Error
	 */
	private static function clean_row( $row, $stored_rows ) {
		if ( ! is_array( $row ) || ! isset( $row['type'] ) || ! is_string( $row['type'] ) || array_diff( array_keys( $row ), array( 'type', 'subtype', 'ids' ) ) ) {
			return self::bad_format();
		}

		$type = $row['type'];

		if ( in_array( $type, self::PLACES, true ) ) {
			return isset( $row['subtype'] ) || isset( $row['ids'] )
				? self::bad_format()
				: array( 'type' => $type );
		}

		$subtype = isset( $row['subtype'] ) && is_string( $row['subtype'] ) ? $row['subtype'] : '';

		if ( ! self::is_known_subtype( $type, $subtype ) ) {
			return self::invalid( __( 'Unknown place.', 'premium-addons-for-elementor' ) );
		}

		$clean_row = array(
			'type'    => $type,
			'subtype' => $subtype,
		);

		if ( self::ARCHIVE === $type ) {
			return isset( $row['ids'] ) ? self::bad_format() : $clean_row;
		}

		$ids = isset( $row['ids'] ) ? $row['ids'] : array();

		if ( ! is_array( $ids ) ) {
			return self::bad_format();
		}

		$stored_ids = self::stored_ids( $stored_rows, $clean_row );

		foreach ( $ids as $id ) {
			$id = is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ? (int) $id : 0;

			// A stored ID whose page or term was deleted stays; the list warns about it.
			if ( $id < 1 || ( ! in_array( $id, $stored_ids, true ) && ! self::id_exists( $type, $subtype, $id ) ) ) {
				return self::invalid( __( 'A chosen page or term does not exist.', 'premium-addons-for-elementor' ) );
			}

			$clean_row['ids'][] = Translation::source_id( $type, $subtype, $id );
		}

		if ( self::IN_TERM === $type && ! isset( $clean_row['ids'] ) ) {
			return self::invalid( __( 'Choose at least one term.', 'premium-addons-for-elementor' ) );
		}

		$clean_row['ids'] = isset( $clean_row['ids'] ) ? self::sorted_unique( $clean_row['ids'] ) : array();

		return $clean_row;
	}

	/**
	 * Whether the post type or taxonomy can be a place of this type.
	 *
	 * @param string $type    Rule type.
	 * @param string $subtype Post type or taxonomy.
	 * @return bool
	 */
	public static function is_known_subtype( $type, $subtype ) {
		if ( in_array( $subtype, self::EXCLUDED_SUBTYPES, true ) ) {
			return false;
		}

		$post_types = Query_Helper::get_posts_types();

		switch ( $type ) {
			case self::SINGULAR:
				return isset( $post_types[ $subtype ] );
			case self::ARCHIVE:
				return isset( $post_types[ $subtype ] ) && ( 'post' === $subtype || get_post_type_object( $subtype )->has_archive );
			case self::TERM:
			case self::IN_TERM:
				$taxonomy = get_taxonomy( $subtype );
				return $taxonomy && $taxonomy->public;
			default:
				return false;
		}
	}

	/**
	 * The post types whose single items a row can name.
	 *
	 * @return string[]
	 */
	public static function get_post_types() {
		return array_values( array_filter( array_keys( Query_Helper::get_posts_types() ), array( __CLASS__, 'is_singular_subtype' ) ) );
	}

	/**
	 * Whether a row can name single items of the post type.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function is_singular_subtype( $post_type ) {
		return self::is_known_subtype( self::SINGULAR, $post_type );
	}

	/**
	 * Every place a row can name, as value => label. A value is the rule type, then the post type or taxonomy
	 * after PLACE_SEPARATOR when the type has one.
	 *
	 * @return string[]
	 */
	public static function get_place_options() {
		$options = array_combine(
			self::PLACES,
			array(
				__( 'Entire site', 'premium-addons-for-elementor' ),
				__( 'Homepage', 'premium-addons-for-elementor' ),
				__( 'Blog page', 'premium-addons-for-elementor' ),
				__( 'Search results', 'premium-addons-for-elementor' ),
				__( '404 page', 'premium-addons-for-elementor' ),
			)
		);

		foreach ( Query_Helper::get_posts_types() as $post_type => $label ) {
			if ( self::is_known_subtype( self::SINGULAR, $post_type ) ) {
				$options[ self::SINGULAR . self::PLACE_SEPARATOR . $post_type ] = $label;
			}

			if ( self::is_known_subtype( self::ARCHIVE, $post_type ) ) {
				/* translators: %s: post type name, plural. */
				$options[ self::ARCHIVE . self::PLACE_SEPARATOR . $post_type ] = sprintf( __( '%s archive', 'premium-addons-for-elementor' ), $label );
			}
		}

		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			if ( ! self::is_known_subtype( self::TERM, $taxonomy->name ) ) {
				continue;
			}

			/* translators: %s: taxonomy name, singular. */
			$options[ self::TERM . self::PLACE_SEPARATOR . $taxonomy->name ] = sprintf( __( '%s archive', 'premium-addons-for-elementor' ), $taxonomy->labels->singular_name );
			/* translators: %s: taxonomy name, singular. */
			$options[ self::IN_TERM . self::PLACE_SEPARATOR . $taxonomy->name ] = sprintf( __( 'Posts in %s', 'premium-addons-for-elementor' ), $taxonomy->labels->singular_name );
		}

		return $options;
	}

	/**
	 * Whether the ID is a post of the post type, or a term of the taxonomy.
	 *
	 * @param string $type    Rule type.
	 * @param string $subtype Post type or taxonomy.
	 * @param int    $id      Post or term ID.
	 * @return bool
	 */
	public static function id_exists( $type, $subtype, $id ) {
		if ( in_array( $type, self::TERM_TYPES, true ) ) {
			return get_term( $id, $subtype ) instanceof \WP_Term;
		}

		return get_post_type( $id ) === $subtype;
	}

	/**
	 * IDs saved now in the same rule's chosen row.
	 *
	 * @param array $stored_rows Rows of the same list saved now.
	 * @param array $row         Rule type and subtype.
	 * @return int[]
	 */
	private static function stored_ids( $stored_rows, $row ) {
		foreach ( $stored_rows as $stored_row ) {
			if ( self::is_same_place( $stored_row, $row ) && ! empty( $stored_row['ids'] ) ) {
				return $stored_row['ids'];
			}
		}

		return array();
	}

	/**
	 * Adds a row, merging it with a row for the same place. A row with no IDs means all of them, and stays apart
	 * from a row with chosen IDs, so the chosen ones keep their more specific level.
	 *
	 * @param array $rows Clean rows so far.
	 * @param array $row  Clean row.
	 * @return array
	 */
	private static function merge_row( $rows, $row ) {
		foreach ( $rows as $index => $existing ) {
			if ( self::is_same_place( $existing, $row ) && empty( $existing['ids'] ) === empty( $row['ids'] ) ) {
				if ( ! empty( $row['ids'] ) ) {
					$rows[ $index ]['ids'] = self::sorted_unique( array_merge( $existing['ids'], $row['ids'] ) );
				}

				return $rows;
			}
		}

		$rows[] = $row;

		return $rows;
	}

	/**
	 * Whether two rows name the same place type and post type or taxonomy.
	 *
	 * @param array $first  Row.
	 * @param array $second Row.
	 * @return bool
	 */
	public static function is_same_place( $first, $second ) {
		$first_subtype  = isset( $first['subtype'] ) ? $first['subtype'] : '';
		$second_subtype = isset( $second['subtype'] ) ? $second['subtype'] : '';

		return $first['type'] === $second['type'] && $first_subtype === $second_subtype;
	}

	/**
	 * IDs without repeats, in order.
	 *
	 * @param int[] $ids IDs.
	 * @return int[]
	 */
	private static function sorted_unique( $ids ) {
		$ids = array_values( array_unique( $ids ) );
		sort( $ids );

		return $ids;
	}

	/**
	 * A change refused for its shape.
	 *
	 * @return \WP_Error
	 */
	private static function bad_format() {
		return self::invalid( __( 'The rules are not in the expected format.', 'premium-addons-for-elementor' ) );
	}

	/**
	 * A refused change.
	 *
	 * @param string $message Why.
	 * @return \WP_Error
	 */
	private static function invalid( $message ) {
		return new \WP_Error( 'pa_header_footer_invalid_rules', $message, array( 'status' => 400 ) );
	}
}
