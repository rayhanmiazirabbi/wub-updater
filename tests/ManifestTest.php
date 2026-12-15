<?php
/**
 * Manifest validation.
 *
 * @package WubUpdater
 */

declare( strict_types=1 );

namespace WubUpdater\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use WubUpdater\V1\Manifest;
use WubUpdater\V1\Package;

final class ManifestTest extends TestCase {

	public function test_valid_manifest_is_read(): void {
		$manifest = Manifest::from_array( $this->manifest_data(), $this->theme() );

		$this->assertSame( '1.2.0', $manifest->version );
		$this->assertSame( self::SHA, $manifest->sha256 );
		$this->assertSame( '10.0', $manifest->wc_requires );
		$this->assertSame( 'Shop Theme', $manifest->name );
	}

	public function test_round_trips_through_to_array(): void {
		$manifest = Manifest::from_array( $this->manifest_data(), $this->theme() );

		$this->assertEquals( $manifest, Manifest::from_array( $manifest->to_array(), $this->theme() ) );
	}

	public function test_prerelease_versions_are_accepted(): void {
		$manifest = Manifest::from_array( $this->manifest_data( array(), '1.3.0-beta.1' ), $this->theme() );

		$this->assertSame( '1.3.0-beta.1', $manifest->version );
	}

	public function test_optional_fields_default_safely(): void {
		$data = $this->manifest_data();
		unset( $data['name'], $data['url'], $data['wc_requires'], $data['changelog_html'] );
		$data['url'] = 'javascript:alert(1)';

		$manifest = Manifest::from_array( $data, $this->theme() );

		$this->assertSame( 'shop-theme', $manifest->name );
		$this->assertSame( 'https://github.com/' . self::REPO, $manifest->url );
		$this->assertSame( '', $manifest->wc_requires );
		$this->assertSame( '', $manifest->changelog_html );
	}

	public function test_sha256_is_normalised_to_lowercase(): void {
		$manifest = Manifest::from_array( $this->manifest_data( array( 'sha256' => strtoupper( self::SHA ) ) ), $this->theme() );

		$this->assertSame( self::SHA, $manifest->sha256 );
	}

	/**
	 * @return array<string,array{0: array<string,mixed>}>
	 */
	public static function invalid(): array {
		$zip = 'https://github.com/acme/shop-theme/releases/download/v1.2.0/shop-theme-1.2.0.zip';
		return array(
			'other slug'               => array( array( 'slug' => 'other-theme' ) ),
			'missing version'          => array( array( 'version' => '' ) ),
			'non-semver version'       => array( array( 'version' => '1.2' ) ),
			'foreign host'             => array( array( 'package' => 'https://evil.example/shop-theme-1.2.0.zip' ) ),
			'other repository'         => array( array( 'package' => str_replace( 'acme/shop-theme', 'mallory/shop-theme', $zip ) ) ),
			'asset of another version' => array( array( 'package' => str_replace( 'v1.2.0', 'v1.1.0', $zip ) ) ),
			'path traversal'           => array( array( 'package' => str_replace( 'shop-theme-1.2.0.zip', '../x/evil.zip', $zip ) ) ),
			'not a zip'                => array( array( 'package' => str_replace( '.zip', '.php', $zip ) ) ),
			'plain http'               => array( array( 'package' => str_replace( 'https://', 'http://', $zip ) ) ),
			'missing sha256'           => array( array( 'sha256' => '' ) ),
			'short sha256'             => array( array( 'sha256' => 'abc123' ) ),
			'non-scalar slug'          => array( array( 'slug' => array( 'shop-theme' ) ) ),
		);
	}

	/**
	 * @param array<string,mixed> $overrides Broken fields.
	 */
	#[DataProvider( 'invalid' )]
	public function test_unusable_manifests_are_rejected( array $overrides ): void {
		$this->expectException( InvalidArgumentException::class );

		Manifest::from_array( $this->manifest_data( $overrides ), $this->theme() );
	}

	public function test_plugin_manifest_must_name_the_plugin_folder(): void {
		$plugin = Package::plugin( 'shop-engine/shop-engine.php', '1.0.0', 'acme/shop-engine' );
		$data   = array(
			'slug'    => 'shop-engine',
			'version' => '2.0.0',
			'package' => 'https://github.com/acme/shop-engine/releases/download/v2.0.0/shop-engine-2.0.0.zip',
			'sha256'  => self::SHA,
		);

		$this->assertSame( '2.0.0', Manifest::from_array( $data, $plugin )->version );
	}
}
