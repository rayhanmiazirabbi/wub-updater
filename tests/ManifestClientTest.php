<?php
/**
 * Manifest fetching and caching.
 *
 * @package WubUpdater
 */

declare( strict_types=1 );

namespace WubUpdater\Tests;

use WubUpdater\V1\ManifestClient;

final class ManifestClientTest extends TestCase {

	private int $now = 1_800_000_000;

	private function client(): ManifestClient {
		return new ManifestClient( $this->theme(), fn(): int => $this->now );
	}

	public function test_fetches_latest_release_manifest(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ), '"v1"' );

		$manifest = $this->client()->get();

		$this->assertSame( '1.2.0', $manifest?->version );
		$this->assertSame( 'https://github.com/acme/shop-theme/releases/latest/download/info.json', $this->requests()[0]['url'] );
		$this->assertSame( 5, $this->requests()[0]['args']['timeout'] );
	}

	public function test_fresh_cache_skips_the_network(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ) );
		$this->client()->get();
		$this->now += ManifestClient::TTL - 1;

		$this->assertSame( '1.2.0', $this->client()->get()?->version );
		$this->assertCount( 1, $this->requests() );
	}

	public function test_stale_cache_revalidates_with_etag(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ), '"v1"' );
		$this->client()->get();
		$this->now += ManifestClient::TTL;
		$this->respond( 304 );

		$this->assertSame( '1.2.0', $this->client()->get()?->version );
		$this->assertSame( '"v1"', $this->requests()[1]['args']['headers']['If-None-Match'] );

		$this->now += ManifestClient::TTL - 1;
		$this->client()->get();
		$this->assertCount( 2, $this->requests(), '304 renews freshness.' );
	}

	public function test_newer_release_replaces_cached_one(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ) );
		$this->client()->get();
		$this->now += ManifestClient::TTL;
		$this->respond( 200, (string) json_encode( $this->manifest_data( array(), '1.3.0' ) ) );

		$this->assertSame( '1.3.0', $this->client()->get()?->version );
	}

	public function test_failure_keeps_last_good_manifest_and_retries_later(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ) );
		$this->client()->get();
		$this->now += ManifestClient::TTL;
		$this->respond( 503 );

		$this->assertSame( '1.2.0', $this->client()->get()?->version );

		$this->now += ManifestClient::RETRY_TTL - 1;
		$this->client()->get();
		$this->assertCount( 2, $this->requests(), 'No retry before RETRY_TTL.' );

		$this->now += 1;
		$this->respond( 200, (string) json_encode( $this->manifest_data( array(), '1.3.0' ) ) );
		$this->assertSame( '1.3.0', $this->client()->get()?->version );
	}

	public function test_network_error_without_cache_returns_null(): void {
		$GLOBALS['wub_updater_test']['responses'][] = new \WP_Error( 'http_request_failed', 'timeout' );

		$this->assertNull( $this->client()->get() );
	}

	public function test_no_release_yet_returns_null_quietly(): void {
		$this->respond( 404, 'Not Found' );

		$this->assertNull( $this->client()->get() );
	}

	public function test_invalid_json_or_manifest_is_ignored(): void {
		$this->respond( 200, '<html>rate limited</html>' );
		$this->assertNull( $this->client()->get() );

		$this->now += ManifestClient::RETRY_TTL;
		$this->respond( 200, (string) json_encode( $this->manifest_data( array( 'package' => 'https://evil.example/x.zip' ) ) ) );
		$this->assertNull( $this->client()->get( true ) );
	}

	public function test_force_and_flush_refetch(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ) );
		$client = $this->client();
		$client->get();

		$this->respond( 200, (string) json_encode( $this->manifest_data( array(), '1.2.1' ) ) );
		$this->assertSame( '1.2.1', $client->get( true )?->version );

		$client->flush();
		$this->respond( 200, (string) json_encode( $this->manifest_data( array(), '1.2.2' ) ) );
		$this->assertSame( '1.2.2', $client->get()?->version );
		$this->assertCount( 3, $this->requests() );
	}

	public function test_tampered_cache_is_not_trusted(): void {
		$this->respond( 200, (string) json_encode( $this->manifest_data() ) );
		$this->client()->get();

		foreach ( $GLOBALS['wub_updater_test']['transients'] as &$entry ) {
			$entry['manifest']['package'] = 'https://evil.example/x.zip';
		}
		unset( $entry );

		$this->assertNull( $this->client()->get() );
	}
}
