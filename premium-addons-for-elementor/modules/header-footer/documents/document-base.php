<?php
/**
 * Header & Footer Builder: Document Base.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Documents;

use Elementor\Controls_Manager;
use Elementor\Core\Base\Document;
use Elementor\Modules\PageTemplates\Module as Page_Templates;
use Elementor\Plugin;
use Elementor\Repeater;
use PremiumAddons\Modules\Header_Footer\Items\Overlap;
use PremiumAddons\Modules\Header_Footer\Items\Post_Type;
use PremiumAddons\Modules\Header_Footer\Editor\Publish_Dialog;
use PremiumAddons\Modules\Header_Footer\Admin\Row_Actions;
use PremiumAddons\Modules\Header_Footer\Items\Rules;
use PremiumAddons\Modules\Header_Footer\Editor\Search;
use PremiumAddons\Modules\Header_Footer\Editor\Search_Control;
use PremiumAddons\Modules\Header_Footer\Compatibility\Translation;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Document_Base.
 *
 * @since 4.11.132
 */
abstract class Document_Base extends Document {

	// Document class by type, Headers first.
	const CLASSES = array(
		Header::TYPE => Header::class,
		Footer::TYPE => Footer::class,
	);

	const PANEL_CATEGORY = 'premium-header-footer';

	// The "Where it shows" rows. Never stored in the page settings: Rules keeps the one copy.
	const RULES_CONTROL = 'pa_rules';

	// Elementor's editor treats a document's only repeater as the document's children, and adds the page's own
	// elements to the same list. A saved row then opens wired to an element: blank, and deaf to changes.
	// A second repeater, always empty and never shown, turns that off.
	const SECOND_REPEATER = 'pa_rules_second_repeater';

	// Not Elementor's own hidden class: Elementor removes that one each time it draws a control with no condition.
	const HIDDEN_CLASS = 'pa-hf-hidden-control';

	// The live items the user chose to Replace in the publish dialog. Never stored in the page settings.
	const REPLACE_CONTROL = 'pa_replace';

	// Elementor 4.4 treats a save refused with 409 as a change made elsewhere and shows no message, so a refused
	// publish uses 400.
	const SAVE_CONFLICT_STATUS = 400;

	/**
	 * Names of the widgets the Header & Footer panel category lists.
	 *
	 * @return string[]
	 */
	abstract protected static function get_panel_widget_names();

	/**
	 * Get Properties.
	 *
	 * @return array
	 */
	public static function get_properties() {
		$properties = parent::get_properties();

		$properties['cpt']                       = array( Post_Type::POST_TYPE );
		$properties['show_in_finder']            = false;
		$properties['support_kit']               = true;
		$properties['support_wp_page_templates'] = true;

		return $properties;
	}

	/**
	 * Get Editor Panel Config.
	 *
	 * @return array
	 */
	public static function get_editor_panel_config() {
		$config = parent::get_editor_panel_config();

		$config['widgets_settings'] = static::get_panel_widgets_settings();

		return $config;
	}

	/**
	 * No "Have a look" link: Elementor then skips its own published toast, which would repeat the publish dialog's.
	 *
	 * @return string
	 */
	protected function get_have_a_look_url() {
		return '';
	}

	/**
	 * Puts the Header & Footer category first, so the panel opens on it.
	 *
	 * @return array
	 */
	protected static function get_editor_panel_categories() {
		$categories = array(
			self::PANEL_CATEGORY => array(
				'title'  => esc_html__( 'Header & Footer', 'premium-addons-for-elementor' ),
				'active' => true,
			),
		);

		return $categories + parent::get_editor_panel_categories();
	}

	/**
	 * Sends the categories of every widget a header or footer lists. The editor keeps them between
	 * documents in one session, so a widget gets the panel category only when this document lists it.
	 *
	 * @return array
	 */
	private static function get_panel_widgets_settings() {
		$listed   = static::get_panel_widget_names();
		$names    = array_unique( array_merge( Header::get_panel_widget_names(), Footer::get_panel_widget_names() ) );
		$settings = array();

		foreach ( $names as $name ) {
			$widget = Plugin::$instance->widgets_manager->get_widget_types( $name );

			if ( ! $widget ) {
				continue;
			}

			$categories = $widget->get_categories();

			if ( in_array( $name, $listed, true ) ) {
				$categories[] = self::PANEL_CATEGORY;
			}

			$settings[ $name ] = array( 'categories' => $categories );
		}

		return $settings;
	}

