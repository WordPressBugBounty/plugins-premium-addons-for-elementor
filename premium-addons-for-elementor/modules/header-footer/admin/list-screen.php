<?php
/**
 * Header & Footer Builder: List Screen.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Admin;

use Elementor\Core\Base\Document;
use Elementor\Settings;
use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Admin\Includes\Duplicator;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;
use PremiumAddons\Modules\Header_Footer\Documents\Document_Base;
use PremiumAddons\Modules\Header_Footer\Documents\Footer;
use PremiumAddons\Modules\Header_Footer\Documents\Header;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Layouts\Layout_Preview;
use PremiumAddons\Modules\Header_Footer\Layouts\Layouts;
use PremiumAddons\Modules\Header_Footer\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * WordPress's own list of headers and footers, with a tab for each type.
 *
 * @since 4.11.132
 */
class List_Screen {

	const TAB_ARG = 'pa_tab';

	const LIST_PAGE = 'edit.php?post_type=' . Post_Type::POST_TYPE;

	const ADD_NEW_DIALOG = 'pa-header-footer-add-new-dialog';

	// Right after General, which stays first because the Premium Addons top-level link opens the first entry.
	const MENU_POSITION = 1;

	const BRAND = 'Premium Addons';

	const LOGO = 'admin/images/pa-logo-symbol.png';

	const KEPT_LIVE_ARG = 'pa_hf_kept_live';

	/**
	 * Class object
	 *
	 * @var List_Screen|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$list = 'edit-' . Post_Type::POST_TYPE;

		add_action( 'admin_menu', array( $this, 'add_menu' ), 101 );
		add_filter( 'views_' . $list, array( $this, 'print_tabs' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_add_new' ) );
		add_action( 'pre_get_posts', array( $this, 'show_current_tab' ) );
		add_action( 'restrict_manage_posts', array( $this, 'keep_tab_in_search' ) );
		add_filter( 'wp_count_posts', array( $this, 'count_current_tab' ), 10, 2 );

		add_filter( 'quick_edit_enabled_for_post_type', array( $this, 'disable_quick_edit' ), 10, 2 );
		add_action( 'wp_ajax_inline-save', array( $this, 'refuse_quick_edit' ), 0 );
		add_filter( 'bulk_actions-' . $list, array( $this, 'remove_bulk_edit' ) );
		add_action( 'load-edit.php', array( $this, 'refuse_bulk_edit' ) );
		add_action( 'admin_action_elementor_new_post', array( $this, 'refuse_new_item' ), 9 );
		add_filter( 'pre_trash_post', array( $this, 'keep_live_item' ), 10, 2 );
		add_filter( 'pre_delete_post', array( $this, 'keep_live_item' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'remove_duplicate' ), 11, 2 );
		add_action( 'admin_action_' . Duplicator::DUPLICATE_ACTION, array( $this, 'refuse_duplicate' ), 9 );

		add_action( 'load-edit.php', array( $this, 'keep_empty_trash_in_tab' ) );
		add_action( 'load-edit.php', array( $this, 'skip_live_items_in_bulk_trash' ) );
		add_action( 'admin_notices', array( $this, 'print_kept_live_notice' ) );
		add_filter( 'removable_query_args', array( $this, 'clean_notice_args' ) );
	}

	/**
	 * Adds the list under Premium Addons. PAFE builds its menu at priority 100, so this runs after it.
	 */
	public function add_menu() {
		add_submenu_page(
			Admin_Helper::$page_slug,
			__( 'Theme Builder', 'premium-addons-for-elementor' ),
			Admin_Helper::add_new_badge( __( 'Theme Builder', 'premium-addons-for-elementor' ) ),
			Module::CAPABILITY,
			self::LIST_PAGE,
			'',
			self::MENU_POSITION
		);
	}

