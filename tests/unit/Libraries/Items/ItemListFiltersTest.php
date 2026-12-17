<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Items;

use App\Libraries\Items\ItemListFilters;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class ItemListFiltersTest extends CIUnitTestCase
{
	protected function tearDown(): void
	{
		Services::reset(true);

		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $get
	 */
	private function requestWith(array $get): IncomingRequest
	{
		/** @var IncomingRequest $request */
		$request = Services::incomingrequest(null, false);
		$request->setGlobal('get', $get);

		return $request;
	}

	public function testFromRequestTrimsAndCastsValues(): void
	{
		$filters = ItemListFilters::fromRequest($this->requestWith([
			'q'          => '  zebra  ',
			'collection' => ' 7 ',
			'status'     => 'published',
			'sort'       => 'title_asc',
			'view'       => 'trash',
		]));

		$this->assertSame('zebra', $filters->keyword);
		$this->assertSame(7, $filters->collectionId);
		$this->assertSame('published', $filters->status);
		$this->assertSame('title_asc', $filters->sort);
		$this->assertSame('trash', $filters->view);
		$this->assertTrue($filters->isTrashView());
	}

	public function testFromRequestTurnsMissingAndNonStringValuesIntoDefaults(): void
	{
		$filters = ItemListFilters::fromRequest($this->requestWith([
			'q'          => ['array'],
			'collection' => 'abc',
		]));

		$this->assertSame('', $filters->keyword);
		$this->assertSame(0, $filters->collectionId);
		$this->assertSame('', $filters->status);
		$this->assertSame('', $filters->sort);
		$this->assertSame('', $filters->view);
		$this->assertFalse($filters->isTrashView());
	}

	/**
	 * @return iterable<string, array{0: string, 1: string|null}>
	 */
	public static function provideStatuses(): iterable
	{
		yield 'draft'     => ['draft', 'draft'];
		yield 'published' => ['published', 'published'];
		yield 'archived'  => ['archived', 'archived'];
		yield 'empty'     => ['', null];
		yield 'unknown'   => ['deleted', null];
	}

	#[DataProvider('provideStatuses')]
	public function testStatusFilterAcceptsOnlyKnownStatuses(string $status, ?string $expected): void
	{
		$this->assertSame($expected, (new ItemListFilters(status: $status))->statusFilter());
	}
}
