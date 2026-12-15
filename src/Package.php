<?php
/**
 * An installed theme or plugin that updates from its GitHub releases.
 *
 * @package WubUpdater
 */

declare( strict_types=1 );

namespace WubUpdater\V1;

use InvalidArgumentException;

/**
 * Identity of an installed package and where its releases live.
 */
final class Package {

	public const THEME  = 'theme';
	public const PLUGIN = 'plugin';

	/**
	 * Use {@see Package::theme()} or {@see Package::plugin()}.
	 *
	 * @param string $type       self::THEME or self::PLUGIN.
	 * @param string $slug       Folder name, e.g. `wub-shop`.
	 * @param string $file       Theme stylesheet, or plugin basename (`slug/slug.php`).
	 * @param string $version    Installed version.
	 * @param string $repository GitHub `owner/name`.
	 *
	 * @throws InvalidArgumentException When a value is malformed.
	 */
	private function __construct(
		public readonly string $type,
		public readonly string $slug,
		public readonly string $file,
		public readonly string $version,
		public readonly string $repository
	) {
		if ( ! preg_match( '#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repository ) ) {
			throw new InvalidArgumentException( 'Repository must be "owner/name".' );
		}
		if ( ! preg_match( '/^[a-z0-9_-]+$/', $slug ) ) {
			throw new InvalidArgumentException( 'Slug must be a lowercase folder name.' );
		}
	}

	/**
	 * Describe a theme.
	 *
	 * @param string $stylesheet Theme folder name.
	 * @param string $version    Installed version.
	 * @param string $repository GitHub `owner/name`.
	 */
	public static function theme( string $stylesheet, string $version, string $repository ): self {
		return new self( self::THEME, $stylesheet, $stylesheet, $version, $repository );
	}

	/**
	 * Describe a plugin.
	 *
	 * @param string $basename   Plugin basename, e.g. `wub-commerce-engine/wub-commerce-engine.php`.
	 * @param string $version    Installed version.
	 * @param string $repository GitHub `owner/name`.
	 *
	 * @throws InvalidArgumentException When the basename has no folder.
	 */
	public static function plugin( string $basename, string $version, string $repository ): self {
		$slug = dirname( $basename );
		if ( '.' === $slug || '' === $slug ) {
			throw new InvalidArgumentException( 'Plugin basename must be "folder/file.php".' );
		}
		return new self( self::PLUGIN, $slug, $basename, $version, $repository );
	}

	/**
	 * Value expected in the package's `Update URI` header.
	 */
	public function update_uri(): string {
		return 'https://github.com/' . $this->repository;
	}

	/**
	 * Manifest of the newest stable release.
	 */
	public function manifest_url(): string {
		return 'https://github.com/' . $this->repository . '/releases/latest/download/info.json';
	}
}
