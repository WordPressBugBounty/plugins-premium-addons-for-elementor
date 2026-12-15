<?php
/**
 * Base class used to attach revision-scoped assets to generated widgets.
 *
 * @package PremiumAddons
 */

namespace PremiumAddons\Includes\CustomWidgets;

use Elementor\Controls_Manager;
use PremiumAddons\Includes\Controls\Premium_Acf_Selector;
use PremiumAddons\Includes\Controls\Premium_Post_Filter;
use PremiumAddons\Includes\Helpers\ACF_Helper;
use PremiumAddons\Includes\Helpers\Query_Helper;
use PremiumAddons\Includes\Premium_Template_Tags;

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Generated widget base with Elementor-managed, per-widget asset dependencies.
 */
abstract class Generated_Widget_Base extends \Elementor\Widget_Base {

	/**
	 * Revision details keyed by generated class name.
	 *
	 * Elementor builds a new instance for every element on a page, so the details live on the
	 * class: each revision compiles to its own class name.
	 *
	 * @var array
	 */
	private static $revisions = array();

	/**
	 * Most items a dynamic query returns.
	 */
	const DYNAMIC_MAX_ITEMS = 50;

	/**
	 * Source value that lists taxonomy terms instead of posts.
	 */
	const DYNAMIC_TERMS_SOURCE = 'pa_terms';

	/**
	 * ACF field types a generated widget may read. Repeater and flexible content stay out of v1.
	 */
	const ACF_FIELD_TYPES = array( 'text', 'textarea', 'number', 'url', 'email', 'wysiwyg', 'image', 'gallery', 'select', 'checkbox', 'radio', 'true_false', 'date_picker', 'date_time_picker' );

	/**
	 * Attach the revision's asset handles and identity before Elementor registers this widget.
	 *
	 * @param string $style_handle  Style handle.
	 * @param string $script_handle Script handle.
	 * @param int    $post_id       Custom widget record ID.
	 * @param int    $revision      Revision number.
	 * @param string $kind          Revision kind.
	 * @return void
	 */
	public function set_custom_asset_handles( $style_handle, $script_handle, $post_id, $revision, $kind ) {
		self::$revisions[ static::class ] = array(
			'style'    => $style_handle,
			'script'   => $script_handle,
			'post_id'  => absint( $post_id ),
			'revision' => absint( $revision ),
			'kind'     => sanitize_key( $kind ),
		);
	}

	/**
	 * Read one detail of this class's revision.
	 *
	 * @param string $key Detail name.
	 * @return string|int
	 */
	private function get_revision_detail( $key ) {
		return isset( self::$revisions[ static::class ][ $key ] ) ? self::$revisions[ static::class ][ $key ] : '';
	}

	/**
	 * The generated widget's own render(), renamed by the loader so render() below can wrap it.
	 *
	 * @return void
	 */
	abstract protected function render_custom_widget();

	/**
	 * The generated widget's own get_title(), renamed by the loader. Fallback when the record has no title.
	 *
	 * Not abstract: classes compiled before this loader still define get_title() themselves.
	 *
	 * @return string
	 */
	protected function get_custom_widget_title() {
		return '';
	}

	/**
	 * Show the record title, so a rename reaches every revision without recompiling.
	 *
	 * @return string
	 */
	public function get_title() {
		$post_id = $this->get_revision_detail( 'post_id' );
		$title   = $post_id ? get_the_title( $post_id ) : '';

		return '' !== $title ? $title : $this->get_custom_widget_title();
	}

	/**
	 * The generated widget's own get_icon(), renamed by the loader. Elementor's default icon when it defines none.
	 *
	 * @return string
	 */
	protected function get_custom_widget_icon() {
		return parent::get_icon();
	}

	/**
	 * Add the class that shows the PA badge on the widget's panel icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return trim( $this->get_custom_widget_icon() . ' premium-custom-widget-icon' );
	}

	/**
	 * Catch widget render failures and report test results without breaking Elementor.
	 *
	 * @return void
	 */
	public function render() {
		$post_id  = $this->get_revision_detail( 'post_id' );
		$revision = $this->get_revision_detail( 'revision' );
		$kind     = $this->get_revision_detail( 'kind' );
		$is_test  = 'test' === $kind;

		if ( $is_test ) {
			Manager::start_test_revision_watch( $post_id, $revision );
		}

		try {
			$this->render_custom_widget();
			Manager::record_preview_result( $post_id, $revision, $kind );
		} catch ( \Throwable $error ) {
			Manager::record_preview_result( $post_id, $revision, $kind, $error->getMessage() );

			if ( $is_test ) {
				echo '<div class="pa-custom-widget-error">' . esc_html__( 'This custom widget could not render. Review its test status and error details before publishing.', 'premium-addons-for-elementor' ) . '</div>';
			}
		}

		Manager::end_test_revision_watch();
	}

