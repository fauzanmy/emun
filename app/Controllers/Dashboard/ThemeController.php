<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Libraries\ThemeManager;

/**
 * Theme management controller.
 */
class ThemeController extends BaseController
{
	/**
	 * Theme manager instance.
	 */
	protected ThemeManager $themes;

	public function __construct()
	{
		$this->themes = new ThemeManager();
	}

	/**
	 * Display installed themes.
	 */
	public function index()
	{
		return view('dashboard/themes/index',[
			'themes'		=> $this->themes->getThemes(),
			'activeTheme'	=> $this->themes->getActiveTheme(),
		]);

	}

	/**
	 * Activate selected theme
	 */
	public function activate(string $slug)
	{
		if (! $this->themes->activate($slug)) {
			return redirect()->back()->with('error', 'Failed to activate theme.');
		}

		return redirect()->route('themes.index')->with('success', 'Theme activated successfully.');
	}

}
