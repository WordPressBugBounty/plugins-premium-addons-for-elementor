<?php
/**
 * Class: Display_Conditions
 * Name : Display Conditions
 * Slug : display-conditions
 */

namespace PremiumAddons\Addons;

// PremiumAddons Classes.
use PremiumAddons\Includes\Helper_Functions;
use PremiumAddons\Includes\PA_Controls_Handler;
use PremiumAddons\Includes\PA_Display_Conditions\Conditions\Return_Visitor;

// Elementor Classes.
use Elementor\Repeater;
use Elementor\Controls_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Display_Conditions
 *
 * @since 4.11.58
 * @access public
 * @package PremiumAddons\Addons
 */
class Display_Conditions {

	/**
	 * Load Script
	 *
	 * @var bool|null
	 */
	private static $load_script = null;

	/**
	 * Class object
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Whether the raw page data is being read from inside the post_content filter.
	 *
	 * @var bool
	 */
	private $reading_plain_text_data = false;

	/**
	 * Whether the raw page data is being read from inside the element cache filter.
	 *
	 * @var bool
	 */
	private $reading_cache_data = false;

	/**
	 * Constructor
	 */
	public function __construct() {

		add_action( 'elementor/element/section/section_advanced/after_section_end', array( $this, 'register_controls' ), 10 );
		add_action( 'elementor/element/column/section_advanced/after_section_end', array( $this, 'register_controls' ), 10 );
		add_action( 'elementor/element/common/_section_style/after_section_end', array( $this, 'register_controls' ), 10 );

		add_action( 'elementor/frontend/before_render', array( $this, 'check_script_enqueue' ) );

		add_action( 'elementor/element/container/section_layout/after_section_end', array( $this, 'register_controls' ), 10 );

		// Elementor renders every widget into post_content on save, outside the
		// should_render filters, so gated content would reach excerpts, feeds and search.
		add_filter( 'get_post_metadata', array( $this, 'filter_plain_text_data' ), 10, 4 );

		// Elementor's element cache stores one render of the page for every visitor,
		// so gated elements must be rendered on each request instead.
		add_filter( 'elementor/element/is_dynamic_content', array( $this, 'exclude_from_element_cache' ), 10, 2 );
		add_filter( 'get_post_metadata', array( $this, 'filter_forced_cache_data' ), 10, 4 );

		if ( function_exists( 'wp_add_cookie_info' ) ) {
			add_action( 'init', array( Return_Visitor::class, 'register_cookie_info' ) );
		}
	}

