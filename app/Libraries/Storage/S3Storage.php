<?php

declare(strict_types=1);

namespace App\Libraries\Storage;

use Aws\S3\S3Client;
use Aws\S3\S3ClientInterface;
use DateTimeInterface;
use InvalidArgumentException;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\Filesystem;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

/**
 * S3-compatible storage driver.
 *
 * Public and protected objects are separated by key area, never by ACL
 * (S3-compatible providers differ in ACL support):
 *
 *   public thumbnail:     <prefix>/<public_prefix>/<path>
 *   protected thumbnail:  <prefix>/<protected_prefix>/<path>
 *   every other file:     <prefix>/<path>
 *
 * Optional: S3_USE_ACL=true also gives a public thumbnail the
 * "public-read" ACL, for providers that expose single objects that way
 * instead of through a bucket policy. Nothing else ever gets an ACL.
 *
 * Only paths under "thumbnails/" can be public. By default the public
 * prefix is empty, so a public thumbnail lives at <prefix>/thumbnails/...
 * and the operator exposes just that folder through a bucket policy or
 * CDN. Authenticated and private thumbnails live under the protected
 * prefix, so they are never inside the public folder. The same relative
 * path is used in each area, so the DB path does not change when
 * visibility changes. Everything else is reached through signed URLs or
 * protected streaming. No request sends an ACL header.
 */
class S3Storage implements StorageInterface
{
	private const PUBLIC_CACHE_CONTROL    = 'public, max-age=31536000, immutable';
	private const PROTECTED_CACHE_CONTROL = 'private, no-store, max-age=0';

	/** Public area name used by layouts before v0.8. */
	private const LEGACY_PUBLIC_PREFIX = 'public';

	/** Every file that is not a thumbnail. */
	private Filesystem $filesystem;

	/** Public thumbnail area. */
	private Filesystem $publicFilesystem;

	/** Authenticated and private thumbnails. */
	private Filesystem $protectedThumbnails;

	/** <prefix>/public: the earlier public area, read only for realignment. */
	private Filesystem $legacyPublicFilesystem;

	private string $prefix = '';
	private string $publicPrefix = '';
	private string $protectedPrefix = 'protected';
	private bool $useAcl = false;
	private ?string $publicUrl = null;

	public function __construct(array $config,?S3ClientInterface $client = null)
	{
		$bucket = $config['bucket'] ?? null;
		$region = $config['region'] ?? null;

		if (! is_string($bucket) || trim($bucket) === '') {
			throw new RuntimeException(
				'S3 bucket is not configured.'
			);
		}

		if (! is_string($region) || trim($region) === '') {
			throw new RuntimeException(
				'S3 region is not configured.'
			);
		}

		$clientConfig = [
			'version'                  => 'latest',
			'region'                   => trim($region),
			'use_path_style_endpoint'  => $this->parseBoolean(
				$config['use_path_style_endpoint'] ?? false
			),
		];

		$endpoint = $config['endpoint'] ?? null;

		if ($endpoint !== null && $endpoint !== '') {
			if (
				! is_string($endpoint)
				|| filter_var($endpoint, FILTER_VALIDATE_URL) === false
			) {
				throw new InvalidArgumentException(
					'Invalid S3 endpoint.'
				);
			}

			$scheme = strtolower(
				(string) parse_url($endpoint, PHP_URL_SCHEME)
			);

			if (! in_array($scheme, ['http', 'https'], true)) {
				throw new InvalidArgumentException(
					'S3 endpoint must use HTTP or HTTPS.'
				);
			}

			$clientConfig['endpoint'] = rtrim($endpoint, '/');
		}

		$key = $config['key'] ?? null;
		$secret = $config['secret'] ?? null;

		if (
			($key === null || $key === '')
			&& ($secret === null || $secret === '')
		) {
			// Allow the AWS SDK default credential provider chain.
		} elseif (
			is_string($key)
			&& trim($key) !== ''
			&& is_string($secret)
			&& $secret !== ''
		) {
			$clientConfig['credentials'] = [
				'key'    => trim($key),
				'secret' => $secret,
			];
		} else {
			throw new InvalidArgumentException(
				'Both S3 access key and secret key must be configured.'
			);
		}

		$prefix = $this->normalizePrefix(
			$config['prefix'] ?? ''
		);
		$this->prefix = $prefix;

		$publicPrefix    = $this->normalizePrefix($config['public_prefix'] ?? '');
		$protectedPrefix = $this->normalizePrefix($config['protected_prefix'] ?? 'protected');

		if ($protectedPrefix === '' || $protectedPrefix === $publicPrefix) {
			throw new InvalidArgumentException(
				'S3 protected thumbnail prefix must not be empty or equal to the public prefix.'
			);
		}

		$this->useAcl          = $this->parseBoolean($config['use_acl'] ?? false);
		$this->publicPrefix    = $publicPrefix;
		$this->protectedPrefix = $protectedPrefix;

		$publicUrl = $config['public_url'] ?? '';
		if (! is_string($publicUrl)) {
			throw new InvalidArgumentException('Invalid S3 public URL.');
		}
		if ($publicUrl !== '') {
			if (filter_var($publicUrl, FILTER_VALIDATE_URL) === false) {
				throw new InvalidArgumentException('Invalid S3 public URL.');
			}
			$scheme = strtolower((string) parse_url($publicUrl, PHP_URL_SCHEME));
			if (! in_array($scheme, ['http', 'https'], true)) {
				throw new InvalidArgumentException('S3 public URL must use HTTP or HTTPS.');
			}
			$this->publicUrl = rtrim($publicUrl, '/');
		}

		$client ??= new S3Client($clientConfig);

		$this->omitAclHeader($client);

		$bucket = trim($bucket);

		$this->filesystem = new Filesystem(new AwsS3V3Adapter(
			$client,
			$bucket,
			$prefix,
			new AreaVisibilityConverter()
		));

		$this->publicFilesystem = new Filesystem(new AwsS3V3Adapter(
			$client,
			$bucket,
			$this->joinKey($prefix, $publicPrefix),
			new AreaVisibilityConverter($this->useAcl)
		));

		$this->legacyPublicFilesystem = new Filesystem(new AwsS3V3Adapter(
			$client,
			$bucket,
			$this->joinKey($prefix, self::LEGACY_PUBLIC_PREFIX),
			new AreaVisibilityConverter()
		));

		$this->protectedThumbnails = new Filesystem(new AwsS3V3Adapter(
			$client,
			$bucket,
			$this->joinKey($prefix, $protectedPrefix),
			new AreaVisibilityConverter()
		));
	}

