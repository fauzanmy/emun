<?php

declare(strict_types=1);

namespace Tests\Support;

use CodeIgniter\Shield\Auth;
use CodeIgniter\Shield\Entities\User;
use Config\Services;

trait ActsAsUser
{
	/**
	 * Act as a guest (null) or as a user holding the given permissions.
	 *
	 * @param list<string>|null $permissions
	 */
	private function actAs(?array $permissions, int $userId = 1): void
	{
		$user = null;

		if ($permissions !== null) {
			$user = new User([
				'id' => $userId,
			]);

			$user->setPermissionsCache($permissions);
			$user->setGroupsCache([]);
		}

		$auth = new class ($user) extends Auth {
			public function __construct(private ?User $fakeUser)
			{
				// Intentionally does not call parent::__construct().
			}

			public function setAuthenticator(?string $alias = null): Auth
			{
				return $this;
			}

			public function loggedIn(): bool
			{
				return $this->fakeUser !== null;
			}

			public function user(): ?User
			{
				return $this->fakeUser;
			}

			public function id()
			{
				return $this->fakeUser?->id;
			}
		};

		Services::injectMock('auth', $auth);
	}
}