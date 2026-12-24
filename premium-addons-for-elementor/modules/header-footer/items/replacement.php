<?php
/**
 * Header & Footer Builder: Replacement.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Items;

use Elementor\Core\Base\Document;
use PremiumAddons\Modules\Header_Footer\Compatibility\Theme_State;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * What shows instead of a live item once it is switched to draft or trashed, with page counts.
 * Pages are counted as Overlap counts them.
 *
 * @since 4.11.132
 */
class Replacement {

	const THEME = 'theme';

	/**
	 * The pages the item shows on now, by what shows there without it.
	 *
	 * @param int $item_id Item.
	 * @return int[] Number of pages by the next item's ID, or self::THEME for the theme's own part.
	 */
	public static function count( $item_id ) {
		$items = Item_Index::get_items( get_post_meta( $item_id, Document::TYPE_META_KEY, true ) );

		if ( ! isset( $items[ $item_id ] ) || ! Theme_State::can_show( Item_Status::get_part( $item_id ) ) ) {
			return array();
		}

		$others = $items;
		unset( $others[ $item_id ] );

		return Overlap::tally_pages(
			$items,
			function ( $page ) use ( $items, $others, $item_id ) {
				if ( Resolver::winner( $items, $page ) !== $item_id ) {
					return null;
				}

				$next = Resolver::winner( $others, $page );

				return null === $next ? self::THEME : $next;
			}
		);
	}

	/**
	 * The confirmation's sentence: where the item shows now and what shows there instead.
	 *
	 * @param int $item_id Item.
	 * @return string
	 */
	public static function describe( $item_id ) {
		$counts = self::count( $item_id );

		if ( ! $counts ) {
			return __( 'It doesn\'t show on any page now, so nothing changes for visitors.', 'premium-addons-for-elementor' );
		}

		$is_footer = Theme_State::FOOTER === Item_Status::get_part( $item_id );
		$instead   = array();

		foreach ( $counts as $next => $pages ) {
			if ( self::THEME === $next ) {
				$instead[] = $is_footer
					/* translators: %d: number of pages. */
					? sprintf( _n( 'the theme\'s footer on %d page', 'the theme\'s footer on %d pages', $pages, 'premium-addons-for-elementor' ), $pages )
					/* translators: %d: number of pages. */
					: sprintf( _n( 'the theme\'s header on %d page', 'the theme\'s header on %d pages', $pages, 'premium-addons-for-elementor' ), $pages );
			} else {
				/* translators: 1: item title, 2: number of pages. */
				$instead[] = sprintf( _n( '"%1$s" on %2$d page', '"%1$s" on %2$d pages', $pages, 'premium-addons-for-elementor' ), Rules::get_chosen_title( Rules::SINGULAR, $next ), $pages );
			}
		}

		$total = array_sum( $counts );

		return sprintf(
			/* translators: 1: sentence saying on how many pages the item shows, 2: list of what shows instead. */
			__( '%1$s Instead: %2$s.', 'premium-addons-for-elementor' ),
			/* translators: %d: number of pages. */
			sprintf( _n( 'It shows on %d page now.', 'It shows on %d pages now.', $total, 'premium-addons-for-elementor' ), $total ),
			implode( __( ', ', 'premium-addons-for-elementor' ), $instead )
		);
	}
}