	public function writeStream(
		string $path,
		mixed $stream,
		array $config = []
	): void {
		$path = $this->normalizePath($path);

		if (! is_resource($stream)) {
			throw new InvalidArgumentException(
				'A valid stream resource is required.'
			);
		}

		$metadata = stream_get_meta_data($stream);
		$mode = $metadata['mode'] ?? '';

		if (! is_string($mode) || ! strpbrk($mode, 'r+')) {
			throw new InvalidArgumentException(
				'The supplied stream must be readable.'
			);
		}

		$public = $this->isPublicVisibility($config['visibility'] ?? null)
			&& $this->isThumbnailPath($path);

		// Visibility selects the key area. An ACL is sent only for public
		// thumbnails and only when S3_USE_ACL is on (see areaWriteConfig()).
		unset($config['visibility']);

		// Cache-Control always follows the area, whatever the caller passed.
		$config = $this->areaWriteConfig($public) + $config;

		$thumbnail = $this->isThumbnailPath($path);
		$target    = $public ? $this->publicFilesystem : $this->protectedFor($path);
		$other     = $public ? $this->protectedThumbnails : $this->publicFilesystem;

		$target->writeStream($path, $stream, $config);

		// A rewrite must never leave a copy in the other area.
		if ($thumbnail && $other->fileExists($path)) {
			$other->delete($path);
		}
	}

	public function readStream(string $path): mixed
	{
		$path = $this->normalizePath($path);

		return $this->filesystemFor($path)->readStream($path);
	}

	public function delete(string $path): void
	{
		$path = $this->normalizePath($path);

		if ($this->isThumbnailPath($path)) {
			$this->publicFilesystem->delete($path);
			$this->protectedThumbnails->delete($path);

			return;
		}

		$this->filesystem->delete($path);
	}

	public function exists(string $path): bool
	{
		$path = $this->normalizePath($path);

		return $this->filesystemFor($path, false) !== null;
	}

	public function mimeType(string $path): string
	{
		$path = $this->normalizePath($path);

		return $this->filesystemFor($path)->mimeType($path);
	}

	public function fileSize(string $path): int
	{
		$path = $this->normalizePath($path);

		return $this->filesystemFor($path)->fileSize($path);
	}

	public function temporaryUrl(
		string $path,
		DateTimeInterface $expiresAt,
		array $options = []
	): ?string {
		$path = $this->normalizePath($path);

		return $this->filesystemFor($path)->temporaryUrl(
			$path,
			$expiresAt,
			$options
		);
	}

	public function localPath(string $path): ?string
	{
		$this->normalizePath($path);

		return null;
	}

