<?php

declare(strict_types=1);

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Validation\ValidationRules;
use App\Libraries\Accounts\AccountActivation;

class UsersController extends BaseController
{
	// Index 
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
					->like($userTable . '.username', $search, 'both', null, true)
					->orLike($identityTable . '.secret', $search, 'both', null, true)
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

	/**
	 * Display the create user form.
	 */
	public function create(): string
	{
		$canManageRoles = auth()->user()->can('users.manage_roles');
		$isSuperAdmin   = auth()->user()->inGroup('superadmin');

		$groups = config('AuthGroups')->groups;

		// Admin cannot assign superadmin or admin roles.
		if (! $isSuperAdmin) {
			$groups = array_intersect_key($groups, array_flip([
				'editor',
				'author',
				'user',
			]));
		}

		return view('dashboard/users/create', [
			'title'          => 'Create User',
			'subtitle'       => 'Create a new user account',
			'canManageRoles' => $canManageRoles,
			'groups'         => $groups,
		]);
	}

	/**
	 * Store a new user.
	 */

	public function store(): RedirectResponse
	{
		$postData = $this->request->getPost();

		if (! is_array($postData)) {
			$postData = [];
		}

		// Normalize username and email.
		foreach (['username', 'email'] as $field) {
			if (isset($postData[$field]) && is_string($postData[$field])) {
				$postData[$field] = trim($postData[$field]);
			}
		}

		// Use Shield's native registration validation rules.
		$rules = (new ValidationRules())->getRegistrationRules();

		if (! $this->validateData($postData, $rules)) {
			return redirect()
				->back()
				->withInput()
				->with('errors', $this->validator->getErrors());
		}

		// Only pass permitted fields to Shield.
		$userData = array_intersect_key(
			$postData,
			array_flip(['username', 'email', 'password'])
		);

		$currentUser = auth()->user();

		$canManageRoles = $currentUser->can('users.manage_roles');
		$isSuperAdmin   = $currentUser->inGroup('superadmin');

		// Default role.
		$group = 'user';

		if ($canManageRoles) {
			$group = $postData['group'] ?? '';

			$allowedGroups = $isSuperAdmin
				? array_keys(config('AuthGroups')->groups)
				: ['editor', 'author', 'user'];

			if (
				! is_string($group)
				|| ! in_array($group, $allowedGroups, true)
			) {
				return redirect()
					->back()
					->withInput()
					->with('errors', [
						'group' => 'Invalid or unauthorized user role.',
					]);
			}
		}

		$userModel = new UserModel();
		$db        = db_connect(config('Auth')->DBGroup);

		$db->transBegin();

		try {
			$user = $userModel->createNewUser([
				...$userData,
				'active' => false,
			]);

			$userModel->save($user);

			// Retrieve the complete User entity.
			$user = $userModel->findById($userModel->getInsertID());

			if ($user === null) {
				throw new \RuntimeException('Unable to retrieve new user.');
			}

			// Assign the selected group.
			$user->addGroup($group);

			if ($db->transStatus() === false) {
				throw new \RuntimeException('Database transaction failed.');
			}

			if ($db->transCommit() === false) {
				throw new \RuntimeException('Unable to commit user creation transaction.');
			}
		} catch (\Throwable $e) {
			$db->transRollback();

			log_message('error', 'Create user failed: {message}', [
				'message' => $e->getMessage(),
			]);

			return redirect()
				->back()
				->withInput()
				->with('errors', [
					'general' => 'Unable to create user. Please check the submitted information.',
				]);
		}

		// Send activation email after the user transaction is committed.
		$emailSent = false;

		try {
			$activation = new AccountActivation();

			$emailSent = $activation->sendActivationEmail($user);
		} catch (\Throwable $e) {
			log_message('error', 'Activation email failed for user {id}: {message}', [
				'id'      => $user->id,
				'message' => $e->getMessage(),
			]);
		}

		$redirect = redirect()->route('dashboard.users.index');

		if ($emailSent) {
			return $redirect->with(
				'success',
				'User account created and activation email sent successfully.'
			);
		}

		return $redirect->with(
			'warning',
			'User account created, but activation email could not be sent. You can resend the activation email later.'
		);

	}


/**
 * Resend account activation email.
 */
public function resendActivationEmail(string $id): RedirectResponse
{
    // Validate user ID.
    if (! ctype_digit($id)) {
        return redirect()
            ->route('dashboard.users.index')
            ->with('error', 'Invalid user ID.');
    }

    // Check permission.
    if (! auth()->user()->can('users.activate')) {
        return redirect()
            ->route('dashboard.users.index')
            ->with('error', 'You are not authorized to perform this action.');
    }

    $userModel = new UserModel();
    $user      = $userModel->findById((int) $id);

    if ($user === null) {
        return redirect()
            ->route('dashboard.users.index')
            ->with('error', 'User account not found.');
    }

    if ($user->active) {
        return redirect()
            ->route('dashboard.users.index')
            ->with('warning', 'This account is already active.');
    }

    try {
        $activation = new AccountActivation();

        $emailSent = $activation->sendActivationEmail($user);

        if (! $emailSent) {
            return redirect()
                ->route('dashboard.users.index')
                ->with(
                    'warning',
                    'Activation email could not be sent. Please try again.'
                );
        }

        return redirect()
            ->route('dashboard.users.index')
            ->with(
                'success',
                'Activation email has been resent successfully.'
            );

    } catch (\Throwable $e) {
        log_message('error', 'Resend activation email failed for user {id}: {message}', [
            'id'      => $id,
            'message' => $e->getMessage(),
        ]);

        return redirect()
            ->route('dashboard.users.index')
            ->with(
                'warning',
                'Unable to resend activation email. Please try again.'
            );
    }
}



}