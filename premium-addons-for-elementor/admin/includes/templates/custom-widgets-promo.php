<?php
/**
 * AI Widget Builder tab for the free plugin. Shown while Premium Addons Pro is not active, or too old to run custom widgets.
 *
 * @package PremiumAddons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use PremiumAddons\Admin\Includes\Admin_Helper;
use PremiumAddons\Includes\Helper_Functions;

$premium_has_old_pro        = Helper_Functions::check_papro_version();
$premium_has_custom_widgets = 0 < Admin_Helper::get_custom_widgets_count();
$premium_cw_get_pro_link    = Helper_Functions::get_campaign_link( 'https://premiumaddons.com/pro/#get-pa-pro', 'free-ai-widget-builder', 'wp-dash', 'get-pro', 'free' );
$premium_cw_check_icon      = '<svg class="pa-license-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>';
$premium_cw_allowed_icons   = array(
	'svg'  => array(
		'class'        => true,
		'width'        => true,
		'height'       => true,
		'viewbox'      => true,
		'fill'         => true,
		'stroke'       => true,
		'stroke-width' => true,
		'aria-hidden'  => true,
	),
	'path' => array( 'd' => true ),
);

?>

<div class="pa-section-content">
	<div class="row">
		<div class="col-full">
			<div id="pa-custom-widgets-settings" class="pa-settings-tab">

				<?php if ( $premium_has_old_pro ) : ?>

					<div class="pa-section-info-wrap pa-license-full pa-custom-widgets-update">
						<div class="pa-custom-widgets-update-body">
							<span class="pa-custom-widgets-update-icon" aria-hidden="true">
								<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/></svg>
							</span>
							<div class="pa-section-info">
								<?php if ( $premium_has_custom_widgets ) : ?>
									<h4><?php esc_html_e( 'Update Premium Addons Pro to keep your custom widgets', 'premium-addons-for-elementor' ); ?></h4>
									<p><?php esc_html_e( 'Update Premium Addons Pro to keep your custom widgets showing. Your widgets stay saved.', 'premium-addons-for-elementor' ); ?></p>
								<?php else : ?>
									<h4><?php esc_html_e( 'Update Premium Addons Pro to build custom widgets', 'premium-addons-for-elementor' ); ?></h4>
									<p><?php esc_html_e( 'Your version of Premium Addons Pro doesn\'t include custom widgets yet. Update it to build them with AI.', 'premium-addons-for-elementor' ); ?></p>
								<?php endif; ?>
								<p class="pa-custom-widgets-update-version">
									<?php
									/* translators: 1: installed Premium Addons Pro version, 2: first Pro version that runs custom widgets. */
									echo esc_html( sprintf( __( 'Installed: Premium Addons Pro %1$s. Custom widgets need %2$s or newer.', 'premium-addons-for-elementor' ), PREMIUM_PRO_ADDONS_VERSION, '2.9.71' ) );
									?>
								</p>
							</div>
						</div>
						<a class="button pa-btn" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Go to updates', 'premium-addons-for-elementor' ); ?></a>
					</div>

				<?php else : ?>

					<?php if ( $premium_has_custom_widgets ) : ?>
						<div class="pa-custom-widgets-warning" role="status">
							<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3l10 18H2z"/><path d="M12 10v5"/><path d="M12 18h.01"/></svg>
							<p><?php esc_html_e( 'Your custom widgets need Premium Addons Pro to show on your pages. They stay saved and come back as soon as Pro is active.', 'premium-addons-for-elementor' ); ?></p>
						</div>
					<?php endif; ?>

					<div class="pa-section-info-wrap">
						<div class="pa-section-info">
							<div class="pa-license-heading">
								<h4><?php esc_html_e( 'Build custom widgets with AI', 'premium-addons-for-elementor' ); ?></h4>
								<span class="pa-license-offer"><?php esc_html_e( 'Pro', 'premium-addons-for-elementor' ); ?></span>
							</div>
							<p><?php esc_html_e( 'Describe the widget you need, and your AI assistant builds it for you, ready to use in Elementor, with its own controls and styling. Custom widgets are part of Premium Addons Pro.', 'premium-addons-for-elementor' ); ?></p>
							<ul class="pa-license-list pa-license-checks">
								<li><?php echo wp_kses( $premium_cw_check_icon, $premium_cw_allowed_icons ); ?><?php esc_html_e( 'Ask for it in plain words, no code to write', 'premium-addons-for-elementor' ); ?></li>
								<li><?php echo wp_kses( $premium_cw_check_icon, $premium_cw_allowed_icons ); ?><?php esc_html_e( 'Its own controls and styling in the Elementor panel', 'premium-addons-for-elementor' ); ?></li>
								<li><?php echo wp_kses( $premium_cw_check_icon, $premium_cw_allowed_icons ); ?><?php esc_html_e( 'Preview it as a draft, publish it when it looks right', 'premium-addons-for-elementor' ); ?></li>
							</ul>
						</div>

						<div class="pa-section-info-cta">
							<a class="button pa-btn" href="<?php echo esc_url( $premium_cw_get_pro_link ); ?>" target="_blank"><?php esc_html_e( 'Get Premium Addons Pro', 'premium-addons-for-elementor' ); ?></a>
						</div>
					</div>

					<div class="pa-section-info-wrap">
						<div class="pa-section-info">
							<h4><?php esc_html_e( 'How it works', 'premium-addons-for-elementor' ); ?></h4>
							<ol class="pa-license-list">
								<li><?php esc_html_e( 'Install and activate Premium Addons Pro. It runs alongside the free plugin.', 'premium-addons-for-elementor' ); ?></li>
								<li>
									<?php
									printf(
										/* translators: %s: link to the MCP Config & AI Abilities tab. */
										esc_html__( 'Connect your AI assistant from the %s tab.', 'premium-addons-for-elementor' ),
										'<a href="#tab=ai-abilities">' . esc_html__( 'MCP Config & AI Abilities', 'premium-addons-for-elementor' ) . '</a>'
									);
									?>
								</li>
								<li><?php esc_html_e( 'Ask it for the widget you need. It shows up under Custom Widgets in the Elementor panel.', 'premium-addons-for-elementor' ); ?></li>
							</ol>
						</div>

						<div class="pa-section-info-cta">
							<span class="pa-section-info-label"><?php esc_html_e( 'Pro adds the custom widget tools to your AI assistant.', 'premium-addons-for-elementor' ); ?></span>
						</div>
					</div>

				<?php endif; ?>

			</div>
		</div>
	</div>
</div> <!-- End Section Content -->