	/**
	 * Move an object between the protected and public areas.
	 *
	 * No ACL call is made: visibility is the key area. Only thumbnails can
	 * be public.
	 */
	public function setVisibility(string $path, string $visibility): void
	{
		$path = $this->normalizePath($path);

		if (! in_array($visibility, ['public', 'authenticated', 'private'], true)) {
			throw new InvalidArgumentException(
				'Invalid storage visibility: ' . $visibility
			);
		}

		$public = $visibility === 'public';

		if ($public && ! $this->isThumbnailPath($path)) {
			throw new InvalidArgumentException(
				'Only thumbnail files can have public visibility.'
			);
		}

		$source = $this->filesystemFor($path);
		$target = $public ? $this->publicFilesystem : $this->protectedThumbnails;

		if ($source === $target) {
			return;
		}

		$stream = $source->readStream($path);

		try {
			$target->writeStream($path, $stream, $this->areaWriteConfig($public));
		} finally {
			if (is_resource($stream)) {
				fclose($stream);
			}
		}

		$source->delete($path);
	}

	/**
	 * Bring a thumbnail written by an earlier layout into its current area.
	 *
	 * Earlier layouts kept protected thumbnails at <prefix>/thumbnails/...
	 * and public ones at <prefix>/public/thumbnails/.... Now public ones
	 * live at <prefix>/<public_prefix>/thumbnails/... and the others under
	 * the protected prefix. The object is copied, verified (size and
	 * SHA-256) and only then removed from the old key.
	 *
	 * @return string 'ok' (already in place), 'moved', 'would-move' (dry run)
	 *                or 'missing' (no object in any known area)
	 */
	public function realignThumbnail(string $path, string $visibility, bool $dryRun = false): string
	{
		$path = $this->normalizePath($path);

		if (! $this->isThumbnailPath($path)) {
			throw new InvalidArgumentException('Only thumbnail files can be realigned.');
		}

		$public = $visibility === 'public';
		$target = $public ? $this->publicFilesystem : $this->protectedThumbnails;
		$targetKey = $this->joinKey($this->prefix, $public ? $this->publicPrefix : $this->protectedPrefix);

		// Old locations, minus the target itself.
		$candidates = [
			$this->joinKey($this->prefix)                         => $this->filesystem,
			$this->joinKey($this->prefix, self::LEGACY_PUBLIC_PREFIX) => $this->legacyPublicFilesystem,
		];
		unset($candidates[$targetKey]);

		// A protected thumbnail must never stay where the public policy reaches.
		if (! $public) {
			$exposed = $this->publicFilesystem;
		}

		if ($target->fileExists($path)) {
			if (! $public) {
				$this->removeExposedCopy($path, $target, $exposed, $dryRun);
			} elseif ($this->useAcl && ! $dryRun) {
				// Objects moved before S3_USE_ACL was enabled still need the ACL.
				$target->setVisibility($path, 'public');
			}

			return 'ok';
		}

		foreach ($candidates as $source) {
			if (! $source->fileExists($path)) {
				continue;
			}

			if ($dryRun) {
				return 'would-move';
			}

			$this->copyVerified($source, $target, $path, $public);
			$source->delete($path);

			return 'moved';
		}

		return 'missing';
	}

	private function removeExposedCopy(string $path, Filesystem $target, Filesystem $exposed, bool $dryRun): void
	{
		if (! $exposed->fileExists($path)) {
			return;
		}

		if ($exposed->fileSize($path) === $target->fileSize($path)) {
			if (! $dryRun) {
				$exposed->delete($path);
			}
		}
	}

	private function copyVerified(Filesystem $source, Filesystem $target, string $path, bool $public): void
	{
		$in = $source->readStream($path);

		try {
			$target->writeStream($path, $in, $this->areaWriteConfig($public));
		} finally {
			if (is_resource($in)) {
				fclose($in);
			}
		}

		if (
			$target->fileSize($path) !== $source->fileSize($path)
			|| hash('sha256', $target->read($path)) !== hash('sha256', $source->read($path))
		) {
			$target->delete($path);

			throw new RuntimeException('Copy verification failed for ' . $path);
		}
	}

	/**
	 * Path-based public URL of the public area.
	 *
	 * This says where a public thumbnail would be served from; it does not
	 * check that the object is currently public. Callers decide from the
	 * stored access level, so no remote call is needed at render time.
	 */
	public function publicUrl(string $path): ?string
	{
		$path = $this->normalizePath($path);

		if ($this->publicUrl === null || ! $this->isThumbnailPath($path)) {
			return null;
		}

		$key = $this->joinKey($this->prefix, $this->publicPrefix, $path);

		return $this->publicUrl . '/' . implode(
			'/',
			array_map('rawurlencode', explode('/', $key))
		);
	}

