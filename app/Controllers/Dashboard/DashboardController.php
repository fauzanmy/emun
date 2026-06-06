<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

class DashboardController extends BaseController
{
	public function index()
	{
		return view('dashboard/home/index', [
			'title'    => 'Dashboard',
			'subtitle' => 'Repository & Digital Asset Management',
		]);
	}
}
