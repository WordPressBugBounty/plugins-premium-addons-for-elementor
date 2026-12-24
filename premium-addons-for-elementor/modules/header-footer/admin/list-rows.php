<?php
/**
 * Header & Footer Builder: List rows.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Admin;

use Elementor\Plugin;
use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Modules\Header_Footer\Compatibility\Advisories;
use PremiumAddons\Modules\Header_Footer\Compatibility\Other_Builders;
use PremiumAddons\Modules\Header_Footer\Compatibility\Theme_State;
use PremiumAddons\Modules\Header_Footer\Frontend\Preview;
use PremiumAddons\Modules\Header_Footer\Items\Item_Status;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;
use PremiumAddons\Modules\Header_Footer\Module;
use PremiumAddons\Modules\Header_Footer\Editor\Publish_Dialog;
use PremiumAddons\Modules\Header_Footer\Editor\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * What the list shows: the theme line, the advisories, the columns and the row actions.
 * Row_Actions answers the actions.
 *
 * @since 4.11.132
 */
class List_Rows {

	const STATUS_COLUMN = 'pa_status';

	const SHOWS_ON_COLUMN = 'pa_shows_on';

	const SCRIPT = 'pa-header-footer-list';

	const ROW_ACTION_CLASS = 'pa-header-footer-row-action';

	const POLYLANG_LANGUAGES_PAGE = 'admin.php?page=mlang';

	const CHECK_PASSED = 'success';

	const CHECK_WARNING = 'warning';

	const CHECK_ERROR = 'error';

	/**
	 * Class object
	 *
	 * @var List_Rows|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'manage_' . Post_Type::POST_TYPE . '_posts_columns', array( $this, 'get_columns' ) );
		add_action( 'manage_' . Post_Type::POST_TYPE . '_posts_custom_column', array( $this, 'print_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'get_row_actions' ), 20, 2 );
		add_filter( 'get_edit_post_link', array( $this, 'link_title_to_editor' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Name, Status and Display Conditions after the checkbox, then WordPress's Author and Date and any
	 * column another plugin adds, such as Polylang's or WPML's languages.
	 *
	 * @param string[] $columns WordPress's columns.
	 * @return string[]
	 */
	public function get_columns( $columns ) {
		$ours = array(
			'title'               => __( 'Title', 'premium-addons-for-elementor' ),
			self::STATUS_COLUMN   => __( 'Status', 'premium-addons-for-elementor' ),
			self::SHOWS_ON_COLUMN => __( 'Display Conditions', 'premium-addons-for-elementor' ),
		);

		return array_intersect_key( $columns, array( 'cb' => true ) ) + $ours + array_diff_key( $columns, $ours );
	}

	/**
	 * On the list, an item's title opens the Elementor editor, as Edit with Elementor does.
	 *
	 * @param string $link    Edit link.
	 * @param int    $post_id Post.
	 * @param string $context 'display' when the link is printed in markup, as WordPress escapes its own.
	 * @return string
	 */
	public function link_title_to_editor( $link, $post_id, $context = 'display' ) {
		if ( ! List_Screen::get_instance()->is_list_screen() || Post_Type::POST_TYPE !== get_post_type( $post_id ) ) {
			return $link;
		}

		$document = Plugin::$instance->documents->get( $post_id );

		if ( ! $document || ! $document->is_editable_by_current_user() ) {
			return $link;
		}

		return 'display' === $context ? esc_url( $document->get_edit_url() ) : $document->get_edit_url();
	}

