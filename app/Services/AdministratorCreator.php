<?php

namespace App\Services;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Exceptions\ValidationException;
use CodeIgniter\Shield\Models\UserModel;
use RuntimeException;
use Throwable;

class AdministratorCreator
{
	public function create(array $data): User
	{
		$this->validateInput($data);

		$db = db_connect();

		$authConfig = config('Auth');
		$group       = 'superadmin';
		$usersTable  = $authConfig->tables['users'];
		$groupsTable = $authConfig->tables['groups_users'];

		// Ensure the required group exists in Shield configuration.
		if (! array_key_exists($group, config('AuthGroups')->groups)) {
			throw new RuntimeException(
				'The superadmin group is not configured.'
			);
		}

		// This operation is only allowed on a fresh installation.
		if ($db->table($usersTable)->countAllResults() > 0) {
			throw new RuntimeException(
				'Administrator creation is only allowed when no users exist.'
			);
		}

		$userModel = model(UserModel::class);

		// Create the user entity using Shield.
		$user = $userModel->createNewUser([
			'username' => trim($data['username']),
			'active'   => true,
		]);

		$user->email    = strtolower(trim($data['email']));
		$user->password = $data['password'];

		$db->transBegin();

		try {
			// Shield automatically creates the email/password identity.
			$userId = $userModel->insert($user);

			if (! $userId) {
				throw new RuntimeException(
					'Unable to create the administrator account.'
				);
			}

			$createdUser = $userModel->find($userId);

			if (! $createdUser instanceof User) {
				throw new RuntimeException(
					'Unable to retrieve the administrator account.'
				);
			}

			$passwordResult = service('passwords')->check(
				$data['password'],
				$createdUser
			);

			if (! $passwordResult->isOK()) {
				throw new ValidationException(
					$passwordResult->reason() ?? 'The password is not valid.'
				);
			}           

			// Add the user to the superadmin group.
			$createdUser->addGroup($group);

			// Verify group membership directly in the database.
			$membershipCount = $db->table($groupsTable)
				->where('user_id', $userId)
				->where('group', $group)
				->countAllResults();

			if ($membershipCount !== 1) {
				throw new RuntimeException(
					'Unable to verify superadmin group membership.'
				);
			}

			if ($db->transStatus() === false) {
				throw new RuntimeException(
					'Administrator creation transaction failed.'
				);
			}

			$db->transCommit();

			return $createdUser;
		} catch (Throwable $e) {
			$db->transRollback();

			throw $e;
		}
	}

	private function validateInput(array $data): void
	{
		foreach (['email', 'username', 'password', 'password_confirm'] as $field) {
			if (! isset($data[$field]) || ! is_string($data[$field])) {
				throw new ValidationException(
					'Invalid administrator input.'
				);
			}
		}

		$authConfig = config('Auth');

		$rules = [
			'email' => [
				'label' => 'Email Address',
				'rules' => $authConfig->emailValidationRules['rules'],
			],
			'username' => [
				'label' => 'Username',
				'rules' => $authConfig->usernameValidationRules['rules'],
			],
			'password' => [
				'label' => 'Password',
				'rules' => [
					'required',
					'min_length[' . $authConfig->minimumPasswordLength . ']',
					\CodeIgniter\Shield\Authentication\Passwords::getMaxLengthRule(),
				],
			],
			'password_confirm' => [
				'label' => 'Password Confirmation',
				'rules' => 'required|matches[password]',
			],
		];

		$validation = service('validation');
		$validation->reset();
		$validation->setRules($rules);

		if (! $validation->run($data)) {
			throw new ValidationException(
				implode(' ', $validation->getErrors())
			);
		}

	}
}