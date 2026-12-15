<?php
/**
 * MCP Connection Log.
 *
 * Records per user that an AI client completed an MCP handshake with this site,
 * and reports the current connection state to the dashboard.
 */

namespace PremiumAddons\Includes\Abilities;

// Block direct access to the file.
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Class Connection_Log.
 *
 * @since 4.11.74
 */
class Connection_Log {

	/**
	 * User meta holding the time that user last completed a handshake.
	 *
	 * @var string
	 */
	const META_KEY = 'pa_mcp_connection';

	/**
	 * Server ID registered in Bootstrap::register_server().
	 *
	 * @var string
	 */
	const SERVER_ID = 'premium-addons';

	/**
	 * Minimum seconds between two writes.
	 *
	 * @var int
	 */
	const WRITE_INTERVAL = 300;

	/**
	 * Name prefix of every application password the dashboard generates.
	 * Lives here, not in MCP_Settings: read on REST requests where the admin
	 * classes are not loaded.
	 *
	 * @since 4.11.108
	 *
	 * @var string
	 */
	const PASSWORD_PREFIX = 'Premium Addons MCP - ';

	/**
	 * A client connected as this user and a Premium Addons credential is still live.
	 *
	 * @var string
	 */
	const STATE_CONNECTED = 'connected';

	/**
	 * No client ever connected as this user.
	 *
	 * @var string
	 */
	const STATE_NONE = 'none';

	/**
	 * Hook the record and forget listeners.
	 *
	 * @return void
	 */
	public static function init() {

		// Record the handshake, and clear it when the user's last password is deleted.
		add_filter( 'mcp_adapter_initialize_response', array( __CLASS__, 'record' ), 10, 2 );
		add_action( 'wp_delete_application_password', array( __CLASS__, 'forget' ) );

		// MCP 2026-07-28 clients never send initialize; every client lists tools.
		add_filter( 'mcp_adapter_tools_list', array( __CLASS__, 'record' ), 10, 2 );
	}

	/**
	 * Record a completed MCP handshake.
	 *
	 * @param mixed                  $result Initialize result, passed through untouched.
	 * @param \WP\MCP\Core\McpServer $mcp    Server that handled the request.
	 * @return mixed Unmodified initialize result.
	 */
	public static function record( $result, $mcp ) {

		if ( self::SERVER_ID !== $mcp->get_server_id() ) {
			return $result;
		}

		$user_id = get_current_user_id();
		$now     = time();

		// Throttle repeated handshakes.
		if ( $now - self::get_user_connection( $user_id ) >= self::WRITE_INTERVAL ) {
			update_user_meta( $user_id, self::META_KEY, $now );
		}

		return $result;
	}

	/**
	 * Drop the connection record of a user who has no Premium Addons credential left.
	 *
	 * @param int $user_id User the password was deleted from.
	 * @return void
	 */
	public static function forget( $user_id ) {

		if ( self::has_own_credential( $user_id ) ) {
			return;
		}

		delete_user_meta( $user_id, self::META_KEY );
	}

	/**
	 * Whether a user holds something a Premium Addons MCP client could
	 * authenticate with: an application password not created by another MCP
	 * plugin, or a live OAuth token. An "Elementor MCP - …" or "Novamira…"
	 * password proves a connection elsewhere, not here.
	 *
	 * @since 4.11.107
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private static function has_own_credential( $user_id ) {

		foreach ( \WP_Application_Passwords::get_user_application_passwords( $user_id ) as $password ) {
			if ( '' === Route_Detector::password_route( $password['name'] ) ) {
				return true;
			}
		}

		return self::has_oauth_token( $user_id );
	}

	/**
	 * Whether a user holds a live OAuth access or refresh token. Guarded on the
	 * autoloaded opt-in flag so sites that never enabled OAuth (and have no
	 * token table) never query it.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private static function has_oauth_token( $user_id ) {

		if ( ! get_option( OAuth\Bootstrap::OPTION_ENABLED ) ) {
			return false;
		}

		return OAuth\Store::user_has_live_token( $user_id );
	}

	/**
	 * Describe how this site currently stands with AI clients.
	 *
	 * Answered for the viewing user only: another administrator who never
	 * connected sees the setup steps, not someone else's connection. A user
	 * with no Premium Addons credential is back where a new user starts no
	 * matter what was recorded earlier.
	 *
	 * @return array {
	 *     @type string $state One of the STATE_* constants.
	 * }
	 */
	public static function get_state() {

		$user_id = get_current_user_id();

		if ( ! self::get_user_connection( $user_id ) || ! self::has_own_credential( $user_id ) ) {
			return array( 'state' => self::STATE_NONE );
		}

		return array( 'state' => self::STATE_CONNECTED );
	}

	/**
	 * Whether the viewing user has a Premium Addons MCP connection.
	 *
	 * @since 4.11.107
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return self::STATE_NONE !== self::get_state()['state'];
	}

	/**
	 * One user's Premium Addons MCP connections, newest first: the application
	 * passwords the dashboard generated and the live OAuth grants. A password
	 * the user named by hand cannot be told from another app's, so it is not
	 * listed even though has_own_credential() still counts it.
	 *
	 * @since 4.11.108
	 *
	 * @param int $user_id User ID. Defaults to the current user.
	 * @return array<int,array{kind:string,id:string,name:string,created:int,last_used:int|null,expires:int|null}>
	 */
	public static function get_connections( $user_id = 0 ) {

		$user_id     = $user_id ? $user_id : get_current_user_id();
		$connections = array();

		foreach ( \WP_Application_Passwords::get_user_application_passwords( $user_id ) as $password ) {

			if ( 0 !== strpos( $password['name'], self::PASSWORD_PREFIX ) ) {
				continue;
			}

			$connections[] = array(
				'kind'      => 'password',
				'id'        => (string) $password['uuid'],
				'name'      => (string) $password['name'],
				'created'   => (int) $password['created'],
				'last_used' => isset( $password['last_used'] ) ? (int) $password['last_used'] : null,
				'expires'   => null,
			);
		}

		if ( get_option( OAuth\Bootstrap::OPTION_ENABLED ) ) {

			foreach ( OAuth\Store::user_refresh_tokens( $user_id ) as $token ) {
				$connections[] = array(
					'kind'      => 'oauth',
					'id'        => (string) $token['id'],
					'name'      => '' !== $token['client_name'] ? $token['client_name'] : __( 'MCP Client', 'premium-addons-for-elementor' ),
					'created'   => $token['created_at'],
					'last_used' => null,
					'expires'   => $token['expires_at'],
				);
			}
		}

		usort(
			$connections,
			static function ( $a, $b ) {
				return $b['created'] <=> $a['created'];
			}
		);

		return $connections;
	}

	/**
	 * Get the time one user last completed a handshake.
	 *
	 * @param int $user_id User ID. Defaults to the current user.
	 * @return int Timestamp, or 0 when that user never connected.
	 */
	public static function get_user_connection( $user_id = 0 ) {

		$user_id = $user_id ? $user_id : get_current_user_id();

		return (int) get_user_meta( $user_id, self::META_KEY, true );
	}
}
