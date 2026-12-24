<?php
/**
 * Header & Footer Builder: Publish dialog.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Editor;

use Elementor\Core\Base\Document;
use Elementor\Plugin;
use PremiumAddons\Modules\Header_Footer\Compatibility\Advisories;
use PremiumAddons\Modules\Header_Footer\Compatibility\Theme_State;
use PremiumAddons\Modules\Header_Footer\Documents;
use PremiumAddons\Modules\Header_Footer\Frontend\Preview;
use PremiumAddons\Modules\Header_Footer\Items\Item_Status;
use PremiumAddons\Modules\Header_Footer\Items\Overlap;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;
use PremiumAddons\Modules\Header_Footer\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * The first-publish dialog in the Elementor editor. It hooks Elementor's publish in the browser;
 * Document_Base::save() and Post_Type::keep_as_draft() hold the same checks on the server, so a broken hook
 * never lets an item go live without them.
 *
 * @since 4.11.132
 */
class Publish_Dialog {

	const SCRIPT = 'pa-header-footer-publish';

	const RULES_SCRIPT = 'pa-header-footer-rules';

	/**
	 * Class object
	 *
	 * @var Publish_Dialog|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Loads the dialog when the editor opens a header or footer.
	 */
	public function enqueue() {
		$item_id = (int) Plugin::$instance->editor->get_post_id();

		if ( Post_Type::POST_TYPE !== get_post_type( $item_id ) || ! wp_script_is( 'pa-controls-handlers', 'registered' ) ) {
			return;
		}

		wp_enqueue_style( self::SCRIPT, PREMIUM_ADDONS_URL . 'assets/editor/css/header-footer-publish.css', array(), PREMIUM_ADDONS_VERSION );
		wp_enqueue_script( self::SCRIPT, PREMIUM_ADDONS_URL . 'assets/editor/js/header-footer-publish.js', array( self::register_rules_script(), 'pa-controls-handlers', 'elementor-editor', 'jquery' ), PREMIUM_ADDONS_VERSION, true );
		// Not wp_localize_script(): it turns the item ID into a string, so the editor never matched its document.
		wp_add_inline_script( self::SCRIPT, 'var PremiumHeaderFooterPublish = ' . wp_json_encode( self::get_config( $item_id ) ) . ';', 'before' );
	}

	/**
	 * The rule summaries this dialog and the Theme Builder list both write.
	 *
	 * @return string Script handle, to list as a dependency.
	 */
	public static function register_rules_script() {
		wp_register_script( self::RULES_SCRIPT, PREMIUM_ADDONS_URL . 'admin/assets/js/header-footer-rules.js', array(), PREMIUM_ADDONS_VERSION, true );

		return self::RULES_SCRIPT;
	}

	/**
	 * What the dialog needs for one item.
	 *
	 * @param int $item_id Item.
	 * @return array
	 */
	public static function get_config( $item_id ) {
		$type   = get_post_meta( $item_id, Document::TYPE_META_KEY, true );
		$part   = Theme_State::get_part( $type );
		$places = Rules::get_place_options();

		return array(
			'ajaxurl'          => admin_url( 'admin-ajax.php' ),
			'action'           => Overlap::ACTION,
			'nonce'            => wp_create_nonce( Module::NONCE ),
			'itemId'           => $item_id,
			'types'            => array( Documents\Header::TYPE, Documents\Footer::TYPE ),
			'lists'            => Rules::LISTS,
			'entireSite'       => Rules::ENTIRE_SITE,
			'separator'        => Rules::PLACE_SEPARATOR,
			'places'           => $places,
			'searchablePlaces' => Search::get_searchable_places( array_keys( $places ) ),
			'needsChoice'      => Rules::IN_TERM,
			'preselect'        => self::preselects_entire_site( $item_id ),
			'inheritedPlaces'  => self::get_inherited_places( $item_id ),
			'advisories'       => array_values( Advisories::get( $part ) ),
			'viewUrl'          => home_url( '/' ),
			'previewArgs'      => array( Preview::ITEM_ARG, Preview::NONCE_ARG ),
			'strings'          => self::get_strings( $part ),
		);
	}

