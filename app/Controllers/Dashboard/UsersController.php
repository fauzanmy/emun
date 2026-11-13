<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Models\UserModel;

class UsersController extends BaseController
{
	public function index(): string
	{
		$model = new UserModel();

		$search = trim((string) $this->request->getGet('q'));

		if ($search !== '') {
			$authConfig   = config('Auth');
			$userTable    = $authConfig->tables['users'];
			$identityTable = $authConfig->tables['identities'];

			$model
				->select($userTable . '.*')
				->join(
					$identityTable,
					"{$identityTable}.user_id = {$userTable}.id"
				)
				->where(
					$identityTable . '.type',
					Session::ID_TYPE_EMAIL_PASSWORD
				)
				->groupStart()
					->like($userTable . '.username', $search)
					->orLike($identityTable . '.secret', $search)
				->groupEnd();
		}

		$users = $model
			->withIdentities()
			->withGroups()
			->orderBy('id', 'DESC')
			->paginate(20);

		return view('dashboard/users/index', [
			'title'    => 'Users',
			'subtitle' => 'Manage user accounts',
			'users'    => $users,
			'pager'    => $model->pager,
			'groups'   => config('AuthGroups')->groups,
			'search'   => $search,
		]);
	}
}