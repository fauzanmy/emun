<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Metadata;

use App\Libraries\Metadata\SchemaValidator;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SchemaValidatorTest extends CIUnitTestCase
{
    private function valid(array $fieldExtra = []): array
    {
        return [
            'label'  => 'X',
            'fields' => [$fieldExtra + ['name' => 'a', 'label' => 'A', 'type' => 'text']],
        ];
    }

    public function testValidSchemaHasNoErrors(): void
    {
        $this->assertSame([], (new SchemaValidator())->validate($this->valid()));
    }

    public function testRejectsUnknownRootAndFieldProperties(): void
    {
        $schema = $this->valid(['bogus' => 1]) + ['nope' => true];

        $errors = (new SchemaValidator())->validate($schema);

        $this->assertContains('Unknown schema property: nope.', $errors);
        $this->assertContains("fields.0: unknown property 'bogus'.", $errors);
    }

    public function testCitationMarkerMustBeABooleanWhenPresent(): void
    {
        $validator = new SchemaValidator();

        $this->assertSame([], $validator->validate($this->valid() + ['citation' => true]));
        $this->assertSame([], $validator->validate($this->valid() + ['citation' => false]));
        $this->assertSame([], $validator->validate($this->valid()));

        foreach (['true', 1, null, []] as $value) {
            $this->assertContains(
                'Schema citation must be a boolean.',
                $validator->validate($this->valid() + ['citation' => $value])
            );
        }
    }

    public function testRejectsDuplicateFieldNamesAndBadTypes(): void
    {
        $schema = $this->valid();
        $schema['fields'][] = ['name' => 'a', 'label' => 'B', 'type' => 'text'];
        $schema['fields'][] = ['name' => 'b', 'label' => 'B', 'type' => 'wysiwyg'];

        $errors = (new SchemaValidator())->validate($schema);

        $this->assertContains("fields.1: duplicate field name 'a'.", $errors);
        $this->assertContains('fields.2: unsupported or missing field type.', $errors);
    }

    public function testSelectRequiresOptionsAndRepeaterRequiresFields(): void
    {
        $validator = new SchemaValidator();

        $this->assertNotSame([], $validator->validate($this->valid(['type' => 'select'])));
        $this->assertNotSame([], $validator->validate($this->valid(['type' => 'repeater'])));
    }

    public function testRepeaterCannotNestRepeater(): void
    {
        $schema = $this->valid([
            'type'   => 'repeater',
            'fields' => [[
                'name' => 'inner', 'label' => 'I', 'type' => 'repeater',
                'fields' => [['name' => 'x', 'label' => 'X', 'type' => 'text']],
            ]],
        ]);

        $this->assertNotSame([], (new SchemaValidator())->validate($schema));
    }
}