	/**
	 * Prints an item's status or its "Shows on" summary.
	 *
	 * @param string $column  Column.
	 * @param int    $item_id Item.
	 */
	public function print_column( $column, $item_id ) {
		if ( self::STATUS_COLUMN === $column ) {
			$status = Item_Status::get( get_post( $item_id ) );

			printf( '<strong class="pa-header-footer-status pa-header-footer-status-%s">%s</strong>', esc_attr( $status['state'] ), esc_html( $status['label'] ) );

			if ( $status['reason'] ) {
				printf( '<p class="description">%s</p>', esc_html( $status['reason'] ) );
			}
		}

		$original_id = self::SHOWS_ON_COLUMN === $column ? Translation::original_id( $item_id ) : 0;

		if ( $original_id && (int) $item_id !== $original_id ) {
			$this->print_original( $original_id );
		} elseif ( self::SHOWS_ON_COLUMN === $column ) {
			$rules = Rules::get( $item_id );

			echo esc_html( Item_Status::shows_on( $rules ) );

			if ( Item_Status::names_deleted_place( $rules ) ) {
				printf( '<p class="pa-header-footer-warning">%s</p>', esc_html__( 'A place in a rule was deleted. It is ignored.', 'premium-addons-for-elementor' ) );
			}
		}
	}

