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
        $config->types = [
            'document' => 'Document',
            'photo'    => 'Photo',
        ];

        $this->service = new ItemMetadataService($config);
    }

    public function testResolveTypeReturnsKnownType(): void
    {
        $this->assertSame(
            'photo',
            $this->service->resolveType('photo')
        );
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function provideInvalidValues(): iterable
    {
        yield 'unknown string' => ['nonexistent'];
        yield 'null'           => [null];
        yield 'array'          => [['photo']];
        yield 'integer'        => [1];
        yield 'empty string'   => [''];
    }

    #[DataProvider('provideInvalidValues')]
    public function testResolveTypeFallsBackToDefault(mixed $value): void
    {
        $this->assertSame(
            'document',
            $this->service->resolveType($value)
        );
    }

    public function testResolveTypeUsesCustomFallbackWhenKnown(): void
    {
        $this->assertSame(
            'photo',
            $this->service->resolveType('unknown', 'photo')
        );
    }

    public function testResolveTypeIgnoresUnknownFallback(): void
    {
        $this->assertSame(
            'document',
            $this->service->resolveType('unknown', 'ghost')
        );
    }
}
