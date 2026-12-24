<?php
/**
 * Header & Footer Builder: New Translation.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Admin;

use Elementor\Core\Base\Document;
use Elementor\Core\Settings\Page\Manager as Page_Settings;
use Elementor\Plugin;
use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Modules\Header_Footer\Documents\Document_Base;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;
use PremiumAddons\Modules\Header_Footer\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Creates an item's version in another language as a linked draft and opens it in Elementor. An item has one
 * version per language at most, and a version keeps no places of its own: its original's place it.
 *
 * @since 4.11.132
 */
class New_Translation {

	const ACTION = 'pa_header_footer_translate';

	const CREATED_ARG = 'pa_hf_translated';

	const OFFER_ITEM_ARG = 'pa_hf_translate';

	const OFFER_LANGUAGE_ARG = 'pa_hf_language';

	const LOCK_SECONDS = 10;

	/**
	 * Class instance.
	 *
	 * @var New_Translation|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_request' ) );
		add_action( 'load-post-new.php', array( $this, 'answer_language_plugin_link' ) );
		add_action( 'admin_notices', array( $this, 'print_offer' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_created_notice' ) );
	}

	/**
	 * Answers with the editor URL of the item's version in the language, creating it when it has none.
	 */
	public function handle_request() {
		Module::check_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$item_id  = isset( $_POST['item'] ) && is_string( $_POST['item'] ) ? absint( $_POST['item'] ) : 0;
		$language = isset( $_POST['language'] ) && is_string( $_POST['language'] ) ? sanitize_key( wp_unslash( $_POST['language'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = self::open_or_create( $item_id, $language );

		if ( is_wp_error( $result ) ) {
			Module::send_error( $result );
		}

		wp_send_json_success( $result );
	}

	/**
	 * The editor URL of the item's version in a language. Creates the version when the item has none.
	 *
	 * One request at a time runs the check and the create, so two requests never make two versions.
	 *
	 * @param int    $item_id  Item to translate.
	 * @param string $language Language code.
	 * @return array|\WP_Error { edit_url: string, created: bool }
	 */
	public static function open_or_create( $item_id, $language ) {
		if ( '' === Post_Type::get_item_type( $item_id ) ) {
			return Rules::not_found();
		}

		return Module::run_locked(
			Module::lock_name( 'pa_hf_translate_' ),
			self::LOCK_SECONDS,
			new \WP_Error( 'pa_header_footer_busy', __( 'Another translation is being created. Please try again.', 'premium-addons-for-elementor' ), array( 'status' => 409 ) ),
			function () use ( $item_id, $language ) {
				return self::open_or_create_unlocked( $item_id, $language );
			}
		);
	}

	/**
	 * The languages an item can be translated to from the list: the site's other languages it has no
	 * version in, or only one in the Trash.
	 *
	 * @param int $item_id Item.
	 * @return string[] Language names by language code.
	 */
	public static function get_missing_languages( $item_id ) {
		$missing = array();

		foreach ( Translation::get_other_languages( $item_id ) as $language => $name ) {
			$version_id = Translation::get_version( $item_id, $language );

			if ( ! $version_id || 'trash' === get_post_status( $version_id ) ) {
				$missing[ $language ] = $name;
			}
		}

		return $missing;
	}

	/**
	 * A language plugin's own "add translation" link opens WordPress's new-post screen, which this post type
	 * refuses. An existing version opens in the editor; a missing one is offered on the list, where creating
	 * it is a checked request.
	 */
	public function answer_language_plugin_link() {
		global $typenow;

		if ( Post_Type::POST_TYPE !== $typenow || ! Admin_Helper::check_user_can( Module::CAPABILITY ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only reads which item and language the link names; nothing is created here.
		$language  = self::read_key( isset( $_GET['new_lang'] ) ? 'new_lang' : 'lang' );
		$source_id = Translation::get_link_source(
			isset( $_GET['from_post'] ) ? absint( $_GET['from_post'] ) : 0,
			isset( $_GET['trid'] ) ? absint( $_GET['trid'] ) : 0,
			self::read_key( 'source_lang' )
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $language || '' === Post_Type::get_item_type( $source_id ) ) {
			return;
		}

		$version_id = Translation::get_version( $source_id, $language );
		$document   = $version_id && 'trash' !== get_post_status( $version_id ) ? Plugin::$instance->documents->get( $version_id ) : null;

		wp_safe_redirect(
			$document ? $document->get_edit_url() : add_query_arg(
				array(
					'post_type'              => Post_Type::POST_TYPE,
					List_Screen::TAB_ARG     => Post_Type::get_item_type( $source_id ),
					self::OFFER_ITEM_ARG     => $source_id,
					self::OFFER_LANGUAGE_ARG => $language,
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * On the list, offers the version a language plugin's link asked for.
	 */
	public function print_offer() {
		if ( ! List_Screen::get_instance()->is_list_screen() || ! Admin_Helper::check_user_can( Module::CAPABILITY ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only chooses which offer to print; nothing changes.
		$item     = get_post( isset( $_GET[ self::OFFER_ITEM_ARG ] ) ? absint( $_GET[ self::OFFER_ITEM_ARG ] ) : 0 );
		$language = self::read_key( self::OFFER_LANGUAGE_ARG );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$missing = $item ? self::get_missing_languages( $item->ID ) : array();

		if ( ! isset( $missing[ $language ] ) || '' === Post_Type::get_item_type( $item->ID ) ) {
			return;
		}

		printf(
			'<div class="notice notice-info"><p>%1$s %2$s</p></div>',
			/* translators: 1: language name, 2: item title. */
			esc_html( sprintf( __( 'Create the %1$s version of "%2$s"?', 'premium-addons-for-elementor' ), $missing[ $language ], $item->post_title ) ),
			// The button's markup is escaped where it is built.
			List_Rows::get_instance()->get_translate_button( $item, $language, $missing[ $language ] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}

	/**
	 * Says, in an editor notice, that this draft is a new version of another item.
	 */
	public function enqueue_created_notice() {
		$item_id = (int) Plugin::$instance->editor->get_post_id();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a notice; nothing changes.
		if ( ! isset( $_GET[ self::CREATED_ARG ] ) || ! Translation::is_translation( $item_id ) ) {
			return;
		}

		New_Item::show_once_in_editor(
			/* translators: %s: item title. */
			sprintf( __( 'Draft created: "%s". It shows wherever its original does.', 'premium-addons-for-elementor' ), esc_html( get_the_title( $item_id ) ) ),
			self::CREATED_ARG
		);
	}

	/**
	 * The check and the create, run by one request at a time.
	 *
	 * @param int    $item_id  Item to translate.
	 * @param string $language Language code.
	 * @return array|\WP_Error
	 */
	private static function open_or_create_unlocked( $item_id, $language ) {
		// Another request may have made the version while this one waited. This clears WordPress's own caches
		// only, so nothing may ask the language plugin about the item's versions before the lock is held.
		clean_post_cache( $item_id );

		$languages = Translation::get_other_languages( $item_id );

		if ( ! isset( $languages[ $language ] ) ) {
			return new \WP_Error( 'pa_header_footer_unknown_language', __( 'Choose one of the site\'s other languages.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		$version_id = Translation::get_version( $item_id, $language );

		if ( $version_id && 'trash' === get_post_status( $version_id ) ) {
			return new \WP_Error(
				'pa_header_footer_version_in_trash',
				/* translators: %s: language name. */
				sprintf( __( 'The %s version is in the Trash. Restore it or delete it permanently first.', 'premium-addons-for-elementor' ), $languages[ $language ] ),
				array( 'status' => 409 )
			);
		}

		$created  = ! $version_id;
		$document = $created ? self::create_linked_draft( $item_id, $language, $languages[ $language ] ) : Plugin::$instance->documents->get( $version_id );

		if ( ! $document instanceof Document ) {
			return new \WP_Error( 'pa_header_footer_not_created', __( 'The translation could not be created. Nothing was changed. Please try again.', 'premium-addons-for-elementor' ), array( 'status' => 500 ) );
		}

		return array(
			'edit_url' => $created ? add_query_arg( self::CREATED_ARG, '1', $document->get_edit_url() ) : $document->get_edit_url(),
			'created'  => $created,
		);
	}

	/**
	 * A draft with the item's design, in the language and linked to the item. A draft that could not be
	 * linked is deleted, so a failure leaves nothing behind.
	 *
	 * @param int    $item_id       Item to translate.
	 * @param string $language      Language code.
	 * @param string $language_name Language name.
	 * @return Document|null
	 */
	private static function create_linked_draft( $item_id, $language, $language_name ) {
		$source = Plugin::$instance->documents->get( $item_id );

		if ( ! $source instanceof Document ) {
			return null;
		}

		/* translators: 1: item title, 2: language name. */
		$title    = sprintf( __( '%1$s (%2$s)', 'premium-addons-for-elementor' ), Rules::get_chosen_title( Rules::SINGULAR, $item_id ), $language_name );
		$document = New_Item::create_draft( $source->get_name(), $title, $source->get_elements_data() );

		if ( ! $document ) {
			return null;
		}

		$draft_id = $document->get_main_id();

		try {
			$is_linked = Translation::link( $draft_id, $item_id, $language );
		} catch ( \Throwable $e ) {
			$is_linked = false;
		}

		if ( ! $is_linked ) {
			wp_delete_post( $draft_id, true );

			return null;
		}

		self::copy_page_settings( $item_id, $draft_id );

		return $document;
	}

	/**
	 * Copies the item's page settings without its places, which stay on the original.
	 *
	 * @param int $item_id  Item.
	 * @param int $draft_id Its new version.
	 */
	private static function copy_page_settings( $item_id, $draft_id ) {
		$settings = get_post_meta( $item_id, Page_Settings::META_KEY, true );

		if ( ! is_array( $settings ) ) {
			return;
		}

		unset( $settings[ Document_Base::RULES_CONTROL ], $settings[ Document_Base::SECOND_REPEATER ] );

		if ( $settings ) {
			update_post_meta( $draft_id, Page_Settings::META_KEY, wp_slash( $settings ) );
		}
	}

	/**
	 * A query argument as a key, or '' when it is missing.
	 *
	 * @param string $name Argument name.
	 * @return string
	 */
	private static function read_key( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- callers only read which item and language to show.
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return New_Translation
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