	/**
	 * Saves the document. A new one opens in Elementor Canvas, so it shows on its own.
	 *
	 * Publishing needs a Show On place and no overlap the user did not Replace, checked before anything is written.
	 *
	 * @param array $data Document data.
	 * @return bool
	 * @throws \Exception When publishing without a Show On place or with an overlap; Elementor shows the message.
	 */
	public function save( $data ) {
		// An autosave is a draft of a live item: its rows stay in its own page settings and nothing live changes.
		$is_autosave = $this->is_autosave();
		$post_id     = $this->get_main_id();

		// A translation shows where its original does, so it keeps no rules and passes no place or overlap check.
		$has_own_rules = ! Translation::is_translation( $post_id );

		if ( ! $has_own_rules ) {
			unset( $data['settings'][ self::RULES_CONTROL ] );
		}

		$sends_rows = isset( $data['settings'][ self::RULES_CONTROL ] );
		$rules      = $sends_rows ? Rules::rows_to_rules( $data['settings'][ self::RULES_CONTROL ] ) : Rules::get( $post_id );
		$status     = isset( $data['settings']['post_status'] ) ? $data['settings']['post_status'] : get_post_status( $post_id );

		if ( $has_own_rules && ! $is_autosave && self::STATUS_PUBLISH === $status && ! Rules::has_show_rule( $rules ) ) {
			throw new \Exception( esc_html__( 'Choose at least one place under "Show On" in Settings before publishing.', 'premium-addons-for-elementor' ), 400 );
		}

		$replace_ids = wp_parse_id_list( isset( $data['settings'][ self::REPLACE_CONTROL ] ) ? $data['settings'][ self::REPLACE_CONTROL ] : array() );
		unset( $data['settings'][ self::REPLACE_CONTROL ], $data['settings'][ self::SECOND_REPEATER ] );

		$write = function () use ( $data, $rules, $sends_rows, $is_autosave, $status, $post_id ) {
			if ( $sends_rows && ! $is_autosave ) {
				$this->save_rules( $rules );
				unset( $data['settings'][ self::RULES_CONTROL ] );
			}

			if ( empty( $data['settings']['template'] ) && ! $this->get_main_meta( '_wp_page_template' ) ) {
				$data['settings']['template'] = Page_Templates::TEMPLATE_CANVAS;
			}

			$saved = parent::save( $data );

			if ( $saved && self::STATUS_PUBLISH === $status ) {
				$this->undo_pending_for_a_publisher( $post_id );
			}

			return $saved;
		};

		if ( ! $has_own_rules || $is_autosave || ! in_array( $status, Row_Actions::LIVE_STATUSES, true ) ) {
			return $write();
		}

		// Checked on a first publish and when a live or scheduled item's rules change; an Update that keeps the
		// rules keeps what was decided when they were saved. Elementor sends a scheduled item's Update as "future".
		$checked_statuses = self::STATUS_PUBLISH === $status ? array( self::STATUS_PUBLISH ) : Row_Actions::LIVE_STATUSES;
		$saved            = Overlap::save_checked( $post_id, static::TYPE, $rules, $replace_ids, $checked_statuses, $write );

		if ( is_wp_error( $saved ) ) {
			self::refuse( $saved );
		}

		return $saved;
	}

	/**
	 * Stops the save with the refusal's message and status.
	 *
	 * @param \WP_Error $error Refusal.
	 * @throws \Exception Always; Elementor shows the message.
	 */
	private static function refuse( $error ) {
		$status = (int) $error->get_error_data()['status'];

		throw new \Exception( esc_html( $error->get_error_message() ), (int) ( 409 === $status ? self::SAVE_CONFLICT_STATUS : $status ) );
	}