	private function isThumbnailPath(string $path): bool
	{
		return str_starts_with($path, 'thumbnails/');
	}

	private function isPublicVisibility(mixed $visibility): bool
	{
		return $visibility === 'public';
	}

	/**
	 * Resolve the area that holds an existing object.
	 *
	 * Only thumbnails can live in the public area, so other paths cost a
	 * single lookup.
	 */
	private function filesystemFor(
		string $path,
		bool $required = true
	): ?Filesystem {
		if ($this->isThumbnailPath($path)) {
			if ($this->publicFilesystem->fileExists($path)) {
				return $this->publicFilesystem;
			}

			if ($this->protectedThumbnails->fileExists($path)) {
				return $this->protectedThumbnails;
			}

			if ($required) {
				throw new RuntimeException(
					'Storage file does not exist: ' . $path
				);
			}

			return null;
		}

		// The protected adapter reports missing files itself.
		if (! $required) {
			return $this->filesystem->fileExists($path)
				? $this->filesystem
				: null;
		}

		return $this->filesystem;
	}

	/**
	 * Write options of an area: its Cache-Control and, only when S3_USE_ACL
	 * is on and the object is public, the visibility that becomes the
	 * "public-read" ACL.
	 *
	 * @return array<string, string>
	 */
	private function areaWriteConfig(bool $public): array
	{
		$config = [
			'CacheControl' => $public ? self::PUBLIC_CACHE_CONTROL : self::PROTECTED_CACHE_CONTROL,
		];

		if ($public && $this->useAcl) {
			$config['visibility'] = 'public';
		}

		return $config;
	}

	/** Protected area of a path: thumbnails have their own, others the root. */
	private function protectedFor(string $path): Filesystem
	{
		return $this->isThumbnailPath($path) ? $this->protectedThumbnails : $this->filesystem;
	}

	private function joinKey(string ...$parts): string
	{
		return implode('/', array_filter(
			$parts,
			static fn (string $part): bool => $part !== ''
		));
	}

	/**
	 * Drop the (empty) x-amz-acl header the SDK would otherwise send, so
	 * providers without ACL support accept every request.
	 */
	private function omitAclHeader(S3ClientInterface $client): void
	{
		$client->getHandlerList()->prependSign(
			static function (callable $handler): callable {
				return static function ($command, ?RequestInterface $request = null) use ($handler) {
					if (
						$request !== null
						&& $request->hasHeader('x-amz-acl')
						&& $request->getHeaderLine('x-amz-acl') === ''
					) {
						$request = $request->withoutHeader('x-amz-acl');
					}

					return $handler($command, $request);
				};
			},
			'emun-omit-empty-acl'
		);
	}

	private function normalizePath(string $path): string
	{
		$normalized = $this->normalizeSegments($path);

		// Keys under an area prefix belong to that area only.
		foreach ([$this->publicPrefix, $this->protectedPrefix] as $areaPrefix) {
			if ($areaPrefix !== '' && str_starts_with($normalized . '/', $areaPrefix . '/')) {
				throw new InvalidArgumentException(
					'Storage path must not start with an area prefix.'
				);
			}
		}

		return $normalized;
	}

	private function normalizeSegments(string $path): string
	{
		if (
			$path === ''
			|| str_contains($path, "\0")
			|| str_contains($path, '\\')
			|| str_starts_with($path, '/')
			|| preg_match('/^[A-Za-z]:/', $path) === 1
		) {
			throw new InvalidArgumentException(
				'Invalid storage path.'
			);
		}

		$segments = explode('/', $path);

		foreach ($segments as $segment) {
			if (
				$segment === ''
				|| $segment === '.'
				|| $segment === '..'
			) {
				throw new InvalidArgumentException(
					'Invalid storage path segment.'
				);
			}
		}

		return implode('/', $segments);
	}

	private function normalizePrefix(mixed $prefix): string
	{
		if (! is_string($prefix)) {
			throw new InvalidArgumentException(
				'Invalid S3 storage prefix.'
			);
		}

		if ($prefix === '') {
			return '';
		}

		$prefix = trim($prefix, '/');

		if ($prefix === '') {
			return '';
		}

		return $this->normalizeSegments($prefix);
	}

	private function parseBoolean(mixed $value): bool
	{
		if (is_bool($value)) {
			return $value;
		}

		if (is_string($value)) {
			$parsed = filter_var(
				$value,
				FILTER_VALIDATE_BOOLEAN,
				FILTER_NULL_ON_FAILURE
			);

			if ($parsed !== null) {
				return $parsed;
			}
		}

		throw new InvalidArgumentException(
			'Invalid S3 path-style endpoint configuration.'
		);
	}
}
