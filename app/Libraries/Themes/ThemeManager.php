<?php

declare(strict_types=1);

namespace App\Libraries\Themes;

use JsonException;
use Throwable;

/**
 * Manage frontend themes.
 */
class ThemeManager
{
	/**
	 * Theme root path.
	 */
	protected string $themePath;

	public function __construct()
	{
		$this->themePath = APPPATH . 'Views/themes/';
	}

	/**
	 * Validate theme slug to prevent path traversal attacks.
	 *
	 * Only alphanumeric, dash, and underscore are allowed.
	 */
	private function isValidSlug(string $slug): bool
	{
		return (bool) preg_match('/^[a-zA-Z0-9_\-]+$/', $slug);
	}

	/**
	 * Get active theme slug.
	 */
	public function getActiveTheme(): string
	{
		return setting('Emun.theme') ?: config('Emun')->theme;
	}

	/**
	 * Check whether a theme directory exists.
	 */
	public function themeExists(string $slug): bool
	{
		if (! $this->isValidSlug($slug)) {
			return false;
		}

		return is_dir($this->themePath . $slug);
	}

	/**
	 * Get all installed themes.
	 *
	 * Only themes with a valid theme.json are included.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getThemes(): array
	{
		$themes = [];

		$directories = glob(
			$this->themePath . '*',
			GLOB_ONLYDIR
		);

		if ($directories === false) {
			return [];
		}

		foreach ($directories as $directory) {
			$slug = basename($directory);

			$theme = $this->getTheme($slug);

			if ($theme !== null) {
				$themes[] = $theme;
			}
		}

		return $themes;
	}

	/**
	 * Get theme information from theme.json.
	 *
	 * Returns null if slug is invalid, theme.json is missing,
	 * unreadable, malformed, or missing required fields.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getTheme(string $slug): ?array
	{
		if (! $this->isValidSlug($slug)) {
			return null;
		}

		$jsonFile = $this->themePath
			. $slug
			. DIRECTORY_SEPARATOR
			. 'theme.json';

		if (! is_file($jsonFile)) {
			return null;
		}

		$json = file_get_contents($jsonFile);

		if ($json === false) {
			return null;
		}

		try {
			$data = json_decode(
				$json,
				true,
				512,
				JSON_THROW_ON_ERROR
			);
		} catch (\JsonException) {
			return null;
		}

		if (! is_array($data)) {
			return null;
		}

		if (empty($data['name']) || empty($data['version'])) {
			return null;
		}

		// Normalize Theme Metadata

		$data['slug'] = $slug;

		$data['author'] = $data['author'] ?? null;

		$data['description'] = $data['description'] ?? null;

		$data['homepage'] = $data['homepage'] ?? null;

		$data['license'] = $data['license'] ?? null;

		$data['screenshot'] = $this->getScreenshot(
			$slug
		);

		return $data;
	}

	/**
	 * Publish theme assets to the public directory.
	 *
	 * Uses an atomic temp-dir swap to avoid leaving a broken
	 * public directory if the copy fails mid-way.
	 *
	 * Returns false if the theme has no assets/ folder,
	 * the slug is invalid, or the temp directory cannot be created.
	 */
	public function publishAssets(string $slug): bool
	{
		if (! $this->isValidSlug($slug)) {
			return false;
		}

		$source = $this->themePath . $slug . '/assets';
		$target = FCPATH . 'themes/' . $slug;

		if (! is_dir($source)) {
			return false;
		}

		// Copy to a temp directory first (atomic swap).
		$temp = $target . '_tmp_' . time();

		if (! mkdir($temp, 0755, true) && ! is_dir($temp)) {
			return false;
		}

		try {
			$this->copyDirectory($source, $temp);

			// Swap: remove old, rename temp to target.
			if (is_dir($target)) {
				$this->deleteDirectory($target);
			}

			if (! rename($temp, $target)) {
				$this->deleteDirectory($temp);

				return false;
			}
		} catch (Throwable) {
			if (is_dir($temp)) {
				$this->deleteDirectory($temp);
			}

			return false;
		}

		return true;
	}

	/**
	 * Copy a directory recursively.
	 */
	protected function copyDirectory(
		string $source,
		string $target
	): void {

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator(
				$source,
				\FilesystemIterator::SKIP_DOTS
			),
			\RecursiveIteratorIterator::SELF_FIRST
		);


