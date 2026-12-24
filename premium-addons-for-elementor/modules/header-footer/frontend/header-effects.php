<?php
/**
 * Header & Footer Builder: Header Effects.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Frontend;

use Elementor\Controls_Manager;
use Elementor\Core\Settings\Page\Manager as Page_Settings;
use Elementor\Plugin;
use PremiumAddons\Includes\Helper_Functions;
use PremiumAddons\Modules\Header_Footer\Compatibility\Theme_State;
use PremiumAddons\Modules\Header_Footer\Documents;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * A header's Sticky, Transparent and Shrinking switches, and what they print on the site. A header with every
 * switch off prints and loads nothing here.
 *
 * @since 4.11.132
 */
class Header_Effects {

	const SECTION = 'pa_header_effects_section';

	const STICKY_CONTROL = 'pa_header_sticky';

	const STICKY_DEVICES_CONTROL = 'pa_header_sticky_devices';

	const TRANSPARENT_CONTROL = 'pa_header_transparent';

	const SHRINKING_CONTROL = 'pa_header_shrinking';

	const SWITCHED_ON = 'yes';

	const DESKTOP = 'desktop';

	const TABLET = 'tablet';

	const MOBILE = 'mobile';

	const DEFAULT_STICKY_DEVICES = array( self::DESKTOP, self::TABLET );

	const HANDLE = 'pa-header-footer-effects';

	const WRAPPER_CLASS = 'pa-hf-header';

	// WCAG 1.4.10 Reflow advises against sticky content on short screens, such as a phone held sideways, which
	// is as wide as a tablet. Choosing Mobile is the user's say that it sticks there too.
	const MIN_STICKY_VIEWPORT_HEIGHT = 480;

	// The share of its height a logo keeps once a shrinking header has scrolled.
	const SHRUNK_LOGO_SCALE = '.7';

	// Below this width the WordPress admin bar scrolls away with the page.
	const ADMIN_BAR_SCROLLS_AWAY_MAX_WIDTH = 600;

	// Elementor's own transitions of a container, which a transition of its padding would otherwise replace.
	const CONTAINER_TRANSITIONS = 'background var(--background-transition,.3s),border var(--border-transition,.3s),box-shadow var(--border-transition,.3s),transform var(--e-con-transform-transition-duration,.4s)';

	/**
	 * Class instance.
	 *
	 * @var Header_Effects|null
	 */
	private static $instance = null;

