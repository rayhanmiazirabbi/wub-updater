<?php
/**
 * WordPress update integration.
 *
 * @package WubUpdater
 */

declare( strict_types=1 );

namespace WubUpdater\Tests;

use WubUpdater\V1\Manifest;
use WubUpdater\V1\ManifestClient;
use WubUpdater\V1\Package;
use WubUpdater\V1\Updater;

final class UpdaterTest extends TestCase {

	private function updater( ?Package $package = null ): Updater {
		$package ??= $this->theme();
		return new Updater( $package, new ManifestClient( $package, static fn(): int => 1_800_000_000 ) );
	}

	/**
	 * Header data WordPress passes for the theme fixture.
	 *
	 * @return array<string,string>
	 */
	private function headers( string $uri = 'https://github.com/acme/shop-theme' ): array {
		return array(
			'Version'   => '1.0.0',
			'UpdateURI' => $uri,
		);
	}

	public function test_theme_payload_matches_core_shape(): void {
		$payload = Updater::update_payload( $this->theme(), Manifest::from_array( $this->manifest_data(), $this->theme() ), '10.4.0' );

		$this->assertSame(
			array(
				'theme'        => 'shop-theme',
				'version'      => '1.2.0',
				'url'          => 'https://github.com/acme/shop-theme',
				'package'      => 'https://github.com/acme/shop-theme/releases/download/v1.2.0/shop-theme-1.2.0.zip',
				'requires'     => '6.8',
				'requires_php' => '8.2',
				'tested'       => '7.1',
			),
			$payload
		);
	}

	public function test_plugin_payload_names_the_plugin(): void {
		$plugin   = $this->plugin();
		$manifest = Manifest::from_array(
			array(
				'slug'    => 'shop-engine',
				'version' => '2.0.0',
				'package' => 'https://github.com/acme/shop-engine/releases/download/v2.0.0/shop-engine-2.0.0.zip',
				'sha256'  => self::SHA,
			),
			$plugin
		);

		$payload = Updater::update_payload( $plugin, $manifest, null );

		$this->assertSame( 'shop-engine', $payload['slug'] ?? null );
		$this->assertSame( 'shop-engine/shop-engine.php', $payload['plugin'] ?? null );
		$this->assertSame( '2.0.0', $payload['version'] ?? null );
	}

	public function test_release_needing_newer_woocommerce_is_withheld(): void {
		$manifest = Manifest::from_array( $this->manifest_data( array( 'wc_requires' => '10.5' ) ), $this->theme() );

		$this->assertNull( Updater::update_payload( $this->theme(), $manifest, '10.4.2' ) );
		$this->assertNotNull( Updater::update_payload( $this->theme(), $manifest, '10.5.0' ) );
		$this->assertNotNull( Updater::update_payload( $this->theme(), $manifest, null ), 'WooCommerce inactive: WordPress requirements still apply.' );
	}

	public function test_filter_update_answers_only_for_its_own_package(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ) );
		$updater = $this->updater();

		$this->assertFalse( $updater->filter_update( false, $this->headers(), 'other-theme' ) );
		$this->assertFalse( $updater->filter_update( false, $this->headers( 'https://github.com/mallory/shop-theme' ), 'shop-theme' ) );
		$this->assertSame( array(), $this->requests(), 'Foreign packages never trigger a fetch.' );

		$payload = $updater->filter_update( false, $this->headers( 'https://github.com/acme/shop-theme/' ), 'shop-theme' );
		$this->assertSame( '1.2.0', $payload['version'] ?? null );
	}

	public function test_filter_update_keeps_earlier_answer_when_no_manifest(): void {
		$this->respond( 404 );

		$this->assertFalse( $this->updater()->filter_update( false, $this->headers(), 'shop-theme' ) );
	}

	public function test_view_details_sanitises_changelog(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ) );
		$updater = $this->updater();

		$this->assertFalse( $updater->filter_api( false, 'plugin_information', (object) array( 'slug' => 'shop-theme' ) ) );
		$this->assertFalse( $updater->filter_api( false, 'theme_information', (object) array( 'slug' => 'other' ) ) );

		$info = $updater->filter_api( false, 'theme_information', (object) array( 'slug' => 'shop-theme' ) );
		$this->assertIsObject( $info );
		$this->assertSame( '1.2.0', $info->version );
		$this->assertStringNotContainsString( '<script>', $info->sections['changelog'] );
		$this->assertStringContainsString( '<li>Faster.</li>', $info->sections['changelog'] );
	}

	public function test_download_with_matching_checksum_is_accepted(): void {
		$zip = $this->zip_with( 'good bytes' );
		$this->respond( 200, (string) json_encode( $this->manifest_data( array( 'sha256' => hash( 'sha256', 'good bytes' ) ) ) ) );
		$GLOBALS['wub_updater_test']['download'] = $zip;

		$result = $this->updater()->verify_download( false, 'https://github.com/acme/shop-theme/releases/download/v1.2.0/shop-theme-1.2.0.zip' );

		$this->assertSame( $zip, $result );
		$this->assertFileExists( $zip );
		unlink( $zip );
	}

	public function test_download_with_wrong_checksum_is_rejected_and_deleted(): void {
		$zip = $this->zip_with( 'tampered bytes' );
		$this->respond( 200, (string) json_encode( $this->manifest_data( array( 'sha256' => hash( 'sha256', 'good bytes' ) ) ) ) );
		$GLOBALS['wub_updater_test']['download'] = $zip;

		$result = $this->updater()->verify_download( false, 'https://github.com/acme/shop-theme/releases/download/v1.2.0/shop-theme-1.2.0.zip' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wub_updater_checksum', $result->get_error_code() );
		$this->assertFileDoesNotExist( $zip );
	}

	public function test_other_downloads_are_left_to_wordpress(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ) );
		$updater = $this->updater();

		$this->assertFalse( $updater->verify_download( false, 'https://downloads.wordpress.org/plugin/woocommerce.zip' ) );
		$this->assertSame( 'earlier', $updater->verify_download( 'earlier', 'https://github.com/acme/shop-theme/releases/download/v1.2.0/shop-theme-1.2.0.zip' ) );
	}

	public function test_boot_registers_hooks_only_in_admin_contexts(): void {
		$GLOBALS['wub_updater_test']['is_admin'] = false;
		$this->assertNull( Updater::boot( $this->theme() ) );
		$this->assertSame( array(), $GLOBALS['wub_updater_test']['filters'] );

		$GLOBALS['wub_updater_test']['is_admin'] = true;
		$this->assertInstanceOf( Updater::class, Updater::boot( $this->plugin() ) );
		$this->assertArrayHasKey( 'update_plugins_github.com', $GLOBALS['wub_updater_test']['filters'] );
		$this->assertArrayHasKey( 'plugins_api', $GLOBALS['wub_updater_test']['filters'] );
		$this->assertArrayHasKey( 'upgrader_pre_download', $GLOBALS['wub_updater_test']['filters'] );
	}

	public function test_check_again_flushes_the_manifest_cache(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ) );
		$updater = $this->updater();
		$updater->filter_update( false, $this->headers(), 'shop-theme' );

		$_GET['force-check'] = '1';
		$updater->flush_on_force_check();
		unset( $_GET['force-check'] );

		$this->assertSame( array(), $GLOBALS['wub_updater_test']['transients'] );
	}

	private function zip_with( string $bytes ): string {
		$file = (string) tempnam( sys_get_temp_dir(), 'wub' );
		file_put_contents( $file, $bytes );
		return $file;
	}
}
