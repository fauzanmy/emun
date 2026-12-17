<?php

declare(strict_types=1);

namespace App\Libraries\Files;

/**
 * MIME type detection from file content, never from the client.
 */
final class MimeDetector
{
	/**
	 * The lower-case MIME type of a readable local file, or null when it
	 * cannot be detected (missing file, no fileinfo extension).
	 */
	public static function detect(string $path): ?string
	{
		if (! is_file($path) || ! function_exists('finfo_open')) {
			return null;
		}

		$finfo = finfo_open(FILEINFO_MIME_TYPE);

		if ($finfo === false) {
			return null;
		}

		try {
			$mimeType = finfo_file($finfo, $path);
		} finally {
			finfo_close($finfo);
		}

		if (! is_string($mimeType) || $mimeType === '') {
			return null;
		}

		return strtolower(trim($mimeType));
	}
}