	/**
	 * Classes of the wrapper of the header this page shows. None when every switch is off.
	 *
	 * @var string[]
	 */
	private $wrapper_classes = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'elementor/documents/register', array( $this, 'listen_for_header_settings' ) );
	}

	/**
	 * Waits for the header's settings once Elementor registers documents: naming the header document type loads
	 * Elementor's document classes, which do not exist before then.
	 */
	public function listen_for_header_settings() {
		add_action( 'elementor/element/' . Documents\Header::TYPE . '/pa_rules_section/after_section_end', array( $this, 'register_controls' ) );
	}

	/**
	 * Adds the switches to a header's settings, after "Where it shows".
	 *
	 * @param \Elementor\Core\Base\Document $document Header document.
	 */
	public function register_controls( $document ) {
		$document->start_controls_section(
			self::SECTION,
			array(
				'label' => __( 'Header behavior', 'premium-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_SETTINGS,
			)
		);

		$document->add_control(
			'pa_header_effects_note',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => '<p class="elementor-control-field-description">' . esc_html__( 'These show in Preview and on the site, not in the editor canvas.', 'premium-addons-for-elementor' ) . '</p>',
			)
		);

		$document->add_control(
			self::STICKY_CONTROL,
			array(
				'label'        => __( 'Sticky', 'premium-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => self::SWITCHED_ON,
				'default'      => '',
			)
		);

		$document->add_control(
			self::STICKY_DEVICES_CONTROL,
			array(
				'label'       => __( 'Sticky on', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => array(
					self::DESKTOP => __( 'Desktop', 'premium-addons-for-elementor' ),
					self::TABLET  => __( 'Tablet', 'premium-addons-for-elementor' ),
					self::MOBILE  => __( 'Mobile', 'premium-addons-for-elementor' ),
				),
				'default'     => self::DEFAULT_STICKY_DEVICES,
				'condition'   => array( self::STICKY_CONTROL => self::SWITCHED_ON ),
			)
		);

		$document->add_control(
			self::TRANSPARENT_CONTROL,
			array(
				'label'        => __( 'Transparent', 'premium-addons-for-elementor' ),
				'description'  => __( 'Keep the text and logo readable over the content behind. After scrolling, a sticky header uses its container\'s own background color, so give the container one.', 'premium-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => self::SWITCHED_ON,
				'default'      => '',
			)
		);

		$document->add_control(
			self::SHRINKING_CONTROL,
			array(
				'label'        => __( 'Shrinking', 'premium-addons-for-elementor' ),
				'description'  => __( 'The logo shrinks too when it is a Site Logo widget or the logo of a ready layout.', 'premium-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => self::SWITCHED_ON,
				'default'      => '',
				'condition'    => array( self::STICKY_CONTROL => self::SWITCHED_ON ),
			)
		);

		$document->end_controls_section();
	}

	/**
	 * Reads the switches of the post a part is printed from and loads what they need. A translation and a
	 * previewed draft are posts of their own, so each shows its own switches.
	 *
	 * @param string $part    Theme_State::HEADER or Theme_State::FOOTER.
	 * @param int    $post_id Post whose content is printed.
	 */
	public function prepare( $part, $post_id ) {
		// In the editor, a sticky or transparent header would lie over the page being edited.
		if ( Theme_State::HEADER !== $part || Plugin::$instance->preview->is_preview_mode() ) {
			return;
		}

		$effects               = self::get_effects( $post_id );
		$this->wrapper_classes = self::get_wrapper_classes( $effects );

		if ( ! $this->wrapper_classes ) {
			return;
		}

		wp_register_style( self::HANDLE, false, array(), PREMIUM_ADDONS_VERSION );
		wp_add_inline_style( self::HANDLE, self::get_css( $effects ) );
		wp_enqueue_style( self::HANDLE );

		// The script measures the header for the scroll padding and marks it as scrolled; both only matter while it sticks.
		if ( $effects['sticky_devices'] ) {
			wp_enqueue_script( self::HANDLE, PREMIUM_ADDONS_URL . 'assets/frontend/' . Helper_Functions::get_scripts_dir() . '/header-footer-effects' . Helper_Functions::get_assets_suffix() . '.js', array(), PREMIUM_ADDONS_VERSION, true );
		}
	}

	/**
	 * The attributes of a part's wrapper element, with a leading space, or nothing when the part has no effect.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return string
	 */
	public function get_wrapper_attributes( $part ) {
		if ( Theme_State::HEADER !== $part || ! $this->wrapper_classes ) {
			return '';
		}

		return sprintf( ' class="%s"', esc_attr( implode( ' ', $this->wrapper_classes ) ) );
	}

	/**
	 * The effects a post's switches ask for. The stored settings are read as they are: building the document's
	 * controls on every page view would cost queries, and a setting left at its default is not stored.
	 *
	 * @param int $post_id Header, its translation or a draft of one.
	 * @return array sticky_devices: devices it sticks on, none when Sticky is off; transparent and shrinking: bool.
	 */
	private static function get_effects( $post_id ) {
		$settings = get_post_meta( $post_id, Page_Settings::META_KEY, true );
		$settings = is_array( $settings ) ? $settings : array();
		$is_on    = function ( $control ) use ( $settings ) {
			return isset( $settings[ $control ] ) && self::SWITCHED_ON === $settings[ $control ];
		};

		$sticky_devices = array();

		if ( $is_on( self::STICKY_CONTROL ) ) {
			$chosen         = isset( $settings[ self::STICKY_DEVICES_CONTROL ] ) ? (array) $settings[ self::STICKY_DEVICES_CONTROL ] : self::DEFAULT_STICKY_DEVICES;
			$sticky_devices = array_values( array_intersect( array( self::DESKTOP, self::TABLET, self::MOBILE ), $chosen ) );
		}

		return array(
			'sticky_devices' => $sticky_devices,
			'transparent'    => $is_on( self::TRANSPARENT_CONTROL ),
			// Shrinking happens after scrolling, which only a sticky header is there to show.
			'shrinking'      => $sticky_devices && $is_on( self::SHRINKING_CONTROL ),
		);
	}

	/**
	 * The wrapper's classes for a set of effects.
	 *
	 * @param array $effects Effects, as get_effects() returns them.
	 * @return string[]
	 */
	private static function get_wrapper_classes( $effects ) {
		$modifiers = array_keys(
			array_filter(
				array(
					'sticky'      => $effects['sticky_devices'],
					'transparent' => $effects['transparent'],
					'shrinking'   => $effects['shrinking'],
				)
			)
		);

		if ( ! $modifiers ) {
			return array();
		}

		$classes = array( self::WRAPPER_CLASS );

		foreach ( $modifiers as $modifier ) {
			$classes[] = self::WRAPPER_CLASS . '--' . $modifier;
		}

		return $classes;
	}

	/**
	 * The CSS of a set of effects. It is printed in the page: the device rules need the site's own breakpoints.
	 *
	 * @param array $effects Effects, as get_effects() returns them.
	 * @return string
	 */
	private static function get_css( $effects ) {
		$css = '';

		// Before the sticky rules, which win over it on the devices the header sticks on.
		if ( $effects['transparent'] ) {
			$css .= self::get_transparent_css();
		}

		if ( $effects['sticky_devices'] ) {
			$css .= self::get_sticky_css( $effects['sticky_devices'], $effects['transparent'] );
		}

		if ( $effects['shrinking'] ) {
			$css .= self::get_shrinking_css();
		}

		if ( $effects['sticky_devices'] && ( $effects['transparent'] || $effects['shrinking'] ) ) {
			$css .= '@media (prefers-reduced-motion:reduce){.pa-hf-header>.elementor>.elementor-element,.pa-hf-header>.elementor>.e-con>.e-con-inner,.pa-hf-logo-image{transition:none!important}}';
		}

		return $css;
	}

	/**
	 * The header lies over the top of the page and its top-level containers show no background, until the script
	 * marks a sticky header as scrolled.
	 *
	 * @return string
	 */
	private static function get_transparent_css() {
		return '.pa-hf-header--transparent{position:absolute;left:0;width:100%;z-index:99}'
			. '.pa-hf-header--transparent:not(.pa-hf-header--scrolled)>.elementor>.elementor-element{background-color:transparent!important;background-image:none!important}';
	}

	/**
	 * The header sticks below the admin bar on the chosen devices, and the page keeps a focused or targeted
	 * element clear of it (WCAG 2.4.11). A transparent one takes no room, so the first section starts under it.
	 *
	 * @param string[] $devices        Devices the header sticks on.
	 * @param bool     $is_transparent Whether the header is transparent too.
	 * @return string
	 */
	private static function get_sticky_css( $devices, $is_transparent ) {
		$rules = '.pa-hf-header--sticky{position:sticky;top:var(--pa-hf-header-top);z-index:99}'
			. ':root{scroll-padding-top:calc(var(--pa-hf-header-height,0px) + var(--pa-hf-header-top))}'
			. ( $is_transparent ? '.pa-hf-header--sticky.pa-hf-header--transparent{height:0}' : '' );

		return ':root{--pa-hf-header-top:var(--wp-admin--admin-bar--height,0px)}'
			. sprintf( '@media (max-width:%dpx){:root{--pa-hf-header-top:0px}}', self::ADMIN_BAR_SCROLLS_AWAY_MAX_WIDTH )
			. sprintf( '@media %s{%s}', self::get_media_query( $devices ), $rules );
	}

	/**
	 * Once scrolled, the top-level containers keep half of their vertical padding and the logo, which the script
	 * marks, keeps part of its measured width and height, so its proportions hold. The logo's sizes win over the
	 * widget's own width and height rules, which are more specific, so a logo with a set size shrinks too. Elementor puts that padding on a full-width container
	 * itself and on the inner element of a boxed one.
	 *
	 * The header keeps its full room in the page through a bottom padding the script measures, so the content
	 * below does not move. Padding, not margin, because a margin would collapse with the next element's. That
	 * empty room lets clicks through.
	 *
	 * @return string
	 */
	private static function get_shrinking_css() {
		return '.pa-hf-header--shrinking:not(.pa-hf-header--transparent){padding-bottom:calc(var(--pa-hf-header-full-height,0px) - var(--pa-hf-header-height,0px));pointer-events:none}'
			. '.pa-hf-header--shrinking>.elementor{pointer-events:auto}'
			. '.pa-hf-header--shrinking>.elementor>.e-con-full{transition:padding .2s,' . self::CONTAINER_TRANSITIONS . '}'
			. '.pa-hf-header--shrinking>.elementor>.e-con>.e-con-inner{transition:padding .2s}'
			. '.pa-hf-header--shrinking .pa-hf-logo-image{width:var(--pa-hf-logo-width)!important;height:var(--pa-hf-logo-height)!important;transition:width .2s,height .2s}'
			. sprintf( '.pa-hf-header--shrinking.pa-hf-header--scrolled .pa-hf-logo-image{width:calc(var(--pa-hf-logo-width) * %1$s)!important;height:calc(var(--pa-hf-logo-height) * %1$s)!important}', self::SHRUNK_LOGO_SCALE )
			. '.pa-hf-header--shrinking.pa-hf-header--scrolled>.elementor>.e-con-full,.pa-hf-header--shrinking.pa-hf-header--scrolled>.elementor>.e-con>.e-con-inner{padding-block-start:calc(var(--padding-top)/2);padding-block-end:calc(var(--padding-bottom)/2)}';
	}

	/**
	 * The media query that matches the chosen devices, from Elementor's mobile and tablet breakpoints.
	 *
	 * @param string[] $devices Devices.
	 * @return string
	 */
	private static function get_media_query( $devices ) {
		$mobile_max = (int) Plugin::$instance->breakpoints->get_breakpoints( self::MOBILE )->get_value();
		$tablet_max = (int) Plugin::$instance->breakpoints->get_breakpoints( self::TABLET )->get_value();
		$tall       = in_array( self::MOBILE, $devices, true ) ? '' : sprintf( ' and (min-height:%dpx)', self::MIN_STICKY_VIEWPORT_HEIGHT );
		$queries    = array(
			self::DESKTOP => sprintf( '(min-width:%dpx)', $tablet_max + 1 ) . $tall,
			self::TABLET  => sprintf( '(min-width:%1$dpx) and (max-width:%2$dpx)', $mobile_max + 1, $tablet_max ) . $tall,
			self::MOBILE  => sprintf( '(max-width:%dpx)', $mobile_max ),
		);

		return implode( ',', array_intersect_key( $queries, array_flip( $devices ) ) );
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Header_Effects
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