	/**
	 * Prints the Headers and Footers tabs and places the Add New button: last in the status links, or in the
	 * panel of an empty tab, which has no status links.
	 *
	 * @param array $views Status links.
	 * @return array
	 */
	public function print_tabs( $views ) {
		$current = $this->get_current_tab();

		// WordPress counts Mine by post type and author only, so its number would mix both tabs.
		unset( $views['mine'] );

		$counts = (array) wp_count_posts( Post_Type::POST_TYPE );

		List_Rows::get_instance()->print_notices( $current, ! empty( $counts['publish'] ) );
		$this->label_current_tab( $current );

		echo '<nav class="nav-tab-wrapper pa-header-footer-tabs">';

		foreach ( Document_Base::CLASSES as $type => $document ) {
			printf(
				'<a href="%s" class="nav-tab%s"%s>%s</a>',
				esc_url( add_query_arg( self::TAB_ARG, $type, admin_url( self::LIST_PAGE ) ) ),
				$current === $type ? ' nav-tab-active' : '',
				$current === $type ? ' aria-current="page"' : '',
				esc_html( $document::get_plural_title() )
			);
		}

		echo '</nav>';

		$can_add = Admin_Helper::check_user_can( Module::CAPABILITY );

		if ( $can_add ) {
			$this->print_add_new_dialog( $current );
		}

		if ( ! array_sum( $counts ) ) {
			$this->print_empty_tab( $current, $can_add ? $this->get_add_new_button( $current, 'button-primary button-hero' ) : '' );

			return array();
		}

		if ( $can_add ) {
			// Joined to the last link, not added as a view: WordPress prints a "|" between views.
			$views[ array_key_last( $views ) ] .= '</li><li class="pa-header-footer-add-new-item">' . $this->get_add_new_button( $current, 'button-primary' );
		}

		// WordPress builds the status links from the post type alone, so the tab is added to keep them inside it.
		return str_replace(
			'post_type=' . Post_Type::POST_TYPE,
			'post_type=' . Post_Type::POST_TYPE . '&#038;' . self::TAB_ARG . '=' . $current,
			$views
		);
	}

	/**
	 * Prints the panel an empty tab shows instead of the list, which the stylesheet hides.
	 *
	 * @param string $type   Document type of the current tab.
	 * @param string $button Escaped Add New button, or an empty string for a user who can't add.
	 */
	private function print_empty_tab( $type, $button ) {
		printf(
			'<div class="pa-header-footer-empty-tab"><h2>%s</h2><p>%s</p>%s</div>',
			esc_html( Footer::TYPE === $type ? __( 'No footers yet', 'premium-addons-for-elementor' ) : __( 'No headers yet', 'premium-addons-for-elementor' ) ),
			esc_html( $this->get_add_new_intro() ),
			$button // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_add_new_button().
		);
	}

	/**
	 * What Add New does, for the dialog and the empty tab.
	 *
	 * @return string
	 */
	private function get_add_new_intro() {
		return __( 'Start from a ready layout that uses your site\'s logo, menu, colors and fonts.', 'premium-addons-for-elementor' ) . ' ' . __( 'You choose where it shows when you publish.', 'premium-addons-for-elementor' );
	}

