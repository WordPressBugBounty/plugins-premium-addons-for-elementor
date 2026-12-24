<?php
/**
 * Header & Footer Builder: Resolver.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Items;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Chooses which item of one type shows on a page. Pure: no WordPress calls.
 *
 * A page is described as the list of places it is, each in the rule row shape with one ID, such as
 * array( array( 'type' => 'front_page' ), array( 'type' => 'singular', 'subtype' => 'page', 'id' => 12 ) ).
 *
 * @since 4.11.132
 */
class Resolver {

	const LEVEL_CHOSEN_ITEM = 1;

	const LEVEL_CHOSEN_TERM = 2;

	const LEVEL_GROUP = 3;

	const LEVEL_ENTIRE_SITE = 4;

	/**
	 * The item that shows on the page: the most specific match, then the first in $items.
	 *
	 * @param array $items Item ID => rules in the Rules::get() shape, in tie order.
	 * @param array $page  Places the page is.
	 * @return int|null
	 */
	public static function winner( $items, $page ) {
		$winner = null;
		$best   = null;

		foreach ( $items as $item_id => $rules ) {
			$level = self::level( $rules, $page );

			if ( null !== $level && ( null === $best || $level < $best ) ) {
				$winner = $item_id;
				$best   = $level;
			}
		}

		return $winner;
	}

	/**
	 * How specifically the item matches the page, or null when it does not show there.
	 * Exclude wins inside one item.
	 *
	 * @param array $rules Item rules.
	 * @param array $page  Places the page is.
	 * @return int|null
	 */
	public static function level( $rules, $page ) {
		if ( null !== self::best_level( $rules['except'], $page ) ) {
			return null;
		}

		return self::best_level( $rules['show'], $page );
	}

	/**
	 * The most specific level at which any row matches any place of the page.
	 *
	 * @param array $rows Rule rows.
	 * @param array $page Places the page is.
	 * @return int|null
	 */
	private static function best_level( $rows, $page ) {
		$levels = array();

		foreach ( $rows as $row ) {
			// Entire site needs no place, so it also covers a page described with none.
			if ( Rules::ENTIRE_SITE === $row['type'] ) {
				$levels[] = self::LEVEL_ENTIRE_SITE;
				continue;
			}

			foreach ( $page as $place ) {
				$levels[] = self::row_level( $row, $place );
			}
		}

		$levels = array_filter( $levels );

		return $levels ? min( $levels ) : null;
	}

	/**
	 * The level at which one row matches one place, or null.
	 *
	 * @param array $row   Rule row.
	 * @param array $place Place of the page.
	 * @return int|null
	 */
	private static function row_level( $row, $place ) {
		if ( ! Rules::is_same_place( $row, $place ) ) {
			return null;
		}

		if ( in_array( $row['type'], Rules::PLACES, true ) ) {
			return self::LEVEL_CHOSEN_ITEM;
		}

		if ( Rules::ARCHIVE === $row['type'] || empty( $row['ids'] ) ) {
			return self::LEVEL_GROUP;
		}

		if ( ! isset( $place['id'] ) || ! in_array( $place['id'], $row['ids'], true ) ) {
			return null;
		}

		return in_array( $row['type'], Rules::TERM_TYPES, true ) ? self::LEVEL_CHOSEN_TERM : self::LEVEL_CHOSEN_ITEM;
	}
}
