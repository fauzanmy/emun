<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

class SettingsController extends BaseController
{
	public function index()
	{
		$data = [
			'siteTitle'     => setting('Site.siteTitle'),
			'siteTagline'	=> setting('Site.siteTagline'),
			'siteDesc'		=> setting('Site.siteDesc'),
			'siteLogo'		=> setting('Site.siteLogo'),
			'siteFavicon'	=> setting('Site.siteFavicon'),
		];

		return view('dashboard/settings/index', $data);
	}

	public function save()
	{
		$rules = [
			'siteTitle'     => 'required|min_length[3]',
			'siteTagline'   => 'permit_empty|max_length[255]',
			'siteDesc' 		=> 'permit_empty|max_length[500]',
			'siteLogo'      => 'permit_empty',
			'siteFavicon'   => 'permit_empty',
		];

		if (! $this->validate($rules)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		setting()->setMany([
			'Site.siteTitle'       => $this->request->getPost('siteTitle'),
			'Site.siteTagline'     => $this->request->getPost('siteTagline'),
			'Site.siteDesc' 	   => $this->request->getPost('siteDesc'),
			'Site.siteLogo'        => $this->request->getPost('siteLogo'),
			'Site.siteFavicon'     => $this->request->getPost('siteFavicon'),
		]);

		return redirect()
			->to(route_to('dashboard.settings.index'))
			->with('message', 'Setting Update');
	}
}
