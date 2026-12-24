<?php
/**
 * Header & Footer Builder: Admin bar.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Frontend;

use Elementor\Modules\PageTemplates\Module as Page_Templates;
use Elementor\Plugin;
use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Modules\Header_Footer\Compatibility\Elementor_Pro;
use PremiumAddons\Modules\Header_Footer\Compatibility\Theme_State;
use PremiumAddons\Modules\Header_Footer\Items\Item_Index;
use PremiumAddons\Modules\Header_Footer\Items\Item_Status;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Items\Resolver;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
use PremiumAddons\Modules\Header_Footer\Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Tells the people who manage the builder, on the page they are viewing, which header and which footer
 * show and the rule that placed each, or why none of ours shows. Editing stays in Elementor's own menu.
 *
 * @since 4.11.132
 */
class Admin_Bar {

	const NODE = 'pa-header-footer';

	// After the plugin's own "Clear PA Assets" node (500), so the two sit together.
	const PRIORITY = 501;

	// Elementor loads the page in its editor's preview iframe with this argument.
	const EDITOR_PREVIEW_ARG = 'elementor-preview';

	const NONE_PUBLISHED = 'none_published';

	const CANVAS = 'canvas';

	const THEME_CANT_SHOW = 'theme_cant_show';

	const PRO_SHOWS = 'pro_shows';

	/**
	 * Class object
	 *
	 * @var Admin_Bar|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_bar_menu', array( $this, 'add_node' ), self::PRIORITY );
	}

	/**
	 * Adds the node with one line for the header and one for the footer.
	 *
	 * @param \WP_Admin_Bar $admin_bar Admin bar.
	 */
	public function add_node( $admin_bar ) {
		// A site with nothing published, drafts included, has no header or footer of ours to explain.
		if ( ! self::can_answer() || ! Item_Index::has_items() ) {
			return;
		}

		$admin_bar->add_node(
			array(
				'id'    => self::NODE,
				'title' => esc_html__( 'Header & Footer', 'premium-addons-for-elementor' ),
			)
		);

		foreach ( array( Theme_State::HEADER, Theme_State::FOOTER ) as $part ) {
			$admin_bar->add_node(
				array(
					'id'     => self::NODE . '-' . $part,
					'parent' => self::NODE,
					'title'  => esc_html( self::get_line( $part ) ),
				)
			);
		}
	}

