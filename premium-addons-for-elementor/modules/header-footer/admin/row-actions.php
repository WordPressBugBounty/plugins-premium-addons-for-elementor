<?php
/**
 * Header & Footer Builder: Row actions.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Admin;

use Elementor\Core\Base\Document;
use PremiumAddons\Admin\Includes\Duplicator;
use PremiumAddons\Modules\Header_Footer\Items\Item_Index;
use PremiumAddons\Modules\Header_Footer\Items\Item_Status;
use PremiumAddons\Modules\Header_Footer\Items\Overlap;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Items\Replacement;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;
use PremiumAddons\Modules\Header_Footer\Module;
use PremiumAddons\Modules\Header_Footer\Editor\Publish_Dialog;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * The list's row actions that change an item: Rename, Edit Conditions, Duplicate, Switch to draft and
 * Trash.
 * Every request checks the builder nonce and the capability, then that the item is a header or footer.
 *
 * @since 4.11.132
 */
class Row_Actions {

	const REPLACEMENT_ACTION = 'pa_header_footer_replacement';

	const TO_DRAFT_ACTION = 'pa_header_footer_to_draft';

	const TRASH_ACTION = 'pa_header_footer_trash';

	const DUPLICATE_ACTION = 'pa_header_footer_duplicate';

	const SAVE_RULES_ACTION = 'pa_header_footer_save_rules';

	const RENAME_ACTION = 'pa_header_footer_rename';

	const NONCE_KEY = Module::NONCE_KEY;

	// A scheduled item goes live without another save, so its rules get the same checks as a live item's.
	const LIVE_STATUSES = array( 'publish', 'future' );

	/**
	 * Class object
	 *
	 * @var Row_Actions|null
	 */
	private static $instance = null;

