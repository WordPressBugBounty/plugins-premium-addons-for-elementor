<?php
/**
 * Header & Footer Builder: Page Caches.
 *
 * @package PA
 */

namespace PremiumAddons\Modules\Header_Footer\Compatibility;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Purges the full-page caches of the cache plugins the builder knows, through their public functions and hooks.
 *
 * @since 4.11.132
 */
class Page_Caches {

	/**
	 * Best-effort purge of every known page cache. A cache plugin that is not installed is skipped.
	 *
	 * @return void
	 */
	public static function purge() {

		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache(); // WP Super Cache.
		}

		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all(); // W3 Total Cache.
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain(); // WP Rocket.
		}

		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache(); // SiteGround Optimizer.
		}

		do_action( 'litespeed_purge_all' ); // LiteSpeed Cache listens on this.
	}
}