	/**
	 * Whether this is a visitor page whose header and footer the user may be told about. A preview shows a draft
	 * in place of the page's live item, and an item viewed on its own shows no header or footer of ours, so
	 * neither has an answer that holds for visitors. Without a recorded template, Elementor Pro can't be asked.
	 *
	 * @return bool
	 */
	private static function can_answer() {
		return ! is_admin()
			&& Admin_Helper::check_user_can( Module::CAPABILITY )
			&& '' !== Elementor_Pro::get_recorded_template()
			&& ! isset( $_GET[ self::EDITOR_PREVIEW_ARG ] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only whether the page is the editor's preview iframe.
			&& ! Preview::get_item_id()
			&& ! is_singular( Post_Type::POST_TYPE );
	}

	/**
	 * One part's line: the item that shows and the rule that placed it, or why none of ours shows.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return string
	 */
	private static function get_line( $part ) {
		$output = Output::get_instance();
		$items  = Item_Index::get_items( Theme_State::TYPES[ $part ] );
		// With nothing published the page is not described, as in Output.
		$places = $items ? $output->get_page_places() : array();
		$winner = Resolver::winner( $items, $places );

		if ( ! $winner ) {
			return self::get_reason( self::NONE_PUBLISHED, $part );
		}

		// Asked before the item: a classic theme's Canvas page chooses an item it never prints.
		if ( self::is_canvas() ) {
			return self::get_reason( self::CANVAS, $part );
		}

		$item_id = $output->get_item( $part );

		if ( null !== $item_id ) {
			return self::get_item_line( $part, $item_id, self::get_placing_rule_label( $items[ $winner ], $places ) );
		}

		if ( ! Theme_State::can_show( $part ) ) {
			return self::get_reason( self::THEME_CANT_SHOW, $part );
		}

		// When Elementor Pro shows none either, the index is stale: its winner is no longer a published item.
		return self::get_reason( Elementor_Pro::shows_own( $part ) ? self::PRO_SHOWS : self::NONE_PUBLISHED, $part );
	}

	/**
	 * Whether the page uses Elementor's Canvas template, which has no header or footer area.
	 *
	 * @return bool
	 */
	private static function is_canvas() {
		$page_templates = Plugin::$instance->modules_manager->get_modules( 'page-templates' );

		return $page_templates
			&& wp_normalize_path( $page_templates->get_template_path( Page_Templates::TEMPLATE_CANVAS ) ) === wp_normalize_path( Elementor_Pro::get_recorded_template() );
	}

	/**
	 * The line of an item that shows. The title is the shown item's, which is the translation in its language.
	 *
	 * @param string $part       Theme_State::HEADER or Theme_State::FOOTER.
	 * @param int    $item_id    Item that shows.
	 * @param string $rule_label The rule that placed it.
	 * @return string
	 */
	private static function get_item_line( $part, $item_id, $rule_label ) {
		$title = (string) get_post_field( 'post_title', $item_id, 'raw' );
		$title = '' !== $title ? $title : '#' . $item_id;

		return Theme_State::FOOTER === $part
			/* translators: 1: footer title, 2: the place rule that shows it on this page. */
			? sprintf( __( 'Footer: "%1$s" — %2$s', 'premium-addons-for-elementor' ), $title, $rule_label )
			/* translators: 1: header title, 2: the place rule that shows it on this page. */
			: sprintf( __( 'Header: "%1$s" — %2$s', 'premium-addons-for-elementor' ), $title, $rule_label );
	}

	/**
	 * The Show On row that matches the page most specifically, named as the list's "Shows on" column names it.
	 *
	 * @param array $rules  Rules of the winning item.
	 * @param array $places Places the page is.
	 * @return string
	 */
	private static function get_placing_rule_label( $rules, $places ) {
		$placing_row = null;
		$best        = null;

		foreach ( $rules['show'] as $row ) {
			$level = Resolver::level( self::show_only( $row ), $places );

			if ( null !== $level && ( null === $best || $level < $best ) ) {
				$placing_row = $row;
				$best        = $level;
			}
		}

		return null === $placing_row ? '' : Item_Status::shows_on( self::show_only( self::keep_ids_of_page( $placing_row, $places ) ) );
	}

	/**
	 * Rules that show on one row.
	 *
	 * @param array $row Rule row.
	 * @return array
	 */
	private static function show_only( $row ) {
		return array(
			'show'   => array( $row ),
			'except' => array(),
		);
	}

	/**
	 * A row that chooses several pages or terms, cut down to the ones this page is, so the line names only them.
	 *
	 * @param array $row    Rule row.
	 * @param array $places Places the page is.
	 * @return array
	 */
	private static function keep_ids_of_page( $row, $places ) {
		if ( empty( $row['ids'] ) ) {
			return $row;
		}

		$page_ids = array();

		foreach ( $places as $place ) {
			if ( isset( $place['id'] ) && Rules::is_same_place( $row, $place ) ) {
				$page_ids[] = (int) $place['id'];
			}
		}

		$row['ids'] = array_values( array_intersect( $row['ids'], $page_ids ) );

		return $row;
	}

	/**
	 * Why a part shows nothing of ours, in a few words.
	 *
	 * @param string $reason self::NONE_PUBLISHED, self::CANVAS, self::THEME_CANT_SHOW or self::PRO_SHOWS.
	 * @param string $part   Theme_State::HEADER or Theme_State::FOOTER.
	 * @return string
	 */
	private static function get_reason( $reason, $part ) {
		$reasons = Theme_State::FOOTER === $part
			? array(
				self::NONE_PUBLISHED  => __( 'Footer: none is published for this page', 'premium-addons-for-elementor' ),
				self::CANVAS          => __( 'Footer: not shown, this page uses the Elementor Canvas template', 'premium-addons-for-elementor' ),
				self::THEME_CANT_SHOW => __( 'Footer: this theme can\'t show a custom footer', 'premium-addons-for-elementor' ),
				self::PRO_SHOWS       => __( 'Footer: Elementor Pro shows its own', 'premium-addons-for-elementor' ),
			)
			: array(
				self::NONE_PUBLISHED  => __( 'Header: none is published for this page', 'premium-addons-for-elementor' ),
				self::CANVAS          => __( 'Header: not shown, this page uses the Elementor Canvas template', 'premium-addons-for-elementor' ),
				self::THEME_CANT_SHOW => __( 'Header: this theme can\'t show a custom header', 'premium-addons-for-elementor' ),
				self::PRO_SHOWS       => __( 'Header: Elementor Pro shows its own', 'premium-addons-for-elementor' ),
			);

		return $reasons[ $reason ];
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Admin_Bar
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
