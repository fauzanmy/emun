<?php

declare(strict_types=1);

namespace App\Libraries\Thumbnails;

use App\Libraries\Storage\StorageManager;
use App\Models\ItemFileModel;

/**
 * Turns a thumbnail row into a URL, without touching storage.
 *
 * Reads only the row and its metadata: no exists(), no checksum, no file
 * content. Public assets get a direct URL (web server, S3 public URL or CDN);
 * when the disk has no public URL they use the application endpoint. Every
 * other access level always uses the endpoint, which checks permission, so a
 * direct URL is never produced for an object that is not public.
 */
class ThumbnailUrlResolver
{
	/** Application endpoint: media/{item_files.id}/{variant}. */
	public const ENDPOINT = 'media/%d/%s';

	/** Fallback order per requested variant. */
	private const FALLBACK = [
		'small'  => ['small', 'medium', 'large'],
		'medium' => ['medium', 'large', 'small'],
		'large'  => ['large', 'medium', 'small'],
	];

	private StorageManager $storage;

	public function __construct(?StorageManager $storage = null)
	{
		$this->storage = $storage ?? service('storage');
	}

	/**
	 * URL of a variant, or null when the row has no usable variant.
	 *
	 * @param array<string, mixed> $row
	 */
	public function url(array $row, string $variant = 'small'): ?string
	{
		$name = $this->variantName($row, $variant);

		return $name === null ? null : $this->urlFor($row, $name);
	}

	/**
	 * srcset of every variant, one candidate per width.
	 *
	 * @param array<string, mixed> $row
	 */
	public function srcset(array $row): string
	{
		$entries = [];

		foreach ($this->variants($row) as $name => $variant) {
			$width = (int) ($variant['width'] ?? 0);

			if ($width < 1) {
				continue;
			}

			$url = $this->urlFor($row, (string) $name);
			if ($url !== null) {
				$entries[$width] = $url . ' ' . $width . 'w';
			}
		}

		ksort($entries, SORT_NUMERIC);

		return implode(', ', array_values($entries));
	}

	/**
	 * Intrinsic width or height of a variant.
	 *
	 * @param array<string, mixed> $row
	 */
	public function dimension(array $row, string $variant, string $dimension): ?int
	{
		if (! in_array($dimension, ['width', 'height'], true)) {
			return null;
		}

		$name = $this->variantName($row, $variant);
		if ($name === null) {
			return null;
		}

		$value = (int) ($this->variants($row)[$name][$dimension] ?? 0);

		return $value > 0 ? $value : null;
	}

	/**
	 * Object path of a variant (with fallback), or null.
	 *
	 * @param array<string, mixed> $row
	 */
	public function variantPath(array $row, string $variant): ?string
	{
		$name = $this->variantName($row, $variant);

		return $name === null ? null : (string) $this->variants($row)[$name]['path'];
	}

	/**
	 * Name of the variant to use for a request, applying the fallback order.
	 *
	 * @param array<string, mixed> $row
	 */
	public function variantName(array $row, string $variant): ?string
	{
		$variants = $this->variants($row);

		foreach (self::FALLBACK[$variant] ?? self::FALLBACK['small'] as $name) {
			if (isset($variants[$name]['path']) && is_string($variants[$name]['path'])) {
				return $name;
			}
		}

		return null;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, array<string, mixed>>
	 */
	private function variants(array $row): array
	{
		$variants = ItemFileModel::decodeMetadata($row['metadata'] ?? null)['variants'] ?? [];

		return is_array($variants) ? $variants : [];
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private function urlFor(array $row, string $name): ?string
	{
		$id = (int) ($row['id'] ?? 0);

		if (($row['access'] ?? null) === ThumbnailService::ACCESS_PUBLIC) {
			$direct = $this->storage->disk()->publicUrl((string) $this->variants($row)[$name]['path']);

			if ($direct !== null) {
				return $direct;
			}
		}

		return $id > 0 ? site_url(sprintf(self::ENDPOINT, $id, $name)) : null;
	}
}
