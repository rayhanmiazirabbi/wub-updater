<?php
/**
 * Shared fixtures.
 *
 * @package WubUpdater
 */

declare( strict_types=1 );

namespace WubUpdater\Tests;

use WubUpdater\V1\Package;

abstract class TestCase extends \PHPUnit\Framework\TestCase {

	protected const REPO = 'acme/shop-theme';
	protected const SHA  = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

	protected function setUp(): void {
		parent::setUp();
		\wub_updater_test_reset();
	}

	protected function theme(): Package {
		return Package::theme( 'shop-theme', '1.0.0', self::REPO );
	}

	protected function plugin(): Package {
		return Package::plugin( 'shop-engine/shop-engine.php', '1.0.0', 'acme/shop-engine' );
	}

	/**
	 * A valid manifest for the theme fixture.
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 * @return array<string,mixed>
	 */
	protected function manifest_data( array $overrides = array(), string $version = '1.2.0' ): array {
		return $overrides + array(
			'slug'           => 'shop-theme',
			'name'           => 'Shop Theme',
			'version'        => $version,
			'requires'       => '6.8',
			'tested'         => '7.1',
			'requires_php'   => '8.2',
			'wc_requires'    => '10.0',
			'wc_tested'      => '10.4',
			'url'            => 'https://github.com/' . self::REPO,
			'package'        => 'https://github.com/' . self::REPO . "/releases/download/v{$version}/shop-theme-{$version}.zip",
			'sha256'         => self::SHA,
			'released'       => '2026-12-15',
			'changelog_html' => '<h4>1.2.0</h4><ul><li>Faster.</li></ul><script>x</script>',
		);
	}

	/**
	 * Queue a fake HTTP response.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Body.
	 * @param string $etag ETag header.
	 */
	protected function respond( int $code, string $body = '', string $etag = '' ): void {
		$GLOBALS['wub_updater_test']['responses'][] = array(
			'response' => array( 'code' => $code ),
			'body'     => $body,
			'headers'  => '' === $etag ? array() : array( 'etag' => $etag ),
		);
	}

	/**
	 * Requests made so far.
	 *
	 * @return list<array{url: string, args: array<string,mixed>}>
	 */
	protected function requests(): array {
		return $GLOBALS['wub_updater_test']['requests'];
	}
}
