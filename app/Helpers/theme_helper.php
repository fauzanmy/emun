<?php

if (! function_exists('theme_view')) {

	/**
	 * Resolve theme template.
	 *
	 * Resolution chain:
	 *
	 * page.php    -> layout.php
	 * section.php -> layout.php
	 * search.php  -> layout.php
	 * home.php    -> layout.php
	 */
	function theme_view(string $template): string
	{
		/**
		 * Get active theme.
		 */
		$theme = setting('Emun.theme') ?: config('Emun')->theme;

		/*
		|--------------------------------------------------------------------------
		| Candidate #1 — Exact template match
		|--------------------------------------------------------------------------
		*/

		$view = sprintf(
			'themes/%s/%s',
			$theme,
			$template
		);

		$viewPath = APPPATH . 'Views/' . $view . '.php';

		if (is_file($viewPath)) {
			return $view;
		}

		/*
		|--------------------------------------------------------------------------
		| Candidate #2 — Fallback to layout.php
		|--------------------------------------------------------------------------
		*/

		$layout = sprintf(
			'themes/%s/layout',
			$theme
		);

		$layoutPath = APPPATH . 'Views/' . $layout . '.php';

		if (is_file($layoutPath)) {
			return $layout;
		}

		/*
		|--------------------------------------------------------------------------
		| Invalid Theme
		|--------------------------------------------------------------------------
		*/

		throw new RuntimeException(
			sprintf(
				'Theme "%s" is invalid. Missing template "%s.php" and layout.php.',
				$theme,
				$template
			)
		);
	}
}

if (! function_exists('theme_asset')) {

	/**
	 * Generate theme asset URL.
	 */
	function theme_asset(string $path): string
	{
		$theme = setting('Emun.theme') ?: config('Emun')->theme;

		return base_url(
			'themes/' . $theme . '/' . ltrim($path, '/')
		);
	}
}

// Site Settings helpers (site_logo_url(), site_head_tags(), ...) are needed by every theme.
helper('site');