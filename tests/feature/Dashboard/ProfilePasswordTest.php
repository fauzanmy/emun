<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ItemFeatureFixtures;

/**
 * Changing the password revokes remember-me tokens; other edits do not.
 *
 * @internal
 */
final class ProfilePasswordTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;
	use ItemFeatureFixtures;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpItemFixtures();
	}

	protected function tearDown(): void
	{
		$this->tearDownItemFixtures();
		parent::tearDown();
	}

	public function testPasswordChangeRevokesOnlyTheUsersOwnTokens(): void
	{
		$user  = $this->createUser('author');
		$other = $this->createUser('author');
		$this->rememberToken($user);
		$this->rememberToken($other);

		$response = $this->postAs($user, $this->path('dashboard.profile.password'), [
			'currentPassword' => 'Correct-Horse-Battery-1',
			'newPassword'     => 'Another-Quiet-Lantern-27',
			'confirmPassword' => 'Another-Quiet-Lantern-27',
		]);

		$this->assertRedirectWithFlash($response, 'success', 'Password updated successfully.');
		$this->assertSame(0, $this->countTokens($user));
		$this->assertSame(1, $this->countTokens($other));
	}

	public function testUsernameChangeKeepsTokens(): void
	{
		$user = $this->createUser('author');
		$this->rememberToken($user);

		$response = $this->postAs($user, $this->path('dashboard.profile.update'), ['username' => 'renamed.author']);

		$this->assertRedirectWithFlash($response, 'success', 'Profile updated successfully.');
		$this->assertSame(1, $this->countTokens($user));
	}

	private function path(string $route): string
	{
		return ltrim((string) route_to($route), '/');
	}

	private function rememberToken(User $user): void
	{
		$this->db->table('auth_remember_tokens')->insert([
			'selector'        => bin2hex(random_bytes(12)),
			'hashedValidator' => hash('sha256', 'test'),
			'user_id'         => $user->id,
			'expires'         => date('Y-m-d H:i:s', time() + 86400),
			'created_at'      => date('Y-m-d H:i:s'),
			'updated_at'      => date('Y-m-d H:i:s'),
		]);
	}

	private function countTokens(User $user): int
	{
		return $this->db->table('auth_remember_tokens')->where('user_id', $user->id)->countAllResults();
	}
}
