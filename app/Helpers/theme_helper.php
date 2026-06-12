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
		$theme = config('Emun')->theme;

		/*
		|--------------------------------------------------------------------------
		| Candidate #1
		|--------------------------------------------------------------------------
		*/

		$view = sprintf(
			'themes/%s/%s',
			$theme,
			$template
		);

		$viewPath = APPPATH
			. 'Views/'
			. $view
			. '.php';

		if (is_file($viewPath)) {
			return $view;
		}

		/*
		|--------------------------------------------------------------------------
		| Candidate #2
		|--------------------------------------------------------------------------
		*/

		$layout = sprintf(
			'themes/%s/layout',
			$theme
		);

		$layoutPath = APPPATH
			. 'Views/'
			. $layout
			. '.php';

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
				'Theme "%s" is invalid. Missing template "%s.php" and layout.php',
				$theme,
				$template
			)
		);
	}
}