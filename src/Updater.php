<?php
/**
 * WordPress update integration for one theme or plugin.
 *
 * @package WubUpdater
 */

declare( strict_types=1 );

namespace WubUpdater\V1;

use WP_Error;

/**
 * Offers GitHub releases through WordPress's own update screens.
 *
 * Usage (in the package's bootstrap):
 *
 *     \WubUpdater\V1\Updater::boot( \WubUpdater\V1\Package::theme( 'wub-shop', $version, 'owner/wub-shop' ) );
 *
 * The package header must carry `Update URI: https://github.com/owner/name`.
 * WordPress then asks this class (via `update_{themes|plugins}_github.com`)
 * instead of wordpress.org, and never offers a same-slug wordpress.org package.
 */
final class Updater {

	/** Host part of every package's `Update URI`. */
	private const HOST = 'github.com';

	/**
	 * Manifest source.
	 *
	 * @var ManifestClient
	 */
	private ManifestClient $client;

	/**
	 * Create an updater.
	 *
	 * @param Package             $package Installed package.
	 * @param ManifestClient|null $client  Manifest source; defaults to a cached GitHub client.
	 */
	public function __construct( private readonly Package $package, ?ManifestClient $client = null ) {
		$this->client = $client ?? new ManifestClient( $package );
	}

	/**
	 * Register hooks when updates can be checked or installed: wp-admin, cron
	 * and WP-CLI. Front-end requests load nothing.
	 *
	 * @param Package $package Installed package.
	 * @return self|null The registered updater, or null outside those contexts.
	 */
	public static function boot( Package $package ): ?self {
		if ( ! ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
			return null;
		}
		$updater = new self( $package );
		$updater->hooks();
		return $updater;
	}

