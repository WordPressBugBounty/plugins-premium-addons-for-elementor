<?php
/**
 * Header & Footer Builder: New Item.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Admin;

use Elementor\Core\Base\Document;
use Elementor\Plugin;
use PremiumAddons\Modules\Header_Footer\Documents\Document_Base;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Layouts\Layout_Widgets;
use PremiumAddons\Modules\Header_Footer\Layouts\Layouts;
use PremiumAddons\Modules\Header_Footer\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Creates a header or footer draft from a layout and opens it in Elementor. The only way to create an item.
 *
 * @since 4.11.132
 */
class New_Item {

	const ACTION = 'pa_header_footer_create';

	// The nonce field the list prints for the dialog.
	const NONCE_KEY = Module::NONCE_KEY;

	const CONTAINER_OFF = 'pa_header_footer_container_off';

	// Carries the turned-on widgets to the editor, which names them in a notice.
	const TURNED_ON_ARG = 'pa_turned_on';

	/**
	 * Class object
	 *
	 * @var New_Item|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_request' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_turned_on_notice' ) );
	}

	/**
	 * Creates the draft and answers with its editor URL and the names of the widgets turned on.
	 */
	public function handle_request() {
		Module::check_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$type   = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$layout = isset( $_POST['layout'] ) ? sanitize_key( wp_unslash( $_POST['layout'] ) ) : '';
		$title  = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = self::create_from_layout( $type, $layout, $title );

		if ( is_wp_error( $result ) ) {
			Module::send_error( $result, array( 'turned_on' ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Turns on the widgets the layout needs, then creates the draft with the layout.
	 * A failed create deletes the draft; the widgets stay on and are named.
	 *
	 * @param string $type   Document type: a key of Document_Base::CLASSES.
	 * @param string $layout Layout name.
	 * @param string $title  Title; empty means the type's title.
	 * @return array|\WP_Error The draft's ID, its editor URL and the turned-on widget names.
	 */
	public static function create_from_layout( $type, $layout, $title ) {
		if ( ! isset( Document_Base::CLASSES[ $type ] ) ) {
			return new \WP_Error( 'pa_header_footer_unknown_type', __( 'Choose a header or a footer.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		if ( ! in_array( $layout, Layouts::LAYOUTS[ $type ], true ) ) {
			return new \WP_Error( 'pa_header_footer_unknown_layout', __( 'Choose a layout.', 'premium-addons-for-elementor' ), array( 'status' => 400 ) );
		}

		// Layouts are built from containers, which Elementor keeps only while this feature is on.
		if ( ! Container_Feature::is_on() ) {
			return new \WP_Error( self::CONTAINER_OFF, Container_Feature::get_off_message(), array( 'status' => 409 ) );
		}

		$elements = Layouts::get_elements( $type, $layout );
		$widgets  = Layout_Widgets::turn_on( $type, $layout, $elements );

		if ( is_wp_error( $widgets ) ) {
			return $widgets;
		}

		$turned_on = $widgets['turned_on'];

		Layout_Widgets::register( $turned_on );

		$document = self::create_draft( $type, '' !== $title ? $title : Document_Base::CLASSES[ $type ]::get_title(), $elements );

		if ( ! $document ) {
			return self::not_created( $turned_on );
		}

		$edit_url = $document->get_edit_url();

		return array(
			'id'        => $document->get_main_id(),
			'edit_url'  => $turned_on ? add_query_arg( self::TURNED_ON_ARG, implode( ',', $turned_on ), $edit_url ) : $edit_url,
			'turned_on' => Layout_Widgets::get_titles( $turned_on ),
		);
	}

	/**
	 * Creates the draft and saves its elements only, so the save never reaches the rules or publish steps.
	 *
	 * Any failure, including one thrown inside Elementor's create(), deletes the part-made draft.
	 *
	 * @param string $type     Document type.
	 * @param string $title    Title.
	 * @param array  $elements Elementor elements.
	 * @return Document|null The draft, or null when it could not be created.
	 */
	public static function create_draft( $type, $title, $elements ) {
		$created_id = 0;
		$capture_id = function ( $post_id ) use ( &$created_id ) {
			$created_id = $created_id ? $created_id : (int) $post_id;
		};

		add_action( 'save_post_' . Post_Type::POST_TYPE, $capture_id );

		try {
			$document = Plugin::$instance->documents->create(
				$type,
				array(
					'post_type'   => Post_Type::POST_TYPE,
					'post_status' => 'draft',
					'post_title'  => $title,
				)
			);

			$saved = $document instanceof Document && $document->get_main_id()
				&& $document->save( array( 'elements' => $elements ) );
		} catch ( \Throwable $e ) {
			$saved = false;
		} finally {
			remove_action( 'save_post_' . Post_Type::POST_TYPE, $capture_id );
		}

		if ( ! $saved ) {
			if ( $created_id ) {
				wp_delete_post( $created_id, true );
			}

			return null;
		}

		return $document;
	}

	/**
	 * The error for a draft that could not be created, naming the widgets that were turned on and stay on.
	 *
	 * @param string[] $turned_on Settings keys turned on in this request.
	 * @return \WP_Error
	 */
	private static function not_created( $turned_on ) {
		$message = __( 'The item could not be created. Please try again.', 'premium-addons-for-elementor' );
		$names   = Layout_Widgets::get_titles( $turned_on );

		if ( $names ) {
			/* translators: %l: list of widget names. */
			$message .= ' ' . wp_sprintf( __( 'These widgets were turned on and stay on: %l.', 'premium-addons-for-elementor' ), $names );
		}

		return new \WP_Error(
			'pa_header_footer_not_created',
			$message,
			array(
				'status'    => 500,
				'turned_on' => $names,
			)
		);
	}

	/**
	 * Names, in an editor notice, the widgets that creating this header or footer turned on.
	 */
	public function enqueue_turned_on_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only names known widgets in a notice; nothing changes.
		$keys = isset( $_GET[ self::TURNED_ON_ARG ] ) ? array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_GET[ self::TURNED_ON_ARG ] ) ) ) ) : array();

		if ( ! $keys || ! Post_Type::get_instance()->is_header_footer( Plugin::$instance->editor->get_post_id() ) ) {
			return;
		}

		$names = Layout_Widgets::get_titles( $keys );

		if ( ! $names ) {
			return;
		}

		$message = wp_sprintf(
			/* translators: %l: list of widget names. */
			_n( 'This layout turned on the %l widget in Premium Addons.', 'This layout turned on these widgets in Premium Addons: %l.', count( $names ), 'premium-addons-for-elementor' ),
			$names
		);

		self::show_once_in_editor( $message, self::TURNED_ON_ARG );
	}

	/**
	 * Shows a message in the editor once: the query argument that asked for it leaves the address.
	 *
	 * @param string $message  Message.
	 * @param string $argument Query argument.
	 */
	public static function show_once_in_editor( $message, $argument ) {
		// Elementor shows its own draft notice just before document:loaded; this one replaces it once.
		$script = sprintf(
			'elementor.once( "document:loaded", function () { elementor.notifications.showToast( { message: %1$s } ); var url = new URL( window.location.href ); url.searchParams.delete( %2$s ); window.history.replaceState( null, "", url ); } );',
			wp_json_encode( $message ),
			wp_json_encode( $argument )
		);

		wp_add_inline_script( 'elementor-editor', $script );
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return New_Item
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
