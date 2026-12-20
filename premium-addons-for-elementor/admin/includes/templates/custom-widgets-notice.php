<?php
/**
 * Dashboard notice about custom widgets needing Premium Addons Pro.
 *
 * Expects $premium_cw_notice with title, button, link and external.
 *
 * @package PremiumAddons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="pa-notice-row">
	<img class="pa-notice-logo" src="<?php echo esc_url( PREMIUM_ADDONS_URL . 'admin/images/pa-logo-symbol.png' ); ?>" alt="" width="40" height="40">
	<div class="pa-notice-text">
		<span class="pa-notice-title"><?php echo esc_html( $premium_cw_notice['title'] ); ?></span>
	</div>
	<div class="pa-notice-actions">
		<a class="button button-primary" href="<?php echo esc_url( $premium_cw_notice['link'] ); ?>"<?php echo $premium_cw_notice['external'] ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $premium_cw_notice['button'] ); ?></a>
	</div>
</div>
