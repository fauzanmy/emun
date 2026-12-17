<?php

namespace App\Libraries\Themes;

use CodeIgniter\HTTP\Files\UploadedFile;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use Throwable;
use ZipArchive;

/**
 * Install themes from ZIP packages.
 */
class ThemeInstaller
{
	/**
	 * Theme destination path.
	 */
	protected string $themePath;

	/**
	 * Maximum number of ZIP entries.
	 */
	protected int $maxEntries = 1000;

	/**
	 * Maximum total uncompressed size (100 MB).
	 */
	protected int $maxTotalSize = 100 * 1024 * 1024;

	/**
	 * Maximum individual file size (25 MB).
	 */
	protected int $maxFileSize = 25 * 1024 * 1024;

	public function __construct()
	{
		$this->themePath = APPPATH . 'Views/themes/';
	}

	/**
	 * Install theme package.
	 */
	public function install(UploadedFile $file): bool
	{
		if (
			! $file->isValid()
			|| $file->getError() !== UPLOAD_ERR_OK
			|| strtolower($file->getExtension()) !== 'zip'
		) {
			return false;
		}

		$tempFile = $file->getTempName();

		if (! is_file($tempFile)) {
			return false;
		}

		$zip = new ZipArchive();

		if ($zip->open($tempFile) !== true) {
			return false;
		}

		$stagingPath = null;

		try {
			// Locate the theme directory at the ZIP root.
			$themeRoot = $this->findThemeRoot($zip);

			if ($themeRoot === null) {
				return false;
			}

			$slug = rtrim($themeRoot, '/');

			if (! $this->isValidSlug($slug)) {
				return false;
			}

			$destination = $this->themePath . $slug;

			if (
				file_exists($destination)
				|| is_link($destination)
			) {
				return false;
			}

			// Validate every archive entry before extraction.
			$entries = $this->validateEntries(
				$zip,
				$themeRoot
			);

			if ($entries === null) {
				return false;
			}

			// Validate theme metadata.
			$themeJson = $zip->getFromName(
				$themeRoot . 'theme.json'
			);

			if ($themeJson === false) {
				return false;
			}

			try {
				$metadata = json_decode(
					$themeJson,
					true,
					512,
					JSON_THROW_ON_ERROR
				);
			} catch (\JsonException) {
				return false;
			}

			if (
				! is_array($metadata)
				|| ! isset($metadata['name'], $metadata['version'])
				|| ! is_string($metadata['name'])
				|| ! is_string($metadata['version'])
				|| trim($metadata['name']) === ''
				|| trim($metadata['version']) === ''
			) {
				return false;
			}

			// Create a temporary directory inside the theme directory.
			$stagingPath = $this->themePath
				. '.install_'
				. bin2hex(random_bytes(16));

			if (! mkdir($stagingPath, 0755)) {
				return false;
			}

			// Extract only the entries that passed validation.
			if (! $zip->extractTo($stagingPath, $entries)) {
				return false;
			}

			$extractedTheme = $stagingPath
				. DIRECTORY_SEPARATOR
				. $slug;

			// Verify the expected theme structure.
			if (
				! is_dir($extractedTheme)
				|| is_link($extractedTheme)
				|| ! is_file($extractedTheme . '/theme.json')
				|| is_link($extractedTheme . '/theme.json')
			) {
				return false;
			}

			// Move the completed theme into its final location.
			if (
				file_exists($destination)
				|| is_link($destination)
				|| ! rename($extractedTheme, $destination)
			) {
				return false;
			}

			return true;

		} catch (Throwable $e) {
			log_message(
				'error',
				'Theme installation failed: {message}',
				['message' => $e->getMessage()]
			);

			return false;

		} finally {
			$zip->close();

			if (
				$stagingPath !== null
				&& is_dir($stagingPath)
			) {
				$this->removeDirectory($stagingPath);
			}
		}
	}

