<?php

declare(strict_types=1);

namespace App\Libraries\Files;

/**
 * Safe Content-Disposition header value for stored files.
 */
final class ContentDisposition
{
	/**
	 * @param string $disposition attachment or inline
	 */
	public static function header(string $filename, string $disposition = 'attachment'): string
	{
		$ascii = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?? 'file';
		$ascii = str_replace(['\\', '"'], '_', $ascii);

		return $disposition . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename);
	}
}
