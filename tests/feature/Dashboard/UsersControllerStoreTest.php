<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Email\Email;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Installer;

/**
 * @internal
 */
final class UsersControllerStoreTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $lockFile;

	protected function setUp(): void
	{
		parent::setUp();

		// Pretend Emun is installed without touching the real lock file.
		$this->lockFile = sys_get_temp_dir()
			. '/emun-test-'
			. bin2hex(random_bytes(4))
			. '.lock';
		touch($this->lockFile);

		$installer           = new Installer();
		$installer->lockFile = $this->lockFile;

		Factories::injectMock('config', 'Installer', $installer);

		// Prevent the feature test from sending a real activation email.
		$email = $this->getMockBuilder(Email::class)
			->onlyMethods(['send'])
			->getMock();
		$email->method('send')->willReturn(false);

		Services::injectMock('email', $email);
	}

	protected function tearDown(): void
	{
		@unlink($this->lockFile);
		Factories::reset('config');
		Services::resetSingle('email');

		parent::tearDown();
	}

	public function testStorePersistsUserEmailPasswordIdentityAndGroup(): void
	{
		$admin = $this->createSuperAdmin();

		$username = 'createduser' . bin2hex(random_bytes(4));
		$email    = $username . '@example.test';
		$password = 'Correct-Horse-Battery-1';

		$data = [
			'username'         => $username,
			'email'            => $email,
			'password'         => $password,
			'password_confirm' => $password,
			'group'            => 'author',
		];

		// Include valid CSRF token.
		$security = service('security');
		$data[$security->getTokenName()] = $security->getHash();

		$response = $this->actingAs($admin)->post('dash/users', $data);

		$this->assertTrue(
			$response->isRedirect(),
			'Creating a user should redirect after processing the request.'
		);

		$userModel = new UserModel();
		$created   = $userModel->where('username', $username)->first();

		$this->assertInstanceOf(User::class, $created);
		$this->assertFalse((bool) $created->active);

		$db         = db_connect(config('Auth')->DBGroup);
		$authConfig = config('Auth');

		$identity = $db->table($authConfig->tables['identities'])
			->where('user_id', $created->id)
			->where('type', Session::ID_TYPE_EMAIL_PASSWORD)
			->get()
			->getRowArray();

		$this->assertNotNull($identity, 'Email/password identity must be persisted.');
		$this->assertSame($email, $identity['secret']);
		$this->assertNotEmpty($identity['secret2']);
		$this->assertNotSame($password, $identity['secret2']);
		$this->assertTrue(
			password_verify($password, $identity['secret2']),
			'Stored password hash must verify against the submitted password.'
		);

		$membership = $db->table($authConfig->tables['groups_users'])
			->where('user_id', $created->id)
			->where('group', 'author')
			->get()
			->getRowArray();

		$this->assertNotNull($membership, 'The selected user group must be persisted.');
	}

	private function createSuperAdmin(): User
	{
		$userModel = new UserModel();
		$username  = 'test-admin-' . bin2hex(random_bytes(4));

		$admin = $userModel->createNewUser([
			'username' => $username,
			'active'   => true,
		]);
		$admin->email    = $username . '@example.test';
		$admin->password = 'Correct-Horse-Battery-1';

		$userModel->save($admin);

		$admin = $userModel->findById($userModel->getInsertID());

		$this->assertInstanceOf(User::class, $admin);

		$admin->addGroup('superadmin');

		return $userModel->findById($admin->id);
	}
}