	/**
	 * Return Elementor dependencies for this widget's CSS.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return $this->add_dependency( parent::get_style_depends(), $this->get_revision_detail( 'style' ) );
	}

	/**
	 * Return Elementor dependencies for this widget's JavaScript.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return $this->add_dependency( parent::get_script_depends(), $this->get_revision_detail( 'script' ) );
	}

	/**
	 * Post types a dynamic widget may list: public types except Elementor's floating buttons, products only with WooCommerce.
	 *
	 * @return array Post type name => label.
	 */
	private function get_dynamic_post_types() {
		$post_types = Query_Helper::get_posts_types();

		unset( $post_types['e-floating-buttons'] );

		if ( ! class_exists( 'WooCommerce' ) ) {
			unset( $post_types['product'] );
		}

		return $post_types;
	}

	/**
	 * Add the Query section: source, taxonomy and post filters, number, order and offset.
	 *
	 * Control IDs match the Blog widget so Query_Helper::get_query_args() reads them unchanged.
	 *
	 * @param array $args { source: default source, number: default item count }.
	 * @return void
	 */
	protected function add_dynamic_query_section( $args = array() ) {
		$args       = wp_parse_args(
			$args,
			array(
				'source' => 'post',
				'number' => 6,
			)
		);
		$post_types = $this->get_dynamic_post_types();
		$posts_only = array( 'post_type_filter!' => self::DYNAMIC_TERMS_SOURCE );

		$this->start_controls_section(
			'section_pa_dynamic_query',
			array(
				'label' => __( 'Query', 'premium-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'post_type_filter',
			array(
				'label'       => __( 'Source', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'label_block' => true,
				'options'     => $post_types + array( self::DYNAMIC_TERMS_SOURCE => __( 'Terms', 'premium-addons-for-elementor' ) ),
				'default'     => $args['source'],
				'separator'   => 'after',
			)
		);

		$this->add_control(
			'pa_dynamic_taxonomy',
			array(
				'label'       => __( 'Taxonomy', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'label_block' => true,
				'options'     => wp_list_pluck( get_taxonomies( array( 'public' => true ), 'objects' ), 'label' ),
				'default'     => 'category',
				'condition'   => array( 'post_type_filter' => self::DYNAMIC_TERMS_SOURCE ),
			)
		);

		$this->add_control(
			'pa_dynamic_hide_empty',
			array(
				'label'     => __( 'Hide Empty Terms', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes',
				'condition' => array( 'post_type_filter' => self::DYNAMIC_TERMS_SOURCE ),
			)
		);

		Query_Helper::add_taxonomy_filter_controls( $this, $post_types );

		$this->add_control(
			'posts_filter_rule',
			array(
				'label'       => __( 'Filter By Post Rule', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'post__not_in',
				'separator'   => 'before',
				'label_block' => true,
				'options'     => array(
					'post__in'     => __( 'Match Post', 'premium-addons-for-elementor' ),
					'post__not_in' => __( 'Exclude Post', 'premium-addons-for-elementor' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Control option value, not a query argument.
				),
				'condition'   => $posts_only,
			)
		);

		$this->add_control(
			'premium_blog_posts_exclude',
			array(
				'label'       => __( 'Posts', 'premium-addons-for-elementor' ),
				'type'        => Premium_Post_Filter::TYPE,
				'label_block' => true,
				'multiple'    => true,
				'source'      => 'post',
				'condition'   => array( 'post_type_filter' => 'post' ),
			)
		);

		$this->add_control(
			'custom_posts_filter',
			array(
				'label'       => __( 'Posts', 'premium-addons-for-elementor' ),
				'type'        => Premium_Post_Filter::TYPE,
				'render_type' => 'template',
				'label_block' => true,
				'multiple'    => true,
				'condition'   => array( 'post_type_filter!' => array( 'post', self::DYNAMIC_TERMS_SOURCE ) ),
			)
		);

		$this->add_control(
			'premium_blog_number_of_posts',
			array(
				'label'     => __( 'Number of Items', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'max'       => self::DYNAMIC_MAX_ITEMS,
				'default'   => $args['number'],
				'separator' => 'before',
			)
		);

		$this->add_control(
			'premium_blog_order_by',
			array(
				'label'       => __( 'Order By', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'label_block' => true,
				'options'     => array(
					'date'       => __( 'Date', 'premium-addons-for-elementor' ),
					'modified'   => __( 'Last Modified', 'premium-addons-for-elementor' ),
					'title'      => __( 'Title', 'premium-addons-for-elementor' ),
					'menu_order' => __( 'Menu Order', 'premium-addons-for-elementor' ),
					'rand'       => __( 'Random', 'premium-addons-for-elementor' ),
				),
				'default'     => 'date',
				'condition'   => $posts_only,
			)
		);

		$this->add_control(
			'premium_blog_order',
			array(
				'label'       => __( 'Order', 'premium-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'label_block' => true,
				'options'     => array(
					'DESC' => __( 'Descending', 'premium-addons-for-elementor' ),
					'ASC'  => __( 'Ascending', 'premium-addons-for-elementor' ),
				),
				'default'     => 'DESC',
			)
		);

		$this->add_control(
			'premium_blog_offset',
			array(
				'label'     => __( 'Offset', 'premium-addons-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 0,
				'min'       => 0,
				'condition' => $posts_only,
			)
		);

		$this->end_controls_section();
	}

	/**
	 * The item count chosen in the Query section, capped.
	 *
	 * @return int
	 */
	private function get_dynamic_number() {
		return min( max( 1, absint( $this->get_settings_for_display( 'premium_blog_number_of_posts' ) ) ), self::DYNAMIC_MAX_ITEMS );
	}

	/**
	 * WP_Query args for the Query section; null when the source is not an allowed post type.
	 *
	 * @return array|null
	 */
	private function get_dynamic_query_args() {
		$settings = $this->get_settings_for_display();
		$source   = isset( $settings['post_type_filter'] ) ? $settings['post_type_filter'] : '';

		// Query_Helper also accepts 'main' and 'related'; a generated widget lists only the allowed types.
		if ( ! array_key_exists( $source, $this->get_dynamic_post_types() ) ) {
			return null;
		}

		$args = Query_Helper::get_query_args(
			wp_parse_args(
				$settings,
				array(
					'widget_type'           => '',
					'active_cat'            => '',
					'filter_tabs_type'      => '',
					'posts_filter_rule'     => 'post__not_in',
					'premium_blog_order_by' => 'date',
					'premium_blog_order'    => 'DESC',
				)
			)
		);

		// No pagination in v1, so the offset needs no found_posts fix and the page is always the first.
		$args['offset'] = isset( $args['offset_to_fix'] ) ? absint( $args['offset_to_fix'] ) : 0;
		unset( $args['offset_to_fix'] );

		$args['paged']               = 1;
		$args['posts_per_page']      = $this->get_dynamic_number();
		$args['post_status']         = 'publish';
		$args['ignore_sticky_posts'] = true;
		$args['no_found_rows']       = true;

		return $args;
	}

	/**
	 * Published posts chosen in the Query section.
	 *
	 * @return \WP_Post[]
	 */
	protected function get_dynamic_posts() {
		$args = $this->get_dynamic_query_args();

		return $args ? ( new \WP_Query( $args ) )->posts : array();
	}

	/**
	 * Terms of the taxonomy chosen in the Query section, when its source is Terms.
	 *
	 * @return \WP_Term[]
	 */
	protected function get_dynamic_terms() {
		$settings = wp_parse_args(
			$this->get_settings_for_display(),
			array(
				'post_type_filter'      => '',
				'pa_dynamic_taxonomy'   => '',
				'pa_dynamic_hide_empty' => 'yes',
				'premium_blog_order'    => 'DESC',
			)
		);
		$taxonomy = $settings['pa_dynamic_taxonomy'];

		if ( self::DYNAMIC_TERMS_SOURCE !== $settings['post_type_filter'] || ! is_taxonomy_viewable( $taxonomy ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => 'yes' === $settings['pa_dynamic_hide_empty'],
				'number'     => $this->get_dynamic_number(),
				'orderby'    => 'name',
				'order'      => 'ASC' === $settings['premium_blog_order'] ? 'ASC' : 'DESC',
			)
		);

		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Visible, published WooCommerce products chosen in the Query section.
	 *
	 * @return array WC_Product objects; empty when WooCommerce is inactive or the source is not product.
	 */
	protected function get_dynamic_products() {
		$args = function_exists( 'wc_get_products' ) ? $this->get_dynamic_query_args() : null;

		if ( ! $args || 'product' !== $args['post_type'] ) {
			return array();
		}

		$args['fields'] = 'ids';
		$ids            = ( new \WP_Query( $args ) )->posts;

		if ( empty( $ids ) ) {
			return array();
		}

		return wc_get_products(
			array(
				'include'    => $ids,
				'status'     => 'publish',
				'visibility' => 'visible',
				'limit'      => count( $ids ),
				'orderby'    => 'post__in',
			)
		);
	}

	/**
	 * Add a control that picks an ACF field of the given types.
	 *
	 * @param string $id    Control ID.
	 * @param string $label Control label.
	 * @param array  $types ACF field types, limited to ACF_FIELD_TYPES. Empty allows all of them.
	 * @return void
	 */
	protected function add_acf_field_control( $id, $label, $types = array() ) {
		if ( ! class_exists( 'ACF' ) ) {
			$this->add_control(
				$id,
				array(
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'Activate Advanced Custom Fields to choose a field.', 'premium-addons-for-elementor' ),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
				)
			);
			return;
		}

		$types = $types ? array_intersect( (array) $types, self::ACF_FIELD_TYPES ) : self::ACF_FIELD_TYPES;

		$this->add_control(
			$id,
			array(
				'label'         => $label,
				'type'          => Premium_Acf_Selector::TYPE,
				'options'       => array(),
				'label_block'   => true,
				'multiple'      => false,
				'query_options' => array(
					'show_type'       => false,
					'show_field_type' => true,
					'show_group'      => true,
					'field_types'     => implode( ',', $types ),
				),
			)
		);
	}

	/**
	 * Read the ACF field chosen in a control created by add_acf_field_control().
	 *
	 * Image and gallery fields return attachment IDs as an array; other types return ACF's formatted value.
	 *
	 * @param string   $control_id Control ID.
	 * @param int|null $post_id    Post to read, such as a post from get_dynamic_posts(). Null reads the current post.
	 * @return mixed Null when ACF is inactive, the field is gone or not allowed, or the post is not public.
	 */
	protected function get_acf_value( $control_id, $post_id = null ) {
		$key = $this->get_settings_for_display( $control_id );

		if ( empty( $key ) || ! is_string( $key ) || ! function_exists( 'acf_get_field' ) ) {
			return null;
		}

		$field = acf_get_field( $key );

		if ( ! $field || ! in_array( $field['type'], self::ACF_FIELD_TYPES, true ) ) {
			return null;
		}

		if ( ACF_Helper::in_option_page( $field['parent'] ) ) {
			$post_id = 'option';
		} elseif ( null === $post_id ) {
			$post_id = get_the_ID();
		} elseif ( ! is_post_publicly_viewable( $post_id ) ) {
			return null;
		}

		if ( in_array( $field['type'], array( 'image', 'gallery' ), true ) ) {
			return array_values( array_filter( array_map( 'absint', (array) get_field( $key, $post_id, false ) ) ) );
		}

		return get_field( $key, $post_id );
	}

	/**
	 * Add a control that picks a saved Elementor template.
	 *
	 * @param string                         $id      Control ID.
	 * @param string                         $label   Control label.
	 * @param \Elementor\Controls_Stack|null $element Where to add it, such as a Repeater for one template per item. Defaults to this widget.
	 * @return void
	 */
	protected function add_template_control( $id, $label, $element = null ) {
		( $element ? $element : $this )->add_control(
			$id,
			array(
				'label'       => $label,
				'type'        => Premium_Post_Filter::TYPE,
				'label_block' => true,
				'multiple'    => false,
				'source'      => 'elementor_library',
			)
		);
	}

	/**
	 * Print a saved Elementor template. Prints nothing for a template the visitor cannot read, such as a draft.
	 *
	 * @param int $template_id Template ID, such as the value of a control from add_template_control().
	 * @return void
	 */
	protected function print_elementor_template( $template_id ) {
		$template_id = absint( $template_id );

		if ( $template_id && 'elementor_library' === get_post_type( $template_id ) ) {
			echo Premium_Template_Tags::getInstance()->get_template_content( $template_id, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor builder output.
		}
	}

	/**
	 * Append a revision asset handle to Elementor's dependency list.
	 *
	 * @param array  $dependencies Existing handles.
	 * @param string $handle       Revision handle, empty when the revision has no asset.
	 * @return array
	 */
	private function add_dependency( $dependencies, $handle ) {
		if ( $handle ) {
			$dependencies[] = $handle;
		}

		return array_values( array_unique( $dependencies ) );
	}
}
