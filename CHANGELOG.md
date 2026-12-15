# Changelog

All notable changes to WUB Updater. Format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow
[SemVer](https://semver.org/). The public API in `WubUpdater\V1` stays
backward compatible for every `1.x` release.

## [Unreleased]

### Added
- `Package`, `Manifest`, `ManifestClient` and `Updater` in `WubUpdater\V1`.
- Updates for themes and plugins from public GitHub release manifests via
  `update_{themes|plugins}_github.com`, with "View details" data,
  WooCommerce requirement gating and SHA-256 download verification.
- 12-hour manifest cache with ETag revalidation and 1-hour retry that keeps
  the last good manifest on failure.
