<?php
/**
 * Minimal in-memory WordPress stand-ins for unit tests.
 *
 * State lives in $GLOBALS['wub_updater_test'] and is reset by
 * WubUpdater\Tests\TestCase::setUp().
 *
 * @package WubUpdater
 */

// phpcs:disable -- Test doubles mirror WordPress core signatures.

declare( strict_types=1 );

require dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'ABSPATH', sys_get_temp_dir() . '/' );

/**
 * Reset all fake WordPress state.
 */
function wub_updater_test_reset(): void {
	$GLOBALS['wub_updater_test'] = array(
		'transients' => array(),
		'requests'   => array(),
		'responses'  => array(),
		'filters'    => array(),
		'download'   => null,
		'is_admin'   => true,
		'can'        => true,
	);
}
wub_updater_test_reset();

class WP_Error {
	public function __construct( public string $code = '', public string $message = '' ) {}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_message(): string {
		return $this->message;
	}
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

function get_site_transient( string $key ) {
	return $GLOBALS['wub_updater_test']['transients'][ $key ] ?? false;
}

function set_site_transient( string $key, $value, int $ttl = 0 ): bool {
	$GLOBALS['wub_updater_test']['transients'][ $key ] = $value;
	return true;
}

function delete_site_transient( string $key ): bool {
	unset( $GLOBALS['wub_updater_test']['transients'][ $key ] );
	return true;
}

/**
 * Queue: each call shifts the next fake response (array or WP_Error).
 */
function wp_remote_get( string $url, array $args = array() ) {
	$GLOBALS['wub_updater_test']['requests'][] = array( 'url' => $url, 'args' => $args );
	return array_shift( $GLOBALS['wub_updater_test']['responses'] ) ?? new WP_Error( 'http_request_failed', 'No fake response queued.' );
}

function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) ? ( $response['response']['code'] ?? '' ) : '';
}

function wp_remote_retrieve_body( $response ): string {
	return is_array( $response ) ? (string) ( $response['body'] ?? '' ) : '';
}

function wp_remote_retrieve_header( $response, string $header ) {
	return is_array( $response ) ? ( $response['headers'][ strtolower( $header ) ] ?? '' ) : '';
}

function add_filter( string $hook, $callback, int $priority = 10, int $args = 1 ): bool {
	$GLOBALS['wub_updater_test']['filters'][ $hook ][] = $callback;
	return true;
}

function add_action( string $hook, $callback, int $priority = 10, int $args = 1 ): bool {
	return add_filter( $hook, $callback, $priority, $args );
}

function is_admin(): bool {
	return $GLOBALS['wub_updater_test']['is_admin'];
}

function wp_doing_cron(): bool {
	return false;
}

function current_user_can( string $capability ): bool {
	return $GLOBALS['wub_updater_test']['can'];
}

function untrailingslashit( string $value ): string {
	return rtrim( $value, '/\\' );
}

function wp_kses_post( string $html ): string {
	return strip_tags( $html, '<h4><h5><ul><li><p><code><a>' );
}

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

/**
 * Returns the path in $GLOBALS['wub_updater_test']['download'] (or a WP_Error).
 */
function download_url( string $url, int $timeout = 300 ) {
	return $GLOBALS['wub_updater_test']['download'] ?? new WP_Error( 'http_404', 'Not found' );
}

function wp_delete_file( string $file ): void {
	if ( is_file( $file ) ) {
		unlink( $file );
	}
}
