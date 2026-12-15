# Custom widgets: site content

A custom widget that shows site content (posts, pages, custom post types, terms, WooCommerce products, ACF fields, Elementor templates) is a dynamic widget. It needs Premium Addons Pro and the **Build dynamic data widgets** switch in Premium Addons → AI Abilities → Build.

## Gate

- `premium_addons_not_initialized_dynamic_widgets_papro`: Pro is not active. Relay the message and upgrade link to the user, and offer a static alternative when one fits.
- `premium_addons_not_initialized_dynamic_widgets_switch`: Pro is active but the switch is off. Point the user to the switch.
- Published dynamic widgets keep working without Pro; only create and update are refused. `premium-addons-list-custom-widgets` and `premium-addons-get-custom-widget` mark them with `dynamic: true`.

## Rules

- Read site content only through the helpers below. Direct queries, ACF functions, shortcodes and Elementor template rendering are rejected; the error names the helper to use.
- Every dynamic widget calls `add_dynamic_query_section()` (posts, products, terms) or a field/template picker, so the user changes what it shows in the Elementor panel without code. Never hard-code IDs.
- Helpers return published content only and at most 50 items. Escape every value you print, inside the output statement itself (`echo esc_html( $title );`); a value escaped earlier into a variable is rejected.
- `get_permalink()`, `get_the_title()`, `get_the_post_thumbnail()` and `wp_get_attachment_image()` work on the items the helpers return.

## Helpers

Call them on `$this`. Controls go in `register_controls()`, reads in `render()`.

| Helper                                                                    | Use                                                                                                                                                                                                                 |
| ------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `add_dynamic_query_section( array( 'source' => 'post', 'number' => 6 ) )` | Adds the Query section: source (post types, `product` with WooCommerce, `pa_terms` for terms), taxonomy filters, include/exclude, number, order, offset. Opens its own section.                                     |
| `get_dynamic_posts()`                                                     | `WP_Post[]` for the Query section.                                                                                                                                                                                  |
| `get_dynamic_products()`                                                  | `WC_Product[]` when the source is `product`; empty without WooCommerce.                                                                                                                                             |
| `get_dynamic_terms()`                                                     | `WP_Term[]` when the source is `pa_terms`.                                                                                                                                                                          |
| `add_acf_field_control( $id, $label, array( 'image' ) )`                  | ACF field picker limited to the listed types: text, textarea, number, url, email, wysiwyg, image, gallery, select, checkbox, radio, true_false, date_picker, date_time_picker. Shows a notice when ACF is inactive. |
| `get_acf_value( $id, $post_id = null )`                                   | Value of the picked field for the current post or a listed post's ID; options-page fields resolve on their own. Image and gallery return an array of attachment IDs. `null` when ACF or the field is gone.          |
| `add_template_control( $id, $label, $repeater = null )`                   | Elementor template picker; pass a `Repeater` to add it to each item.                                                                                                                                                |
| `print_elementor_template( $template_id )`                                | Prints a saved template. Prints nothing for drafts or private templates.                                                                                                                                            |

Check `$settings['post_type_filter']` to know which getter to call when one widget supports several sources.

## Example: template carousel

```php
protected function register_controls() {
	$this->start_controls_section( 'slides_section', array( 'label' => esc_html__( 'Slides', 'premium-addons-for-elementor' ) ) );
	$repeater = new \Elementor\Repeater();
	$this->add_template_control( 'template', esc_html__( 'Template', 'premium-addons-for-elementor' ), $repeater );
	$this->add_control( 'slides', array( 'label' => esc_html__( 'Slides', 'premium-addons-for-elementor' ), 'type' => \Elementor\Controls_Manager::REPEATER, 'fields' => $repeater->get_controls() ) );
	$this->end_controls_section();
}

protected function render() {
	$settings = $this->get_settings_for_display();
	echo '<div class="my-carousel">';
	foreach ( $settings['slides'] as $slide ) {
		echo '<div class="my-carousel__slide">';
		$this->print_elementor_template( $slide['template'] );
		echo '</div>';
	}
	echo '</div>';
}
```

The carousel effect itself (scroll snap, arrows, autoplay) goes in the widget's CSS and JavaScript.
