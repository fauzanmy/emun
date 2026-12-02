<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use CodeIgniter\Test\CIUnitTestCase;
use Config\ItemTypes;

/**
 * Keeps digital-object types separate from descriptive metadata schemas.
 *
 * @internal
 */
final class ItemTypesTest extends CIUnitTestCase
{
    public function testItemTypesDescribeDigitalObjectKinds(): void
    {
        $config = new ItemTypes();

        $this->assertSame(
            ['document', 'image', 'audio', 'video', 'dataset'],
            array_keys($config->types)
        );
    }

    public function testMetadataSchemaLabelsMatchSchemaDefinitions(): void
    {
        $config = new ItemTypes();

        $this->assertSame(
            array_keys($config->schemaLabels),
            array_keys($config->schemas)
        );
    }

    public function testMetadataSchemasContainOnlyListOfFieldNames(): void
    {
        $config = new ItemTypes();

        foreach ($config->schemas as $schema => $fields) {
            $this->assertNotEmpty($fields, $schema);
            $this->assertSame(array_values($fields), $fields, $schema);

            foreach ($fields as $field) {
                $this->assertIsString($field, $schema);
                $this->assertNotSame('', $field, $schema);
            }
        }
    }

    public function testObjectTypesAndMetadataSchemasAreSeparateConcepts(): void
    {
        $config = new ItemTypes();

        $this->assertNotSame(
            array_keys($config->types),
            array_keys($config->schemaLabels)
        );
        $this->assertArrayNotHasKey('book', $config->types);
        $this->assertArrayNotHasKey('image', $config->schemaLabels);
    }
}