	/**
	 * The live item whose Trash the user confirmed in this request.
	 *
	 * @var int
	 */
	private static $confirmed_trash = 0;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::REPLACEMENT_ACTION, array( $this, 'send_replacement' ) );
		add_action( 'wp_ajax_' . self::TO_DRAFT_ACTION, array( $this, 'handle_to_draft' ) );
		add_action( 'wp_ajax_' . self::TRASH_ACTION, array( $this, 'handle_trash' ) );
		add_action( 'wp_ajax_' . self::DUPLICATE_ACTION, array( $this, 'handle_duplicate' ) );
		add_action( 'wp_ajax_' . self::SAVE_RULES_ACTION, array( $this, 'handle_save_rules' ) );
		add_action( 'wp_ajax_' . self::RENAME_ACTION, array( $this, 'handle_rename' ) );
		add_filter( 'wp_untrash_post_status', array( $this, 'restore_as_draft' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Answers what shows instead of a live item, for the confirmation.
	 */
	public function send_replacement() {
		$item_id = self::get_checked_item();

		wp_send_json_success( array( 'message' => Replacement::describe( $item_id ) ) );
	}

	/**
	 * Switches a live item to draft.
	 */
	public function handle_to_draft() {
		self::send( self::to_draft( self::get_checked_item() ) );
	}

	/**
	 * Moves a live item to the Trash, after its confirmation. Drafts use WordPress's own Trash link.
	 */
	public function handle_trash() {
		self::send( self::trash( self::get_checked_item() ) );
	}

	/**
	 * Makes a draft copy of an item.
	 */
	public function handle_duplicate() {
		self::send( self::duplicate( self::get_checked_item() ) );
	}

	/**
	 * Gives an item a new name.
	 */
	public function handle_rename() {
		$item_id = self::get_checked_item();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- get_checked_item() checked it.
		$title = isset( $_POST['title'] ) && is_string( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';

		self::send( self::rename( $item_id, $title ) );
	}

	/**
	 * Saves the rows of the list's Display Conditions dialog.
	 */
	public function handle_save_rules() {
		$item_id = self::get_checked_item();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- get_checked_item() checked it.
		$rows    = isset( $_POST['rows'] ) && is_string( $_POST['rows'] ) ? json_decode( wp_unslash( $_POST['rows'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rules::check() validates every field.
		$replace = isset( $_POST['replace'] ) && is_string( $_POST['replace'] ) ? wp_parse_id_list( sanitize_text_field( wp_unslash( $_POST['replace'] ) ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		self::send( self::save_rules( $item_id, $rows, $replace ) );
	}

	/**
	 * Changes an item's name only. The save goes through WordPress, so every save check still applies.
	 *
	 * @param int    $item_id Item.
	 * @param string $title   New name, sanitized.
	 * @return true|\WP_Error
	 */
	public static function rename( $item_id, $title ) {
		if ( self::is_in_trash( $item_id ) ) {
			return self::in_trash( __( 'This item is in the Trash. Restore it to rename it.', 'premium-addons-for-elementor' ) );
		}

		if ( '' === $title ) {
			return new \WP_Error( 'pa_header_footer_empty_name', __( 'Enter a title.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		// wp_insert_post() unslashes what it saves, so a backslash in the name would be lost.
		$updated = wp_update_post(
			wp_slash(
				array(
					'ID'         => $item_id,
					'post_title' => $title,
				)
			),
			true
		);

		return is_wp_error( $updated ) ? self::failed() : true;
	}

	/**
	 * Switches a live item to draft. Nothing else about it changes.
	 *
	 * @param int $item_id Item.
	 * @return true|\WP_Error
	 */
	public static function to_draft( $item_id ) {
		if ( 'publish' !== get_post_status( $item_id ) ) {
			return self::not_live();
		}

		$updated = wp_update_post(
			array(
				'ID'          => $item_id,
				'post_status' => 'draft',
			),
			true
		);

		return is_wp_error( $updated ) ? self::failed() : true;
	}

	/**
	 * Moves a live item to the Trash. This is the only path that may: keep_live_item() refuses every other one.
	 *
	 * @param int $item_id Item.
	 * @return true|\WP_Error
	 */
	public static function trash( $item_id ) {
		if ( 'publish' !== get_post_status( $item_id ) ) {
			return self::not_live();
		}

		self::$confirmed_trash = $item_id;

		try {
			$trashed = wp_trash_post( $item_id );
		} finally {
			self::$confirmed_trash = 0;
		}

		return $trashed ? true : self::failed();
	}

	/**
	 * Whether the user confirmed this live item's Trash in this request.
	 *
	 * @param int $item_id Item.
	 * @return bool
	 */
	public static function is_confirmed_trash( $item_id ) {
		return $item_id > 0 && self::$confirmed_trash === (int) $item_id;
	}

	/**
	 * Makes a draft copy with PAFE's Duplicator. The copy keeps the rules, was never placed, and is named
	 * "Name (copy)": the Duplicator's own name, kept for other post types, adds the original's ID.
	 *
	 * @param int $item_id Item.
	 * @return true|\WP_Error
	 */
	public static function duplicate( $item_id ) {
		if ( Translation::is_translation( $item_id ) ) {
			return new \WP_Error( 'pa_header_footer_translation_not_copied', __( 'A translation can\'t be duplicated. Duplicate its original instead.', 'premium-addons-for-elementor' ), array( 'status' => 409 ) );
		}

		$copy_id = Duplicator::duplicate( $item_id );

		if ( is_wp_error( $copy_id ) ) {
			return self::failed();
		}

		delete_post_meta( $copy_id, Item_Index::PLACED_AT_META_KEY );
		self::leave_translation_group( $copy_id, $item_id );

		$renamed = self::rename(
			$copy_id,
			/* translators: %s: name of the item that was copied. */
			sprintf( __( '%s (copy)', 'premium-addons-for-elementor' ), get_post_field( 'post_title', $item_id, 'raw' ) )
		);

		return is_wp_error( $renamed ) ? self::failed() : true;
	}

	/**
	 * Gives a copy its original's language in a translation group of its own. Polylang's group arrives with the
	 * terms the Duplicator copied, so the copy leaves it. WPML puts a new post in the admin's current language,
	 * so a copy made while the admin views French would be labelled French, and is set back.
	 *
	 * @param int $copy_id Copy.
	 * @param int $item_id Original.
	 */
	private static function leave_translation_group( $copy_id, $item_id ) {
		if ( function_exists( 'PLL' ) && isset( PLL()->model->post ) ) {
			PLL()->model->post->delete_translation( $copy_id );
			return;
		}

		$language = Translation::get_language( $item_id );

		if ( $language && has_action( 'wpml_set_element_language_details' ) ) {
			do_action(
				'wpml_set_element_language_details', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
				array(
					'element_id'           => (int) $copy_id,
					'element_type'         => 'post_' . Post_Type::POST_TYPE,
					'trid'                 => null,
					'language_code'        => $language,
					'source_language_code' => null,
				)
			);
		}
	}

	/**
	 * Saves an item's rules with the editor's checks: a live item keeps a Show On place and may not overlap
	 * another live item unless the user chose to Replace it.
	 *
	 * @param int   $item_id     Item.
	 * @param mixed $rows        Rows as sent.
	 * @param int[] $replace_ids Items the user chose to Replace.
	 * @return true|\WP_Error
	 */
	public static function save_rules( $item_id, $rows, $replace_ids ) {
		if ( self::is_in_trash( $item_id ) ) {
			return self::in_trash( __( 'This item is in the Trash. Restore it to change where it shows.', 'premium-addons-for-elementor' ) );
		}

		if ( Translation::is_translation( $item_id ) ) {
			return new \WP_Error(
				'pa_header_footer_translation_rules',
				__( 'A translation shows where its original does and has no rules of its own. Change its original\'s rules instead.', 'premium-addons-for-elementor' ),
				array(
					'status'      => 409,
					'original_id' => Translation::original_id( $item_id ),
				)
			);
		}

		$rules = Rules::rows_to_rules( $rows );
		$clean = Rules::check( $item_id, $rules );

		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		if ( ! in_array( get_post_status( $item_id ), self::LIVE_STATUSES, true ) ) {
			return is_wp_error( Rules::save( $item_id, $rules ) ) ? self::failed() : true;
		}

		if ( ! Rules::has_show_rule( $clean ) ) {
			return new \WP_Error( 'pa_header_footer_no_place', Publish_Dialog::get_strings( Item_Status::get_part( $item_id ) )['noPlace'], array( 'status' => 400 ) );
		}

		$saved = Overlap::save_checked(
			$item_id,
			get_post_meta( $item_id, Document::TYPE_META_KEY, true ),
			$rules,
			$replace_ids,
			self::LIVE_STATUSES,
			function () use ( $item_id, $rules ) {
				return ! is_wp_error( Rules::save( $item_id, $rules ) );
			}
		);

		return false === $saved ? self::failed() : $saved;
	}

	/**
	 * Publishes an item outside the editor with the editor's checks (Document_Base::save()): a Show On place, and
	 * no overlap with a live item the user did not choose to Replace. A translation shows where its original does,
	 * so it is published without them.
	 *
	 * @param int   $item_id     Item.
	 * @param int[] $replace_ids Items the user chose to Replace.
	 * @return true|\WP_Error
	 */
	public static function publish( $item_id, $replace_ids ) {
		if ( self::is_in_trash( $item_id ) ) {
			return self::in_trash( __( 'This item is in the Trash. Restore it to publish it.', 'premium-addons-for-elementor' ) );
		}

		$write = function () use ( $item_id ) {
			return ! is_wp_error(
				wp_update_post(
					array(
						'ID'          => $item_id,
						'post_status' => 'publish',
					),
					true
				)
			);
		};

		if ( Translation::is_translation( $item_id ) ) {
			return call_user_func( $write ) ? true : self::failed();
		}

		$rules = Rules::get( $item_id );

		if ( ! Rules::has_show_rule( $rules ) ) {
			return new \WP_Error( 'pa_header_footer_no_place', Publish_Dialog::get_strings( Item_Status::get_part( $item_id ) )['noPlace'], array( 'status' => 400 ) );
		}

		$saved = Overlap::save_checked( $item_id, get_post_meta( $item_id, Document::TYPE_META_KEY, true ), $rules, $replace_ids, array( 'publish' ), $write );

		return false === $saved ? self::failed() : $saved;
	}

	/**
	 * A restored item is a draft, whatever it was before: it goes live only through Publish.
	 *
	 * @param string $status  Status WordPress would restore to.
	 * @param int    $post_id Post.
	 * @return string
	 */
	public function restore_as_draft( $status, $post_id ) {
		return Post_Type::POST_TYPE === get_post_type( $post_id ) ? 'draft' : $status;
	}

	/**
	 * The item of the request, after the nonce, the capability and the item's type are checked.
	 *
	 * @return int Item ID. A refused request ends here.
	 */
	private static function get_checked_item() {
		Module::check_request();

		$item_id = isset( $_POST['item'] ) && is_string( $_POST['item'] ) ? absint( $_POST['item'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.

		if ( '' === Post_Type::get_item_type( $item_id ) ) {
			self::send( Rules::not_found() );
		}

		return $item_id;
	}

	/**
	 * The item is not live, so the action does not apply: another user may have changed it meanwhile.
	 *
	 * @return \WP_Error
	 */
	private static function not_live() {
		return new \WP_Error( 'pa_header_footer_not_live', __( 'This item is no longer published. Reload the list.', 'premium-addons-for-elementor' ), array( 'status' => 409 ) );
	}

	/**
	 * Whether the item is in the Trash. It changes only after a Restore, which makes it a draft.
	 *
	 * @param int $item_id Item.
	 * @return bool
	 */
	private static function is_in_trash( $item_id ) {
		return 'trash' === get_post_status( $item_id );
	}

	/**
	 * The refusal of a change to an item in the Trash.
	 *
	 * @param string $message What the user can do instead.
	 * @return \WP_Error
	 */
	private static function in_trash( $message ) {
		return new \WP_Error( 'pa_header_footer_in_trash', $message, array( 'status' => 409 ) );
	}

	/**
	 * WordPress could not save the change.
	 *
	 * @return \WP_Error
	 */
	public static function failed() {
		return new \WP_Error( 'pa_header_footer_failed', __( 'The item could not be changed. Please try again.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
	}

	/**
	 * Answers the request: success, or the error with its code, status and any overlaps left.
	 *
	 * @param true|\WP_Error $result Result.
	 */
	private static function send( $result ) {
		if ( ! is_wp_error( $result ) ) {
			wp_send_json_success();
		}

		Module::send_error( $result, array( 'overlaps' ) );
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Row_Actions
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
