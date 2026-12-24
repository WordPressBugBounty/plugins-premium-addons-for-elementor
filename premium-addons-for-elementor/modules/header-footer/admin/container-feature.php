<?php
/**
 * Header & Footer Builder: Container Feature.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Admin;

use Elementor\Core\Experiments\Manager as Experiments_Manager;
use Elementor\Plugin;
use PremiumAddons\Includes\Helper_Functions;
use PremiumAddons\Modules\Header_Footer\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Elementor's Flexbox Container feature, which every layout is built from.
 * The Add New dialog's "Turn on and continue" turns it on here, then creates the item in a new request.
 *
 * @since 4.11.132
 */
class Container_Feature {

	const ACTION = 'pa_header_footer_turn_on_container';

	const FEATURE = 'container';

	/**
	 * Class object
	 *
	 * @var Container_Feature|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_request' ) );
	}

	/**
	 * Turns the feature on and answers once Elementor reports it on.
	 */
	public function handle_request() {
		Module::check_request();

		if ( ! self::turn_on() ) {
			Module::send_error( new \WP_Error( New_Item::CONTAINER_OFF, self::get_off_message(), array( 'status' => 409 ) ) );
		}

		wp_send_json_success();
	}

	/**
	 * Whether Elementor keeps containers.
	 *
	 * @return bool
	 */
	public static function is_on() {
		return Helper_Functions::check_elementor_experiment( self::FEATURE );
	}

	/**
	 * What the dialog says when a layout cannot be created because the feature is off.
	 *
	 * @return string
	 */
	public static function get_off_message() {
		return __( 'Layouts need Elementor\'s Flexbox Container feature. Turn it on in Elementor\'s Features, then try again.', 'premium-addons-for-elementor' );
	}

	/**
	 * Saves the feature as active the way Elementor's Features page does, so Elementor's own state-change handler runs.
	 *
	 * @return bool Whether the feature is on afterwards.
	 */
	private static function turn_on() {
		if ( self::is_on() ) {
			return true;
		}

		update_option( Plugin::$instance->experiments->get_feature_option_key( self::FEATURE ), Experiments_Manager::STATE_ACTIVE );

		return self::is_on();
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Container_Feature
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