	/**
	 * Publishes an item Elementor saved as "pending" although the user clicked Publish and may publish items.
	 *
	 * Elementor 4.4 turns Publish into "pending" for any user with edit_posts and without the generic publish_posts,
	 * before it checks this post type's own publish capability.
	 *
	 * @param int $post_id Item.
	 */
	private function undo_pending_for_a_publisher( $post_id ) {
		$can_publish = current_user_can( get_post_type_object( Post_Type::POST_TYPE )->cap->publish_posts );

		if ( $can_publish && 'pending' === get_post_status( $post_id ) ) {
			wp_publish_post( $post_id );
		}
	}

	/**
	 * Adds the "Where it shows" rows to the settings tab. They open on the stored rules.
	 */
	protected function register_controls() {
		parent::register_controls();

		$rules          = Rules::get( $this->get_main_id() );
		$inherited_line = Publish_Dialog::get_inherited_places( $this->get_main_id() );
		$lists          = array_combine( Rules::LISTS, array( __( 'Show On', 'premium-addons-for-elementor' ), __( 'Exclude', 'premium-addons-for-elementor' ) ) );
		$places         = Rules::get_place_options();

		$this->start_controls_section(
			'pa_rules_section',
			array(
				'label' => __( 'Where it shows', 'premium-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_SETTINGS,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'list',
			array(
				'label'   => __( 'Rule', 'premium-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $lists,
				'default' => Rules::LISTS[0],
			)
		);

		$repeater->add_control(
			'place',
			array(
				'label'   => __( 'Place', 'premium-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $places,
				'default' => Rules::ENTIRE_SITE,
			)
		);

		$repeater->add_control(
			'ids',
			array(
				'label'        => __( 'Chosen items', 'premium-addons-for-elementor' ),
				'description'  => __( 'Leave empty to include all of them. Posts in a term needs at least one term.', 'premium-addons-for-elementor' ),
				'type'         => Search_Control::TYPE,
				'multiple'     => true,
				'label_block'  => true,
				'default'      => array(),
				'place_titles' => Rules::get_chosen_titles( $rules ),
				'condition'    => array( 'place' => Search::get_searchable_places( array_keys( $places ) ) ),
			)
		);

		$this->add_control(
			self::RULES_CONTROL,
			array(
				'type'          => Controls_Manager::REPEATER,
				'fields'        => $repeater->get_controls(),
				'default'       => Rules::rules_to_rows( $rules ),
				'prevent_empty' => false,
				// Kept, hidden, for a translation: the editor scripts read these rows, and save() drops them.
				'classes'       => $inherited_line ? self::HIDDEN_CLASS : '',
				'title_field'   => '<# var paRules = ' . wp_json_encode(
					array(
						'lists'  => $lists,
						'places' => $places,
					)
				) . '; #>{{ paRules.lists[ list ] }}: {{ paRules.places[ place ] || place }}',
			)
		);

		$this->add_control(
			'pa_rules_summary',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => $inherited_line ? '<p class="pa-hf-inherited">' . esc_html( $inherited_line ) . '</p>' : '<p class="pa-hf-summary" aria-live="polite"></p><p class="elementor-control-field-description">' . esc_html__( 'Saved with Publish or Update. The same rows appear in the publish dialog.', 'premium-addons-for-elementor' ) . '</p>',
			)
		);

		$this->add_control(
			self::REPLACE_CONTROL,
			array(
				'type'    => Controls_Manager::HIDDEN,
				'default' => '',
			)
		);

		$this->add_control(
			self::SECOND_REPEATER,
			array(
				'type'          => Controls_Manager::REPEATER,
				'fields'        => array(),
				'default'       => array(),
				'prevent_empty' => false,
				'classes'       => self::HIDDEN_CLASS,
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Saves the rules through Rules, which checks them as a whole. A refused change stops the whole save.
	 *
	 * @param mixed $rules Rules made from the rows the editor sent.
	 * @throws \Exception When Rules refuses the change; Elementor shows the message.
	 */
	private function save_rules( $rules ) {
		$saved = Rules::save( $this->get_main_id(), $rules );

		if ( is_wp_error( $saved ) ) {
			self::refuse( $saved );
		}
	}

	/**
	 * Get Type.
	 *
	 * @return string
	 */
	public static function get_type() {
		return static::TYPE;
	}
}