	/**
	 * Attach WordPress hooks.
	 */
	public function hooks(): void {
		$kind = Package::THEME === $this->package->type ? 'themes' : 'plugins';
		add_filter( "update_{$kind}_" . self::HOST, array( $this, 'filter_update' ), 10, 3 );
		add_filter( "{$kind}_api", array( $this, 'filter_api' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( $this, 'verify_download' ), 10, 2 );
		add_action( 'load-update-core.php', array( $this, 'flush_on_force_check' ) );
	}

	/**
	 * `update_{themes|plugins}_github.com`: describe the latest release.
	 *
	 * @param mixed $update Update data from earlier callbacks (false when none).
	 * @param mixed $data   Header data of the installed package.
	 * @param mixed $file   Theme stylesheet or plugin basename.
	 * @return mixed
	 */
	public function filter_update( $update, $data, $file ) {
		if ( ! $this->owns( $data, $file ) ) {
			return $update;
		}
		$manifest = $this->client->get();
		if ( null === $manifest ) {
			return $update;
		}
		return self::update_payload( $this->package, $manifest, defined( 'WC_VERSION' ) ? (string) WC_VERSION : null ) ?? $update;
	}

	/**
	 * `{themes|plugins}_api`: the "View details" screen.
	 *
	 * @param mixed $result Result from earlier callbacks.
	 * @param mixed $action API action.
	 * @param mixed $args   Request arguments.
	 * @return mixed
	 */
	public function filter_api( $result, $action, $args ) {
		$expected = Package::THEME === $this->package->type ? 'theme_information' : 'plugin_information';
		if ( $expected !== $action || ! is_object( $args ) || ( $args->slug ?? null ) !== $this->package->slug ) {
			return $result;
		}
		$manifest = $this->client->get();
		if ( null === $manifest ) {
			return $result;
		}
		return self::api_response( $manifest, wp_kses_post( $manifest->changelog_html ) );
	}

	/**
	 * `upgrader_pre_download`: download this package's zip and verify its
	 * SHA-256 against the manifest before WordPress unpacks it.
	 *
	 * @param mixed $reply   False to let WordPress download, or an earlier result.
	 * @param mixed $package Package URL.
	 * @return mixed Path to the verified zip, a WP_Error, or $reply untouched.
	 */
	public function verify_download( $reply, $package ) {
		if ( false !== $reply || ! is_string( $package ) ) {
			return $reply;
		}
		$manifest = $this->client->get();
		if ( null === $manifest || $package !== $manifest->package ) {
			return $reply;
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file = download_url( $package, 300 );
		if ( is_wp_error( $file ) ) {
			return $file;
		}

		$hash = hash_file( 'sha256', $file );
		if ( false === $hash || ! hash_equals( $manifest->sha256, $hash ) ) {
			wp_delete_file( $file );
			return new WP_Error(
				'wub_updater_checksum',
				sprintf(
					/* translators: %s: package name. */
					__( 'The %s update was not installed: the downloaded file does not match the release checksum.', 'wub-updater' ),
					$manifest->name
				)
			);
		}
		return $file;
	}

	/**
	 * Dashboard → Updates → "Check again" also refetches the manifest.
	 */
	public function flush_on_force_check(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only cache flush; core's own screen and capability check gate the request.
		if ( isset( $_GET['force-check'] ) && current_user_can( Package::THEME === $this->package->type ? 'update_themes' : 'update_plugins' ) ) {
			$this->client->flush();
		}
	}

	/**
	 * Whether WordPress is asking about this package.
	 *
	 * @param mixed $data Header data.
	 * @param mixed $file Theme stylesheet or plugin basename.
	 */
	private function owns( $data, $file ): bool {
		if ( $file !== $this->package->file || ! is_array( $data ) ) {
			return false;
		}
		$uri = isset( $data['UpdateURI'] ) && is_string( $data['UpdateURI'] ) ? untrailingslashit( $data['UpdateURI'] ) : '';
		return $uri === $this->package->update_uri();
	}

	/**
	 * Update data in the shape WordPress expects from `update_{themes|plugins}_{host}`.
	 *
	 * WordPress itself compares `version` with the installed one and files the
	 * package under "update available" or "up to date". A release that needs a
	 * newer WooCommerce than the active one is not offered at all.
	 *
	 * @param Package     $package    Installed package.
	 * @param Manifest    $manifest   Latest release.
	 * @param string|null $wc_version Active WooCommerce version, null when inactive.
	 * @return array<string,string>|null Null when the release must not be offered.
	 */
	public static function update_payload( Package $package, Manifest $manifest, ?string $wc_version ): ?array {
		if ( '' !== $manifest->wc_requires && null !== $wc_version && version_compare( $wc_version, $manifest->wc_requires, '<' ) ) {
			return null;
		}
		$common = array(
			'version'      => $manifest->version,
			'url'          => $manifest->url,
			'package'      => $manifest->package,
			'requires'     => $manifest->requires,
			'requires_php' => $manifest->requires_php,
			'tested'       => $manifest->tested,
		);
		if ( Package::THEME === $package->type ) {
			return array( 'theme' => $package->slug ) + $common;
		}
		return array(
			'id'     => $package->update_uri(),
			'slug'   => $package->slug,
			'plugin' => $package->file,
		) + $common;
	}

	/**
	 * "View details" data for `{themes|plugins}_api`.
	 *
	 * @param Manifest $manifest  Latest release.
	 * @param string   $changelog Sanitised changelog HTML.
	 */
	public static function api_response( Manifest $manifest, string $changelog ): \stdClass {
		return (object) array(
			'name'          => $manifest->name,
			'slug'          => $manifest->slug,
			'version'       => $manifest->version,
			'homepage'      => $manifest->url,
			'download_link' => $manifest->package,
			'requires'      => $manifest->requires,
			'requires_php'  => $manifest->requires_php,
			'tested'        => $manifest->tested,
			'last_updated'  => $manifest->released,
			'sections'      => array( 'changelog' => $changelog ),
		);
	}
}
