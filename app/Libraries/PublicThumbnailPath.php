<?php

declare(strict_types=1);

namespace App\Libraries;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Builds deterministic public paths for synchronized thumbnail variants.
 *
 * Public files are grouped by the file record's creation month so URL
 * generation and filesystem synchronization always resolve the same path.
 */
class PublicThumbnailPath
{
    private const VARIANT_SUFFIXES = ['small' => 's', 'medium' => 'm', 'large' => 'l'];

    /**
     * Return a path relative to public/uploads/thumbnails.
     *
     * @param array<string, mixed> $file
     */
    public function relativePath(int $itemId, array $file, ?string $variant = null): string
    {
        if ($itemId < 1) {
            throw new InvalidArgumentException('Item ID must be greater than zero.');
        }

        $metadata = \App\Models\ItemFileModel::decodeMetadata($file['metadata'] ?? null);
        $variant ??= (string) ($metadata['variant'] ?? 'small');
        if (! isset(self::VARIANT_SUFFIXES[$variant])) {
            throw new InvalidArgumentException('Unknown thumbnail variant.');
        }

        $storedName = basename((string) ($file['stored_name'] ?? ''));
        if (preg_match('/\A[a-f0-9]{32}\.(?:jpg|jpeg|png|webp)\z/i', $storedName) !== 1) {
            throw new InvalidArgumentException('Invalid thumbnail stored name.');
        }

        $createdAt = trim((string) ($file['created_at'] ?? ''));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $createdAt);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d H:i:s') !== $createdAt
        ) {
            throw new InvalidArgumentException('Thumbnail created_at must use Y-m-d H:i:s format.');
        }

        $suffix = self::VARIANT_SUFFIXES[$variant];
        $extension = pathinfo($storedName, PATHINFO_EXTENSION);
        $hash = pathinfo($storedName, PATHINFO_FILENAME);
        return $date->format('Y/m') . '/item-' . $itemId . '-' . $hash . '-' . $suffix . '.' . $extension;
    }
}
