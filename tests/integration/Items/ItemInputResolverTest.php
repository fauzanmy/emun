<?php

declare(strict_types=1);

namespace Tests\Integration\Items;

use App\Libraries\Items\ItemInputResolver;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActsAsUser;

/**
 * @internal
 */
final class ItemInputResolverTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use ActsAsUser;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	protected function setUp(): void
	{
		parent::setUp();

		helper('auth');

		foreach (['items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}
	}

	protected function tearDown(): void
	{
		Services::reset(true);

		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $post
	 */
	private function resolver(array $post): ItemInputResolver
	{
		/** @var IncomingRequest $request */
		$request = Services::incomingrequest(null, false);
		$request->setGlobal('post', $post);

		return new ItemInputResolver($request);
	}

	private function createUserRow(bool $active = true): int
	{
		$this->db->table('users')->insert([
			'username' => 'resolver-' . bin2hex(random_bytes(3)),
			'active'   => $active ? 1 : 0,
		]);

		return (int) $this->db->insertID();
	}

	private function createCollection(int $createdBy, bool $deleted = false): int
	{
		$suffix = bin2hex(random_bytes(4));

		$this->db->table('collections')->insert([
			'created_by' => $createdBy,
			'name'       => 'Collection ' . $suffix,
			'slug'       => 'collection-' . $suffix,
			'visibility' => 'public',
			'deleted_at' => $deleted ? '2026-06-01 10:00:00' : null,
		]);

		return (int) $this->db->insertID();
	}

	/*
	|--------------------------------------------------------------------------
	| string
	|--------------------------------------------------------------------------
	*/

	public function testStringTrimsAndRejectsNonStrings(): void
	{
		$resolver = $this->resolver(['title' => '  Hello  ', 'tags' => ['1']]);

		$this->assertSame('Hello', $resolver->string('title'));
		$this->assertSame('', $resolver->string('tags'));
		$this->assertSame('', $resolver->string('missing'));
	}

	/*
	|--------------------------------------------------------------------------
	| owner
	|--------------------------------------------------------------------------
	*/

	public function testOwnerFallsBackWithoutAssignPermission(): void
	{
		$this->actAs(['items.create'], 5);

		$other = $this->createUserRow();

		$this->assertSame(
			['owner_id' => 5],
			$this->resolver(['owner_id' => (string) $other])->owner(5)
		);
	}

	public function testOwnerAcceptsActiveAccount(): void
	{
		$this->actAs(['items.assign_owner'], 1);

		$owner = $this->createUserRow();

		$this->assertSame(
			['owner_id' => $owner],
			$this->resolver(['owner_id' => (string) $owner])->owner(1)
		);
	}

	/**
	 * @return iterable<string, array{0: mixed}>
	 */
	public static function provideMalformedOwners(): iterable
	{
		yield 'missing'  => [null];
		yield 'empty'    => [''];
		yield 'text'     => ['abc'];
		yield 'zero'     => ['0'];
		yield 'negative' => ['-3'];
		yield 'array'    => [['1']];
	}

	#[DataProvider('provideMalformedOwners')]
	public function testOwnerRejectsMalformedValue(mixed $value): void
	{
		$this->actAs(['items.assign_owner'], 1);

		$post = $value === null ? [] : ['owner_id' => $value];

		$this->assertSame(
			['errors' => ['owner_id' => 'Please select a valid owner account.']],
			$this->resolver($post)->owner(1)
		);
	}

	public function testOwnerRejectsInactiveOrUnknownAccount(): void
	{
		$this->actAs(['items.assign_owner'], 1);

		$inactive = $this->createUserRow(false);
		$expected = ['errors' => ['owner_id' => 'Selected owner account does not exist or is not active.']];

		$this->assertSame($expected, $this->resolver(['owner_id' => (string) $inactive])->owner(1));
		$this->assertSame($expected, $this->resolver(['owner_id' => '999999'])->owner(1));
	}

	/*
	|--------------------------------------------------------------------------
	| collectionId
	|--------------------------------------------------------------------------
	*/

	public function testCollectionIdReturnsExistingCollection(): void
	{
		$collectionId = $this->createCollection($this->createUserRow());

		$this->assertSame(
			$collectionId,
			$this->resolver(['collection_id' => ' ' . $collectionId . ' '])->collectionId()
		);
	}

	public function testCollectionIdRejectsMissingMalformedUnknownAndTrashed(): void
	{
		$trashed = $this->createCollection($this->createUserRow(), true);

		foreach ([[], ['collection_id' => ''], ['collection_id' => 'x'], ['collection_id' => '0'], ['collection_id' => '999999'], ['collection_id' => (string) $trashed]] as $post) {
			$this->assertNull($this->resolver($post)->collectionId(), json_encode($post));
		}
	}

	/*
	|--------------------------------------------------------------------------
	| status
	|--------------------------------------------------------------------------
	*/

	/**
	 * @return iterable<string, array{0: list<string>, 1: string, 2: string|null}>
	 */
	public static function provideAllowedTransitions(): iterable
	{
		yield 'new draft, no permission'           => [[], 'draft', null];
		yield 'keep published, no permission'      => [[], 'published', 'published'];
		yield 'keep archived, no permission'       => [[], 'archived', 'archived'];
		yield 'archived to draft, no permission'   => [[], 'draft', 'archived'];
		yield 'publish with permission'            => [['items.publish'], 'published', 'draft'];
		yield 'unpublish with permission'          => [['items.unpublish'], 'draft', 'published'];
		yield 'archive with permission'            => [['items.unpublish'], 'archived', 'draft'];
		yield 'unknown value passes to the model'  => [[], 'bogus', 'draft'];
	}

	/**
	 * @param list<string> $permissions
	 */
	#[DataProvider('provideAllowedTransitions')]
	public function testStatusAllowsTransition(array $permissions, string $requested, ?string $current): void
	{
		$this->actAs($permissions, 1);

		$this->assertSame($requested, $this->resolver([])->status($requested, $current));
	}

	/**
	 * @return iterable<string, array{0: list<string>, 1: string, 2: string|null}>
	 */
	public static function provideRefusedTransitions(): iterable
	{
		yield 'publish new item'        => [['items.unpublish'], 'published', null];
		yield 'publish draft'           => [['items.unpublish'], 'published', 'draft'];
		yield 'unpublish'               => [['items.publish'], 'draft', 'published'];
		yield 'archive draft'           => [['items.publish'], 'archived', 'draft'];
		yield 'archive new item'        => [['items.publish'], 'archived', null];
	}

	/**
	 * @param list<string> $permissions
	 */
	#[DataProvider('provideRefusedTransitions')]
	public function testStatusRefusesTransitionWithoutPermission(array $permissions, string $requested, ?string $current): void
	{
		$this->actAs($permissions, 1);

		$this->expectException(PageNotFoundException::class);

		$this->resolver([])->status($requested, $current);
	}

	/*
	|--------------------------------------------------------------------------
	| tagNames
	|--------------------------------------------------------------------------
	*/

	public function testTagNamesAreNullWithoutAssignPermission(): void
	{
		$this->actAs(['items.create'], 1);

		$this->assertSame(
			['tag_names' => null, 'allow_create' => false],
			$this->resolver(['tags' => 'Alpha'])->tagNames()
		);
	}

	public function testTagNamesParsesCommaSeparatedString(): void
	{
		$this->actAs(['tags.assign'], 1);

		$this->assertSame(
			['tag_names' => ['Alpha', 'Beta Gamma'], 'allow_create' => false],
			$this->resolver(['tags' => ' Alpha, ,Beta   Gamma, alpha '])->tagNames()
		);
		$this->assertSame(
			['tag_names' => [], 'allow_create' => false],
			$this->resolver([])->tagNames()
		);
	}

	public function testTagNamesAllowCreateFollowsCreatePermission(): void
	{
		$this->actAs(['tags.assign', 'tags.create'], 1);

		$this->assertSame(
			['tag_names' => ['Alpha'], 'allow_create' => true],
			$this->resolver(['tags' => 'Alpha'])->tagNames()
		);
	}

	public function testTagNamesRejectsNonString(): void
	{
		$this->actAs(['tags.assign'], 1);

		$this->assertSame(
			['errors' => ['tags' => 'Invalid tag input.']],
			$this->resolver(['tags' => ['1']])->tagNames()
		);
	}
}