	/**
	 * Prints the Add New dialog, which creates a draft of the tab's type from a layout.
	 * The views sit outside the list's own form, so the dialog's form isn't nested.
	 *
	 * @param string $type Document type of the current tab.
	 */
	private function print_add_new_dialog( $type ) {
		$title = Document_Base::CLASSES[ $type ]::get_title();

		printf( '<dialog id="%1$s" aria-labelledby="%1$s-heading">', esc_attr( self::ADD_NEW_DIALOG ) );
		printf(
			'<form method="post" action="%s" data-error="%s">',
			esc_url( admin_url( 'admin-ajax.php' ) ),
			esc_attr__( 'The item could not be created. Please try again.', 'premium-addons-for-elementor' )
		);
		printf(
			'<div class="pa-header-footer-add-new-brand"><img src="%s" alt="" width="28" height="28"><span>%s</span><button type="button" class="pa-header-footer-add-new-cancel pa-header-footer-add-new-close" aria-label="%s"></button></div>',
			esc_url( PREMIUM_ADDONS_URL . self::LOGO ),
			esc_html( sprintf( '%s · %s', self::BRAND, __( 'Theme Builder', 'premium-addons-for-elementor' ) ) ),
			esc_attr__( 'Close', 'premium-addons-for-elementor' )
		);
		printf(
			'<h2 id="%s-heading">%s</h2>',
			esc_attr( self::ADD_NEW_DIALOG ),
			/* translators: %s: Header or Footer. */
			esc_html( sprintf( __( 'Add New %s', 'premium-addons-for-elementor' ), $title ) )
		);
		printf( '<p class="pa-header-footer-add-new-intro">%s</p>', esc_html( $this->get_add_new_intro() ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( New_Item::ACTION ) );
		printf( '<input type="hidden" name="type" value="%s">', esc_attr( $type ) );
		wp_nonce_field( Module::NONCE, New_Item::NONCE_KEY, false );

		printf(
			'<p class="pa-header-footer-add-new-field"><label for="%1$s-title">%2$s</label><br><input type="text" autofocus id="%1$s-title" name="title" class="regular-text" value="%3$s" required></p>',
			esc_attr( self::ADD_NEW_DIALOG ),
			esc_html__( 'Title', 'premium-addons-for-elementor' ),
			esc_attr( $title )
		);

		printf( '<fieldset><legend>%s</legend>', esc_html__( 'Layout', 'premium-addons-for-elementor' ) );

		$labels = Layouts::get_labels( $type );

		foreach ( Layouts::LAYOUTS[ $type ] as $index => $layout ) {
			printf(
				'<p><label><input type="radio" name="layout" value="%s"%s> %s%s</label></p>',
				esc_attr( $layout ),
				checked( 0, $index, false ),
				esc_html( $labels[ $layout ] ),
				Layout_Preview::render( $type, $layout ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup built and escaped by Layout_Preview.
			);
		}

		echo '</fieldset>';

		echo '<p class="pa-header-footer-add-new-error" role="alert"></p>';
		printf(
			'<p class="pa-header-footer-container-off" data-action="%s" data-message="%s" hidden><button type="button" class="button pa-header-footer-turn-on-container">%s</button> <a href="%s">%s</a></p>',
			esc_attr( Container_Feature::ACTION ),
			esc_attr( Container_Feature::is_on() ? '' : Container_Feature::get_off_message() ),
			esc_html__( 'Turn on and continue', 'premium-addons-for-elementor' ),
			esc_url( Settings::get_settings_tab_url( 'experiments' ) ),
			esc_html__( 'Open Elementor\'s Features', 'premium-addons-for-elementor' )
		);

		printf(
			'<p class="pa-header-footer-add-new-actions"><button type="submit" class="button button-primary">%s</button> <button type="button" class="button pa-header-footer-add-new-cancel">%s</button></p>',
			esc_html__( 'Create', 'premium-addons-for-elementor' ),
			esc_html__( 'Cancel', 'premium-addons-for-elementor' )
		);

		echo '</form></dialog>';
	}

	/**
	 * The line of a view with no items, in the tab's words. An empty tab shows its own panel instead.
	 * WordPress prints these labels as they are, so they are escaped here.
	 *
	 * @param string $type Document type of the current tab.
	 */
	private function label_current_tab( $type ) {
		$labels = get_post_type_object( Post_Type::POST_TYPE )->labels;

		$labels->not_found          = esc_html( Footer::TYPE === $type ? __( 'No footers in this view.', 'premium-addons-for-elementor' ) : __( 'No headers in this view.', 'premium-addons-for-elementor' ) );
		$labels->not_found_in_trash = $labels->not_found;
	}

	/**
	 * The button that opens the Add New dialog of the tab's type.
	 *
	 * @param string $type  Document type of the current tab.
	 * @param string $style WordPress's button classes.
	 * @return string
	 */
	private function get_add_new_button( $type, $style ) {
		return sprintf(
			'<button type="button" class="button %s pa-header-footer-add-new" aria-haspopup="dialog" aria-controls="%s">%s</button>',
			esc_attr( $style ),
			esc_attr( self::ADD_NEW_DIALOG ),
			/* translators: %s: Header or Footer. */
			esc_html( sprintf( __( 'Add New %s', 'premium-addons-for-elementor' ), Document_Base::CLASSES[ $type ]::get_title() ) )
		);
	}

	/**
	 * Loads the Add New dialog's script on this list only.
	 */
	public function enqueue_add_new() {
		if ( ! $this->is_list_screen() || ! Admin_Helper::check_user_can( Module::CAPABILITY ) ) {
			return;
		}

		wp_enqueue_style( 'pa-header-footer-add-new', PREMIUM_ADDONS_URL . 'admin/assets/css/header-footer-add-new.css', array(), PREMIUM_ADDONS_VERSION );
		wp_enqueue_script( 'pa-header-footer-add-new', PREMIUM_ADDONS_URL . 'admin/assets/js/header-footer-add-new.js', array(), PREMIUM_ADDONS_VERSION, true );
	}

	/**
	 * Lists only the current tab's items.
	 *
	 * @param \WP_Query $query The list query.
	 */
	public function show_current_tab( $query ) {
		if ( ! $this->is_list_query( $query ) ) {
			return;
		}

		$query->set(
			'meta_query',
			array(
				array(
					'key'   => Document::TYPE_META_KEY,
					'value' => $this->get_current_tab(),
				),
			)
		);
	}

	/**
	 * Keeps the tab when the list is filtered.
	 *
	 * @param string $post_type Post type of the list.
	 */
	public function keep_tab_in_search( $post_type ) {
		if ( Post_Type::POST_TYPE === $post_type ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( self::TAB_ARG ), esc_attr( $this->get_current_tab() ) );
		}
	}

	/**
	 * Counts only the current tab's items, so each tab shows its own numbers.
	 *
	 * @param object $counts Number of items in each status.
	 * @param string $type   Post type.
	 * @return object
	 */
	public function count_current_tab( $counts, $type ) {
		if ( Post_Type::POST_TYPE !== $type || ! $this->is_list_screen() ) {
			return $counts;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress has no API that counts posts by meta; runs once per list view.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.post_status, COUNT(*) AS num_posts FROM %i p INNER JOIN %i m ON m.post_id = p.ID WHERE p.post_type = %s AND m.meta_key = %s AND m.meta_value = %s GROUP BY p.post_status',
				$wpdb->posts,
				$wpdb->postmeta,
				Post_Type::POST_TYPE,
				Document::TYPE_META_KEY,
				$this->get_current_tab()
			)
		);

		$tab_counts = (object) array_fill_keys( array_keys( get_object_vars( $counts ) ), 0 );

		foreach ( $rows as $row ) {
			$tab_counts->{$row->post_status} = (int) $row->num_posts;
		}

		return $tab_counts;
	}

