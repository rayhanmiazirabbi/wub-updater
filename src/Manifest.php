<?php
/**
 * Validated `info.json` release manifest.
 *
 * @package WubUpdater
 */

declare( strict_types=1 );

namespace WubUpdater\V1;

use InvalidArgumentException;

/**
 * A release manifest that passed validation against its package.
 */
final class Manifest {

	/**
	 * Use {@see Manifest::from_array()}.
	 *
	 * @param string $slug           Package slug.
	 * @param string $version        Release version.
	 * @param string $package        Zip URL.
	 * @param string $sha256         Zip checksum, lowercase hex.
	 * @param string $name           Display name.
	 * @param string $url            Project URL.
	 * @param string $requires       Minimum WordPress version.
	 * @param string $tested         WordPress version tested up to.
	 * @param string $requires_php   Minimum PHP version.
	 * @param string $wc_requires    Minimum WooCommerce version.
	 * @param string $wc_tested      WooCommerce version tested up to.
	 * @param string $released       Release date, `Y-m-d`.
	 * @param string $changelog_html Changelog HTML (unsanitised).
	 */
	private function __construct(
		public readonly string $slug,
		public readonly string $version,
		public readonly string $package,
		public readonly string $sha256,
		public readonly string $name,
		public readonly string $url,
		public readonly string $requires,
		public readonly string $tested,
		public readonly string $requires_php,
		public readonly string $wc_requires,
		public readonly string $wc_tested,
		public readonly string $released,
		public readonly string $changelog_html
	) {}

	/**
	 * Validate decoded `info.json` against the package it claims to update.
	 *
	 * The zip URL must be this repository's release asset for exactly this
	 * version, so a manifest can never point WordPress at another host.
	 *
	 * @param array<mixed> $data    Decoded JSON.
	 * @param Package      $package Installed package.
	 *
	 * @throws InvalidArgumentException When the manifest is unusable.
	 */
	public static function from_array( array $data, Package $package ): self {
		$text = static fn( string $key ): string => isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';

		if ( $text( 'slug' ) !== $package->slug ) {
			throw new InvalidArgumentException( 'Manifest slug does not match the package.' );
		}

		$version = $text( 'version' );
		if ( ! preg_match( '/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', $version ) ) {
			throw new InvalidArgumentException( 'Manifest version is not SemVer.' );
		}

		$zip    = $text( 'package' );
		$prefix = 'https://github.com/' . $package->repository . '/releases/download/v' . $version . '/';
		if ( ! str_starts_with( $zip, $prefix ) || ! preg_match( '#^[A-Za-z0-9_.-]+\.zip$#', substr( $zip, strlen( $prefix ) ) ) ) {
			throw new InvalidArgumentException( 'Manifest package is not this repository\'s release asset for its version.' );
		}

		$sha256 = strtolower( $text( 'sha256' ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $sha256 ) ) {
			throw new InvalidArgumentException( 'Manifest sha256 is missing or malformed.' );
		}

		$url = $text( 'url' );

		return new self(
			$package->slug,
			$version,
			$zip,
			$sha256,
			'' !== $text( 'name' ) ? $text( 'name' ) : $package->slug,
			str_starts_with( $url, 'https://' ) ? $url : $package->update_uri(),
			$text( 'requires' ),
			$text( 'tested' ),
			$text( 'requires_php' ),
			$text( 'wc_requires' ),
			$text( 'wc_tested' ),
			$text( 'released' ),
			isset( $data['changelog_html'] ) && is_string( $data['changelog_html'] ) ? $data['changelog_html'] : ''
		);
	}

	/**
	 * Plain array for caching; {@see Manifest::from_array()} reads it back.
	 *
	 * @return array<string,string>
	 */
	public function to_array(): array {
		return get_object_vars( $this );
	}
}