	/**
	 * A translation shows where its original does, so its "Shows on" names the original and links to its editor.
	 *
	 * @param int $original_id The item whose rules place the translation.
	 */
	private function print_original( $original_id ) {
		$document = Plugin::$instance->documents->get( $original_id );
		$title    = esc_html( get_the_title( $original_id ) );

		printf(
			/* translators: %s: title of the item this one is a translation of. */
			esc_html__( 'Same as "%s"', 'premium-addons-for-elementor' ),
			$document ? sprintf( '<a href="%s">%s</a>', esc_url( $document->get_edit_url() ), $title ) : $title // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		);
	}

	/**
	 * Edit with Elementor, Rename, Edit Conditions, Preview, Duplicate, Switch to draft, the Translate
	 * actions and Trash. The Trash view keeps WordPress's own actions.
	 *
	 * @param string[] $actions WordPress's row actions.
	 * @param \WP_Post $item    Item.
	 * @return string[]
	 */
	public function get_row_actions( $actions, $item ) {
		if ( Post_Type::POST_TYPE !== $item->post_type || 'trash' === $item->post_status || ! Admin_Helper::check_user_can( Module::CAPABILITY ) ) {
			return $actions;
		}

		$document = Plugin::$instance->documents->get( $item->ID );
		$is_live  = 'publish' === $item->post_status;
		$rules    = Rules::get( $item->ID );

		$row_actions = array(
			'edit_with_elementor' => $document ? sprintf( '<a href="%s">%s</a>', esc_url( $document->get_edit_url() ), esc_html__( 'Edit with Elementor', 'premium-addons-for-elementor' ) ) : '',
			'pa_rename'           => $this->get_button( 'rename', $item, __( 'Rename', 'premium-addons-for-elementor' ) ),
			'pa_where_it_shows'   => $this->get_button(
				'rules',
				$item,
				__( 'Edit Conditions', 'premium-addons-for-elementor' ),
				array(
					'rows'   => wp_json_encode( Rules::rules_to_rows( $rules ) ),
					'titles' => wp_json_encode( (object) Rules::get_chosen_titles( $rules ) ),
					'live'   => in_array( $item->post_status, Row_Actions::LIVE_STATUSES, true ) ? '1' : '',
				)
			),
			'pa_preview'          => sprintf( '<a href="%s">%s</a>', esc_url( Preview::get_url( $item->ID ) ), esc_html__( 'Preview', 'premium-addons-for-elementor' ) ),
			'pa_duplicate'        => $this->get_button( 'duplicate', $item, __( 'Duplicate', 'premium-addons-for-elementor' ) ),
			'pa_to_draft'         => $is_live ? $this->get_button( 'to-draft', $item, __( 'Switch to draft', 'premium-addons-for-elementor' ) ) : '',
		);

		// A translation's places are its original's, and a new version is made with "Translate to", not by copying one.
		if ( Translation::is_translation( $item->ID ) ) {
			unset( $row_actions['pa_where_it_shows'], $row_actions['pa_duplicate'] );
		}

		foreach ( New_Translation::get_missing_languages( $item->ID ) as $language => $name ) {
			$row_actions[ 'pa_translate_' . $language ] = $this->get_translate_button( $item, $language, $name );
		}

		$row_actions['trash'] = $is_live ? $this->get_button( 'trash', $item, __( 'Trash', 'premium-addons-for-elementor' ) ) : ( isset( $actions['trash'] ) ? $actions['trash'] : '' );

		return array_filter( $row_actions );
	}

	/**
	 * The action that creates an item's version in a language and opens it.
	 *
	 * @param \WP_Post $item     Item.
	 * @param string   $language Language code.
	 * @param string   $name     Language name.
	 * @return string
	 */
	public function get_translate_button( $item, $language, $name ) {
		/* translators: %s: language name. */
		return $this->get_button( 'translate', $item, sprintf( __( 'Translate to %s', 'premium-addons-for-elementor' ), $name ), array( 'language' => $language ) );
	}

	/**
	 * A row action the list's script answers.
	 *
	 * @param string   $action Action name.
	 * @param \WP_Post $item   Item.
	 * @param string   $label  Label.
	 * @param string[] $data   Extra data attributes.
	 * @return string
	 */
	private function get_button( $action, $item, $label, $data = array() ) {
		$data += array(
			'action' => $action,
			'item'   => (string) $item->ID,
			'title'  => $item->post_title,
			'part'   => Item_Status::get_part( $item->ID ),
		);

		$attributes = '';

		foreach ( $data as $name => $value ) {
			$attributes .= sprintf( ' data-%s="%s"', esc_attr( $name ), esc_attr( $value ) );
		}

		// $attributes is escaped above.
		return sprintf( '<button type="button" class="button-link %s"%s>%s</button>', esc_attr( self::ROW_ACTION_CLASS ), $attributes, esc_html( $label ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The builder's own notices in one Site Checks section above both tabs: the theme line, and the
	 * Elementor Pro advisory stays while the tab has a published item. It opens by itself when the theme can't
	 * show a part, because then nothing the user builds shows.
	 *
	 * @param string $type          Document type of the current tab.
	 * @param bool   $has_published Whether the tab has a published item.
	 */
	public function print_notices( $type, $has_published ) {
		$checks = $this->get_site_checks( $type, $has_published );
		$levels = wp_list_pluck( $checks, 'level' );
		$issues = count( $checks ) - count( array_keys( $levels, self::CHECK_PASSED, true ) );
		$level  = in_array( self::CHECK_ERROR, $levels, true ) ? self::CHECK_ERROR : ( $issues ? self::CHECK_WARNING : self::CHECK_PASSED );

		$summary = $issues ? sprintf(
			/* translators: %s: number of checks. */
			_n( 'Site Checks: %s item needs your attention', 'Site Checks: %s items need your attention', $issues, 'premium-addons-for-elementor' ),
			number_format_i18n( $issues )
		) : __( 'Site Checks: everything works', 'premium-addons-for-elementor' );

		printf(
			'<div class="notice inline notice-%s pa-header-footer-site-checks"><details%s><summary>%s</summary><ul>',
			esc_attr( $level ),
			self::CHECK_ERROR === $level ? ' open' : '',
			esc_html( $summary )
		);

		foreach ( $checks as $check ) {
			// The check's line is escaped where it is built.
			printf( '<li class="%s pa-header-footer-check-%s">%s</li>', esc_attr( $check['class'] ), esc_attr( $check['level'] ), $check['line'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		echo '</ul></details></div>';
	}

	/**
	 * The builder's checks for the tab, each with its level, class and escaped line.
	 *
	 * @param string $type          Document type of the current tab.
	 * @param bool   $has_published Whether the tab has a published item.
	 * @return array[]
	 */
	private function get_site_checks( $type, $has_published ) {
		$part   = Theme_State::get_part( $type );
		$checks = array( $this->get_theme_check() );

		$pro_message = $has_published ? Advisories::pro_message( $part ) : '';

		if ( $pro_message ) {
			$checks[] = $this->check( self::CHECK_WARNING, 'pa-header-footer-advisory', esc_html( $pro_message ) );
		}

		$other_message = Other_Builders::get_list_message( $type );

		if ( $other_message ) {
			$checks[] = $this->check( self::CHECK_WARNING, 'pa-header-footer-advisory', esc_html( $other_message ) );
		}

		if ( Translation::has_item_without_language() ) {
			$checks[] = $this->check(
				self::CHECK_WARNING,
				'pa-header-footer-no-language',
				sprintf(
					'%s <a href="%s">%s</a>',
					esc_html__( 'Some headers or footers have no language, so they can\'t be translated until they have one. Polylang offers to set all content without a language to the default language.', 'premium-addons-for-elementor' ),
					esc_url( admin_url( self::POLYLANG_LANGUAGES_PAGE ) ),
					esc_html__( 'Open Polylang\'s Languages screen', 'premium-addons-for-elementor' )
				)
			);
		}

		return $checks;
	}

	/**
	 * Whether the theme shows the builder's headers and footers.
	 *
	 * @return array
	 */
	private function get_theme_check() {
		$state = Theme_State::get();

		if ( Theme_State::WORKS === $state ) {
			return $this->check(
				self::CHECK_PASSED,
				'pa-header-footer-theme',
				sprintf(
					'<strong>%s</strong> %s',
					/* translators: %s: theme name. */
					esc_html( sprintf( __( '%s works with the Theme Builder.', 'premium-addons-for-elementor' ), wp_get_theme()->get( 'Name' ) ) ),
					esc_html__( 'Your published headers and footers replace the theme\'s.', 'premium-addons-for-elementor' )
				)
			);
		}

		if ( Theme_State::CANT_SHOW === $state ) {
			return $this->check(
				self::CHECK_ERROR,
				'pa-header-footer-theme',
				sprintf(
					'<strong>%s</strong> %s',
					esc_html__( 'Your theme can\'t show a custom header or footer.', 'premium-addons-for-elementor' ),
					esc_html__( 'Visitors keep the theme\'s header and footer.', 'premium-addons-for-elementor' )
				)
			);
		}

		return $this->check( self::CHECK_WARNING, 'pa-header-footer-theme', esc_html( $this->get_mixed_theme_line( $state ) ) );
	}

	/**
	 * One site check.
	 *
	 * @param string $level      A CHECK_ constant, also WordPress's notice level.
	 * @param string $class_name Class of the check's line.
	 * @param string $line       Escaped line.
	 * @return string[]
	 */
	private function check( $level, $class_name, $line ) {
		return array(
			'level' => $level,
			'class' => $class_name,
			'line'  => $line,
		);
	}

	/**
	 * The theme line when only one part can show: "Headers: works · Footers: can't show".
	 *
	 * @param string[] $states Each part's state.
	 * @return string
	 */
	private function get_mixed_theme_line( $states ) {
		$works     = __( 'works', 'premium-addons-for-elementor' );
		$cant_show = __( 'can\'t show', 'premium-addons-for-elementor' );

		return sprintf(
			/* translators: 1: works or can't show, for headers. 2: the same, for footers. */
			__( 'Headers: %1$s · Footers: %2$s', 'premium-addons-for-elementor' ),
			Theme_State::WORKS === $states[ Theme_State::HEADER ] ? $works : $cant_show,
			Theme_State::WORKS === $states[ Theme_State::FOOTER ] ? $works : $cant_show
		);
	}

	/**
	 * Loads the row actions' script and style on this list only.
	 */
	public function enqueue() {
		if ( ! List_Screen::get_instance()->is_list_screen() || ! Admin_Helper::check_user_can( Module::CAPABILITY ) ) {
			return;
		}

		wp_enqueue_style( self::SCRIPT, PREMIUM_ADDONS_URL . 'admin/assets/css/header-footer-list.css', array(), PREMIUM_ADDONS_VERSION );
		wp_enqueue_script( self::SCRIPT, PREMIUM_ADDONS_URL . 'admin/assets/js/header-footer-list.js', array( Publish_Dialog::register_rules_script(), 'wp-a11y' ), PREMIUM_ADDONS_VERSION, true );
		wp_add_inline_script( self::SCRIPT, 'var PremiumHeaderFooterList = ' . wp_json_encode( self::get_config() ) . ';', 'before' );
	}

	/**
	 * What the list's script needs.
	 *
	 * @return array
	 */
	public static function get_config() {
		$places = Rules::get_place_options();

		return array(
			'ajaxurl'          => admin_url( 'admin-ajax.php' ),
			'nonce'            => wp_create_nonce( Module::NONCE ),
			'actions'          => array(
				'replacement' => Row_Actions::REPLACEMENT_ACTION,
				'toDraft'     => Row_Actions::TO_DRAFT_ACTION,
				'trash'       => Row_Actions::TRASH_ACTION,
				'duplicate'   => Row_Actions::DUPLICATE_ACTION,
				'translate'   => New_Translation::ACTION,
				'saveRules'   => Row_Actions::SAVE_RULES_ACTION,
				'rename'      => Row_Actions::RENAME_ACTION,
				'search'      => Search::ACTION,
			),
			'lists'            => Rules::LISTS,
			'entireSite'       => Rules::ENTIRE_SITE,
			'separator'        => Rules::PLACE_SEPARATOR,
			'places'           => $places,
			'searchablePlaces' => Search::get_searchable_places( array_keys( $places ) ),
			'needsChoice'      => Rules::IN_TERM,
			'tabArg'           => List_Screen::TAB_ARG,
			'strings'          => array(
				Theme_State::HEADER => Publish_Dialog::get_strings( Theme_State::HEADER ),
				Theme_State::FOOTER => Publish_Dialog::get_strings( Theme_State::FOOTER ),
				'list'              => array(
					/* translators: %s: item title. */
					'toDraftTitle' => __( 'Switch "%s" to draft?', 'premium-addons-for-elementor' ),
					/* translators: %s: item title. */
					'trashTitle'   => __( 'Move "%s" to Trash?', 'premium-addons-for-elementor' ),
					'toDraft'      => __( 'Switch to draft', 'premium-addons-for-elementor' ),
					'trash'        => __( 'Move to Trash', 'premium-addons-for-elementor' ),
					'cancel'       => __( 'Cancel', 'premium-addons-for-elementor' ),
					'save'         => __( 'Save', 'premium-addons-for-elementor' ),
					'close'        => __( 'Close', 'premium-addons-for-elementor' ),
					'rulesTitle'   => __( 'Display Conditions', 'premium-addons-for-elementor' ),
					'rulesSaved'   => __( 'Display conditions saved.', 'premium-addons-for-elementor' ),
					'renameTitle'  => __( 'Rename', 'premium-addons-for-elementor' ),
					'name'         => __( 'Title', 'premium-addons-for-elementor' ),
					'renamed'      => __( 'Title saved.', 'premium-addons-for-elementor' ),
					'copyCreated'  => __( 'Draft copy created.', 'premium-addons-for-elementor' ),
					/* translators: %s: title of a chosen page or term. */
					'removeChosen' => __( 'Remove %s', 'premium-addons-for-elementor' ),
					'noResults'    => __( 'No results.', 'premium-addons-for-elementor' ),
					'searchFailed' => __( 'The search could not run. Please try again.', 'premium-addons-for-elementor' ),
					'failed'       => Row_Actions::failed()->get_error_message(),
				),
			),
		);
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return List_Rows
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