	/**
	 * Quick Edit is not part of the list.
	 *
	 * @param bool   $enabled   Whether Quick Edit is on.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public function disable_quick_edit( $enabled, $post_type ) {
		return Post_Type::POST_TYPE === $post_type ? false : $enabled;
	}

	/**
	 * Refuses a forged Quick Edit request.
	 */
	public function refuse_quick_edit() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only refuses; WordPress checks the nonce of requests it accepts.
		$post_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;

		if ( Post_Type::get_instance()->is_header_footer( $post_id ) ) {
			$this->refuse();
		}
	}

	/**
	 * Bulk edit is not part of the list.
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public function remove_bulk_edit( $actions ) {
		unset( $actions['edit'] );

		return $actions;
	}

	/**
	 * Refuses a forged bulk edit of a header or footer, from any list: WordPress doesn't check the items' post type.
	 */
	public function refuse_bulk_edit() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only refuses; WordPress checks the nonce of requests it accepts.
		if ( ! isset( $_REQUEST['bulk_edit'] ) || empty( $_REQUEST['post'] ) ) {
			return;
		}

		$post_ids = array_map( 'absint', (array) wp_unslash( $_REQUEST['post'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		foreach ( $post_ids as $post_id ) {
			if ( Post_Type::get_instance()->is_header_footer( $post_id ) ) {
				$this->refuse();
			}
		}
	}

	/**
	 * Refuses Elementor's new-item link for headers and footers: they are created only through New_Item.
	 */
	public function refuse_new_item() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only refuses; Elementor checks the nonce of requests it accepts.
		$post_type     = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		$template_type = isset( $_GET['template_type'] ) ? sanitize_key( wp_unslash( $_GET['template_type'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( Post_Type::POST_TYPE === $post_type || isset( Document_Base::CLASSES[ $template_type ] ) ) {
			$this->refuse();
		}
	}

	/**
	 * A live header or footer is trashed only through its confirmation (Row_Actions::trash()), and never deleted:
	 * WordPress's own Trash link, bulk Trash and REST can't skip the confirmation.
	 *
	 * @param mixed    $check Null to go on, or a value that stops it.
	 * @param \WP_Post $post  Item.
	 * @return mixed
	 */
	public function keep_live_item( $check, $post ) {
		$is_live_item = Post_Type::POST_TYPE === $post->post_type && 'publish' === $post->post_status;

		if ( null === $check && $is_live_item && ! ( 'pre_trash_post' === current_filter() && Row_Actions::is_confirmed_trash( $post->ID ) ) ) {
			return false;
		}

		return $check;
	}

	/**
	 * Empty Trash deletes the current tab's items only: WordPress selects them by post type alone, so it would
	 * delete the other tab's too. It becomes a bulk delete, which WordPress checks and counts as usual.
	 */
	public function keep_empty_trash_in_tab() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only narrows the request; WordPress checks the nonce before it deletes.
		if ( ! $this->is_list_screen() || ! ( isset( $_REQUEST['delete_all'] ) || isset( $_REQUEST['delete_all2'] ) ) ) {
			return;
		}

		unset( $_REQUEST['delete_all'], $_REQUEST['delete_all2'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$_REQUEST['action'] = 'delete';
		$_REQUEST['post']   = $this->get_trashed_ids( $this->get_current_tab() );
	}

	/**
	 * The trashed items of a type, in every language, as the tab's Trash count has them.
	 *
	 * @param string $type Document type.
	 * @return int[]
	 */
	private function get_trashed_ids( $type ) {
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_posts_get_posts -- runs only when the Trash is emptied.
		return get_posts(
			array(
				'post_type'   => Post_Type::POST_TYPE,
				'post_status' => 'trash',
				'lang'        => Translation::EVERY_LANGUAGE,
				'fields'      => 'ids',
				'numberposts' => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_numberposts -- a site has few items.
				'meta_key'    => Document::TYPE_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- few items.
				'meta_value'  => $type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- few items.
			)
		);
	}

	/**
	 * Bulk Trash leaves live items out and trashes the rest: WordPress would stop at the first live item with
	 * a generic error. keep_live_item() still refuses any that reach it.
	 */
	public function skip_live_items_in_bulk_trash() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only leaves items out; WordPress checks the nonce before it trashes the rest.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

		if ( 'trash' !== $action || empty( $_REQUEST['post'] ) || ! is_array( $_REQUEST['post'] ) ) {
			return;
		}

		$post_ids = array_map( 'absint', wp_unslash( $_REQUEST['post'] ) );
		$live_ids = array_filter( $post_ids, array( $this, 'is_live_item' ) );

		if ( ! $live_ids ) {
			return;
		}

		$_REQUEST['post'] = array_values( array_diff( $post_ids, $live_ids ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$kept_count = count( $live_ids );

		add_filter(
			'wp_redirect',
			function ( $location ) use ( $kept_count ) {
				return add_query_arg( self::KEPT_LIVE_ARG, $kept_count, $location );
			}
		);
	}

	/**
	 * Says how many live items bulk Trash left in place, and how to trash them.
	 */
	public function print_kept_live_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a count; nothing changes.
		$kept_count = isset( $_GET[ self::KEPT_LIVE_ARG ] ) ? absint( $_GET[ self::KEPT_LIVE_ARG ] ) : 0;

		if ( ! $kept_count || ! $this->is_list_screen() ) {
			return;
		}

		printf(
			'<div class="notice notice-warning is-dismissible pa-header-footer-kept-live"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: number of items. */
					_n(
						'%s published item was not moved to the Trash. Use the Trash action in its row: it says what shows instead.',
						'%s published items were not moved to the Trash. Use the Trash action in each row: it says what shows instead.',
						$kept_count,
						'premium-addons-for-elementor'
					),
					number_format_i18n( $kept_count )
				)
			)
		);
	}

	/**
	 * Whether the post is a published header or footer.
	 *
	 * @param int $post_id Post.
	 * @return bool
	 */
	private function is_live_item( $post_id ) {
		return Post_Type::POST_TYPE === get_post_type( $post_id ) && 'publish' === get_post_status( $post_id );
	}

	/**
	 * Keeps the notice's argument out of the address bar, so a reload doesn't repeat it.
	 *
	 * @param string[] $args Arguments WordPress removes from the address.
	 * @return string[]
	 */
	public function clean_notice_args( $args ) {
		return array_merge( $args, array( self::KEPT_LIVE_ARG ) );
	}

	/**
	 * Duplicate is not part of the list yet.
	 *
	 * @param array    $actions Row actions.
	 * @param \WP_Post $post    Item.
	 * @return array
	 */
	public function remove_duplicate( $actions, $post ) {
		if ( Post_Type::POST_TYPE === $post->post_type ) {
			unset( $actions[ Duplicator::DUPLICATE_ACTION ] );
		}

		return $actions;
	}

	/**
	 * Refuses a forged Duplicate request.
	 */
	public function refuse_duplicate() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only refuses; the Duplicator checks the nonce of requests it accepts.
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;

		if ( Post_Type::get_instance()->is_header_footer( $post_id ) ) {
			$this->refuse();
		}
	}

	/**
	 * The tab in the request, or Headers.
	 *
	 * @return string Document type.
	 */
	private function get_current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- selects a view only.
		$tab = isset( $_GET[ self::TAB_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::TAB_ARG ] ) ) : '';

		return isset( Document_Base::CLASSES[ $tab ] ) ? $tab : Header::TYPE;
	}

	/**
	 * Whether this request shows the headers and footers list.
	 *
	 * @return bool
	 */
	public function is_list_screen() {
		global $pagenow, $typenow;

		return is_admin() && 'edit.php' === $pagenow && Post_Type::POST_TYPE === $typenow;
	}

	/**
	 * Whether this is the main query of the headers and footers list.
	 *
	 * @param \WP_Query $query Query.
	 * @return bool
	 */
	private function is_list_query( $query ) {
		return $this->is_list_screen() && $query->is_main_query() && Post_Type::POST_TYPE === $query->get( 'post_type' );
	}

	/**
	 * Stops a refused request.
	 */
	private function refuse() {
		wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'premium-addons-for-elementor' ), 403 );
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return List_Screen
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