	/**
	 * Locate a theme directory at the ZIP root.
	 *
	 * Expected structure:
	 *
	 * theme-slug/
	 *     theme.json
	 */
	protected function findThemeRoot(ZipArchive $zip): ?string
	{
		$themeRoot = null;

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = $zip->getNameIndex($i);

			if (! is_string($name)) {
				return null;
			}

			if (preg_match(
				'/^([a-zA-Z0-9_-]+)\/theme\.json$/',
				$name,
				$matches
			)) {
				if ($themeRoot !== null) {
					return null;
				}

				$themeRoot = $matches[1] . '/';
			}
		}

		return $themeRoot;
	}

	/**
	 * Validate all ZIP entries before extraction.
	 *
	 * @return array<int, string>|null
	 */
	protected function validateEntries(
		ZipArchive $zip,
		string $themeRoot
	): ?array {
		if (
			$zip->numFiles < 1
			|| $zip->numFiles > $this->maxEntries
		) {
			return null;
		}

		$slug = rtrim($themeRoot, '/');

		$entries = [];
		$seen = [];
		$totalSize = 0;

		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = $zip->getNameIndex($i);

			if (
				! is_string($name)
				|| $name === ''
				|| str_contains($name, "\0")
				|| str_contains($name, '\\')
				|| str_starts_with($name, '/')
				|| preg_match('/^[a-zA-Z]:/', $name)
			) {
				return null;
			}

			$isDirectory = str_ends_with($name, '/');
			$normalized = $isDirectory
				? rtrim($name, '/')
				: $name;

			if ($normalized === '') {
				return null;
			}

			// Reject paths outside the expected theme directory.
			if (
				$normalized !== $slug
				&& ! str_starts_with($normalized, $themeRoot)
			) {
				return null;
			}

			// Reject traversal and ambiguous path components.
			$parts = explode('/', $normalized);

			foreach ($parts as $part) {
				if (
					$part === ''
					|| $part === '.'
					|| $part === '..'
					|| str_contains($part, ':')
				) {
					return null;
				}
			}

			// Reject duplicate archive paths.
			if (isset($seen[$normalized])) {
				return null;
			}

			$seen[$normalized] = true;

			// Check archive entry attributes for symlinks
			// and unsupported special file types.
			$opsys = 0;
			$attributes = 0;

			if (
				$zip->getExternalAttributesIndex(
					$i,
					$opsys,
					$attributes
				)
				&& $opsys === ZipArchive::OPSYS_UNIX
			) {
				$mode = ($attributes >> 16) & 0170000;

				if (
					$mode !== 0
					&& ! in_array(
						$mode,
						[0100000, 0040000],
						true
					)
				) {
					return null;
				}
			}

			$stat = $zip->statIndex($i);

			if (
				$stat === false
				|| ! isset($stat['size'])
				|| $stat['size'] < 0
			) {
				return null;
			}

			$size = (int) $stat['size'];

			if ($size > $this->maxFileSize) {
				return null;
			}

			$totalSize += $size;

			if ($totalSize > $this->maxTotalSize) {
				return null;
			}

			// Keep the archive structure unchanged during extraction.
			$entries[] = $name;
		}

		// Require theme.json to be a file within the theme root.
		if (! isset($seen[$slug . '/theme.json'])) {
			return null;
		}

		return $entries;
	}

	/**
	 * Validate theme slug.
	 */
	protected function isValidSlug(string $slug): bool
	{
		return (bool) preg_match(
			'/^[a-zA-Z0-9_-]+$/',
			$slug
		);
	}

	/**
	 * Remove a temporary directory recursively.
	 */
	protected function removeDirectory(string $directory): void
	{
		if (is_link($directory)) {
			unlink($directory);

			return;
		}

		if (! is_dir($directory)) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(
				$directory,
				FilesystemIterator::SKIP_DOTS
			),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($iterator as $item) {
			$path = $item->getPathname();

			if ($item->isDir() && ! $item->isLink()) {
				rmdir($path);
			} else {
				unlink($path);
			}
		}

		rmdir($directory);
	}
}