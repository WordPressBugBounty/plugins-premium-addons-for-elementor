<?php
/**
 * Header & Footer Builder Module.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer;

use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Includes\Helper_Functions;
use PremiumAddons\Includes\Module_Base;
use PremiumAddons\Modules\Header_Footer\Admin\Container_Feature;
use PremiumAddons\Modules\Header_Footer\Admin\List_Rows;
use PremiumAddons\Modules\Header_Footer\Admin\List_Screen;
use PremiumAddons\Modules\Header_Footer\Admin\New_Item;
use PremiumAddons\Modules\Header_Footer\Admin\New_Translation;
use PremiumAddons\Modules\Header_Footer\Editor\Publish_Dialog;
use PremiumAddons\Modules\Header_Footer\Admin\Row_Actions;
use PremiumAddons\Modules\Header_Footer\Editor\Search;
use PremiumAddons\Modules\Header_Footer\Compatibility\Elementor_Pro;
use PremiumAddons\Modules\Header_Footer\Compatibility\Other_Builders;
use PremiumAddons\Modules\Header_Footer\Frontend\Admin_Bar;
use PremiumAddons\Modules\Header_Footer\Frontend\Header_Effects;
use PremiumAddons\Modules\Header_Footer\Frontend\Output;
use PremiumAddons\Modules\Header_Footer\Frontend\Preview;
use PremiumAddons\Modules\Header_Footer\Items\Item_Index;
use PremiumAddons\Modules\Header_Footer\Items\Overlap;
use PremiumAddons\Modules\Header_Footer\Compatibility\Page_Caches;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;
use PremiumAddons\Modules\Header_Footer\Layouts\Layout_Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Module.
 *
 * @since 4.11.132
 */
class Module extends Module_Base {

	const MINIMUM_ELEMENTOR_VERSION = '3.27.0';

	const CAPABILITY = 'manage_options';

	// One nonce for every builder AJAX endpoint.
	const NONCE = 'pa-header-footer-builder';

	const NONCE_KEY = 'security';

	/**
	 * Class object
	 *
	 * @var Module|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();

		Post_Type::get_instance();
		List_Screen::get_instance();
		List_Rows::get_instance();
		Row_Actions::get_instance();
		Search::get_instance();
		New_Item::get_instance();
		New_Translation::get_instance();
		Other_Builders::get_instance();
		Admin_Bar::get_instance();
		Container_Feature::get_instance();
		Elementor_Pro::get_instance();
		Item_Index::get_instance();
		Overlap::get_instance();
		Publish_Dialog::get_instance();
		Output::get_instance();
		Header_Effects::get_instance();
		Preview::get_instance();
		Translation::get_instance();

		add_action( 'elementor/documents/register', array( $this, 'register_documents' ) );
		add_filter( 'pa_used_widget_names', array( Layout_Widgets::class, 'add_used_widgets' ) );
		add_action( 'pa_header_footer_items_changed', array( $this, 'purge_page_caches' ) );
	}

	/**
	 * Purges the page caches once, at the end of the request: one save changes the status before the rules,
	 * and a visitor page cached in between would keep the old header or footer.
	 */
	public function purge_page_caches() {
		add_action( 'shutdown', array( Page_Caches::class, 'purge' ) );
	}

	/**
	 * Ends an AJAX request that has no valid nonce or whose user may not use the builder.
	 */
	public static function check_request() {
		if ( ! check_ajax_referer( self::NONCE, self::NONCE_KEY, false ) ) {
			self::send_error( new \WP_Error( 'pa_header_footer_expired', __( 'This page has expired. Reload the page and try again.', 'premium-addons-for-elementor' ), array( 'status' => 403 ) ) );
		}

		if ( ! Admin_Helper::check_user_can( self::CAPABILITY ) ) {
			self::send_error( new \WP_Error( 'pa_header_footer_forbidden', __( 'Sorry, you are not allowed to do this.', 'premium-addons-for-elementor' ), array( 'status' => 403 ) ) );
		}
	}

	/**
	 * Ends an AJAX request with the error's code and message, in its HTTP status, plus the error data keys the
	 * endpoint's dialog reads.
	 *
	 * @param \WP_Error $error     Error with a status.
	 * @param string[]  $data_keys Error data keys to send; a missing one is sent empty.
	 */
	public static function send_error( $error, $data_keys = array() ) {
		$data     = $error->get_error_data();
		$response = array(
			'code'    => $error->get_error_code(),
			'message' => $error->get_error_message(),
		);

		foreach ( $data_keys as $key ) {
			$response[ $key ] = isset( $data[ $key ] ) ? $data[ $key ] : array();
		}

		wp_send_json_error( $response, $data['status'] );
	}

	/**
	 * Runs the work while this request holds a MySQL advisory lock, so concurrent requests take turns. The lock is
	 * released when the work ends, throws or the request dies.
	 *
	 * @param string    $name         Lock name, from lock_name().
	 * @param int       $wait_seconds How long to wait for another request's turn.
	 * @param \WP_Error $busy         Answer when the turn did not come.
	 * @param callable  $work         Runs inside the turn.
	 * @return mixed What the work returned, or $busy.
	 */
	public static function run_locked( $name, $wait_seconds, $busy, $work ) {
		global $wpdb;

		// Cast to int: on SQLite sites GET_LOCK() never locks and answers '1=1', which must not read as busy.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an advisory lock, not data: nothing to cache.
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $name, $wait_seconds ) ) ) {
			return $busy;
		}

		try {
			return $work();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- releases the advisory lock taken above.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) );
		}
	}

	/**
	 * A lock name of this site's tables, within MySQL's 64 characters. MySQL locks are shared by every database on
	 * the server, so the database name keeps two sites with the same table prefix apart. SQLite sites may not
	 * define one.
	 *
	 * @param string $prefix What the lock serialises.
	 * @param string $scope  Narrows the lock, such as to a document type.
	 * @return string
	 */
	public static function lock_name( $prefix, $scope = '' ) {
		global $wpdb;

		return $prefix . md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . $wpdb->prefix . $scope );
	}

	/**
	 * Registers the header and footer document types.
	 *
	 * @param \Elementor\Core\Documents_Manager $documents_manager Documents manager.
	 */
	public function register_documents( $documents_manager ) {
		foreach ( Documents\Document_Base::CLASSES as $type => $document ) {
			$documents_manager->register_document_type( $type, $document );
		}
	}

	/**
	 * Get Module Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'header-footer';
	}

	/**
	 * Whether the builder can run on this Elementor version.
	 *
	 * @param string $elementor_version Elementor version.
	 * @return bool
	 */
	public static function is_compatible( $elementor_version ) {
		return version_compare( $elementor_version, self::MINIMUM_ELEMENTOR_VERSION, '>=' );
	}

	/**
	 * Whether Elementor is active and new enough for the builder.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		return Helper_Functions::check_elementor_version() && self::is_compatible( ELEMENTOR_VERSION );
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Module
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
