<?php
/**
 * Header & Footer Builder: Output.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Frontend;

use Elementor\Plugin;
use PremiumAddons\Includes\Helper_Functions;
use PremiumAddons\Modules\Header_Footer\Compatibility\Elementor_Pro;
use PremiumAddons\Modules\Header_Footer\Compatibility\Theme_State;
use PremiumAddons\Modules\Header_Footer\Items\Item_Index;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Items\Resolver;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Shows the winning header and footer in place of the theme's own. Classic themes keep their layout wrappers;
 * block themes have only their header and footer template parts replaced.
 *
 * @since 4.11.132
 */
class Output {

	// On themes without its locations, Elementor Pro takes over both parts at priority 10 when it shows either one
	// (theme-support.php:62-65), such as its footer next to our header. Our header runs after it, so it lands inside
	// the document Elementor Pro opened; our footer runs before it, so it is captured before Elementor Pro calls
	// wp_footer().
	const HEADER_PRIORITY = 11;

	const FOOTER_PRIORITY = 9;

	// After Elementor's own frontend styles (20), so an item's CSS overrides them, as Elementor Pro's theme parts do.
	const ASSETS_PRIORITY = 21;

	const TEMPLATE_PART_BLOCK = 'core/template-part';

	// Our own ID: whether the theme prints #content is only known after the header, in its page templates.
	const SKIP_LINK_TARGET = 'pa-content';

	// Elementor's .screen-reader-text keeps a clip that the themes' and WordPress's focus rules do not reset.
	const SKIP_LINK_FOCUS_STYLE = '.pa-skip-link:focus{clip:auto;clip-path:none;width:auto;height:auto;overflow:visible;top:5px;left:5px;z-index:100000;padding:15px 23px;background:#fff;color:#000}';

	// Printed by the document start or by the theme's footer, never as a layout wrapper.
	const DOCUMENT_TAGS = array( 'HTML', 'HEAD', 'BODY' );

