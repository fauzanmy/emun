<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use CodeIgniter\Shield\Models\RememberModel;
use CodeIgniter\Shield\Models\UserModel;

class ProfileController extends BaseController
{
	public function index()
	{
		$user = auth()->user();

		return view('dashboard/profile/index', [
			'title'    => 'Profile',
			'subtitle' => 'Manage your account',

			'user'     => $user,
		]);
	}

	public function update()
	{
		$user = auth()->user();

		$authConfig = config('Auth');

		$rules = [
			'username' => [
				'label' => 'Username',
				'rules' => array_merge(
					$authConfig->usernameValidationRules['rules'],
					['is_unique[users.username,id,' . $user->id . ']']
				),
			],
		];

		if (! $this->validate($rules)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		$data = $this->validator->getValidated();

		$user->username = trim($data['username']);

		model(UserModel::class)->save($user);

		return redirect()
			->route('dashboard.profile.index')
			->with('success', 'Profile updated successfully.');
	}

	public function updatePassword()
	{
		$user = auth()->user();

		$rules = [
			'currentPassword' => 'required',
			'newPassword'     => 'required|strong_password',
			'confirmPassword' => 'required|matches[newPassword]',
		];

		if (! $this->validate($rules)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		$data = $this->validator->getValidated();

		$passwords = service('passwords');

		if (! $passwords->verify(
			$data['currentPassword'],
			$user->password_hash
		)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'currentPassword' => 'Current password is incorrect.',
				]);
		}

		$user->setPassword($data['newPassword']);

		model(UserModel::class)->save($user);

		// A stolen remember-me cookie must not outlive the old password.
		model(RememberModel::class)->purgeRememberTokens($user);
		session()->regenerate(true);

		return redirect()
			->route('dashboard.profile.index')
			->with('success', 'Password updated successfully.');
	}
}