	/**
	 * Removes gated elements from the page data while Elementor builds post_content or Markdown.
	 *
	 * Neither runs the should_render filters, so gated content would leak into both.
	 *
	 * @since 4.11.128
	 * @access public
	 *
	 * @param mixed  $value     Short-circuit value, null to read the meta normally.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Whether a single value was requested.
	 *
	 * @return mixed
	 */
	public function filter_plain_text_data( $value, $object_id, $meta_key, $single ) {

		if ( '_elementor_data' !== $meta_key || null !== $value || $this->reading_plain_text_data ) {
			return $value;
		}

		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->dynamic_tags ) ) {
			return $value;
		}

		$is_plain_text = \Elementor\Core\DynamicTags\Manager::MODE_REMOVE === \Elementor\Plugin::$instance->dynamic_tags->get_parsing_mode();

		// Markdown pages and llms-full.txt are cached and served to every visitor.
		$is_markdown = class_exists( '\Elementor\Modules\MarkdownRender\Module' ) && \Elementor\Modules\MarkdownRender\Module::is_rendering_markdown();

		if ( ! $is_plain_text && ! $is_markdown ) {
			return $value;
		}

		$this->reading_plain_text_data = true;

		$data = get_post_meta( $object_id, '_elementor_data', true );

		$this->reading_plain_text_data = false;

		if ( is_string( $data ) && '' !== $data ) {
			$data = json_decode( $data, true );
		}

		if ( empty( $data ) || ! is_array( $data ) ) {
			return $value;
		}

		$filtered = $this->remove_gated_elements( $data );

		if ( $filtered === $data ) {
			return $value;
		}

		$filtered = wp_json_encode( $filtered );

		// get_metadata() returns the first item when a single value is requested.
		return array( $filtered );
	}

	/**
	 * Keeps gated elements out of Elementor's element cache.
	 *
	 * Dynamic elements are rendered on each request, so conditions are checked per visitor.
	 *
	 * @since 4.11.129
	 * @access public
	 *
	 * @param bool  $is_dynamic_content Whether the element output is dynamic.
	 * @param array $raw_data           Element raw data.
	 *
	 * @return bool
	 */
	public function exclude_from_element_cache( $is_dynamic_content, $raw_data ) {

		if ( 'yes' === ( $raw_data['settings']['pa_display_conditions_switcher'] ?? '' ) ) {
			return true;
		}

		return $is_dynamic_content;
	}

	/**
	 * Drops the "Active" cache setting from gated widgets on the frontend.
	 *
	 * Elementor reads it before the is_dynamic_content filter, so they would still be cached.
	 *
	 * @since 4.11.129
	 * @access public
	 *
	 * @param mixed  $value     Short-circuit value, null to read the meta normally.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Whether a single value was requested.
	 *
	 * @return mixed
	 */
	public function filter_forced_cache_data( $value, $object_id, $meta_key, $single ) {

		if ( '_elementor_data' !== $meta_key || null !== $value || $this->reading_cache_data || is_admin() ) {
			return $value;
		}

		if ( 'disable' === get_option( 'elementor_element_cache_ttl', '' ) ) {
			return $value;
		}

		$this->reading_cache_data = true;

		$data = get_post_meta( $object_id, '_elementor_data', true );

		$this->reading_cache_data = false;

		// Cheap check before decoding: both settings must be in the raw JSON.
		if ( ! is_string( $data ) || false === strpos( $data, '"_element_cache":"no"' ) || false === strpos( $data, '"pa_display_conditions_switcher":"yes"' ) ) {
			return $value;
		}

		$data = json_decode( $data, true );

		if ( empty( $data ) || ! is_array( $data ) ) {
			return $value;
		}

		$filtered = $this->remove_forced_cache( $data );

		if ( $filtered === $data ) {
			return $value;
		}

		// get_metadata() returns the first item when a single value is requested.
		return array( wp_json_encode( $filtered ) );
	}

	/**
	 * Removes the "Active" cache setting from elements with Display Conditions.
	 *
	 * @since 4.11.129
	 * @access private
	 *
	 * @param array $elements Elements data.
	 *
	 * @return array
	 */
	private function remove_forced_cache( $elements ) {

		foreach ( $elements as $index => $element ) {

			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( 'yes' === ( $element['settings']['pa_display_conditions_switcher'] ?? '' ) && 'no' === ( $element['settings']['_element_cache'] ?? '' ) ) {
				unset( $elements[ $index ]['settings']['_element_cache'] );
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$elements[ $index ]['elements'] = $this->remove_forced_cache( $element['elements'] );
			}
		}

		return $elements;
	}

	/**
	 * Removes elements with Display Conditions enabled, and everything inside them.
	 *
	 * @since 4.11.128
	 * @access private
	 *
	 * @param array $elements Elements data.
	 *
	 * @return array
	 */
	private function remove_gated_elements( $elements ) {

		$kept = array();

		foreach ( $elements as $element ) {

			if ( ! is_array( $element ) || 'yes' === ( $element['settings']['pa_display_conditions_switcher'] ?? '' ) ) {
				continue;
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = $this->remove_gated_elements( $element['elements'] );
			}

			$kept[] = $element;
		}

		return $kept;
	}

	/**
	 * Enqueue scripts.
	 *
	 * Registers required dependencies for the extension and enqueues them.
	 *
	 * @since 4.9.21
	 * @access public
	 */
	public function enqueue_scripts() {

		if ( ! wp_script_is( 'pa-dis-conditions', 'enqueued' ) ) {
			wp_enqueue_script( 'pa-dis-conditions' );
		}
	}

	/**
	 * Register PA Display Conditions controls.
	 *
	 * @access public
	 * @param object $element for current element.
	 */
	public function register_controls( $element ) {

		$element->start_controls_section(
			'section_pa_display_conditions',
			array(
				'label' => sprintf( '<i class="pa-extension-icon pa-dash-icon"></i> %s', __( 'Display Conditions', 'premium-addons-for-elementor' ) ),
				'tab'   => Controls_Manager::TAB_ADVANCED,
			)
		);

		$controls_obj = PA_Controls_Handler::get_instance();

		$options = PA_Controls_Handler::get_conditions();

		$options['acf'] = array(
			'label'   => __( 'ACF (PRO)', 'premium-addons-for-elementor' ),
			'options' => array(
				'acf_choice'  => __( 'Choice', 'premium-addons-for-elementor' ),
				'acf_text'    => __( 'Text', 'premium-addons-for-elementor' ),
				'acf_boolean' => __( 'True/False', 'premium-addons-for-elementor' ),
			),
		);

		$options['woocommerce'] = array(
			'label'   => __( 'WooCommerce (PRO)', 'premium-addons-for-elementor' ),
			'options' => array(
				'woo_cat_page'          => __( 'Current Category Page', 'premium-addons-for-elementor' ),
				'woo_product_cat'       => __( 'Current Product Category', 'premium-addons-for-elementor' ),
				'woo_product_price'     => __( 'Current Product Price', 'premium-addons-for-elementor' ),
				'woo_product_stock'     => __( 'Current Product Stock', 'premium-addons-for-elementor' ),
				'woo_orders'            => __( 'Purchased/In Cart Orders', 'premium-addons-for-elementor' ),
				'woo_category'          => __( 'Purchased/In Cart Categories', 'premium-addons-for-elementor' ),
				'woo_last_purchase'     => __( 'Last Purchase In Cart', 'premium-addons-for-elementor' ),
				'woo_total_price'       => __( 'Amount In Cart', 'premium-addons-for-elementor' ),
				'woo_cart_products'     => __( 'Products In Cart', 'premium-addons-for-elementor' ),
				'woo_purchase_products' => __( 'Purchased Products', 'premium-addons-for-elementor' ),
			),
		);

		$options = apply_filters( 'pa_display_conditions', $options );

		$element->add_control(
			'pa_display_conditions_switcher',
			array(
				'label'        => __( 'Enable Display Conditions', 'premium-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'render_type'  => 'ui',
				'prefix_class' => 'pa-display-conditions-',
			)
		);

		$element->add_control(
			'pa_display_action',
			array(
				'label'       => __( 'Action', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'show',
				'render_type' => 'none',
				'options'     => array(
					'show' => __( 'Show Element', 'premium-addons-for-elementor' ),
					'hide' => __( 'Hide Element', 'premium-addons-for-elementor' ),
				),
				'condition'   => array(
					'pa_display_conditions_switcher' => 'yes',
				),
			)
		);

		$element->add_control(
			'pa_display_when',
			array(
				'label'       => __( 'Display When', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'any',
				'render_type' => 'none',
				'options'     => array(
					'any' => __( 'Any Condition is Met', 'premium-addons-for-elementor' ),
					'all' => __( 'All Conditions Are Met', 'premium-addons-for-elementor' ),
				),
				'condition'   => array(
					'pa_display_conditions_switcher' => 'yes',
				),
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'pa_condition_key',
			array(
				'label'       => __( 'Type', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'groups'      => $options,
				'default'     => 'browser',
				'label_block' => true,
			)
		);

		$options_conditions = apply_filters(
			'pa_pro_display_conditions',
			array(
				'url_string',
				'url_referer',
				'shortcode',
				'woo_orders',
				'woo_cat_page',
				'woo_category',
				'woo_product_price',
				'woo_product_stock',
				'woo_product_cat',
				'woo_last_purchase',
				'woo_total_price',
				'woo_purchase_products',
				'woo_cart_products',
				'acf_choice',
				'acf_text',
				'acf_boolean',
			)
		);

		$get_pro = Helper_Functions::get_campaign_link( 'https://premiumaddons.com/pro', 'conditions-addon', 'wp-editor', 'get-pro' );

		$repeater->add_control(
			'display_conditions_notice',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => __( 'This option is available in Premium Addons Pro. ', 'premium-addons-for-elementor' ) . '<a href="' . esc_url( $get_pro ) . '" target="_blank">' . __( 'Upgrade now!', 'premium-addons-for-elementor' ) . '</a>',
				'content_classes' => 'papro-upgrade-notice',
				'condition'       => array(
					'pa_condition_key' => $options_conditions,
				),
			)
		);

		$controls_obj->add_repeater_source_controls( $repeater );

		$repeater->add_control(
			'pa_condition_operator',
			array(
				'type'        => Controls_Manager::SELECT,
				'default'     => 'is',
				'label_block' => true,
				'options'     => array(
					'is'  => __( 'Is', 'premium-addons-for-elementor' ),
					'not' => __( 'Is Not', 'premium-addons-for-elementor' ),
				),
				'condition'   => array(
					'pa_condition_key!' => $options_conditions,
				),
			)
		);

		$repeater->add_control(
			'pa_condition_validate',
			array(
				'label'       => __( 'Compare', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'default',
				'label_block' => true,
				'options'     => array(
					'default' => __( 'Default', 'premium-addons-for-elementor' ),
					'after'   => __( 'After', 'premium-addons-for-elementor' ),
					'before'  => __( 'Before', 'premium-addons-for-elementor' ),
				),
				'condition'   => array(
					'pa_condition_key'      => 'date',
					'pa_condition_operator' => 'is',
				),
			)
		);

		$controls_obj->add_repeater_compare_controls( $repeater );

		$repeater->add_control(
			'pa_condition_timezone',
			array(
				'label'       => 'Timezone',
				'type'        => Controls_Manager::SELECT,
				'default'     => 'server',
				'label_block' => true,
				'options'     => array(
					'local'  => __( 'Local Time', 'premium-addons-for-elementor' ),
					'server' => __( 'Server Timezone', 'premium-addons-for-elementor' ),
				),
				'condition'   => array(
					'pa_condition_key' => array( 'date_range', 'time_range', 'date', 'day' ),
				),
			)
		);

		$fields = $this->without_editor_render( $repeater->get_controls() );

		$element->add_control(
			'pa_condition_repeater',
			array(
				'label'         => __( 'Conditions', 'premium-addons-for-elementor' ),
				'type'          => Controls_Manager::REPEATER,
				'label_block'   => true,
				'render_type'   => 'none',
				'fields'        => $fields,
				'title_field'   => '<# print( pa_condition_key.replace(/_/g, " ").split(" ").map((s) => s.charAt(0).toUpperCase() + s.substring(1)).join(" ")) #>',
				'prevent_empty' => false,
				'condition'     => array(
					'pa_display_conditions_switcher' => 'yes',
				),
			)
		);

		$this->add_helpful_information( $element );

		$element->end_controls_section();
	}

	/**
	 * Stop repeater fields from re-rendering the element in the editor.
	 *
	 * Conditions are only evaluated on the frontend, so editing them changes nothing on the canvas.
	 *
	 * @since 4.11.114
	 * @access private
	 * @param array $fields repeater controls.
	 *
	 * @return array
	 */
	private function without_editor_render( $fields ) {

		foreach ( $fields as $key => $field ) {
			$fields[ $key ]['render_type'] = 'none';
		}

		return $fields;
	}

	/**
	 * Add Help & Docs
	 *
	 * @since 4.9.39
	 * @access private
	 * @param object $element for current element.
	 *
	 * @return void
	 */
	private function add_helpful_information( $element ) {

		$element->add_control(
			'pa_condition_info',
			array(
				'label'     => __( 'Help & Docs', 'premium-addons-for-elementor' ),
				'separator' => 'before',
				'type'      => Controls_Manager::HEADING,
				'condition' => array(
					'pa_display_conditions_switcher' => 'yes',
				),
			)
		);

		$docs = array(
			'https://premiumaddons.com/docs/elementor-display-conditions-tutorial/' => __( 'Getting started »', 'premium-addons-for-elementor' ),
			'https://www.youtube.com/watch?v=ydv343MTf4w/' => __( 'Check the video tutorial »', 'premium-addons-for-elementor' ),
			'https://premiumaddons.com/docs/elementor-editor-not-loading-with-display-conditions/' => __( 'Fix editor not loading with Display Conditions enabled »', 'premium-addons-for-elementor' ),
			'https://premiumaddons.com/docs/how-to-show-hide-element-based-on-browser-elementor-display-conditions/' => __( 'Show/Hide Element Based on Browser »', 'premium-addons-for-elementor' ),
			'https://premiumaddons.com/docs/how-to-show-hide-element-on-specific-time-range-elementor-display-conditions/' => __( 'Show/Hide Element Based on Time Range »', 'premium-addons-for-elementor' ),
			'https://premiumaddons.com/docs/how-to-show-hide-element-with-location-elementor-display-conditions/' => __( 'Show/Hide Element Based on Location »', 'premium-addons-for-elementor' ),
		);

		$doc_index = 1;
		foreach ( $docs as $url => $title ) {

			$doc_url = Helper_Functions::get_campaign_link( $url, 'conditions-addon', 'wp-editor', 'get-support' );

			$element->add_control(
				'pa_condition_doc_' . $doc_index,
				array(
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => sprintf( '<a href="%s" target="_blank">%s</a>', esc_url( $doc_url ), esc_html( $title ) ),
					'content_classes' => 'editor-pa-doc',
					'condition'       => array(
						'pa_display_conditions_switcher' => 'yes',
					),
				)
			);

			++$doc_index;

		}
	}

	/**
	 * Check Script Enqueue
	 *
	 * Check if the script files should be loaded.
	 *
	 * @since 4.9.21
	 * @access public
	 *
	 * @param object $element for current element.
	 */
	public function check_script_enqueue( $element ) {

		if ( self::$load_script ) {
			return;
		}

		if ( 'yes' === $element->get_settings( 'pa_display_conditions_switcher' ) ) {

			$this->enqueue_scripts();

			self::$load_script = true;

			remove_action( 'elementor/frontend/before_render', array( $this, 'check_script_enqueue' ) );
		}
	}

	/**
	 * Returns an instance of this class.
	 *
	 * @access public
	 */
	public static function get_instance() {

		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
