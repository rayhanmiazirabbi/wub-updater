<?php
/**
 * Fetches and caches a package's release manifest.
 *
 * @package WubUpdater
 */

declare( strict_types=1 );

namespace WubUpdater\V1;

use Closure;
use InvalidArgumentException;

/**
 * Cached `info.json` lookups.
 *
 * - A good manifest is reused for {@see self::TTL}, then revalidated with its ETag.
 * - A failed check (network, HTTP error, invalid JSON or manifest) is retried
 *   after {@see self::RETRY_TTL} and keeps serving the last good manifest, so
 *   a GitHub outage never removes an update WordPress already offered.
 * - Nothing here throws or surfaces errors in the admin.
 */
final class ManifestClient {

	/** Seconds a good manifest is trusted before revalidating. */
	public const TTL = 12 * 3600;

	/** Seconds to wait after a failed check. */
	public const RETRY_TTL = 3600;

	/** Seconds the cache entry (manifest + ETag) is kept at all. */
	private const STORE_TTL = 30 * 86400;

	/** HTTP timeout in seconds. */
	private const TIMEOUT = 5;

	/**
	 * Clock, injectable for tests.
	 *
	 * @var Closure(): int
	 */
	private Closure $now;

	/**
	 * Create a client.
	 *
	 * @param Package               $package Installed package.
	 * @param (Closure(): int)|null $now     Clock; defaults to time().
	 */
	public function __construct( private readonly Package $package, ?Closure $now = null ) {
		$this->now = $now ?? static fn(): int => time();
	}

	/**
	 * Current manifest, from cache when fresh.
	 *
	 * @param bool $force Revalidate now, ignoring freshness.
	 */
	public function get( bool $force = false ): ?Manifest {
		$entry = $this->read();
		$now   = ( $this->now )();

		if ( ! $force && null !== $entry && $now < $entry['next_check'] ) {
			return $this->parse( $entry['manifest'] );
		}

		$headers = array( 'Accept' => 'application/json' );
		if ( null !== $entry && '' !== $entry['etag'] && null !== $entry['manifest'] ) {
			$headers['If-None-Match'] = $entry['etag'];
		}

		$response = wp_remote_get(
			$this->package->manifest_url(),
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 5,
				'headers'     => $headers,
			)
		);

		$previous = $entry['manifest'] ?? null;
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		if ( 304 === $code && null !== $previous ) {
			$this->write( $previous, $entry['etag'] ?? '', $now + self::TTL );
			return $this->parse( $previous );
		}

		if ( 200 === $code ) {
			$decoded  = json_decode( wp_remote_retrieve_body( $response ), true );
			$manifest = is_array( $decoded ) ? $this->parse( $decoded ) : null;
			if ( null !== $manifest ) {
				$etag = wp_remote_retrieve_header( $response, 'etag' );
				$this->write( $manifest->to_array(), is_string( $etag ) ? $etag : '', $now + self::TTL );
				return $manifest;
			}
		}

		$this->write( $previous, $entry['etag'] ?? '', $now + self::RETRY_TTL );
		return $this->parse( $previous );
	}

	/**
	 * Forget the cached manifest so the next {@see self::get()} fetches.
	 */
	public function flush(): void {
		delete_site_transient( $this->key() );
	}

	/**
	 * Site transient key for this package.
	 */
	private function key(): string {
		return 'wub_updater_' . $this->package->type . '_' . md5( $this->package->slug . '|' . $this->package->repository );
	}

	/**
	 * Read the cache entry.
	 *
	 * @return array{manifest: array<mixed>|null, etag: string, next_check: int}|null
	 */
	private function read(): ?array {
		$entry = get_site_transient( $this->key() );
		if ( ! is_array( $entry ) || ! isset( $entry['next_check'] ) ) {
			return null;
		}
		return array(
			'manifest'   => isset( $entry['manifest'] ) && is_array( $entry['manifest'] ) ? $entry['manifest'] : null,
			'etag'       => isset( $entry['etag'] ) && is_string( $entry['etag'] ) ? $entry['etag'] : '',
			'next_check' => (int) $entry['next_check'],
		);
	}

	/**
	 * Store the cache entry.
	 *
	 * @param array<mixed>|null $manifest   Last good manifest.
	 * @param string            $etag       ETag of that manifest.
	 * @param int               $next_check Timestamp of the next network check.
	 */
	private function write( ?array $manifest, string $etag, int $next_check ): void {
		set_site_transient(
			$this->key(),
			array(
				'manifest'   => $manifest,
				'etag'       => $etag,
				'next_check' => $next_check,
			),
			self::STORE_TTL
		);
	}

	/**
	 * Rebuild a cached manifest, rejecting anything that no longer validates.
	 *
	 * @param array<mixed>|null $data Cached manifest.
	 */
	private function parse( ?array $data ): ?Manifest {
		if ( null === $data ) {
			return null;
		}
		try {
			return Manifest::from_array( $data, $this->package );
		} catch ( InvalidArgumentException ) {
			return null;
		}
	}
}
