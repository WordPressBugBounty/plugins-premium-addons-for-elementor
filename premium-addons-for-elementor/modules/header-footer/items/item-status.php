<?php
/**
 * Header & Footer Builder: Item status.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Items;

use Elementor\Core\Base\Document;
use Elementor\Plugin;
use PremiumAddons\Modules\Header_Footer\Compatibility\Theme_State;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * What the list says about one item: its status, with the reason a published item does not show, and
 * the short "Shows on" summary.
 *
 * @since 4.11.132
 */
class Item_Status {

	const LIVE = 'live';

	const NOT_SHOWING = 'not-showing';

	const OTHER = 'other';

	/**
	 * The item's status as the list shows it. A translation is placed by its original's rules.
	 *
	 * @param \WP_Post $item Item.
	 * @return string[] The state (a class constant), its label, and the reason when a published item does not show.
	 */
	public static function get( $item ) {
		if ( 'publish' !== $item->post_status ) {
			return self::status( self::OTHER, get_post_status_object( $item->post_status )->label );
		}

		$not_showing = __( 'Published · not showing', 'premium-addons-for-elementor' );
		$part        = self::get_part( $item->ID );

		if ( ! Theme_State::can_show( $part ) ) {
			$is_footer = Theme_State::FOOTER === $part;

			return self::status(
				self::NOT_SHOWING,
				$not_showing,
				$is_footer ? __( 'This theme can\'t show a custom footer.', 'premium-addons-for-elementor' ) : __( 'This theme can\'t show a custom header.', 'premium-addons-for-elementor' )
			);
		}

		$placing_id = Translation::original_id( $item->ID );

		// A translation has no rules: it shows in its language only where its original shows while live.
		if ( 'publish' !== get_post_status( $placing_id ) ) {
			return self::status(
				self::NOT_SHOWING,
				$not_showing,
				/* translators: %s: title of the original header or footer. */
				sprintf( __( 'It shows only while its original "%s" is published.', 'premium-addons-for-elementor' ), Rules::get_chosen_title( Rules::SINGULAR, $placing_id ) )
			);
		}

		$rules = Rules::get( $placing_id );

		if ( ! self::has_place_left( $rules ) ) {
			return self::status(
				self::NOT_SHOWING,
				$not_showing,
				self::names_deleted_place( $rules ) ? __( 'No place left: the place in its rule was deleted.', 'premium-addons-for-elementor' ) : ''
			);
		}

		return self::status(
			self::LIVE,
			self::has_unpublished_changes( $item->ID ) ? __( 'Live · you have unpublished changes', 'premium-addons-for-elementor' ) : __( 'Live', 'premium-addons-for-elementor' )
		);
	}

	/**
	 * The theme part an item replaces.
	 *
	 * @param int $item_id Item.
	 * @return string Theme_State::HEADER or Theme_State::FOOTER.
	 */
	public static function get_part( $item_id ) {
		return Theme_State::get_part( get_post_meta( $item_id, Document::TYPE_META_KEY, true ) );
	}

	/**
	 * The short "Shows on" summary: the Show On places, then the Exclude places.
	 *
	 * @param array $rules Rules in the Rules::get() shape.
	 * @return string
	 */
	public static function shows_on( $rules ) {
		$shown    = self::labels_of( $rules['show'] );
		$excepted = self::labels_of( $rules['except'] );

		if ( ! $shown ) {
			return __( 'Not set', 'premium-addons-for-elementor' );
		}

		$separator = __( ', ', 'premium-addons-for-elementor' );

		if ( ! $excepted ) {
			return implode( $separator, $shown );
		}

		/* translators: 1: list of places it shows on, 2: list of places it does not show on. */
		return sprintf( __( '%1$s · except %2$s', 'premium-addons-for-elementor' ), implode( $separator, $shown ), implode( $separator, $excepted ) );
	}

	/**
	 * Whether a row names a page, post or term that no longer exists.
	 *
	 * @param array $rules Rules in the Rules::get() shape.
	 * @return bool
	 */
	public static function names_deleted_place( $rules ) {
		foreach ( Rules::LISTS as $list ) {
			foreach ( $rules[ $list ] as $row ) {
				if ( count( self::existing_ids( $row ) ) < count( self::chosen_ids( $row ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a Show On row still names a place, so the item can show somewhere.
	 *
	 * @param array $rules Rules in the Rules::get() shape.
	 * @return bool
	 */
	private static function has_place_left( $rules ) {
		foreach ( $rules['show'] as $row ) {
			if ( self::names_place( $row ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a row names a place: every item of the place when none is chosen, or a chosen one that still exists.
	 * "Posts in" a term always needs a chosen term.
	 *
	 * @param array $row Rule row.
	 * @return bool
	 */
	private static function names_place( $row ) {
		if ( ! self::chosen_ids( $row ) ) {
			return Rules::IN_TERM !== $row['type'];
		}

		return (bool) self::existing_ids( $row );
	}

	/**
	 * The IDs a row chooses.
	 *
	 * @param array $row Rule row.
	 * @return int[]
	 */
	private static function chosen_ids( $row ) {
		return empty( $row['ids'] ) ? array() : $row['ids'];
	}

	/**
	 * The chosen IDs of a row that still exist.
	 *
	 * @param array $row Rule row.
	 * @return int[]
	 */
	private static function existing_ids( $row ) {
		return array_filter(
			self::chosen_ids( $row ),
			function ( $id ) use ( $row ) {
				return Rules::id_exists( $row['type'], $row['subtype'], $id );
			}
		);
	}

	/**
	 * The rows that name a place, as the editor's summary names them: the chosen titles, or the place.
	 *
	 * @param array[] $rows Rule rows of one list.
	 * @return string[]
	 */
	private static function labels_of( $rows ) {
		$places = Rules::get_place_options();
		$labels = array();

		foreach ( $rows as $row ) {
			$place = Rules::place_value( $row );
			$ids   = self::existing_ids( $row );

			if ( $ids ) {
				$labels[] = implode(
					__( ', ', 'premium-addons-for-elementor' ),
					array_map(
						function ( $id ) use ( $row ) {
							return Rules::get_chosen_title( $row['type'], $id );
						},
						$ids
					)
				);
			} elseif ( self::names_place( $row ) ) {
				$labels[] = isset( $places[ $place ] ) ? $places[ $place ] : $place;
			}
		}

		return $labels;
	}

	/**
	 * Whether the current user saved a draft of a live item that is newer than what visitors see.
	 *
	 * @param int $item_id Item.
	 * @return bool
	 */
	private static function has_unpublished_changes( $item_id ) {
		$document = Plugin::$instance->documents->get( $item_id );

		return $document && (bool) $document->get_newer_autosave();
	}

	/**
	 * One status.
	 *
	 * @param string $state  A class constant.
	 * @param string $label  Label.
	 * @param string $reason Why a published item does not show.
	 * @return string[]
	 */
	private static function status( $state, $label, $reason = '' ) {
		return array(
			'state'  => $state,
			'label'  => $label,
			'reason' => $reason,
		);
	}
}
