<?php

declare(strict_types=1);

namespace App\Libraries;

use DateTimeImmutable;
use InvalidArgumentException;

class PublicThumbnailPath
{
	private const VARIANT_SUFFIXES = [
		'small'  => 's',
		'medium' => 'm',
		'large'  => 'l',
	];

	/**
	 * Return a path relative to public/uploads/thumbnails.
	 *
	 * @param array<string, mixed> $file
	 */
	public function relativePath(
		int $itemId,
		array $file,
		?string $variant = null
	): string {
		if ($itemId < 1) {
			throw new InvalidArgumentException(
				'Item ID must be greater than zero.'
			);
		}

		$metadata = \App\Models\ItemFileModel::decodeMetadata(
			$file['metadata'] ?? null
		);

		$variant ??= (string) ($metadata['variant'] ?? 'small');

		if (! isset(self::VARIANT_SUFFIXES[$variant])) {
			throw new InvalidArgumentException(
				'Unknown thumbnail variant.'
			);
		}

		$storedName = basename(
			(string) ($file['stored_name'] ?? '')
		);

		if (
			preg_match(
				'/\A([a-f0-9]{32})(?:-([sml]))?\.(jpg|jpeg|png|webp)\z/i',
				$storedName,
				$matches
			) !== 1
		) {
			throw new InvalidArgumentException(
				'Invalid thumbnail stored name.'
			);
		}

		$suffix = self::VARIANT_SUFFIXES[$variant];

		// If the filename already has a suffix, it must match the variant.
		if (
			isset($matches[2])
			&& $matches[2] !== ''
			&& strtolower($matches[2]) !== $suffix
		) {
			throw new InvalidArgumentException(
				'Thumbnail filename does not match its variant.'
			);
		}

		$createdAt = trim(
			(string) ($file['created_at'] ?? '')
		);

		$date = DateTimeImmutable::createFromFormat(
			'!Y-m-d H:i:s',
			$createdAt
		);

		$errors = DateTimeImmutable::getLastErrors();

		if (
			$date === false
			|| (
				$errors !== false
				&& (
					$errors['warning_count'] > 0
					|| $errors['error_count'] > 0
				)
			)
			|| $date->format('Y-m-d H:i:s') !== $createdAt
		) {
			throw new InvalidArgumentException(
				'Thumbnail created_at must use Y-m-d H:i:s format.'
			);
		}

		$hash = strtolower($matches[1]);
		$extension = strtolower($matches[3]);

		return $date->format('Y/m')
			. '/item-' . $itemId
			. '-' . $hash
			. '-' . $suffix
			. '.' . $extension;
	}
}