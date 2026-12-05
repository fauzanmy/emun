<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use CodeIgniter\Test\CIUnitTestCase;
use Config\ItemTypes;

/**
 * Item types describe the kind of digital object only.
 * Descriptive metadata lives in schema files (see MetadataSchemaManager).
 *
 * @internal
 */
final class ItemTypesTest extends CIUnitTestCase
{
    public function testItemTypesDescribeDigitalObjectKinds(): void
    {
        $this->assertSame(
            ['document', 'image', 'audio', 'video', 'dataset'],
            array_keys((new ItemTypes())->types)
        );
    }

    public function testItemTypesDoNotContainMetadataSchemas(): void
    {
        $types = (new ItemTypes())->types;

        foreach (['book', 'thesis', 'journal', 'general'] as $schema) {
            $this->assertArrayNotHasKey($schema, $types);
        }
    }

    public function testResolveReturnsKnownType(): void
    {
        $this->assertSame('image', (new ItemTypes())->resolve('image'));
    }

    public function testResolveFallsBackForInvalidValues(): void
    {
        $config = new ItemTypes();

        foreach (['nonexistent', null, ['image'], 1, ''] as $value) {
            $this->assertSame('document', $config->resolve($value));
        }
    }

    public function testResolveUsesKnownFallbackAndIgnoresUnknownFallback(): void
    {
        $config = new ItemTypes();

        $this->assertSame('audio', $config->resolve('x', 'audio'));
        $this->assertSame('document', $config->resolve('x', 'ghost'));
    }
}
