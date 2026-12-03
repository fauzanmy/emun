<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries;

use App\Libraries\ItemMetadataService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\ItemTypes;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class ItemMetadataServiceTest extends CIUnitTestCase
{
	private ItemMetadataService $service;

	protected function setUp(): void
	{
		parent::setUp();

		$config = new ItemTypes();

		$config->types        = ['document' => 'Document', 'photo' => 'Photo'];
		$config->schemaLabels = ['general' => 'General', 'thesis' => 'Thesis'];
		$config->schemas      = [
			'general' => ['publisher', 'subject'],
			'thesis'  => ['advisor', 'faculty'],
		];

		$this->service = new ItemMetadataService($config);
	}

	/*
	|--------------------------------------------------------------------------
	| resolveType / resolveSchema
	|--------------------------------------------------------------------------
	*/

	public function testResolveTypeReturnsKnownType(): void
	{
		$this->assertSame('photo', $this->service->resolveType('photo'));
	}

	/**
	 * @return iterable<string, array{0: mixed}>
	 */
	public static function provideInvalidValues(): iterable
	{
		yield 'unknown string' => ['nonexistent'];
		yield 'null'           => [null];
		yield 'array'          => [['photo']];
		yield 'int'            => [1];
		yield 'empty string'   => [''];
	}

	#[DataProvider('provideInvalidValues')]
	public function testResolveTypeFallsBackToDefault(mixed $value): void
	{
		$this->assertSame('document', $this->service->resolveType($value));
	}

	public function testResolveTypeUsesCustomFallbackWhenKnown(): void
	{
		$this->assertSame('photo', $this->service->resolveType('x', 'photo'));
	}

	public function testResolveTypeIgnoresUnknownFallback(): void
	{
		$this->assertSame('document', $this->service->resolveType('x', 'ghost'));
	}

	public function testResolveSchemaReturnsKnownSchema(): void
	{
		$this->assertSame('thesis', $this->service->resolveSchema('thesis'));
	}

	#[DataProvider('provideInvalidValues')]
	public function testResolveSchemaFallsBackToGeneral(mixed $value): void
	{
		$this->assertSame('general', $this->service->resolveSchema($value));
	}

	public function testResolveSchemaIgnoresUnknownFallback(): void
	{
		$this->assertSame('general', $this->service->resolveSchema('x', 'ghost'));
	}

	/*
	|--------------------------------------------------------------------------
	| collect
	|--------------------------------------------------------------------------
	*/

	public function testCollectKeepsOnlyFieldsOfTheSchema(): void
	{
		$result = $this->service->collect(
			['advisor' => 'Dr. A', 'faculty' => 'Engineering', 'publisher' => 'X'],
			'thesis'
		);

		$this->assertSame(
			['advisor' => 'Dr. A', 'faculty' => 'Engineering'],
			$result
		);
	}

	public function testCollectTrimsValues(): void
	{
		$this->assertSame(
			['advisor' => 'Dr. A'],
			$this->service->collect(['advisor' => "  Dr. A \n"], 'thesis')
		);
	}

	public function testCollectSkipsEmptyAndWhitespaceValues(): void
	{
		$this->assertSame(
			[],
			$this->service->collect(['advisor' => '', 'faculty' => '   '], 'thesis')
		);
	}

	public function testCollectSkipsNonStringValues(): void
	{
		$this->assertSame(
			[],
			$this->service->collect(
				['advisor' => ['x'], 'faculty' => 123],
				'thesis'
			)
		);
	}

	public function testCollectSkipsTooLongValuesButKeepsBoundary(): void
	{
		$atLimit = str_repeat('a', ItemMetadataService::MAX_VALUE_LENGTH);
		$tooLong = str_repeat('a', ItemMetadataService::MAX_VALUE_LENGTH + 1);

		$result = $this->service->collect(
			['advisor' => $atLimit, 'faculty' => $tooLong],
			'thesis'
		);

		$this->assertSame(['advisor' => $atLimit], $result);
	}

	public function testCollectCountsMultibyteCharactersNotBytes(): void
	{
		$value = str_repeat('é', ItemMetadataService::MAX_VALUE_LENGTH);

		$this->assertSame(
			['advisor' => $value],
			$this->service->collect(['advisor' => $value], 'thesis')
		);
	}

	public function testCollectReturnsEmptyForNonArrayInput(): void
	{
		$this->assertSame([], $this->service->collect(null, 'thesis'));
		$this->assertSame([], $this->service->collect('x', 'thesis'));
	}

	public function testCollectReturnsEmptyForUnknownSchema(): void
	{
		$this->assertSame(
			[],
			$this->service->collect(['advisor' => 'Dr. A'], 'ghost')
		);
	}
}