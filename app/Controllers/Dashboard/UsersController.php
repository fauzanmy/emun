<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use CodeIgniter\Shield\Models\UserModel;

class UsersController extends BaseController
{
    public function index(): string
    {
        $model = new UserModel();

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
        ]);
    }
}