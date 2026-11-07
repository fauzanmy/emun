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
			'siteTitle'    => 'required|string|min_length[3]|max_length[100]',
			'siteTagline'  => 'permit_empty|string|max_length[255]',
			'siteDesc'     => 'permit_empty|string|max_length[500]',
			'siteLogo'     => 'permit_empty|string|max_length[500]|valid_url_strict[https]',
			'siteFavicon'  => 'permit_empty|string|max_length[500]|valid_url_strict[https]',
			'recentItems'  => 'required|is_natural_no_zero|less_than_equal_to[50]',
		];

		if (! $this->validate($rules)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		$data = $this->validator->getValidated();

		setting()->setMany([
			'Site.siteTitle'    => trim($data['siteTitle']),
			'Site.siteTagline'  => trim($data['siteTagline'] ?? ''),
			'Site.siteDesc'     => trim($data['siteDesc'] ?? ''),
			'Site.siteLogo'     => trim($data['siteLogo'] ?? ''),
			'Site.siteFavicon'  => trim($data['siteFavicon'] ?? ''),

			'Site.recentItems'  => (int) $data['recentItems'],
		]);

		return redirect()
			->route('dashboard.settings.index')
			->with('success', 'Settings updated successfully.');
	}
}