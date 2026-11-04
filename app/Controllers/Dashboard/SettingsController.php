<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;

class SettingsController extends BaseController
{
	public function index()
	{
		return view('dashboard/settings/index', [
			'title'        => 'Settings',
			'subtitle'     => 'Site configuration',

			'siteTitle'    => setting('Site.siteTitle'),
			'siteTagline'  => setting('Site.siteTagline'),
			'siteDesc'     => setting('Site.siteDesc'),
			'siteLogo'     => setting('Site.siteLogo'),
			'siteFavicon'  => setting('Site.siteFavicon'),

			'recentItems'  => (int) (setting('Site.recentItems') ?? 6),
		]);
	}

	public function save()
	{
		$rules = [
			'siteTitle'    => 'required|min_length[3]',
			'siteTagline'  => 'permit_empty|max_length[255]',
			'siteDesc'     => 'permit_empty|max_length[500]',
			'siteLogo'     => 'permit_empty',
			'siteFavicon'  => 'permit_empty',
			'recentItems'  => 'required|is_natural_no_zero|less_than_equal_to[50]',
		];

		if (! $this->validate($rules)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		setting()->setMany([
			'Site.siteTitle'    => $this->request->getPost('siteTitle'),
			'Site.siteTagline'  => $this->request->getPost('siteTagline'),
			'Site.siteDesc'     => $this->request->getPost('siteDesc'),
			'Site.siteLogo'     => $this->request->getPost('siteLogo'),
			'Site.siteFavicon'  => $this->request->getPost('siteFavicon'),

			'Site.recentItems'  => (int) $this->request->getPost('recentItems'),
		]);

		return redirect()
			->route('dashboard.settings.index')
			->with('success', 'Settings updated successfully.');
	}
}