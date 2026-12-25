<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Libraries\Themes\ThemeManager;
use App\Libraries\Themes\ThemeInstaller;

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

	/**
	 * Install theme package.
	 */
	public function install()
	{
		$file = $this->request->getFile(
			'theme_zip'
		);

		// The field is missing, or the upload exceeded post_max_size.
		if ($file === null) {
			return redirect()->back()->with('error', 'Choose a theme ZIP file to install.');
		}

		$installer = new ThemeInstaller();

		if (! $installer->install($file)) {

			return redirect()->back()->with('error','Failed to install theme.');
		}

		return redirect()->route(
			'themes.index')->with('success','Theme installed successfully.'
		);
	}

	/**
	 * --------------------------------------------------------------------------
	 * Delete Theme
	 * --------------------------------------------------------------------------
	 *
	 * Deletes an installed theme from the Theme Manager.
	 *
	 * Protected themes:
	 *
	 * - Active theme
	 * - Default theme
	 *
	 * @param string $slug Theme slug.
	 *
	 * @return \CodeIgniter\HTTP\RedirectResponse
	 */
	public function delete(
		string $slug
	) {
		if (! $this->themes->delete($slug)) {

			return redirect()
				->back()
				->with(
					'error',
					'Failed to delete theme.'
				);
		}

		return redirect()
			->route('themes.index')
			->with(
				'success',
				'Theme deleted successfully.'
			);
	}

	/**
	 * --------------------------------------------------------------------------
	 * Theme Screenshot Preview
	 * --------------------------------------------------------------------------
	 *
	 * Serves theme screenshot files for dashboard preview.
	 *
	 * @param string $slug Theme slug.
	 *
	 * @return \CodeIgniter\HTTP\ResponseInterface
	 */
	public function screenshot(
		string $slug
	) {
		$themeManager = new \App\Libraries\Themes\ThemeManager();

		$file = $themeManager->getScreenshotPath(
			$slug
		);

		if ($file === null) {
			throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
		}

		return response()->download(
			$file,
			null,
			true
		);
	}
}
