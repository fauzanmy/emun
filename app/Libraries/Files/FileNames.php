<?php

declare(strict_types=1);

namespace App\Libraries\Files;

/**
 * Client file names made safe for storage records and HTTP headers.
 */
final class FileNames
{
	/**
	 * Keep only the base name, without control characters.
	 *
	 * Windows separators count as separators, so "C:\dir\a.pdf" becomes
	 * "a.pdf". An empty result falls back to $fallback.
	 */
	public static function sanitize(string $filename, string $fallback = 'file'): string
	{
		$filename = basename(str_replace('\\', '/', $filename));
		$filename = preg_replace('/[\x00-\x1F\x7F]/', '', $filename) ?? '';
		$filename = trim($filename);

		return $filename !== '' ? $filename : $fallback;
	}
}