	/**
	 * Entire site is preselected only when the item has no rules yet, so existing rules are never overwritten.
	 *
	 * @param int $item_id Item.
	 * @return bool
	 */
	public static function preselects_entire_site( $item_id ) {
		if ( Translation::is_translation( $item_id ) ) {
			return false;
		}

		$rules = Rules::get( $item_id );

		foreach ( Rules::LISTS as $list ) {
			if ( ! empty( $rules[ $list ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A translation shows where its original shows, so its dialog and settings name those places read-only
	 * instead of offering rules of its own.
	 *
	 * @param int $item_id Item.
	 * @return string The line, or an empty string when the item is no translation.
	 */
	public static function get_inherited_places( $item_id ) {
		if ( ! Translation::is_translation( $item_id ) ) {
			return '';
		}

		$original_id = Translation::original_id( $item_id );
		$title       = Rules::get_chosen_title( Rules::SINGULAR, $original_id );
		$rules       = Rules::get( $original_id );

		if ( 'publish' !== get_post_status( $original_id ) || empty( $rules['show'] ) ) {
			/* translators: %s: title of the item this one is a translation of. */
			return sprintf( __( 'Same as "%s", which does not show anywhere yet.', 'premium-addons-for-elementor' ), $title );
		}

		/* translators: 1: title of the item this one is a translation of, 2: list of places. */
		return sprintf( __( 'Shows where its original "%1$s" shows: %2$s', 'premium-addons-for-elementor' ), $title, Item_Status::shows_on( $rules ) );
	}

	/**
	 * The dialog's text. Placeholders are filled in the browser.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return string[]
	 */
	public static function get_strings( $part ) {
		$is_footer = Theme_State::FOOTER === $part;

		return array(
			'part'           => $is_footer ? __( 'footer', 'premium-addons-for-elementor' ) : __( 'header', 'premium-addons-for-elementor' ),
			/* translators: %s: item title. */
			'title'          => __( 'Publish "%s"', 'premium-addons-for-elementor' ),
			/* translators: %s: item title. */
			'updateTitle'    => __( 'Update "%s"', 'premium-addons-for-elementor' ),
			'subtitle'       => __( 'It stays a draft until you publish.', 'premium-addons-for-elementor' ),
			'close'          => __( 'Close', 'premium-addons-for-elementor' ),
			'whereItShows'   => __( 'Where it shows', 'premium-addons-for-elementor' ),
			/* translators: %d: row number. */
			'rule'           => __( 'Rule %d', 'premium-addons-for-elementor' ),
			'showOn'         => __( 'Show On', 'premium-addons-for-elementor' ),
			'exceptOn'       => __( 'Exclude', 'premium-addons-for-elementor' ),
			'place'          => __( 'Place', 'premium-addons-for-elementor' ),
			'chosenItems'    => __( 'Chosen items', 'premium-addons-for-elementor' ),
			'remove'         => __( 'Remove', 'premium-addons-for-elementor' ),
			/* translators: %d: row number. */
			'removeRule'     => __( 'Remove rule %d', 'premium-addons-for-elementor' ),
			'addRule'        => __( '+ Add rule', 'premium-addons-for-elementor' ),
			'noPlace'        => __( 'Choose at least one place in a "Show On" row.', 'premium-addons-for-elementor' ),
			'noPlaceSr'      => __( 'Choose at least one place.', 'premium-addons-for-elementor' ),
			'beforePublish'  => __( 'Before you publish', 'premium-addons-for-elementor' ),
			'beforeUpdate'   => __( 'Before you update', 'premium-addons-for-elementor' ),
			/* translators: 1: other item title, 2: list of places, 3: number of pages. */
			'overlap'        => __( '"%1$s" also shows on %2$s (%3$s).', 'premium-addons-for-elementor' ),
			/* translators: %d: number of pages. */
			'onePage'        => __( '%d page', 'premium-addons-for-elementor' ),
			/* translators: %d: number of pages. */
			'manyPages'      => __( '%d pages', 'premium-addons-for-elementor' ),
			/* translators: %s: other item title. */
			'overlapDetail'  => $is_footer ? __( 'Both rules are equally specific. Replace it there? "%s" stays as a backup and comes back if this footer is removed.', 'premium-addons-for-elementor' ) : __( 'Both rules are equally specific. Replace it there? "%s" stays as a backup and comes back if this header is removed.', 'premium-addons-for-elementor' ),
			'replace'        => __( 'Replace it there', 'premium-addons-for-elementor' ),
			/* translators: %s: other item title. */
			'willReplace'    => __( 'It will replace %s there.', 'premium-addons-for-elementor' ),
			'overlapSr'      => $is_footer ? __( 'Another footer matches at the same level.', 'premium-addons-for-elementor' ) : __( 'Another header matches at the same level.', 'premium-addons-for-elementor' ),
			'overlapLeft'    => $is_footer ? __( 'Replace the other footer or change the rules before you publish.', 'premium-addons-for-elementor' ) : __( 'Replace the other header or change the rules before you publish.', 'premium-addons-for-elementor' ),
			'saveDraft'      => __( 'Save as draft', 'premium-addons-for-elementor' ),
			'publish'        => __( 'Publish', 'premium-addons-for-elementor' ),
			'update'         => __( 'Update', 'premium-addons-for-elementor' ),
			/* translators: %s: item title. */
			'isLive'         => __( '"%s" is live.', 'premium-addons-for-elementor' ),
			/* translators: %s: item title. */
			'isUpdated'      => __( '"%s" is updated.', 'premium-addons-for-elementor' ),
			'view'           => __( 'View on site', 'premium-addons-for-elementor' ),
			'dismiss'        => __( 'Dismiss', 'premium-addons-for-elementor' ),
			'cacheLine'      => __( 'Premium Addons cleared known page caches. Host or CDN caches may still need clearing.', 'premium-addons-for-elementor' ),
			'notShown'       => __( 'Not shown anywhere yet. Add at least one "Show On" row.', 'premium-addons-for-elementor' ),
			/* translators: %s: list of places. */
			'showsOn'        => __( 'Shows on: %s', 'premium-addons-for-elementor' ),
			/* translators: %s: list of places. */
			'except'         => __( ', except %s', 'premium-addons-for-elementor' ),
			/* translators: 1: list of places, 2: header or footer. */
			'exceptFallback' => __( 'On %1$s, the next matching %2$s shows, or the theme\'s %2$s.', 'premium-addons-for-elementor' ),
			'listSeparator'  => __( ', ', 'premium-addons-for-elementor' ),
			'listLast'       => __( ' and ', 'premium-addons-for-elementor' ),
			'checkFailed'    => __( 'The check could not run. Try again.', 'premium-addons-for-elementor' ),
			'empty'          => $is_footer ? __( 'This footer has no widgets, so it will show empty. You can still publish.', 'premium-addons-for-elementor' ) : __( 'This header has no widgets, so it will show empty. You can still publish.', 'premium-addons-for-elementor' ),
			/* translators: %s: why the publish failed. */
			'publishFailed'  => __( 'Couldn\'t publish: %s. It\'s still a draft, so visitors don\'t see it.', 'premium-addons-for-elementor' ),
			/* translators: %s: why the update failed. */
			'updateFailed'   => __( 'Couldn\'t update: %s. Visitors still see the last published version.', 'premium-addons-for-elementor' ),
			'tryAgain'       => __( 'Try again', 'premium-addons-for-elementor' ),
			'overlapReason'  => $is_footer ? __( 'Another footer now shows in the same place', 'premium-addons-for-elementor' ) : __( 'Another header now shows in the same place', 'premium-addons-for-elementor' ),
			'signedOut'      => __( 'You were signed out', 'premium-addons-for-elementor' ),
			'connection'     => __( 'Connection lost', 'premium-addons-for-elementor' ),
			'unexpected'     => __( 'Something went wrong in the editor', 'premium-addons-for-elementor' ),
		);
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Publish_Dialog
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
