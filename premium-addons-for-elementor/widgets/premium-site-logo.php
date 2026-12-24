<?php
/**
 * Class: Premium_Site_Logo
 * Name: Site Logo
 * Slug: premium-site-logo
 */

namespace PremiumAddons\Widgets;

// Elementor Classes.
use Elementor\Plugin;
use Elementor\Utils;
use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Css_Filter;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Image_Size;
use Elementor\Group_Control_Text_Shadow;
use Elementor\Core\Kits\Documents\Tabs\Global_Colors;

// PremiumAddons Classes.
use PremiumAddons\Includes\Helper_Functions;
use PremiumAddons\Admin\Includes\Admin_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Premium_Site_Logo.
 *
 * Moved from Premium Addons Pro in 4.11.132. The @since tags below 4.11.132 are Pro versions.
 */
class Premium_Site_Logo extends Widget_Base {

	/**
	 * Tagline Conditions: a typed tagline, or the site tagline switch.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @return array
	 */
	private static function get_tagline_conditions() {
		return array(
			'relation' => 'or',
			'terms'    => array(
				array(
					'name'     => 'logo_sub_heading',
					'operator' => '!==',
					'value'    => '',
				),
				array(
					'name'     => 'logo_use_site_tagline',
					'operator' => '===',
					'value'    => 'yes',
				),
			),
		);
	}

	/**
	 * Graphic Conditions: an image, the site logo, an SVG file or SVG code, or a Lottie URL is set.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @return array
	 */
	private static function get_graphic_conditions() {
		return array(
			'relation' => 'or',
			'terms'    => array(
				array(
					'relation' => 'and',
					'terms'    => array(
						array(
							'name'     => 'logo_type',
							'operator' => '===',
							'value'    => 'img',
						),
						array(
							'name'     => 'image[url]',
							'operator' => '!==',
							'value'    => '',
						),
					),
				),
				array(
					'name'     => 'logo_source',
					'operator' => '===',
					'value'    => 'site',
				),
				array(
					'relation' => 'and',
					'terms'    => array(
						array(
							'name'     => 'logo_type',
							'operator' => '===',
							'value'    => 'svg',
						),
						array(
							'relation' => 'or',
							'terms'    => array(
								array(
									'name'     => 'svg[url]',
									'operator' => '!==',
									'value'    => '',
								),
								array(
									'name'     => 'svg_code',
									'operator' => '!==',
									'value'    => '',
								),
							),
						),
					),
				),
				self::get_lottie_with_url_term(),
			),
		);
	}

	/**
	 * Lottie Term: a Lottie animation with a URL (an empty Lottie prints nothing).
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @return array
	 */
	private static function get_lottie_with_url_term() {
		return array(
			'relation' => 'and',
			'terms'    => array(
				array(
					'name'     => 'logo_type',
					'operator' => '===',
					'value'    => 'lottie',
				),
				array(
					'name'     => 'lottie_url',
					'operator' => '!==',
					'value'    => '',
				),
			),
		);
	}

	/**
	 * Check Icon Draw Option.
	 *
	 * @since 2.8.4
	 * @access public
	 */
	public function check_icon_draw() {
		return Admin_Helper::check_svg_draw( 'premium-site-logo' );
	}

	/**
	 * Conditions for controls that place the text next to the logo graphic: both must show.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param array $extra_terms terms checked before the text and graphic ones.
	 *
	 * @return array
	 */
	private static function get_text_and_graphic_conditions( $extra_terms = array() ) {
		return array(
			'relation' => 'and',
			'terms'    => array_merge( $extra_terms, array( self::get_text_conditions(), self::get_graphic_conditions() ) ),
		);
	}

	/**
	 * Text Conditions: text is not hidden, and a title or a tagline is set.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @return array
	 */
	private static function get_text_conditions() {
		return array(
			'relation' => 'and',
			'terms'    => array(
				array(
					'name'     => 'logo_show_text',
					'operator' => '!==',
					'value'    => 'never',
				),
				array(
					'relation' => 'or',
					'terms'    => array_merge(
						array(
							array(
								'name'     => 'logo_heading',
								'operator' => '!==',
								'value'    => '',
							),
						),
						self::get_tagline_conditions()['terms']
					),
				),
			),
		);
	}

	/**
	 * Animated Logo Conditions: a Lottie logo, or an SVG logo with Draw SVG on.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @return array
	 */
	private static function get_animated_logo_conditions() {
		return array(
			'relation' => 'or',
			'terms'    => array(
				array(
					'name'  => 'logo_type',
					'value' => 'lottie',
				),
				array(
					'relation' => 'and',
					'terms'    => array(
						array(
							'name'  => 'logo_type',
							'value' => 'svg',
						),
						array(
							'name'  => 'draw_svg',
							'value' => 'yes',
						),
					),
				),
			),
		);
	}

	/**
	 * Retrieve Widget Name.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function get_name() {
		return 'premium-site-logo';
	}

	/**
	 * Retrieve Widget Title.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function get_title() {
		return __( 'Site Logo', 'premium-addons-for-elementor' );
	}

	/**
	 * Retrieve Widget Icon.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return string widget icon.
	 */
	public function get_icon() {
		return 'pa-site-logo';
	}

	/**
	 * Retrieve Widget Keywords.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return array Widget keywords.
	 */
	public function get_keywords() {
		return array( 'pa', 'premium', 'premium site logo', 'site logo', 'retina', 'svg' );
	}

	/**
	 * Retrieve Widget Categories.
	 *
	 * @since 1.5.1
	 * @access public
	 *
	 * @return array Widget categories.
	 */
	public function get_categories() {
		return array(
			'premium-elements',
		);
	}

	/**
	 * Retrieve Widget Dependent CSS.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return array CSS style handles.
	 */
	public function get_style_depends() {
		return array(
			'pa-site-logo',
		);
	}

	/**
	 * Retrieve Widget Dependent JS.
	 *
	 * @since 1.0.0
	 * @access public
	 *
	 * @return array JS script handles.
	 */
	public function get_script_depends() {

		if ( Helper_Functions::is_edit_mode() ) {
			return $this->is_draw_svg_unlocked() ? array( 'pa-tweenmax', 'pa-motionpath', 'lottie-js' ) : array( 'lottie-js' );
		}

		$settings = $this->get_settings();
		$scripts  = $this->is_draw_svg_active( $settings ) ? array( 'pa-tweenmax', 'pa-motionpath' ) : array();

		if ( 'lottie' === $settings['logo_type'] && ! self::is_site_logo_source( $settings ) ) {
			$scripts[] = 'lottie-js';
		}

		return $scripts;
	}

	/**
	 * Widget preview refresh button.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function is_reload_preview_required() {
		return true;
	}

	/**
	 * Retrieve Widget Support URL.
	 *
	 * @access public
	 * @since 4.11.132
	 *
	 * @return string support URL.
	 */
	public function get_custom_help_url() {
		return 'https://premiumaddons.com/support/';
	}

	public function has_widget_inner_wrapper(): bool {
		return ! Helper_Functions::check_elementor_experiment( 'e_optimized_markup' );
	}

	/**
	 * Register Site Logo controls.
	 *
	 * @since 1.0.0
	 * @access protected
	 */
	protected function register_controls() {

		$draw_svg_unlocked = $this->is_draw_svg_unlocked();

		$this->add_logo_content_controls( $draw_svg_unlocked, Helper_Functions::check_papro_version() );

		$this->add_img_style_controls( $draw_svg_unlocked );

		$this->add_text_style_controls();

		Helper_Functions::register_papro_promotion_controls( $this, 'logo' );
	}

	/**
	 * Draw SVG needs Pro and the element's SVG Draw switch in the dashboard.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @return bool
	 */
	private function is_draw_svg_unlocked() {
		return Helper_Functions::check_papro_version() && $this->check_icon_draw();
	}

	/**
	 * Whether the logo is drawn. A saved Draw SVG value can outlive the settings that allowed it,
	 * so they are all checked again.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param array $settings widget settings.
	 *
	 * @return bool
	 */
	private function is_draw_svg_active( $settings ) {
		return 'svg' === $settings['logo_type']
			&& ! self::is_site_logo_source( $settings )
			&& 'yes' === $settings['draw_svg']
			&& $this->is_draw_svg_unlocked();
	}

	/**
	 * Add Logo Content Controls.
	 *
	 * @access private
	 * @since 2.8.12
	 *
	 * @param bool $draw_svg_unlocked true if Pro is active and the dashboard SVG Draw switch is on.
	 * @param bool $papro_activated   true if Pro is active.
	 */
	private function add_logo_content_controls( $draw_svg_unlocked, $papro_activated ) {

		$this->start_controls_section(
			'premium_site_logo_section',
			array(
				'label' => __( 'Logo', 'premium-addons-for-elementor' ),
			)
		);

		// Site Logo is always an image: Type and the SVG/Lottie controls are hidden for it,
		// and their saved values are kept for when the source goes back to Custom.
		$this->add_control(
			'logo_source',
			array(
				'label'   => __( 'Source', 'premium-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'custom' => __( 'Custom', 'premium-addons-for-elementor' ),
					'site'   => __( 'Site Logo', 'premium-addons-for-elementor' ),
				),
				'default' => 'custom',
			)
		);

		$this->add_control(
			'logo_type',
			array(
				'label'     => __( 'Type', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'img'    => __( 'Image', 'premium-addons-for-elementor' ),
					'svg'    => __( 'SVG', 'premium-addons-for-elementor' ),
					'lottie' => __( 'Lottie Animation', 'premium-addons-for-elementor' ),
				),
				'default'   => 'img',
				'condition' => self::get_custom_source_condition(),
			)
		);

		$image_args = array(
			'label'       => __( 'Image', 'premium-addons-for-elementor' ),
			'type'        => Controls_Manager::MEDIA,
			'media_types' => array( 'image' ),
			'dynamic'     => array( 'active' => true ),
			'condition'   => self::get_custom_source_condition( 'img' ),
		);

		if ( $papro_activated ) {

			/*
			 * One Image control with Elementor's device switcher. Saved as image, image_tablet
			 * and image_mobile; render reads the device values from the saved settings, and an
			 * empty device falls back to the next larger image (get_device_logo_sources()).
			 */
			$image_args['devices']     = array( 'desktop', 'tablet', 'mobile' );
			$image_args['device_args'] = array_fill_keys(
				array_keys( self::get_device_logo_breakpoints() ),
				array( 'dynamic' => array( 'active' => false ) )
			);

			$this->add_responsive_control( 'image', $image_args );

		} else {
			$this->add_control( 'image', $image_args );

			$this->add_control(
				'device_logos_locked',
				array(
					'label'       => apply_filters( 'pa_pro_label', __( 'Tablet & Mobile Logos (Pro)', 'premium-addons-for-elementor' ) ),
					'type'        => Controls_Manager::SWITCHER,
					'classes'     => 'editor-pa-control-disabled',
					'render_type' => 'none',
					'condition'   => self::get_custom_source_condition( 'img' ),
				)
			);
		}

		$this->add_control(
			'site_logo_notice',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => __( 'Shows the logo set in Site Settings > Site Identity (also the Customizer or the Site Editor). When it changes there, this widget follows. With no site logo, only the text shows (unless Show Text is Never).', 'premium-addons-for-elementor' ),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
				'condition'       => array(
					'logo_source' => 'site',
				),
			)
		);