		foreach ($iterator as $item) {
			$subPathname = substr($item->getPathname(), strlen($source) + 1);
			$destination = $target . DIRECTORY_SEPARATOR . $subPathname;

			if ($item->isDir()) {
				if (! is_dir($destination)) {
					mkdir($destination, 0755, true);
				}

				continue;
			}

			copy($item->getPathname(), $destination);
		}
	}

	/**
	 * Delete a directory recursively.
	 */
	protected function deleteDirectory(string $directory): void
	{
		if (! is_dir($directory)) {
			return;
		}

		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator(
				$directory,
				\FilesystemIterator::SKIP_DOTS
			),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($items as $item) {
			if ($item->isDir()) {
				rmdir($item->getPathname());
			} else {
				unlink($item->getPathname());
			}
		}

		rmdir($directory);
	}

	/**
	 * Activate a theme.
	 *
	 * Validation chain (fail-fast):
	 *   1. Slug format       — prevent path traversal
	 *   2. Directory exists  — theme folder present
	 *   3. theme.json valid  — required metadata exists
	 *   4. Publish assets    — only if assets/ folder exists; skip otherwise
	 *   5. Persist setting   — the theme becomes active here
	 *   6. Clean up          — remove assets of other themes, only now that
	 *                          they are no longer in use
	 */
	public function activate(string $slug): bool
	{
		// 1. Slug validation.
		if (! $this->isValidSlug($slug)) {
			return false;
		}

		// 2. Directory check.
		if (! $this->themeExists($slug)) {
			return false;
		}

		// 3. theme.json validation.
		if ($this->getTheme($slug) === null) {
			return false;
		}

		// 4. Publish assets only if assets/ folder exists.
		$assetsSource = $this->themePath . $slug . '/assets';

		if (is_dir($assetsSource)) {
			if (! $this->publishAssets($slug)) {
				return false;
			}
		}

		// 5. Persist active theme to settings.
		try {
			setting()->set('Emun.theme', $slug);
		} catch (Throwable) {
			return false;
		}

		// 6. Delete old published themes. The new theme is already active,
		// so leftovers are only logged.
		try {
			$this->cleanupPublishedThemes($slug);
		} catch (Throwable $e) {
			log_message('warning', 'Unable to remove old theme assets: {message}', [
				'message' => $e->getMessage(),
			]);
		}

		return true;
	}


	/**
	 * Remove published assets from inactive themes.
	 */
	protected function cleanupPublishedThemes(string $activeSlug): void
	{
		$themesPath = FCPATH . 'themes';

		if (! is_dir($themesPath)) {
			return;
		}

		$directories = glob(
			$themesPath . '/*',
			GLOB_ONLYDIR
		);

		if ($directories === false) {
			return;
		}

		foreach ($directories as $directory) {

			$slug = basename($directory);

			if ($slug === $activeSlug) {
				continue;
			}

			$this->deleteDirectory(
				$directory
			);
		}
	}

	/**
	 * --------------------------------------------------------------------------
	 * Delete Installed Theme
	 * --------------------------------------------------------------------------
	 *
	 * Removes an installed theme from the application.
	 *
	 * Protection rules:
	 *
	 * - The default theme cannot be deleted.
	 * - The currently active theme cannot be deleted.
	 * - Published assets are removed automatically.
	 *
	 * The operation removes:
	 *
	 *     app/Views/themes/<slug>
	 *
	 * and:
	 *
	 *     public/themes/<slug>
	 *
	 * @param string $slug Theme slug.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function delete(string $slug): bool
	{
		if (! $this->isValidSlug($slug)) {
			return false;
		}

		// Protect default theme.
		if ($slug === 'default') {
			return false;
		}

		// Protect active theme.
		if ($slug === $this->getActiveTheme()) {
			return false;
		}

		$themePath = $this->themePath . $slug;

		if (! is_dir($themePath)) {
			return false;
		}

		$this->deleteDirectory(
			$themePath
		);

		$publishedPath = FCPATH
			. 'themes/'
			. $slug;

		if (is_dir($publishedPath)) {
			$this->deleteDirectory(
				$publishedPath
			);
		}

		return true;
	}

	/**
	 * --------------------------------------------------------------------------
	 * Get Theme Screenshot
	 * --------------------------------------------------------------------------
	 *
	 * Returns the screenshot filename if available.
	 *
	 * Supported formats:
	 *
	 * - screenshot.png
	 * - screenshot.jpg
	 * - screenshot.jpeg
	 * - screenshot.webp
	 *
	 * @param string $slug Theme slug.
	 *
	 * @return string|null
	 */
	public function getScreenshot(string $slug): ?string
	{
		if (! $this->isValidSlug($slug)) {
			return null;
		}

		$files = [
			'screenshot.png',
			'screenshot.jpg',
			'screenshot.jpeg',
			'screenshot.webp',
		];

		foreach ($files as $file) {

			$path = $this->themePath
				. $slug
				. DIRECTORY_SEPARATOR
				. $file;

			if (is_file($path)) {
				return $file;
			}
		}

		return null;
	}

	/**
	 * --------------------------------------------------------------------------
	 * Get Theme Screenshot Path
	 * --------------------------------------------------------------------------
	 *
	 * Returns the absolute screenshot path if available.
	 *
	 * Supported formats:
	 *
	 * - screenshot.png
	 * - screenshot.jpg
	 * - screenshot.jpeg
	 * - screenshot.webp
	 *
	 * @param string $slug Theme slug.
	 *
	 * @return string|null
	 */
	public function getScreenshotPath(string $slug): ?string
	{
		if (! $this->isValidSlug($slug)) {
			return null;
		}
				
		$files = [
			'screenshot.png',
			'screenshot.jpg',
			'screenshot.jpeg',
			'screenshot.webp',
		];

		foreach ($files as $file) {

			$path = $this->themePath
				. $slug
				. DIRECTORY_SEPARATOR
				. $file;

			if (is_file($path)) {
				return $path;
			}
		}

		return null;
	}
}
