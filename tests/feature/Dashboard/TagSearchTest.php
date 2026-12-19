<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ItemFeatureFixtures;

/**
 * The JSON tag suggestions used by the item form's tag input.
 *
 * @internal
 */
final class TagSearchTest extends CIUnitTestCase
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

	public function testAuthorGetsMatchingTagNames(): void
	{
		$this->createTag('Arsip Kota');
		$this->createTag('Kotagede');
		$this->createTag('Desa');

		$response = $this->actingAs($this->createUser('author'))
			->get('dash/tags/search', ['q' => 'kota']);

		$response->assertOK();
		$this->assertSame(['Kotagede', 'Arsip Kota'], json_decode($response->getJSON(), true));
	}

	public function testEmptyOrMissingQueryReturnsEmptyList(): void
	{
		$this->createTag('Desa');

		$author = $this->createUser('author');

		$this->assertSame([], json_decode($this->actingAs($author)->get('dash/tags/search')->getJSON(), true));
		$this->assertSame([], json_decode($this->actingAs($author)->get('dash/tags/search', ['q' => ' '])->getJSON(), true));
	}

	public function testUserWithoutAssignPermissionIsRefused(): void
	{
		$this->createTag('Desa');

		$response = $this->actingAs($this->createUser('user'))
			->get('dash/tags/search', ['q' => 'desa']);

		$this->assertNotSame(200, $response->response()->getStatusCode());
	}
}