	// WP_HTML_Tag_Processor reads each of these with its closing tag as one token, so they are never left open.
	const SELF_CONTAINED_TAGS = array( 'SCRIPT', 'TEXTAREA', 'TITLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'STYLE', 'XMP' );

	/**
	 * Class object
	 *
	 * @var Output|null
	 */
	private static $instance = null;

	/**
	 * Parts already shown in this request, so a second get_header() or get_footer() call prints nothing.
	 *
	 * @var string[]
	 */
	private $shown = array();

	/**
	 * The item that shows for each part on this page, or null, once it is known.
	 *
	 * @var array
	 */
	private $items = array();

	/**
	 * Each part's rendered markup, once it is rendered.
	 *
	 * @var string[]
	 */
	private $rendered = array();

	/**
	 * Rendered footer waiting for the theme's wp_footer() call.
	 *
	 * @var string|null
	 */
	private $footer = null;

	/**
	 * Output buffer level that holds the theme's footer markup.
	 *
	 * @var int
	 */
	private $footer_buffer_level = 0;

	/**
	 * Constructor.
	 */
	private function __construct() {
		if ( is_admin() ) {
			return;
		}

		add_action( 'get_header', array( $this, 'print_header' ), self::HEADER_PRIORITY, 2 );
		add_action( 'get_footer', array( $this, 'capture_footer' ), self::FOOTER_PRIORITY );
		add_filter( 'pre_render_block', array( $this, 'replace_template_part' ), 10, 2 );
		add_action( 'wp_body_open', array( $this, 'print_fallback_header' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'render_before_head' ), self::ASSETS_PRIORITY );
	}

	/**
	 * Renders the parts this page is about to show while the head is still open, so their styles and scripts
	 * load there. Nothing renders on a page that shows no item, so it loads none of their files.
	 */
	public function render_before_head() {
		if ( wp_is_block_theme() ) {
			$parts = $this->needs_fallback_header() ? array( Theme_State::HEADER ) : array();
		} else {
			// A theme that loads its header goes on to load its footer.
			$parts = doing_action( 'get_header' ) ? array( Theme_State::HEADER, Theme_State::FOOTER ) : array();
		}

		foreach ( $parts as $part ) {
			if ( null !== $this->get_item( $part ) ) {
				$this->get_rendered( $part );
			}
		}

		// Elementor enqueues its own frontend styles only on pages built with it.
		if ( $this->rendered ) {
			Plugin::$instance->frontend->enqueue_styles();
		}
	}

	/**
	 * Block themes: shows the winning item in place of each template part of the header or footer area.
	 *
	 * @param string|null $pre_render Markup that replaces the block, or null to render it.
	 * @param array       $block      Parsed block.
	 * @return string|null
	 */
	public function replace_template_part( $pre_render, $block ) {
		if ( null !== $pre_render || self::TEMPLATE_PART_BLOCK !== $block['blockName'] || ! wp_is_block_theme() || wp_is_serving_rest_request() ) {
			return $pre_render;
		}

		// Asked before the part's area: finding the area costs a query, and most sites have no item.
		$parts = array_filter( array( Theme_State::HEADER, Theme_State::FOOTER ), array( $this, 'get_item' ) );
		$part  = $parts ? self::get_template_part_area( $block ) : '';

		if ( ! in_array( $part, $parts, true ) ) {
			return $pre_render;
		}

		// A second part of the same area is the theme's header or footer too, so it goes without a second copy.
		if ( in_array( $part, $this->shown, true ) ) {
			return '';
		}

		$this->shown[] = $part;

		return self::wrap( $part, $this->get_rendered( $part ) );
	}

	/**
	 * Block themes: a template with no header part gets the header at the start of the body.
	 */
	public function print_fallback_header() {
		if ( ! $this->needs_fallback_header() ) {
			return;
		}

		$this->shown[] = Theme_State::HEADER;

		echo self::wrap( Theme_State::HEADER, $this->get_rendered( Theme_State::HEADER ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor's rendered document.
	}

	/**
	 * Whether a block template was rendered without a header part while an item is waiting to show as the header.
	 * Other templates, such as Elementor Canvas, show no header at all.
	 *
	 * @return bool
	 */
	private function needs_fallback_header() {
		return wp_is_block_theme()
			&& ! in_array( Theme_State::HEADER, $this->shown, true )
			&& wp_normalize_path( ABSPATH . WPINC . '/template-canvas.php' ) === wp_normalize_path( Elementor_Pro::get_recorded_template() )
			&& null !== $this->get_item( Theme_State::HEADER );
	}

	/**
	 * The area of the template part a block shows: header, footer or another. A part named header or footer with
	 * no area counts as that area.
	 *
	 * @param array $block Parsed template part block.
	 * @return string
	 */
	private static function get_template_part_area( $block ) {
		if ( empty( $block['attrs']['slug'] ) ) {
			return '';
		}

		$slug     = $block['attrs']['slug'];
		$theme    = isset( $block['attrs']['theme'] ) ? $block['attrs']['theme'] : get_stylesheet();
		$template = get_block_template( $theme . '//' . $slug, 'wp_template_part' );
		$area     = $template ? (string) $template->area : '';

		// WordPress reports a part as uncategorized when theme.json gives it no area, though its name says what it is.
		if ( WP_TEMPLATE_PART_AREA_UNCATEGORIZED === $area && in_array( $slug, array( Theme_State::HEADER, Theme_State::FOOTER ), true ) ) {
			return $slug;
		}

		return $area;
	}

	/**
	 * A rendered item inside its landmark element.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @param string $html Rendered item.
	 * @return string
	 */
	private static function wrap( $part, $html ) {
		return sprintf( '<%1$s%3$s>%2$s</%1$s>', $part, $html, Header_Effects::get_instance()->get_wrapper_attributes( $part ) );
	}

	/**
	 * Prints the winning header, then loads the theme's header file into a buffer and keeps only its layout wrappers.
	 *
	 * @param string|null $name Name of the specific header file.
	 * @param array       $args Arguments for the header file.
	 */
	public function print_header( $name, $args = array() ) {
		if ( ! $this->shows_on_classic_theme( Theme_State::HEADER ) ) {
			return;
		}

		// Another builder, or a theme that prints its head early, already opened the document.
		if ( ! did_action( 'wp_head' ) ) {
			$this->print_document_start();
		}

		printf( '<style>%s</style>', esc_html( self::SKIP_LINK_FOCUS_STYLE ) );
		printf( '<a class="skip-link screen-reader-text pa-skip-link" href="#%1$s">%2$s</a>', esc_attr( self::SKIP_LINK_TARGET ), esc_html__( 'Skip to content', 'premium-addons-for-elementor' ) );

		echo self::wrap( Theme_State::HEADER, $this->get_rendered( Theme_State::HEADER ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor's rendered document.

		$tags = $this->get_unbalanced_tags( $this->capture_theme_header( $name, $args ) );

		echo implode( '', $tags['opened'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rebuilt with escaped attributes.

		printf( '<div id="%s" tabindex="-1"></div>', esc_attr( self::SKIP_LINK_TARGET ) );
	}

	/**
	 * Renders the winning footer and starts buffering the theme's footer markup, which wp_footer() swaps for it.
	 * WordPress then loads the theme's footer file itself.
	 */
	public function capture_footer() {
		if ( ! $this->shows_on_classic_theme( Theme_State::FOOTER ) ) {
			return;
		}

		// Rendered before wp_footer(), so the scripts it enqueues are printed.
		$this->footer = $this->get_rendered( Theme_State::FOOTER );

		ob_start();
		$this->footer_buffer_level = ob_get_level();

		add_action( 'wp_footer', array( $this, 'swap_theme_footer' ), PHP_INT_MIN );
	}

	/**
	 * Drops the theme's footer markup, closes the layout wrappers it was going to close, and prints the winning footer.
	 */
	public function swap_theme_footer() {
		// Another buffer opened on top of ours would be swallowed with it.
		if ( null === $this->footer || ob_get_level() !== $this->footer_buffer_level ) {
			return;
		}

		$tags = $this->get_unbalanced_tags( (string) ob_get_clean() );

		echo implode( '', $tags['closed'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- closing tags of known element names.
		echo self::wrap( Theme_State::FOOTER, $this->footer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor's rendered document.

		$this->footer = null;
	}

	/**
	 * Whether a classic theme's standard header or footer call shows the item now. True once per part and request.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return bool
	 */
	private function shows_on_classic_theme( $part ) {
		if ( wp_is_block_theme() || in_array( $part, $this->shown, true ) || null === $this->get_item( $part ) ) {
			return false;
		}

		$this->shown[] = $part;

		return true;
	}

	/**
	 * The item that replaces the theme's part on this page, or null when the theme's part stays.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return int|null
	 */
	public function get_item( $part ) {
		if ( ! array_key_exists( $part, $this->items ) ) {
			$this->items[ $part ] = $this->find_item( $part );
		}

		return $this->items[ $part ];
	}

	/**
	 * Chooses the item for a part. The index is read first: with nothing published, no other check runs.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return int|null
	 */
	private function find_item( $part ) {
		$type       = Theme_State::TYPES[ $part ];
		$preview_id = Preview::get_item_id_of_type( $type );
		$items      = Item_Index::get_items( $type );

		if ( ( empty( $items ) && ! $preview_id ) || is_singular( Post_Type::POST_TYPE ) || ! Theme_State::can_show( $part ) || Elementor_Pro::shows_own( $part ) ) {
			return null;
		}

		// A preview shows the draft through the same output method, in place of the page's live item.
		if ( $preview_id ) {
			return $preview_id;
		}

		$item_id = Resolver::winner( $items, $this->get_page_places() );

		if ( ! $item_id || ! $this->can_render( $item_id, $type ) ) {
			return null;
		}

		$translation_id = Translation::for_current_language( $item_id );

		return $this->can_render( $translation_id, $type ) ? $translation_id : $item_id;
	}

	/**
	 * The part's item as markup, rendered once. Its CSS file and its widgets' files are enqueued as it renders;
	 * anything Elementor prints on the way, such as inline CSS, stays with the markup.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return string
	 */
	private function get_rendered( $part ) {
		if ( ! isset( $this->rendered[ $part ] ) ) {
			// A block theme renders its template before Elementor registers its frontend style, which carries an
			// item's CSS when Elementor prints CSS in the page. Elementor drops that CSS otherwise.
			if ( ! did_action( 'wp_enqueue_scripts' ) && ! wp_style_is( 'elementor-frontend', 'registered' ) ) {
				Plugin::$instance->frontend->register_styles();
			}

			ob_start();
			$html                    = Helper_Functions::render_elementor_template( $this->get_rendered_post_id( $part ), true, false );
			$this->rendered[ $part ] = ob_get_clean() . $html;

			Header_Effects::get_instance()->prepare( $part, $this->get_rendered_post_id( $part ) );
		}

		return $this->rendered[ $part ];
	}

	/**
	 * The post whose content shows for a part: the item, or the user's latest draft of it in a preview.
	 *
	 * @param string $part Theme_State::HEADER or Theme_State::FOOTER.
	 * @return int
	 */
	private function get_rendered_post_id( $part ) {
		$item_id = $this->get_item( $part );

		return Preview::get_item_id() === $item_id ? Preview::get_latest_draft_id( $item_id ) : $item_id;
	}

	/**
	 * The places the rules are matched against: the current page's, in every language.
	 *
	 * @return array
	 */
	public function get_page_places() {
		return Translation::places_in_every_language( $this->describe_page() );
	}

	/**
	 * Places the current page is, in the rule row shape. Pages no rule can name, such as author and date archives,
	 * are none, so only Entire site covers them.
	 *
	 * @return array
	 */
	private function describe_page() {
		$page   = array();
		$object = get_queried_object();

		if ( is_front_page() ) {
			$page[] = array( 'type' => 'front_page' );
		}

		// The blog page is also the posts archive, so a Posts archive rule covers it.
		if ( is_home() ) {
			$page[] = array( 'type' => 'blog' );
			$page[] = array(
				'type'    => Rules::ARCHIVE,
				'subtype' => 'post',
			);
		}

		if ( is_search() ) {
			$page[] = array( 'type' => 'search' );
		}

		if ( is_404() ) {
			$page[] = array( 'type' => 'not_found' );
		}

		if ( is_singular() && $object instanceof \WP_Post ) {
			$page[] = array(
				'type'    => Rules::SINGULAR,
				'subtype' => $object->post_type,
				'id'      => $object->ID,
			);

			$page = array_merge( $page, self::describe_terms_of( $object ) );
		} elseif ( is_post_type_archive() && $object instanceof \WP_Post_Type ) {
			$page[] = array(
				'type'    => Rules::ARCHIVE,
				'subtype' => $object->name,
			);
		} elseif ( ( is_category() || is_tag() || is_tax() ) && $object instanceof \WP_Term ) {
			$page[] = array(
				'type'    => Rules::TERM,
				'subtype' => $object->taxonomy,
				'id'      => $object->term_id,
			);
		}

		return $page;
	}

	/**
	 * One Posts in [term] place for each term the post has in each public taxonomy. Exact terms only.
	 *
	 * @param \WP_Post $post Post being viewed.
	 * @return array
	 */
	public static function describe_terms_of( $post ) {
		$places = array();

		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
			$terms = $taxonomy->public ? get_the_terms( $post, $taxonomy->name ) : false;

			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$places[] = array(
					'type'    => Rules::IN_TERM,
					'subtype' => $taxonomy->name,
					'id'      => $term->term_id,
				);
			}
		}

		return $places;
	}

	/**
	 * Whether the item is still a published header or footer of the type, in case the index is stale.
	 *
	 * @param int    $item_id Item.
	 * @param string $type    Documents\Header::TYPE or Documents\Footer::TYPE.
	 * @return bool
	 */
	private function can_render( $item_id, $type ) {
		return Post_Type::get_item_type( $item_id ) === $type && 'publish' === get_post_status( $item_id );
	}

	/**
	 * Prints the document head, opens the body and fires wp_body_open.
	 */
	private function print_document_start() {
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php if ( ! current_theme_supports( 'title-tag' ) ) : ?>
<title><?php echo wp_get_document_title(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by WordPress. ?></title>
		<?php endif; ?>
		<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
		<?php
		wp_body_open();
	}

	/**
	 * Loads the theme's header file into a buffer, as get_header() would, so WordPress does not load it again.
	 * The head and body-open hooks already ran, so they are emptied first.
	 *
	 * @param string|null $name Name of the specific header file.
	 * @param array       $args Arguments for the header file.
	 * @return string The theme's header markup.
	 */
	private function capture_theme_header( $name, $args ) {
		foreach ( array( 'wp_head', 'wp_body_open' ) as $hook ) {
			if ( did_action( $hook ) ) {
				remove_all_actions( $hook );
			}
		}

		$templates = array();

		if ( '' !== (string) $name ) {
			$templates[] = "header-{$name}.php";
		}

		$templates[] = 'header.php';

		ob_start();
		locate_template( $templates, true, true, $args );

		return (string) ob_get_clean();
	}

	/**
	 * The elements a markup fragment leaves open, rebuilt as opening tags, outermost first, and the closing tags it
	 * has for elements opened before it, in order.
	 *
	 * @param string $markup Markup fragment.
	 * @return array { opened: string[], closed: string[] }
	 */
	private function get_unbalanced_tags( $markup ) {
		$opened    = array();
		$closed    = array();
		$processor = new \WP_HTML_Tag_Processor( $markup );

		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = $processor->get_tag();

			if ( in_array( $tag, self::DOCUMENT_TAGS, true ) || in_array( $tag, self::SELF_CONTAINED_TAGS, true ) || \WP_HTML_Processor::is_void( $tag ) ) {
				continue;
			}

			if ( ! $processor->is_tag_closer() ) {
				$opened[] = array(
					'tag'  => $tag,
					'html' => $this->rebuild_opening_tag( $processor ),
				);
				continue;
			}

			$match = array_search( $tag, array_reverse( array_column( $opened, 'tag' ), true ), true );

			if ( false === $match ) {
				$closed[] = '</' . strtolower( $tag ) . '>';
			} else {
				$opened = array_slice( $opened, 0, $match );
			}
		}

		return array(
			'opened' => array_column( $opened, 'html' ),
			'closed' => $closed,
		);
	}

	/**
	 * The opening tag the processor stands on, with its attributes escaped again.
	 *
	 * @param \WP_HTML_Tag_Processor $processor Processor on an opening tag.
	 * @return string
	 */
	private function rebuild_opening_tag( $processor ) {
		$html = '<' . strtolower( $processor->get_tag() );

		foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $attribute ) {
			$value = $processor->get_attribute( $attribute );
			$html .= true === $value ? ' ' . esc_attr( $attribute ) : sprintf( ' %s="%s"', esc_attr( $attribute ), esc_attr( $value ) );
		}

		return $html . '>';
	}

	/**
	 * Creates and returns an instance of the class.
	 *
	 * @return Output
	 */
	public static function get_instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
}