		$this->add_control(
			'change_site_logo',
			array(
				'type'        => Controls_Manager::BUTTON,
				'label_block' => true,
				'show_label'  => false,
				'button_type' => 'default elementor-button-center',
				'text'        => __( 'Change Site Logo', 'premium-addons-for-elementor' ),
				'event'       => 'pa:siteLogo:change',
				'condition'   => array(
					'logo_source' => 'site',
				),
			)
		);

		$this->add_control(
			'image_2x',
			array(
				'label'       => __( 'Retina Image', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::MEDIA,
				'media_types' => array( 'image' ),
				'dynamic'     => array( 'active' => true ),
				'conditions'  => self::get_image_logo_conditions(),
			)
		);

		$this->add_control(
			'site_logo_retina_notice',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => __( 'The Retina Image is set here, so it does not change when the site logo changes.', 'premium-addons-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
				'condition'       => array(
					'logo_source' => 'site',
				),
			)
		);

		$this->add_control(
			'svg',
			array(
				'label'       => __( 'Choose SVG Image', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::MEDIA,
				'media_types' => array( 'svg' ),
				'dynamic'     => array( 'active' => true ),
				'condition'   => self::get_custom_source_condition( 'svg' ),
			)
		);

		$this->add_control(
			'svg_code',
			array(
				'label'       => __( 'SVG Code', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'ai'          => array(
					'active' => false,
				),
				'dynamic'     => array( 'active' => true ),
				'description' => __( 'If this is set, then the SVG code will be rendered from this field, not from the media library.', 'premium-addons-for-elementor' ),
				'label_block' => true,
				'condition'   => self::get_custom_source_condition( 'svg' ),
			)
		);

		$this->add_control(
			'lottie_url',
			array(
				'label'       => __( 'Animation JSON URL', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'ai'          => array(
					'active' => false,
				),
				'dynamic'     => array( 'active' => true ),
				'description' => __( 'Get JSON code URL from <a href="https://lottiefiles.com/" target="_blank">here</a>', 'premium-addons-for-elementor' ),
				'label_block' => true,
				'condition'   => self::get_custom_source_condition( 'lottie' ),
			)
		);

		$this->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'       => 'image_size',
				'default'    => 'thumbnail',
				'conditions' => self::get_image_logo_conditions(),
			)
		);

		$this->add_control(
			'draw_svg',
			array(
				'label'     => $papro_activated ? __( 'Draw SVG', 'premium-addons-for-elementor' ) : apply_filters( 'pa_pro_label', __( 'Draw SVG (Pro)', 'premium-addons-for-elementor' ) ),
				'type'      => Controls_Manager::SWITCHER,
				'classes'   => $draw_svg_unlocked ? '' : 'editor-pa-control-disabled',
				'condition' => self::get_custom_source_condition( 'svg' ),
			)
		);

		if ( $draw_svg_unlocked ) {

			$this->add_control(
				'path_width',
				array(
					'label'     => __( 'Path Thickness', 'premium-addons-for-elementor' ),
					'type'      => Controls_Manager::SLIDER,
					'range'     => array(
						'px' => array(
							'min'  => 0,
							'max'  => 50,
							'step' => 0.1,
						),
					),
					'condition' => self::get_custom_source_condition( 'svg' ),
					'selectors' => array(
						'{{WRAPPER}} .premium-logo-svg svg *' => 'stroke-width: {{SIZE}}',
					),
				)
			);

			$this->add_control(
				'svg_sync',
				array(
					'label'     => __( 'Draw All Paths Together', 'premium-addons-for-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'condition' => self::get_drawn_svg_condition(),
				)
			);

			$this->add_control(
				'frames',
				array(
					'label'       => __( 'Speed', 'premium-addons-for-elementor' ),
					'type'        => Controls_Manager::NUMBER,
					'description' => __( 'Larger value means longer animation duration.', 'premium-addons-for-elementor' ),
					'default'     => 5,
					'min'         => 1,
					'max'         => 100,
					'condition'   => self::get_drawn_svg_condition(),
				)
			);

		} elseif ( $papro_activated ) {

			Helper_Functions::get_draw_svg_notice(
				$this,
				'site logo',
				self::get_custom_source_condition( 'svg' )
			);
		}

		$this->add_control(
			'lottie_loop',
			array(
				'label'        => __( 'Loop', 'premium-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'true',
				'default'      => 'true',
				'condition'    => self::get_custom_source_condition(),
				'conditions'   => self::get_animated_logo_conditions(),
			)
		);

		$this->add_control(
			'lottie_reverse',
			array(
				'label'        => __( 'Reverse', 'premium-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'true',
				'condition'    => self::get_custom_source_condition(),
				'conditions'   => self::get_animated_logo_conditions(),
			)
		);

		if ( $draw_svg_unlocked ) {

			$this->add_control(
				'start_point',
				array(
					'label'       => __( 'Start Point (%)', 'premium-addons-for-elementor' ),
					'type'        => Controls_Manager::SLIDER,
					'description' => __( 'Set the point that the SVG should start from.', 'premium-addons-for-elementor' ),
					'default'     => array(
						'unit' => '%',
						'size' => 0,
					),
					'condition'   => self::get_drawn_svg_condition( array( 'lottie_reverse!' => 'true' ) ),
				)
			);

			$this->add_control(
				'end_point',
				array(
					'label'       => __( 'End Point (%)', 'premium-addons-for-elementor' ),
					'type'        => Controls_Manager::SLIDER,
					'description' => __( 'Set the point that the SVG should end at.', 'premium-addons-for-elementor' ),
					'default'     => array(
						'size' => 0,
						'unit' => '%',
					),
					'condition'   => self::get_drawn_svg_condition( array( 'lottie_reverse' => 'true' ) ),

				)
			);

			$this->add_control(
				'svg_hover',
				array(
					'label'        => __( 'Only Play on Hover', 'premium-addons-for-elementor' ),
					'type'         => Controls_Manager::SWITCHER,
					'return_value' => 'true',
					'condition'    => self::get_drawn_svg_condition(),
				)
			);

			$this->add_control(
				'svg_yoyo',
				array(
					'label'     => __( 'Yoyo Effect', 'premium-addons-for-elementor' ),
					'type'      => Controls_Manager::SWITCHER,
					'condition' => self::get_drawn_svg_condition( array( 'lottie_loop' => 'true' ) ),
				)
			);
		}

		$svg_dimensions = array(
			'svg_size'   => array( __( 'Width', 'premium-addons-for-elementor' ), 'width' ),
			'svg_height' => array( __( 'Height', 'premium-addons-for-elementor' ), 'height' ),
		);

		foreach ( $svg_dimensions as $control_id => list( $label, $css_property ) ) {
			$this->add_responsive_control(
				$control_id,
				array(
					'label'       => $label,
					'type'        => Controls_Manager::SLIDER,
					'size_units'  => array( 'px', 'em', '%' ),
					'range'       => array(
						'px' => array(
							'min' => 0,
							'max' => 1000,
						),
					),
					'default'     => array(
						'unit' => 'px',
						'size' => 150,
					),
					'label_block' => true,
					'selectors'   => array(
						'{{WRAPPER}} .premium-lottie-animation, {{WRAPPER}} .premium-logo-svg' => $css_property . ': {{SIZE}}{{UNIT}};',
					),
					'condition'   => self::get_custom_source_condition(),
					'conditions'  => self::get_svg_or_lottie_size_conditions(),
				)
			);
		}

		$this->add_control(
			'linked_logo',
			array(
				'label' => __( 'Linked Logo', 'premium-addons-for-elementor' ),
				'type'  => Controls_Manager::SWITCHER,
			)
		);

		$this->add_control(
			'logo_link',
			array(
				'label'       => __( 'Link', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'dynamic'     => array( 'active' => true ),
				'default'     => array(
					'url' => home_url( '/' ),
				),
				'label_block' => true,
				'condition'   => array(
					'linked_logo' => 'yes',
				),
			)
		);

		$this->add_control(
			'logo_show_text',
			array(
				'label'     => __( 'Show Text', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'always'  => __( 'Always', 'premium-addons-for-elementor' ),
					'no_logo' => __( 'Only When There\'s No Logo', 'premium-addons-for-elementor' ),
					'never'   => __( 'Never', 'premium-addons-for-elementor' ),
				),
				'default'   => 'always',
				'separator' => 'before',
			)
		);

		$this->add_control(
			'logo_heading',
			array(
				'label'       => __( 'Logo Title', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'dynamic'     => array( 'active' => true ),
				'label_block' => true,
				'default'     => get_bloginfo( 'name' ),
				'condition'   => array(
					'logo_show_text!' => 'never',
				),
			)
		);

		$this->add_control(
			'logo_title_tag',
			array(
				'label'     => __( 'Title HTML Tag', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'span' => 'span',
					'div'  => 'div',
					'p'    => 'p',
					'h1'   => 'H1',
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
				),
				'default'   => 'span',
				'condition' => array(
					'logo_show_text!' => 'never',
				),
			)
		);

		$this->add_control(
			'logo_use_site_tagline',
			array(
				'label'     => __( 'Use Site Tagline', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'condition' => array(
					'logo_show_text!' => 'never',
				),
			)
		);

		$this->add_control(
			'logo_sub_heading',
			array(
				'label'       => __( 'Tagline', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'dynamic'     => array( 'active' => true ),
				'label_block' => true,
				'condition'   => array(
					'logo_show_text!'        => 'never',
					'logo_use_site_tagline!' => 'yes',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'premium_logo_layout_section',
			array(
				'label' => __( 'Layout', 'premium-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'logo_text_display',
			array(
				'label'        => __( 'Display', 'premium-addons-for-elementor' ),
				'type'         => Controls_Manager::CHOOSE,
				'toggle'       => false,
				'prefix_class' => 'premium-logo-',
				'options'      => array(
					'row'    => array(
						'title' => __( 'Inline', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-ellipsis-h',
					),
					'column' => array(
						'title' => __( 'Block', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-ellipsis-v',
					),
				),
				'default'      => 'row',
				'conditions'   => self::get_text_and_graphic_conditions(),
				'selectors'    => array(
					'{{WRAPPER}} .premium-site-logo-wrapper' => 'flex-direction: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'     => __( 'Alignment', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'toggle'    => false,
				'options'   => array(
					'flex-start' => array(
						'title' => __( 'Left', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => __( 'Center', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => __( 'Right', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'flex-start',
				'selectors' => array(
					'{{WRAPPER}}:not(.premium-logo-column) .premium-site-logo-wrapper' => 'justify-content: {{VALUE}}',
					'{{WRAPPER}}.premium-logo-column .premium-site-logo-wrapper' => 'align-items: {{VALUE}}',
				),
			)
		);

		$this->add_responsive_control(
			'text_alignment',
			array(
				'label'      => __( 'Text Alignment', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::CHOOSE,
				'toggle'     => false,
				'options'    => array(
					'left'   => array(
						'title' => __( 'Left', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => __( 'Center', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => __( 'Right', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'    => 'center',
				'conditions' => array(
					'relation' => 'and',
					'terms'    => array(
						self::get_text_conditions(),
						self::get_tagline_conditions(),
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .premium-logo-text-wrapper' => 'text-align: {{VALUE}}',
				),
			)
		);

		$this->add_responsive_control(
			'text_ver_alignment',
			array(
				'label'      => __( 'Text Vertical Alignment', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::CHOOSE,
				'toggle'     => false,
				'options'    => array(
					'flex-start' => array(
						'title' => __( 'Top', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-top',
					),
					'center'     => array(
						'title' => __( 'Middle', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-middle',
					),
					'flex-end'   => array(
						'title' => __( 'Bottom', 'premium-addons-for-elementor' ),
						'icon'  => 'eicon-v-align-bottom',
					),
				),
				'default'    => 'center',
				'conditions' => self::get_text_and_graphic_conditions(
					array(
						array(
							'name'  => 'logo_text_display',
							'value' => 'row',
						),
					)
				),
				'selectors'  => array(
					'{{WRAPPER}} .premium-logo-text-wrapper' => 'justify-content: {{VALUE}}',
				),
			)
		);

		$this->add_responsive_control(
			'spacing',
			array(
				'label'       => __( 'Spacing', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'label_block' => true,
				'size_units'  => array( 'px' ),
				'default'     => array(
					'unit' => 'px',
					'size' => 10,
				),
				'conditions'  => self::get_text_and_graphic_conditions(),
				'selectors'   => array(
					'{{WRAPPER}}.premium-logo-row .premium-site-logo-wrapper' => '-moz-column-gap: {{SIZE}}px; -webkit-column-gap: {{SIZE}}px; column-gap: {{SIZE}}px',
					'{{WRAPPER}}.premium-logo-column .premium-site-logo-wrapper' => 'row-gap: {{SIZE}}px',
				),
			)
		);

		$this->add_responsive_control(
			'txt_spacing',
			array(
				'label'       => __( 'Text Spacing', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'label_block' => true,
				'size_units'  => array( 'px' ),
				'conditions'  => array(
					'relation' => 'and',
					'terms'    => array(
						self::get_text_conditions(),
						array(
							'name'     => 'logo_heading',
							'operator' => '!==',
							'value'    => '',
						),
						self::get_tagline_conditions(),
					),
				),
				'selectors'   => array(
					'{{WRAPPER}} .premium-logo-heading' => 'margin-bottom: {{SIZE}}px',
				),
			)
		);

		$this->add_control(
			'logo_position',
			array(
				'label'      => __( 'Logo Position', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::SELECT,
				'default'    => '0',
				'options'    => array(
					'0' => __( 'Before Text', 'premium-addons-for-elementor' ),
					'2' => __( 'After Text', 'premium-addons-for-elementor' ),
				),
				'conditions' => self::get_text_and_graphic_conditions(),
				'selectors'  => array(
					'{{WRAPPER}} .premium-logo-img-wrapper' => 'order: {{VALUE}}',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_pa_docs',
			array(
				'label' => __( 'Help & Docs', 'premium-addons-for-elementor' ),
			)
		);

		$doc_url = Helper_Functions::get_campaign_link( 'https://premiumaddons.com/docs/elementor-site-logo-widget-tutorial/', 'logo-widget', 'wp-editor', 'get-support' );

		$this->add_control(
			'doc_1',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => sprintf( '<a href="%s" target="_blank">%s</a>', $doc_url, __( 'Getting started »', 'premium-addons-for-elementor' ) ),
				'content_classes' => 'editor-pa-doc',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Description of the Advanced Border Radius switches.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @return string
	 */
	private static function get_adv_radius_description() {
		return sprintf(
			/* translators: 1: "here" link to the radius generator, 2: "tutorial" link to the video. */
			__( 'Apply custom radius values. Get the radius value from %1$s. See %2$s', 'premium-addons-for-elementor' ),
			'<a href="https://9elements.github.io/fancy-border-radius/" target="_blank">' . __( 'here', 'premium-addons-for-elementor' ) . '</a>',
			'<a href="https://www.youtube.com/watch?v=S0BJazLHV-M" target="_blank">' . __( 'tutorial', 'premium-addons-for-elementor' ) . '</a>'
		);
	}

	/**
	 * Add Logo Image Style Controls.
	 *
	 * @access private
	 * @since 2.8.12
	 *
	 * @param bool $draw_svg_unlocked true if Pro is active and the dashboard SVG Draw switch is on.
	 */
	private function add_img_style_controls( $draw_svg_unlocked ) {

		$this->start_controls_section(
			'premium_logo_style_section',
			array(
				'label'      => __( 'Logo Image', 'premium-addons-for-elementor' ),
				'tab'        => Controls_Manager::TAB_STYLE,
				'conditions' => self::get_graphic_conditions(),
			)
		);

		// Image sizing: all empty by default, so existing logos keep the Image Resolution size.
		// render() reads these for the image's sizes attribute; the template render type also keeps them in the frontend settings.
		$image_sizing_args = array(
			'render_type' => 'template',
			// get_logo_sizes_attribute() reads only these devices.
			'devices'     => array( 'desktop', 'tablet', 'mobile' ),
			'conditions'  => self::get_image_logo_conditions(),
		);

		$this->add_responsive_control(
			'logo_img_width',
			array(
				'label'       => __( 'Width', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', '%', 'em', 'vw' ),
				'range'       => array(
					'px' => array(
						'min' => 1,
						'max' => 1000,
					),
				),
				'description' => __( 'Leave empty to use the Image Resolution size.', 'premium-addons-for-elementor' ),
				'selectors'   => array(
					/*
					 * Set on the image box, so a % is a share of the widget, not of a box sized by the image.
					 * A sized image doesn't shrink, so next to a title it leaves the title some room.
					 */
					'{{WRAPPER}} .premium-logo-img-wrapper'     => 'width: {{SIZE}}{{UNIT}}; flex-shrink: 0; --premium-logo-img-cap: calc(100% - min(25%, 80px));',
					/*
					 * The size variables are only there so Elementor drops the rule when the size is
					 * empty (the editor prints rules without {{SIZE}} even for an empty slider).
					 */
					'{{WRAPPER}} .premium-logo-img-wrapper img' => 'width: 100%; --premium-logo-img-width: {{SIZE}}{{UNIT}};',
					// A sized image keeps its size next to a long title: the title wraps instead, inside words if needed.
					'{{WRAPPER}} .premium-logo-text-wrapper'    => 'flex-shrink: 1; min-width: 0; --premium-logo-img-width: {{SIZE}}{{UNIT}};',
				),
			) + $image_sizing_args
		);

		$this->add_responsive_control(
			'logo_img_max_width',
			array(
				'label'      => __( 'Max Width', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'em', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 1,
						'max' => 1000,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .premium-logo-img-wrapper'                                   => 'max-width: {{SIZE}}{{UNIT}};',
					// Next to a title in a row, the room the title needs still applies.
					'{{WRAPPER}}.premium-logo-row .premium-logo-img-wrapper:not(:only-child)' => 'max-width: min({{SIZE}}{{UNIT}}, var(--premium-logo-img-cap, 100%));',
					'{{WRAPPER}} .premium-logo-text-wrapper'                                  => 'flex-shrink: 1; --premium-logo-img-max-width: {{SIZE}}{{UNIT}};',
				),
			) + $image_sizing_args
		);

		$this->add_responsive_control(
			'logo_img_height',
			array(
				'label'      => __( 'Height', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'vh' ),
				'range'      => array(
					'px' => array(
						'min' => 1,
						'max' => 500,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .premium-logo-img-wrapper img'         => 'height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .premium-logo-text-wrapper'            => 'flex-shrink: 1; --premium-logo-img-height: {{SIZE}}{{UNIT}};',
					// Keep the image's shape: the width follows the height unless Width is set (higher specificity).
					'{{WRAPPER}} :where(.premium-logo-img-wrapper img)' => 'width: auto; --premium-logo-img-height: {{SIZE}}{{UNIT}};',
				),
			) + $image_sizing_args
		);

		$this->add_responsive_control(
			'logo_img_object_fit',
			array(
				'label'      => __( 'Object Fit', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::SELECT,
				// Empty default (not an option) writes no CSS, so existing logos and their custom CSS are untouched.
				'options'    => array(
					'contain' => __( 'Contain', 'premium-addons-for-elementor' ),
					'cover'   => __( 'Cover', 'premium-addons-for-elementor' ),
					'fill'    => __( 'Fill', 'premium-addons-for-elementor' ),
				),
				'default'    => '',
				'selectors'  => array(
					'{{WRAPPER}} .premium-logo-img-wrapper img' => 'object-fit: {{VALUE}};',
				),
				'conditions' => self::get_image_logo_conditions(),
			)
		);

		$this->add_control(
			'logo_svg_color',
			array(
				'label'     => __( 'Color', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'condition' => self::get_custom_source_condition( 'svg' ),
				'selectors' => array(
					'{{WRAPPER}} .premium-logo-svg svg, {{WRAPPER}} .premium-logo-svg path' => 'fill: {{VALUE}};',
				),
			)
		);

		if ( $draw_svg_unlocked ) {
			$this->add_control(
				'stroke_color',
				array(
					'label'     => __( 'Stroke Color', 'premium-addons-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'global'    => array(
						'default' => Global_Colors::COLOR_ACCENT,
					),
					'condition' => self::get_custom_source_condition( 'svg' ),
					'selectors' => array(
						'{{WRAPPER}} .premium-logo-svg svg *' => 'stroke: {{VALUE}};',
					),
				)
			);

			$this->add_control(
				'svg_color',
				array(
					'label'     => __( 'After Draw Fill Color', 'premium-addons-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'global'    => false,
					'condition' => self::get_drawn_svg_condition(),
				)
			);
		}

		$this->add_control(
			'lotti_bg',
			array(
				'label'     => __( 'Background', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'condition' => self::get_custom_source_condition( 'lottie' ),
				'selectors' => array(
					'{{WRAPPER}} .premium-logo-img-wrapper' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'logo_border',
				'selector' => '{{WRAPPER}} .premium-logo-img-wrapper',
			)
		);

		$this->add_responsive_control(
			'logo_border_radius',
			array(
				'label'      => __( 'Border Radius', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'condition'  => array(
					'logo_adv_radius!' => 'yes',
				),
				'selectors'  => array(
					'{{WRAPPER}} .premium-logo-img-wrapper' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'logo_adv_radius',
			array(
				'label'       => __( 'Advanced Border Radius', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SWITCHER,
				'description' => self::get_adv_radius_description(),
			)
		);

		$this->add_control(
			'logo_adv_radius_val',
			array(
				'label'     => __( 'Border Radius', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'ai'        => array(
					'active' => false,
				),
				'selectors' => array(
					'{{WRAPPER}} .premium-logo-img-wrapper' => 'border-radius: {{VALUE}};',
				),
				'condition' => array(
					'logo_adv_radius' => 'yes',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'logo_box_shadow',
				'selector' => '{{WRAPPER}} .premium-logo-img-wrapper',
			)
		);

		$this->start_controls_tabs( 'logo_style_tabs' );

		$this->start_controls_tab(
			'logo_style_normal',
			array(
				'label' => __( 'Normal', 'premium-addons-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'logo_opacity',
			array(
				'label'       => __( 'Opacity', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'range'       => array(
					'px' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.1,
					),
				),
				'label_block' => true,
				'selectors'   => array(
					'{{WRAPPER}} .premium-logo-img-wrapper' => 'opacity: {{SIZE}}',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Css_Filter::get_type(),
			array(
				'name'     => 'css_filters',
				'selector' => '{{WRAPPER}} .premium-logo-img-wrapper',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'logo_style_hover',
			array(
				'label' => __( 'Hover', 'premium-addons-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'logo_opacity_hover',
			array(
				'label'       => __( 'Opacity', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'range'       => array(
					'px' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.1,
					),
				),
				'label_block' => true,
				'selectors'   => array(
					'{{WRAPPER}} .premium-logo-img-wrapper:hover' => 'opacity: {{SIZE}}',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Css_Filter::get_type(),
			array(
				'name'     => 'css_filters_hover',
				'selector' => '{{WRAPPER}} .premium-logo-img-wrapper:hover',
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->end_controls_section();
	}

	/**
	 * Add Logo Text Style Controls.
	 *
	 * @access private
	 * @since 2.8.12
	 */
	private function add_text_style_controls() {

		$this->start_controls_section(
			'premium_heading_style_section',
			array(
				'label'      => __( 'Logo Text', 'premium-addons-for-elementor' ),
				'tab'        => Controls_Manager::TAB_STYLE,
				'conditions' => self::get_text_conditions(),
			)
		);

		$this->add_control(
			'heading_style',
			array(
				'label'     => __( 'Logo Title', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array(
					'logo_heading!' => '',
				),
			)
		);

		$this->add_control(
			'heading_color',
			array(
				'label'     => __( 'Color', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'condition' => array(
					'logo_heading!' => '',
				),
				'selectors' => array(
					'{{WRAPPER}} .premium-logo-heading' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'      => 'heading_typo',
				'condition' => array(
					'logo_heading!' => '',
				),
				'selector'  => '{{WRAPPER}} .premium-logo-heading',
			)
		);

		$this->add_group_control(
			Group_Control_Text_Shadow::get_type(),
			array(
				'name'      => 'heading_shadow',
				'condition' => array(
					'logo_heading!' => '',
				),
				'selector'  => '{{WRAPPER}} .premium-logo-heading',
			)
		);

		$this->add_control(
			'sub_heading_style',
			array(
				'label'      => __( 'Tagline', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::HEADING,
				'separator'  => 'before',
				'conditions' => self::get_tagline_conditions(),
			)
		);

		$this->add_control(
			'sub_heading_color',
			array(
				'label'      => __( 'Color', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::COLOR,
				'conditions' => self::get_tagline_conditions(),
				'selectors'  => array(
					'{{WRAPPER}} .premium-logo-sub-heading' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'       => 'sub_heading_typo',
				'conditions' => self::get_tagline_conditions(),
				'selector'   => '{{WRAPPER}} .premium-logo-sub-heading',
			)
		);

		$this->add_group_control(
			Group_Control_Text_Shadow::get_type(),
			array(
				'name'       => 'sub_heading_shadow',
				'conditions' => self::get_tagline_conditions(),
				'selector'   => '{{WRAPPER}} .premium-logo-sub-heading',
			)
		);

		$this->add_control(
			'text_gen',
			array(
				'label'     => __( 'Container', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'text_bg',
			array(
				'label'     => __( 'Background', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .premium-logo-text-wrapper' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'text_box_shadow',
				'selector' => '{{WRAPPER}} .premium-logo-text-wrapper',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'text_border',
				'selector' => '{{WRAPPER}} .premium-logo-text-wrapper',
			)
		);

		$this->add_responsive_control(
			'text_border_radius',
			array(
				'label'      => __( 'Border Radius', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'condition'  => array(
					'text_adv_radius!' => 'yes',
				),
				'selectors'  => array(
					'{{WRAPPER}} .premium-logo-text-wrapper' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'text_adv_radius',
			array(
				'label'       => __( 'Advanced Border Radius', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SWITCHER,
				'description' => self::get_adv_radius_description(),
			)
		);

		$this->add_control(
			'text_adv_radius_val',
			array(
				'label'     => __( 'Border Radius', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'ai'        => array(
					'active' => false,
				),
				'selectors' => array(
					'{{WRAPPER}} .premium-logo-text-wrapper' => 'border-radius: {{VALUE}};',
				),
				'condition' => array(
					'text_adv_radius' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'text_padding',
			array(
				'label'      => __( 'Padding', 'premium-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .premium-logo-text-wrapper' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render Site Logo widget output on the frontend.
	 *
	 * Written in PHP and used to generate the final HTML.
	 *
	 * @since 1.0.0
	 * @access protected
	 */
	protected function render() {

		// Dynamic tags applied. Unlike get_settings_for_display(), hidden controls (e.g. Draw SVG options) keep their values.
		$settings = $this->get_parsed_dynamic_settings();

		if ( 'yes' === $settings['logo_use_site_tagline'] ) {
			$settings['logo_sub_heading'] = get_bloginfo( 'description' );
		}

		// Site Logo is always an image, whatever Type was saved before.
		if ( self::is_site_logo_source( $settings ) ) {
			$settings['logo_type'] = 'img';
			$settings['image']     = self::get_site_logo_image();
		}

		$linked_logo = 'yes' === $settings['linked_logo'];

		// The title and tagline sit inside the logo link, and a link or button inside a link breaks the markup.
		$text_allowed_html = wp_kses_allowed_html( 'post' );

		if ( $linked_logo ) {
			unset( $text_allowed_html['a'], $text_allowed_html['button'] );
		}

		$draw_svg = $this->is_draw_svg_active( $settings );

		$this->add_render_attribute(
			'logo_img_container',
			'class',
			array_merge( array( 'premium-logo-img-wrapper' ), $draw_svg ? array( 'elementor-invisible', 'premium-drawer-hover' ) : array() )
		);

		// Show Text. Hidden text counts as no title everywhere below: the image keeps its
		// alt, SVG/Lottie keep their name and the link label falls back to the alt.
		$show_text = $settings['logo_show_text'];

		$hidden_text_settings = array(
			'logo_heading'     => '',
			'logo_sub_heading' => '',
		) + $settings;

		// "Only when there's no logo": the logo is built as if the text were hidden; the
		// text shows only when the logo prints nothing (empty, missing or failed file).
		ob_start();
		$this->print_logo_graphic( 'always' === $show_text ? $settings : $hidden_text_settings, $draw_svg );
		$logo_html = ob_get_clean();
		$has_logo  = '' !== trim( $logo_html );

		if ( 'never' === $show_text || ( 'no_logo' === $show_text && $has_logo ) ) {
			$settings = $hidden_text_settings;
		}

		$title_tag = Helper_Functions::validate_html_tag( $settings['logo_title_tag'] );
		$heading   = (string) $settings['logo_heading'];
		$tagline   = (string) $settings['logo_sub_heading'];

		if ( $linked_logo ) :

			$this->add_link_attributes( 'logo_link', $settings['logo_link'] );

			// A label or current-page state set in the link's Custom Attributes wins: adding ours would join the two values.
			// An empty one (`aria-label|`) is replaced, so the link is never left without a name or the home page unmarked.
			if ( $this->is_logo_link_attribute_empty( 'aria-label' ) ) {
				$this->add_render_attribute( 'logo_link', 'aria-label', self::get_logo_link_label( $settings ), true );
			}

			if ( $this->is_logo_link_attribute_empty( 'aria-current' ) ) {
				if ( self::is_current_home_link( $settings ) ) {
					$this->add_render_attribute( 'logo_link', 'aria-current', 'page', true );
				} else {
					// Off the home page an empty `aria-current|` would print aria-current="".
					$this->remove_render_attribute( 'logo_link', 'aria-current' );
				}
			}

			?>
			<a <?php $this->print_render_attribute_string( 'logo_link' ); ?>>
		<?php endif; ?>
			<div class="premium-site-logo-wrapper">
				<?php if ( $has_logo ) : ?>
					<div <?php $this->print_render_attribute_string( 'logo_img_container' ); ?>>
						<?php echo $logo_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built. ?>
					</div>
				<?php endif; ?>
				<?php if ( '' !== $heading || '' !== $tagline ) : ?>
					<div class="premium-logo-text-wrapper">
						<?php if ( '' !== $heading ) : ?>
							<<?php echo esc_html( $title_tag ); ?> class="premium-logo-heading"> <?php echo wp_kses( $heading, $text_allowed_html ); ?> </<?php echo esc_html( $title_tag ); ?>>
						<?php endif; ?>
						<?php if ( '' !== $tagline ) : ?>
							<span class="premium-logo-sub-heading"><?php echo wp_kses( $tagline, $text_allowed_html ); ?> </span>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php if ( $linked_logo ) : ?>
		</a>
		<?php endif; ?>
		<?php
	}

	/**
	 * Breakpoints of the device logos, smallest first: device => max width in px.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @return array
	 */
	private static function get_device_logo_breakpoints() {

		$breakpoints = array();

		// Elementor always enables Mobile and Tablet; the values come from Site Settings.
		foreach ( array( 'mobile', 'tablet' ) as $device ) {
			$breakpoints[ $device ] = (int) Plugin::$instance->breakpoints->get_breakpoints( $device )->get_value();
		}

		return $breakpoints;
	}

	/**
	 * Dimensions a logo image is printed at, those of its widest display width, and its sizes hint from
	 * Image Sizing, for the logo and each device logo.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param array $settings widget settings.
	 * @param int   $image_id Attachment ID.
	 *
	 * @return array logo_dimensions, logo_display_width and logo_sizes (see print_logo_image()).
	 */
	private static function get_registered_size_logo_data( $settings, $image_id ) {

		$meta       = wp_get_attachment_metadata( $image_id );
		$dimensions = self::get_registered_size_dimensions( $image_id, $settings['image_size_size'], $meta );

		// Without dimensions (Full, or no file size known) the original prints alone, so it needs no sizes.
		$sizing = $dimensions ? self::get_logo_sizes_attribute( $settings, $meta, $dimensions[0] ) : array();

		return array(
			'logo_dimensions'    => $dimensions,
			'logo_display_width' => $sizing['width'] ?? 0,
			'logo_sizes'         => $sizing['sizes'] ?? '',
		);
	}

	/**
	 * Widths the logo is shown at on each device, from Image Sizing, so the browser picks a wide enough file.
	 * A device with no value keeps the larger device's; %, em and similar use the px Max Width, else 100vw.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param array $settings         widget settings.
	 * @param array $meta             attachment metadata, with a width and height.
	 * @param int   $resolution_width width the logo has without sizing (Image Resolution).
	 *
	 * @return array sizes (the attribute) and width (the widest px width, the original's for vw), or empty.
	 */
	private static function get_logo_sizes_attribute( $settings, $meta, $resolution_width ) {

		$values = array();
		$sizes  = array();
		$widest = 0;

		foreach ( array(
			'desktop' => '',
			'tablet'  => '_tablet',
			'mobile'  => '_mobile',
		) as $device => $suffix ) {

			foreach ( array( 'width', 'max_width', 'height' ) as $key ) {
				$value = self::get_image_sizing_value( $settings, 'logo_img_' . $key . $suffix );

				if ( $value ) {
					$values[ $key ] = $value;
				}
			}

			$shown_width = $resolution_width;
			$css_width   = '100vw';

			if ( isset( $values['width'] ) ) {
				$shown_width = 'px' === $values['width']['unit'] ? $values['width']['size'] : 0;
				$css_width   = 'vw' === $values['width']['unit'] ? $values['width']['size'] . 'vw' : $css_width;
			} elseif ( isset( $values['height'] ) ) {
				$shown_width = 'px' === $values['height']['unit'] ? $values['height']['size'] * $meta['width'] / $meta['height'] : 0;
			}

			if ( isset( $values['max_width'] ) && 'px' === $values['max_width']['unit'] ) {
				$shown_width = $shown_width ? min( $shown_width, $values['max_width']['size'] ) : $values['max_width']['size'];
			}

			if ( $shown_width ) {
				$shown_width = (int) ceil( $shown_width );
				$css_width   = $shown_width . 'px';
			}

			$sizes[ $device ] = $css_width;
			$widest           = max( $widest, $shown_width ? $shown_width : (int) $meta['width'] );
		}

		if ( ! $values ) {
			return array();
		}

		$breakpoints = self::get_device_logo_breakpoints();
		$list        = array();

		if ( $sizes['mobile'] !== $sizes['tablet'] ) {
			$list[] = '(max-width: ' . $breakpoints['mobile'] . 'px) ' . $sizes['mobile'];
		}

		if ( $sizes['tablet'] !== $sizes['desktop'] ) {
			$list[] = '(max-width: ' . $breakpoints['tablet'] . 'px) ' . $sizes['tablet'];
		}

		$list[] = $sizes['desktop'];

		return array(
			'sizes' => implode( ', ', $list ),
			'width' => $widest,
		);
	}

	/**
	 * An Image Sizing slider's value, when a size is set.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param array  $settings widget settings.
	 * @param string $key      control name.
	 *
	 * @return array|false size (float) and unit, false when empty.
	 */
	private static function get_image_sizing_value( $settings, $key ) {

		if ( '' === ( $settings[ $key ]['size'] ?? '' ) ) {
			return false;
		}

		return array(
			'size' => (float) $settings[ $key ]['size'],
			'unit' => $settings[ $key ]['unit'],
		);
	}

	/**
	 * <source> tags of the Tablet and Mobile logos, smallest first. A device with no usable image is skipped,
	 * so the next larger one shows. Device logos need Pro.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param array $settings widget settings.
	 *
	 * @return array {
	 *     @type string $html        escaped HTML, empty when no device image is set.
	 *     @type bool   $has_unsized whether a printed <source> has no width (its size isn't known).
	 * }
	 */
	private static function get_device_logo_sources( $settings ) {

		$sources = array(
			'html'        => '',
			'has_unsized' => false,
		);

		if ( ! Helper_Functions::check_papro_version() || self::is_site_logo_source( $settings ) ) {
			return $sources;
		}

		$size = $settings['image_size_size'];

		foreach ( self::get_device_logo_breakpoints() as $device => $breakpoint ) {

			$image = $settings[ 'image_' . $device ] ?? array();
			$id    = absint( $image['id'] ?? 0 );
			$url   = (string) ( $image['url'] ?? '' );

			if ( ( $id && ! wp_attachment_is_image( $id ) ) || ( ! $id && '' === $url ) ) {
				continue;
			}

			$attrs = array( 'media' => '(max-width: ' . $breakpoint . 'px)' );

			if ( ! $id ) {
				// Image inserted from a URL: no other sizes known. A space would end its srcset candidate.
				$attrs['srcset'] = esc_url( $url );
			} elseif ( 'custom' === $size ) {
				$attrs['srcset'] = Group_Control_Image_Size::get_attachment_image_src( $id, 'image_size', $settings );

				list( $width, $height ) = self::get_shown_file_dimensions( $id, $size, $settings['image_size_custom_dimension'] );

				if ( $width && $height ) {
					$attrs['width']  = $width;
					$attrs['height'] = $height;
				}
			} else {
				$logo_sizing = self::get_registered_size_logo_data( $settings, $id );
				$dimensions  = $logo_sizing['logo_dimensions'];
				$src         = self::with_same_shape_image_files(
					function () use ( $id, $dimensions, $size ) {
						return wp_get_attachment_image_src( $id, $dimensions ? $dimensions : $size );
					}
				);

				$attrs += array_filter( self::get_logo_srcset( $id, $dimensions, $logo_sizing['logo_sizes'] ) );

				if ( $src ) {
					// A single resized file has no srcset from core: its URL is the only candidate.
					$attrs          += array( 'srcset' => $src[0] );
					$attrs['width']  = $src[1];
					$attrs['height'] = $src[2];
				}
			}

			if ( empty( $attrs['srcset'] ) ) {
				continue;
			}

			$sources['has_unsized'] = $sources['has_unsized'] || ! isset( $attrs['width'] );
			$sources['html']       .= '<source ' . Utils::render_html_attributes( $attrs ) . '>';
		}

		return $sources;
	}

	/**
	 * Plain text of a title, for the link label: tags removed, a line break
	 * becomes a space, extra whitespace collapsed.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param string $text title or tagline.
	 *
	 * @return string plain text.
	 */
	private static function get_plain_text( $text ) {

		$text = preg_replace( '/<br\s*\/?>/i', ' ', (string) $text );

		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
	}

	/**
	 * Name an SVG or Lottie logo for screen readers, like an image's alt.
	 * When the title is visible, the graphic is hidden instead, so the name isn't read twice.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param string $key      render attribute key of the graphic's wrapper.
	 * @param array  $settings widget settings.
	 * @param array  $image    Media Library file of the graphic, or empty.
	 */
	private function add_graphic_aria( $key, $settings, $image ) {

		if ( '' !== self::get_plain_text( $settings['logo_heading'] ) ) {
			$this->add_render_attribute( $key, 'aria-hidden', 'true' );
			return;
		}

		$this->add_render_attribute(
			$key,
			array(
				'role'       => 'img',
				'aria-label' => self::get_logo_alt( $image ),
			)
		);
	}

	/**
	 * Whether the logo comes from the WordPress site logo.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param array $settings widget settings.
	 *
	 * @return bool
	 */
	private static function is_site_logo_source( $settings ) {
		return 'site' === $settings['logo_source'];
	}

	/**
	 * Conditions for controls that apply to image logos:
	 * Type Image, or Source Site Logo (always an image).
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @return array
	 */
	private static function get_image_logo_conditions() {
		return array(
			'relation' => 'or',
			'terms'    => array(
				array(
					'name'     => 'logo_type',
					'operator' => '===',
					'value'    => 'img',
				),
				array(
					'name'     => 'logo_source',
					'operator' => '===',
					'value'    => 'site',
				),
			),
		);
	}

	/**
	 * Condition for controls that apply to custom logos only (hidden for Source Site Logo).
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param string $logo_type Logo type the control needs (img, svg, lottie), or '' for any.
	 * @param array  $condition Other condition keys.
	 *
	 * @return array
	 */
	private static function get_custom_source_condition( $logo_type = '', $condition = array() ) {

		$custom_condition = array(
			'logo_type'    => $logo_type,
			'logo_source!' => 'site',
		);

		return array_merge( array_filter( $custom_condition ), $condition );
	}

	/**
	 * Condition for the Draw SVG options: a custom SVG logo with Draw SVG on.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param array $condition Other condition keys.
	 *
	 * @return array
	 */
	private static function get_drawn_svg_condition( $condition = array() ) {
		return self::get_custom_source_condition( 'svg', array_merge( array( 'draw_svg' => 'yes' ), $condition ) );
	}

	/**
	 * Conditions for the SVG and Lottie box size: an SVG logo, or a Lottie logo with a URL
	 * (an empty Lottie prints no box to size).
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @return array
	 */
	private static function get_svg_or_lottie_size_conditions() {
		return array(
			'relation' => 'or',
			'terms'    => array(
				array(
					'name'  => 'logo_type',
					'value' => 'svg',
				),
				self::get_lottie_with_url_term(),
			),
		);
	}

	/**
	 * The WordPress site logo (the custom_logo theme mod) as an image setting.
	 * A missing or deleted logo counts as no logo.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @return array image setting (id, url); empty url when there is no logo.
	 */
	private static function get_site_logo_image() {

		$logo_id = (int) get_theme_mod( 'custom_logo' );
		$url     = $logo_id && wp_attachment_is_image( $logo_id ) ? (string) wp_get_attachment_url( $logo_id ) : '';

		return array(
			'id'  => '' !== $url ? $logo_id : '',
			'url' => $url,
		);
	}

	/**
	 * Name of the logo link: the title, else the logo's alt text (see
	 * get_logo_alt(), which ends with the site name, then "Logo").
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param array $settings widget settings.
	 *
	 * @return string plain-text label, not escaped.
	 */
	private static function get_logo_link_label( $settings ) {

		$title = self::get_plain_text( $settings['logo_heading'] );

		if ( '' !== $title ) {
			return $title;
		}

		$image = array();

		if ( 'img' === $settings['logo_type'] && is_array( $settings['image'] ) ) {
			$image = $settings['image'];
		} elseif ( 'svg' === $settings['logo_type'] ) {
			$image = self::get_shown_svg_file( $settings );
		}

		return self::get_logo_alt( $image );
	}

	/**
	 * The Media Library SVG only when it is the one shown: pasted SVG code wins over it,
	 * so the file's id and alt don't belong to the logo then.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param array $settings widget settings.
	 *
	 * @return array SVG media setting (id, url), empty for pasted SVG code.
	 */
	private static function get_shown_svg_file( $settings ) {
		return empty( $settings['svg_code'] ) && is_array( $settings['svg'] ) ? $settings['svg'] : array();
	}

	/**
	 * Whether the logo link has no value for an attribute: not set in the
	 * link's Custom Attributes, or set empty (`aria-label|`).
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param string $name attribute name.
	 *
	 * @return bool
	 */
	private function is_logo_link_attribute_empty( $name ) {
		return '' === implode( '', (array) $this->get_render_attributes( 'logo_link', $name ) );
	}

	/**
	 * Whether the logo links to the home page and the visitor is on it, as core's get_custom_logo() checks.
	 * Never true when Cache Settings is Active, because the cached copy is reused on other pages.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param array $settings widget settings.
	 *
	 * @return bool
	 */
	private static function is_current_home_link( $settings ) {

		if ( 'no' === ( $settings['_element_cache'] ?? '' ) ) {
			return false;
		}

		$on_home = ! is_paged() && ( is_front_page() || ( is_home() && (int) get_option( 'page_for_posts' ) !== get_queried_object_id() ) );

		return $on_home && self::is_home_url( trim( $settings['logo_link']['url'] ?? '' ) );
	}

	/**
	 * Whether a URL is the home page: absolute, protocol-relative or relative, with or without the last slash.
	 * A query string makes it another page, and a lone fragment or an empty URL links nowhere.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param string $url link URL.
	 *
	 * @return bool
	 */
	private static function is_home_url( $url ) {

		$link = wp_parse_url( $url );
		$home = wp_parse_url( home_url( '/' ) );

		if ( ! $link || ! empty( $link['query'] ) || ( ! isset( $link['host'] ) && ! isset( $link['path'] ) ) ) {
			return false;
		}

		if ( isset( $link['host'] ) && ( strtolower( $link['host'] ) !== strtolower( $home['host'] ?? '' ) || ( $link['port'] ?? null ) !== ( $home['port'] ?? null ) ) ) {
			return false;
		}

		return trailingslashit( $link['path'] ?? '' ) === trailingslashit( $home['path'] ?? '' );
	}

	/**
	 * Markup of a Media Library SVG logo, read from disk when the attachment's URL is the saved one, so a
	 * stale ID can't load the wrong file. Other SVGs are fetched by URL and cached.
	 *
	 * @access private
	 * @since 2.9.72
	 *
	 * @param array $svg SVG media setting (id, url).
	 *
	 * @return string SVG markup, or empty when there is no URL or the file could not be loaded.
	 */
	private static function get_svg_file_markup( $svg ) {

		$url = $svg['url'] ?? '';

		if ( ! empty( $svg['id'] ) && '' !== $url ) {

			$attachment_url = wp_get_attachment_url( $svg['id'] );
			$path           = get_attached_file( $svg['id'] );

			if ( $attachment_url && $path
				&& wp_parse_url( $attachment_url, PHP_URL_PATH ) === wp_parse_url( $url, PHP_URL_PATH )
				&& 'svg' === strtolower( pathinfo( $path, PATHINFO_EXTENSION ) )
				&& is_readable( $path ) ) {

				$markup = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- local uploads file, path checked above.

				if ( false !== $markup ) {
					return $markup;
				}
			}
		}

		return '' === $url ? '' : self::get_remote_logo_svg( $url, absint( $svg['id'] ?? 0 ) );
	}

	/**
	 * Print the logo graphic: the image, the Lottie animation or the SVG. Prints nothing when there is no logo.
	 *
	 * @access private
	 * @since 2.8.12
	 *
	 * @param array $settings widget settings.
	 * @param bool  $draw_svg whether the SVG is drawn, from is_draw_svg_active().
	 */
	private function print_logo_graphic( $settings, $draw_svg ) {

		$type = $settings['logo_type'];

		if ( 'img' === $type ) {

			// A dynamic tag may return an image without an id or url.
			$image_setting = is_array( $settings['image'] ) ? $settings['image'] : array();
			$image_id      = absint( $image_setting['id'] ?? 0 );
			$image_url     = esc_url_raw( (string) ( $image_setting['url'] ?? '' ) );

			// A Media Library file that was deleted.
			if ( $image_id && ! get_post( $image_id ) ) {
				return;
			}

			// A file that isn't an image (e.g. a PDF from a dynamic tag) is shown from its URL, like an image with no Media Library file.
			$image_id = $image_id && wp_attachment_is_image( $image_id ) ? $image_id : 0;

			// No image, or a URL WordPress won't print (javascript:, data:).
			if ( ! $image_id && '' === $image_url ) {
				return;
			}

			// Helper_Functions::get_image_data() would also build an image the logo never uses.
			$image = array(
				'id'         => $image_id,
				'url'        => $image_url,
				'alt'        => $image_setting['alt'] ?? '',
				// The visible title already names the logo: an empty alt avoids reading the name twice.
				'decorative' => '' !== self::get_plain_text( $settings['logo_heading'] ),
			);

			// Required by print_logo_image(): it prints the logo at these dimensions and doesn't work them out itself.
			if ( $image_id && 'custom' !== $settings['image_size_size'] ) {
				$image += self::get_registered_size_logo_data( $settings, $image_id );
			}

			// A <source> with no width (its size isn't known) takes the <img>'s: the original's would blow up a small device logo.
			$device_logo_sources         = self::get_device_logo_sources( $settings );
			$device_sources              = $device_logo_sources['html'];
			$image['has_unsized_source'] = $device_logo_sources['has_unsized'];

			if ( $device_sources ) {
				echo '<picture>' . $device_sources; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_device_logo_sources().
			}

			self::print_logo_image( $settings, $image );

			if ( $device_sources ) {
				echo '</picture>';
			}
		} elseif ( 'lottie' === $type ) {

			// No animation URL: print nothing, so it counts as no logo (no empty box).
			if ( '' === trim( (string) $settings['lottie_url'] ) ) {
				return;
			}

			$this->add_render_attribute(
				'lottie_wrapper',
				array(
					'class'               => 'premium-lottie-animation',
					'data-lottie-url'     => $settings['lottie_url'],
					'data-lottie-loop'    => $settings['lottie_loop'],
					'data-lottie-reverse' => $settings['lottie_reverse'],
				)
			);

			$this->add_graphic_aria( 'lottie_wrapper', $settings, array() );

			?>
				<div <?php $this->print_render_attribute_string( 'lottie_wrapper' ); ?>></div>
			<?php
		} else {

			$svg_code   = ! empty( $settings['svg_code'] ) ? $settings['svg_code'] : self::get_svg_file_markup( $settings['svg'] );
			$svg_markup = self::sanitize_logo_svg( $svg_code );

			// Markup with no <svg> left after sanitizing (only text or removed tags) is no logo, so the text can show instead.
			if ( false !== stripos( $svg_markup, '<svg' ) ) :

				$svg_image = self::get_shown_svg_file( $settings );

				$svg_id = self::claim_svg_id( $svg_image );

				if ( '' !== $svg_id ) {
					$this->add_render_attribute( 'svg_container', 'id', $svg_id );
				}

				$this->add_render_attribute( 'svg_container', 'class', 'premium-logo-svg' );

				if ( $draw_svg ) {

					$this->add_render_attribute(
						'svg_container',
						array(
							'class'            => 'premium-svg-drawer',
							'data-svg-reverse' => $settings['lottie_reverse'],
							'data-svg-loop'    => $settings['lottie_loop'],
							'data-svg-sync'    => $settings['svg_sync'],
							'data-svg-hover'   => $settings['svg_hover'],
							'data-svg-fill'    => $settings['svg_color'],
							'data-svg-frames'  => $settings['frames'],
							'data-svg-yoyo'    => $settings['svg_yoyo'],
							'data-svg-point'   => $settings['lottie_reverse'] ? $settings['end_point']['size'] : $settings['start_point']['size'],
						)
					);
				}

				// SVG code falls back to the site name for its label.
				$this->add_graphic_aria( 'svg_container', $settings, $svg_image );
				?>
					<div <?php $this->print_render_attribute_string( 'svg_container' ); ?> >
					<?php echo $svg_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitize_logo_svg() returns wp_kses-sanitized SVG markup. ?>

					</div>
					<?php
				endif;
		}
	}

	/**
	 * Print the logo <img>. Core prints a registered size at the logo's dimensions, with srcset and sizes.
	 * A Custom size, or an image with no Media Library file, is printed by hand.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param array $settings widget settings.
	 * @param array $image    the logo image, built by print_logo_graphic():
	 *                        - id, url, alt: the Image control value;
	 *                        - decorative: true when a visible title names the logo (empty alt);
	 *                        - has_unsized_source: a device <source> has no width (see get_device_logo_sources());
	 *                        - logo_dimensions, logo_display_width (0 when unknown) and logo_sizes ('' when unset),
	 *                          for a registered size, from get_registered_size_logo_data().
	 */
	private static function print_logo_image( $settings, $image ) {

		$size = $settings['image_size_size'];
		$html = '';

		$has_retina = ! empty( $settings['image_2x']['url'] );

		$image_sizes   = get_intermediate_image_sizes(); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.get_intermediate_image_sizes_get_intermediate_image_sizes -- size names to find the file shown; not a VIP site.
		$image_sizes[] = 'full';

		if ( ! empty( $image['id'] ) && in_array( $size, $image_sizes, true ) ) {

			$image_attr = array(
				'class' => "attachment-$size size-$size",
				'alt'   => self::get_logo_alt( $image ),
			);

			$image_size = $image['logo_dimensions'] ? $image['logo_dimensions'] : $size;

			if ( $has_retina ) {
				$srcset_1x = self::is_original_only( $image['id'], $image['logo_dimensions'] ) ? wp_get_attachment_url( $image['id'] ) : self::with_same_shape_image_files(
					function () use ( $image, $size ) {
						// Only a wider logo needs another file than the chosen one.
						$display_dimensions = $image['logo_display_width'] > $image['logo_dimensions'][0]
							? self::get_registered_size_dimensions( $image['id'], $size, wp_get_attachment_metadata( $image['id'] ), $image['logo_display_width'] )
							: $image['logo_dimensions'];

						return wp_get_attachment_image_url( $image['id'], $display_dimensions );
					}
				);

				$image_attr['srcset'] = self::get_retina_logo_srcset( $srcset_1x, $settings['image_2x'] );
			} else {
				// Passing the srcset keeps core from building it a second time. An empty one
				// can't be passed: core builds it again and finds the same single file.
				$image_attr += array_filter( self::get_logo_srcset( $image['id'], $image['logo_dimensions'], $image['logo_sizes'] ) );
			}

			if ( apply_filters( 'pa_layers_lazyload', false ) ) {
				$image_attr['loading'] = false;
			}

			$html = self::with_same_shape_image_files(
				function () use ( $image, $image_size, $image_attr ) {
					return wp_get_attachment_image( $image['id'], $image_size, false, $image_attr );
				}
			);
		} else {

			$image_src = Group_Control_Image_Size::get_attachment_image_src( $image['id'], 'image_size', $settings );
			$image_src = $image_src ? $image_src : $image['url'];

			if ( ! empty( $image_src ) ) {

				// The values typed in the Custom fields, kept even when another size is chosen.
				$typed_dimension = $settings['image_size_custom_dimension'];

				// Printing the file's dimensions reserves the logo's box before it loads. This branch also takes a size that
				// is no longer registered or an image with no Media Library file: only a Custom size has its own file, so
				// the typed values count only when Custom is the chosen size.
				$custom_size_dimension = 'custom' === $size ? $typed_dimension : array();

				list( $width, $height ) = $has_retina || $image['has_unsized_source']
					? self::get_custom_size_file_dimensions( $image['id'], $custom_size_dimension )
					: self::get_shown_file_dimensions( $image['id'], $size, $custom_size_dimension );

				// With Retina the browser may show either file, so the typed values keep the original as large as it has
				// always been, whatever the size. The typed height may be another shape (hidden Custom values) and
				// `height: auto` ignores it once the file loads: with a typed width, the file's own shape gives the
				// height when it is known, else the typed height is kept (an image inserted from a URL).
				// A typed height with no width is printed alone and reserves no box.
				if ( ! $width && $has_retina ) {
					$width = (int) $typed_dimension['width'];

					$height = self::get_custom_size_file_dimensions( $image['id'], array( 'width' => $width ) )[1];
					$height = $height ? $height : (int) $typed_dimension['height'];
				}

				$size_attr  = $width ? ' width="' . $width . '"' : '';
				$size_attr .= $height ? ' height="' . $height . '"' : '';

				$srcset = $has_retina ? ' srcset="' . self::get_retina_logo_srcset( esc_url( $image_src ), $settings['image_2x'] ) . '"' : '';

				// No title attribute: the alt or the visible title names the logo.
				$html = sprintf( '<img src="%s" alt="%s"%s%s />', esc_url( $image_src ), esc_attr( self::get_logo_alt( $image ) ), $srcset, $size_attr );
			}
		}

		echo wp_kses( $html, self::get_logo_img_tags() );
	}

	/**
	 * Post HTML plus the <img> attributes core prints. Elementor's extended list would strip decoding and
	 * fetchpriority, and the logo is often the page's largest image.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @return array wp_kses() allowed tags.
	 */
	private static function get_logo_img_tags() {

		$tags = wp_kses_allowed_html( 'post' );

		$tags['img'] += array_fill_keys( array( 'srcset', 'sizes', 'decoding', 'fetchpriority' ), true );

		return $tags;
	}

	/**
	 * Alt text of a logo image: the Media Library alt, else the alt typed for a URL image, else the site
	 * name, else "Logo". Never the caption or the file title.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param array $image logo data (see print_logo_image()): only id, alt and decorative are read.
	 *
	 * @return string alt text, not escaped; empty when decorative.
	 */
	private static function get_logo_alt( $image ) {

		if ( ! empty( $image['decorative'] ) ) {
			return '';
		}

		$alt = ! empty( $image['id'] ) ? get_post_meta( $image['id'], '_wp_attachment_image_alt', true ) : ( $image['alt'] ?? '' );

		$alt = trim( wp_strip_all_tags( (string) $alt ) );
		$alt = '' !== $alt ? $alt : trim( get_bloginfo( 'name' ) );

		// A blank Site Title would leave the logo, and the link around it, with no name.
		return '' !== $alt ? $alt : __( 'Logo', 'premium-addons-for-elementor' );
	}

	/**
	 * Markup of an SVG logo that isn't read from the local disk, fetched by URL and cached for a day.
	 * Free and Pro share the cache, named by the URL and the attachment's last edit.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param string $url           SVG URL.
	 * @param int    $attachment_id Attachment ID, 0 for a plain URL.
	 *
	 * @return string SVG markup, empty when the URL doesn't return an SVG.
	 */
	private static function get_remote_logo_svg( $url, $attachment_id ) {

		$modified  = $attachment_id ? get_post_modified_time( 'U', true, $attachment_id ) : '';
		$cache_key = 'premium_logo_svg_' . md5( $url . '|' . $attachment_id . '|' . $modified );
		$markup    = get_transient( $cache_key );

		if ( false === $markup ) {
			// The URL is whatever the editor typed, so private and internal hosts are refused.
			// One byte past the cap is read, because a larger file is cut at the limit and would pass as a whole one.
			$response = wp_safe_remote_get( $url, array( 'limit_response_size' => MB_IN_BYTES + 1 ) );
			$body     = is_wp_error( $response ) ? '' : wp_remote_retrieve_body( $response );

			$too_large = strlen( $body ) > MB_IN_BYTES;

			// Not an error page, a web page with icons, a non-SVG file, or a file over the cap.
			$is_svg = 200 === wp_remote_retrieve_response_code( $response ) && ! $too_large && false !== stripos( $body, '<svg' ) && ! preg_match( '/<html[\s>]/i', $body );
			$markup = $is_svg ? $body : '';

			set_transient( $cache_key, $markup, '' !== $markup || $too_large ? DAY_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
		}

		return $markup;
	}

	/**
	 * The wrapper id, premium-svg-{attachment id}, which custom CSS may target. Only the first logo of a file
	 * on the page gets it, because two elements can't share an id.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param array $svg the SVG file shown (id, url), empty for pasted SVG code.
	 *
	 * @return string the id, or empty for an SVG with no attachment or one already printed.
	 */
	private static function claim_svg_id( $svg ) {

		static $claimed = array();

		$attachment_id = absint( $svg['id'] ?? 0 );

		if ( ! $attachment_id || isset( $claimed[ $attachment_id ] ) ) {
			return '';
		}

		$claimed[ $attachment_id ] = true;

		return 'premium-svg-' . $attachment_id;
	}

	/**
	 * SVG logo markup with scripts, event handlers and unknown tags removed.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param string $svg SVG markup.
	 *
	 * @return string Sanitized SVG markup.
	 */
	private static function sanitize_logo_svg( $svg ) {

		// CorelDRAW wraps its <style> rules in CDATA, which wp_kses() removes with the rules. Unwrapped first, so the content is still sanitized.
		$svg = str_replace( array( '<![CDATA[', ']]>' ), '', $svg );

		// wp_kses() strips data: from href but not from xlink:href, so embedded raster images move to xlink:href.
		$svg = preg_replace( '#(<image\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*?\s)href(?=\s*=\s*["\']data:image/(?:png|jpe?g|gif|webp);base64,)#i', '$1xlink:href', $svg );

		return Helper_Functions::sanitize_svg( $svg, self::get_logo_svg_tags() );
	}

	/**
	 * SVG tags and attributes exported logos need on top of Helper_Functions::sanitize_svg()'s list,
	 * such as gradients, masks, filters, reused symbols and animations.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @return array wp_kses() allowed tags.
	 */
	private static function get_logo_svg_tags() {

		$shape_attributes = array( 'transform', 'opacity', 'fill-opacity', 'stroke-opacity', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'clip-path', 'mask', 'filter' );
		$inherited        = array( 'fill-rule', 'clip-rule', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'opacity', 'fill-opacity', 'stroke-opacity', 'color' );
		$animation        = array( 'attributename', 'attributetype', 'type', 'values', 'from', 'to', 'by', 'begin', 'dur', 'end', 'repeatcount', 'repeatdur', 'fill', 'calcmode', 'keytimes', 'keysplines', 'additive', 'accumulate' );
		$gradient         = array( 'id', 'gradientunits', 'gradienttransform', 'spreadmethod', 'href', 'xlink:href' );
		$primitive        = array( 'x', 'y', 'width', 'height', 'in', 'result', 'color-interpolation-filters', 'class', 'id', 'style' );
		$transfer         = array( 'type', 'tablevalues', 'slope', 'intercept', 'amplitude', 'exponent', 'offset' );
		$lighting         = array( 'surfacescale', 'kernelunitlength', 'lighting-color' );

		$tags = array_fill_keys( array( 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'text' ), $shape_attributes );

		$tags += array(
			'svg'            => array( 'version', 'x', 'y', 'preserveaspectratio', 'xml:space' ),
			'lineargradient' => array_merge( $gradient, array( 'x1', 'y1', 'x2', 'y2' ) ),
			'radialgradient' => array_merge( $gradient, array( 'cx', 'cy', 'r', 'fx', 'fy', 'fr' ) ),
			'stop'           => array( 'offset', 'stop-color', 'stop-opacity', 'class', 'style' ),
			'use'            => array( 'href', 'xlink:href', 'x', 'y', 'width', 'height', 'transform', 'fill', 'class', 'id', 'style' ),
			'symbol'         => array( 'id', 'viewbox', 'preserveaspectratio', 'class' ),
			'mask'           => array( 'id', 'x', 'y', 'width', 'height', 'maskunits', 'maskcontentunits' ),
			'clippath'       => array( 'clippathunits', 'transform' ),
			'pattern'        => array( 'id', 'x', 'y', 'width', 'height', 'viewbox', 'preserveaspectratio', 'patternunits', 'patterncontentunits', 'patterntransform', 'href', 'xlink:href' ),
			'filter'         => array( 'id', 'x', 'y', 'width', 'height', 'filterunits', 'primitiveunits', 'color-interpolation-filters' ),
		);

		$tags += array_fill_keys( array( 'animate', 'animatetransform' ), $animation );
		$tags += array_fill_keys( array( 'femerge', 'fetile' ), $primitive );
		$tags += array_fill_keys( array( 'fefunca', 'fefuncr', 'fefuncg', 'fefuncb' ), $transfer );

		$tags += array(
			'feblend'             => array_merge( $primitive, array( 'in2', 'mode' ) ),
			'fecolormatrix'       => array_merge( $primitive, array( 'type', 'values' ) ),
			'fecomponenttransfer' => $primitive,
			'fecomposite'         => array_merge( $primitive, array( 'in2', 'operator', 'k1', 'k2', 'k3', 'k4' ) ),
			'feconvolvematrix'    => array_merge( $primitive, array( 'order', 'kernelmatrix', 'divisor', 'bias', 'targetx', 'targety', 'edgemode', 'kernelunitlength', 'preservealpha' ) ),
			'fediffuselighting'   => array_merge( $primitive, $lighting, array( 'diffuseconstant' ) ),
			'fespecularlighting'  => array_merge( $primitive, $lighting, array( 'specularconstant', 'specularexponent' ) ),
			'fedisplacementmap'   => array_merge( $primitive, array( 'in2', 'scale', 'xchannelselector', 'ychannelselector' ) ),
			'fedropshadow'        => array_merge( $primitive, array( 'dx', 'dy', 'stddeviation', 'flood-color', 'flood-opacity' ) ),
			'feflood'             => array_merge( $primitive, array( 'flood-color', 'flood-opacity' ) ),
			'fegaussianblur'      => array_merge( $primitive, array( 'stddeviation', 'edgemode' ) ),
			'feimage'             => array_merge( $primitive, array( 'href', 'xlink:href', 'preserveaspectratio', 'crossorigin' ) ),
			'femergenode'         => array( 'in' ),
			'femorphology'        => array_merge( $primitive, array( 'operator', 'radius' ) ),
			'feoffset'            => array_merge( $primitive, array( 'dx', 'dy' ) ),
			'feturbulence'        => array_merge( $primitive, array( 'basefrequency', 'numoctaves', 'seed', 'stitchtiles', 'type' ) ),
			'fedistantlight'      => array( 'azimuth', 'elevation' ),
			'fepointlight'        => array( 'x', 'y', 'z' ),
			'fespotlight'         => array( 'x', 'y', 'z', 'pointsatx', 'pointsaty', 'pointsatz', 'specularexponent', 'limitingconeangle' ),
		);

		// Exporters set these once on a parent element and the shapes inherit them.
		foreach ( array( 'svg', 'g', 'use', 'symbol' ) as $tag ) {
			$tags[ $tag ] = array_merge( $tags[ $tag ], $inherited );
		}

		foreach ( $tags as $tag => $attributes ) {
			$tags[ $tag ] = array_fill_keys( $attributes, array() );
		}

		return $tags;
	}

	/**
	 * Width and height a logo image is shown at: the chosen size's width, with the original's shape,
	 * so a cropped size such as Thumbnail keeps the logo's shape.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param int    $image_id Attachment ID.
	 * @param string $size     Registered image size name.
	 * @param array  $meta     Attachment metadata.
	 * @param int    $width    Width to use instead of the size's width.
	 *
	 * @return int[]|false width and height, false for Full and unknown sizes.
	 */
	private static function get_registered_size_dimensions( $image_id, $size, $meta, $width = 0 ) {

		if ( 'full' === $size || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return false;
		}

		if ( ! $width ) {
			$src = wp_get_attachment_image_src( $image_id, $size );

			if ( ! $src ) {
				return false;
			}

			$width = (int) $src[1];
		}

		$width = min( $width, (int) $meta['width'] );

		return array( $width, (int) round( $width * $meta['height'] / $meta['width'] ) );
	}

	/**
	 * The srcset and sizes of a logo image shown at the given dimensions. sizes comes from Image Sizing,
	 * else from core. Some logos list only the original file (see is_original_only()).
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param int         $image_id   Attachment ID.
	 * @param int[]|false $dimensions from get_registered_size_dimensions().
	 * @param string      $sizes      sizes from Image Sizing, or empty.
	 *
	 * @return string[] srcset (empty for a single file) and sizes (empty with no srcset or only the original).
	 */
	private static function get_logo_srcset( $image_id, $dimensions, $sizes ) {

		if ( self::is_original_only( $image_id, $dimensions ) ) {
			return array(
				'srcset' => (string) wp_get_attachment_url( $image_id ),
				'sizes'  => '',
			);
		}

		return self::with_same_shape_image_files(
			function () use ( $image_id, $dimensions, $sizes ) {
				$srcset = (string) wp_get_attachment_image_srcset( $image_id, $dimensions );

				// A single file has no srcset, so it needs no sizes.
				if ( '' === $srcset ) {
					$sizes = '';
				} elseif ( '' === $sizes ) {
					$sizes = (string) wp_get_attachment_image_sizes( $image_id, $dimensions );
				}

				return array(
					'srcset' => $srcset,
					'sizes'  => $sizes,
				);
			}
		);
	}

	/**
	 * Whether a logo lists only its original file: a resized GIF can lose its animation, and a logo with no
	 * dimensions has none to pick files by.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param int         $image_id   Attachment ID.
	 * @param int[]|false $dimensions from get_registered_size_dimensions().
	 *
	 * @return bool
	 */
	private static function is_original_only( $image_id, $dimensions ) {
		return ! $dimensions || self::is_gif( $image_id );
	}

	/**
	 * Srcset of a logo with a Retina image: the shown file for 1x, the Retina file for 2x.
	 * A Media Library Retina file is found by its ID, so its URL follows a domain change or a CDN.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param string $src_1x URL of the shown file, escaped by the caller as its output needs.
	 * @param array  $retina Retina Logo control value (id, url).
	 *
	 * @return string srcset value.
	 */
	private static function get_retina_logo_srcset( $src_1x, $retina ) {

		$retina_url = ! empty( $retina['id'] ) ? wp_get_attachment_image_url( $retina['id'], 'full' ) : false;

		return $src_1x . ' 1x, ' . esc_url( $retina_url ? $retina_url : $retina['url'] ) . ' 2x';
	}

	/**
	 * Width and height of the file Elementor shows for a logo: the one made for the Custom values, else the
	 * original or a file left by a size that is no longer registered.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param int    $image_id         Attachment ID.
	 * @param string $size             image size name, or custom.
	 * @param array  $custom_dimension width and height typed in the control, empty when the size isn't custom.
	 *
	 * @return int[] width and height, or two 0s when the file's size is not known.
	 */
	private static function get_shown_file_dimensions( $image_id, $size, $custom_dimension ) {

		$dimensions = self::get_custom_size_file_dimensions( $image_id, $custom_dimension );

		// With no ID, core reads the global $post: an attachment page's image.
		if ( ! $image_id || array_filter( $dimensions ) ) {
			return $dimensions;
		}

		$src = wp_get_attachment_image_src( $image_id, 'custom' === $size ? 'full' : $size );

		return $src ? array( $src[1], $src[2] ) : $dimensions;
	}

	/**
	 * Width and height of the file Elementor makes for a Custom Image Resolution, with decimals cut as it does.
	 * Neither is returned for an image that isn't in the Media Library, because its size isn't known.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param int   $image_id         Attachment ID.
	 * @param array $custom_dimension width and height typed in the control.
	 *
	 * @return int[] width and height, or two 0s when the file's size is not known.
	 */
	private static function get_custom_size_file_dimensions( $image_id, $custom_dimension ) {

		$meta = $image_id ? wp_get_attachment_metadata( $image_id ) : false;

		if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return array( 0, 0 );
		}

		$width  = (int) ( $custom_dimension['width'] ?? 0 );
		$height = (int) ( $custom_dimension['height'] ?? 0 );

		$aspect_ratio = $meta['width'] / $meta['height'];

		if ( $width && ! $height ) {
			$height = (int) ( $width / $aspect_ratio );
		} elseif ( $height && ! $width ) {
			$width = (int) ( $height * $aspect_ratio );
		}

		return array( $width, $height );
	}

	/**
	 * Whether an attachment is a GIF. GIF logos always use the original file:
	 * resized copies can lose the animation.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param int $image_id Attachment ID.
	 *
	 * @return bool
	 */
	private static function is_gif( $image_id ) {
		return 'image/gif' === get_post_mime_type( $image_id );
	}

	/**
	 * Run a core image function for a logo without resized GIFs and files of another shape, so core falls
	 * back to the original and not to the cropped Thumbnail.
	 *
	 * @access private
	 * @since 4.11.132
	 *
	 * @param callable $callback calls the core image function.
	 *
	 * @return mixed what $callback returns.
	 */
	private static function with_same_shape_image_files( $callback ) {

		$skip_other_shape_files = static function ( $data, $post_id, $size ) {

			if ( is_array( $size ) && ! empty( $data['width'] ) && ( self::is_gif( $post_id ) || ! wp_image_matches_ratio( $data['width'], $data['height'], $size[0], $size[1] ) ) ) {
				return false;
			}

			return $data;
		};

		add_filter( 'image_get_intermediate_size', $skip_other_shape_files, 10, 3 );

		try {
			return call_user_func( $callback );
		} finally {
			remove_filter( 'image_get_intermediate_size', $skip_other_shape_files, 10 );
		}
	}
}
