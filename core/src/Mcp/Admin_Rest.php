<?php
/**
 * Admin REST API for the "AI & MCP" settings section (`eventful/v1/admin/mcp`):
 * what MCP support needs and has (WordPress's Abilities API, the MCP Adapter
 * plugin, Application Passwords), the on/off switch, and activating an
 * installed MCP Adapter. Loads whether MCP is on or off, and on a WordPress
 * without the Abilities API, so the screen can say what is missing.
 *
 * Installing the MCP Adapter is left to WordPress's own install screen
 * (wordpress.org), which handles file permissions and FTP details; this only
 * hands over its link.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin_Rest {

	const NS = 'eventful/v1';

	/**
	 * The MCP Adapter's slug on wordpress.org (and its folder).
	 */
	const ADAPTER_SLUG = 'mcp-adapter';

	/**
	 * WordPress version that added the Abilities API.
	 */
	const NEEDS_WP = '6.9';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register the routes (all need manage_options: the switch is site-wide).
	 *
	 * @return void
	 */
	public static function routes() {
		$admin = static function () {
			return current_user_can( 'manage_options' );
		};
		register_rest_route( self::NS, '/admin/mcp', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => $admin,
			),
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'toggle' ),
				'permission_callback' => $admin,
				'args'                => array(
					'enabled' => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			),
		) );
		register_rest_route( self::NS, '/admin/mcp/adapter', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'activate_adapter' ),
			'permission_callback' => static function () {
				return current_user_can( 'manage_options' ) && current_user_can( 'activate_plugins' );
			},
		) );
	}

	/**
	 * GET /admin/mcp: everything the section shows.
	 *
	 * @return array
	 */
	public static function status() {
		$saved     = 'no' !== get_option( Server::OPTION, 'yes' );
		$effective = Server::enabled();
		$abilities = function_exists( 'wp_register_ability' );
		$adapter   = self::adapter();
		$user      = wp_get_current_user();

		$tools = array();
		foreach ( Registry::definitions() as $name => $def ) {
			$tools[] = array(
				// The name AI apps show: MCP tool names cannot hold "/".
				'name'  => str_replace( '/', '-', $name ),
				'label' => isset( $def['label'] ) ? (string) $def['label'] : $name,
				// Read tools carry no annotations (Registry adds read-only ones).
				'write' => isset( $def['annotations'] ) && empty( $def['annotations']['readonly'] ),
			);
		}

		return array(
			'enabled'       => $saved,
			// A filter (eventful_mcp_enabled) can override the switch.
			'forced'        => $effective === $saved ? '' : ( $effective ? 'on' : 'off' ),
			'ready'         => $effective && $abilities && 'active' === $adapter['state'],
			'wordpress'     => array(
				'version'       => (string) get_bloginfo( 'version' ),
				'abilities_api' => $abilities,
				'needs'         => self::NEEDS_WP,
				'can_update'    => current_user_can( 'update_core' ),
				'update_url'    => self_admin_url( 'update-core.php' ),
			),
			'adapter'       => $adapter,
			'server'        => array(
				'url'  => Server::url(),
				'name' => Server::client_name(),
			),
			'tools'         => $tools,
			'app_passwords' => array(
				'available' => function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available(),
				'for_user'  => function_exists( 'wp_is_application_passwords_available_for_user' ) && wp_is_application_passwords_available_for_user( $user ),
				// Off on a site without HTTPS, unless it is a local one.
				'supported' => function_exists( 'wp_is_application_passwords_supported' ) && wp_is_application_passwords_supported(),
				'url'       => admin_url( 'profile.php#application-passwords-section' ),
			),
			'user'          => (string) $user->user_login,
		);
	}

	/**
	 * POST /admin/mcp {enabled}: the on/off switch.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public static function toggle( $request ) {
		update_option( Server::OPTION, rest_sanitize_boolean( $request->get_param( 'enabled' ) ) ? 'yes' : 'no' );
		return self::status();
	}

	/**
	 * POST /admin/mcp/adapter: activate the installed MCP Adapter.
	 *
	 * @return array|\WP_Error
	 */
	public static function activate_adapter() {
		$adapter = self::adapter();
		if ( 'active' === $adapter['state'] ) {
			return self::status();
		}
		if ( '' === $adapter['file'] ) {
			return new \WP_Error( 'eventful_mcp_adapter_missing', __( 'The MCP Adapter plugin is not installed.', 'eventful' ), array( 'status' => 400 ) );
		}
		$result = activate_plugin( $adapter['file'] );
		if ( is_wp_error( $result ) ) {
			return new \WP_Error( 'eventful_mcp_adapter_activate', $result->get_error_message(), array( 'status' => 500 ) );
		}
		return self::status();
	}

	/**
	 * The MCP Adapter: installed, active, or loaded by another plugin.
	 *
	 * @return array
	 */
	private static function adapter() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$file    = '';
		$version = '';
		foreach ( get_plugins() as $plugin_file => $data ) {
			if ( self::ADAPTER_SLUG === dirname( $plugin_file ) ) {
				$file    = $plugin_file;
				$version = isset( $data['Version'] ) ? (string) $data['Version'] : '';
				break;
			}
		}
		// Another plugin may bundle the adapter's code without the plugin.
		$loaded = class_exists( '\WP\MCP\Core\McpAdapter' );
		$active = $loaded || ( '' !== $file && is_plugin_active( $file ) );
		$state  = $active ? 'active' : ( '' !== $file ? 'inactive' : 'missing' );

		return array(
			'state'        => $state,
			'file'         => $file,
			'version'      => $version,
			'bundled'      => $loaded && ( '' === $file || ! is_plugin_active( $file ) ),
			'can_activate' => 'inactive' === $state && current_user_can( 'activate_plugins' ),
			'install_url'  => 'missing' === $state && current_user_can( 'install_plugins' )
				? wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=' . self::ADAPTER_SLUG ), 'install-plugin_' . self::ADAPTER_SLUG )
				: '',
			'page_url'     => 'https://wordpress.org/plugins/' . self::ADAPTER_SLUG . '/',
		);
	}
}
