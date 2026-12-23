<?php
/**
 * Dashboard notice for the Christmas sale.
 *
 * Expects $premium_xmas_notice with title, desc, button and link.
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
		<strong class="pa-notice-title"><?php echo esc_html( $premium_xmas_notice['title'] ); ?></strong>
		<span class="pa-notice-desc"><?php echo esc_html( $premium_xmas_notice['desc'] ); ?></span>
	</div>
	<div class="pa-notice-actions">
		<a class="button button-primary" href="<?php echo esc_url( $premium_xmas_notice['link'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $premium_xmas_notice['button'] ); ?></a>
	</div>
</div>
