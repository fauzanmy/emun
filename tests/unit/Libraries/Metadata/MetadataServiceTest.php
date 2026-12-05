<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Metadata;

use App\Libraries\Metadata\Fields\FieldTypeRegistry;
use App\Libraries\Metadata\MetadataSchemaManager;
use App\Libraries\Metadata\MetadataService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class MetadataServiceTest extends CIUnitTestCase
{
    private string $dir;

    private MetadataService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/emun_schema_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/builtin', 0777, true);
        mkdir($this->dir . '/custom', 0777, true);

        file_put_contents($this->dir . '/builtin/general.json', json_encode([
            'label'  => 'General',
            'fields' => [
                ['name' => 'title_alt', 'label' => 'Alt', 'type' => 'text', 'max_length' => 10],
                ['name' => 'subjects', 'label' => 'Subjects', 'type' => 'text', 'multiple' => true],
                ['name' => 'source', 'label' => 'Source', 'type' => 'text', 'required' => true],
                [
                    'name' => 'creators', 'label' => 'Creators', 'type' => 'repeater',
                    'fields' => [
                        ['name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
                        ['name' => 'role', 'label' => 'Role', 'type' => 'text'],
                    ],
                ],
            ],
        ]));

        $this->service = new MetadataService(
            new MetadataSchemaManager($this->dir . '/builtin', $this->dir . '/custom'),
            new FieldTypeRegistry()
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->dir . '/builtin');
        rmdir($this->dir . '/custom');
        rmdir($this->dir);

        parent::tearDown();
    }

    public function testRequiredIsOnlyEnforcedWhenRequested(): void
    {
        $draft   = $this->service->prepare('general', [], [], false);
        $publish = $this->service->prepare('general', [], [], true);

        $this->assertSame([], $draft['errors']);
        $this->assertSame(['source: value is required.'], $publish['errors']);
    }

    public function testOverLimitValuesAreRejectedNotTruncated(): void
    {
        $result = $this->service->prepare(
            'general',
            ['title_alt' => str_repeat('a', 11)]
        );

        $this->assertSame(
            ['title_alt: maximum length is 10 characters.'],
            $result['errors']
        );
    }

    public function testUnknownExistingKeysAreKept(): void
    {
        $result = $this->service->prepare(
            'general',
            ['source' => 'X'],
            ['legacy_key' => 'keep me']
        );

        $this->assertSame('keep me', $result['metadata']['legacy_key']);
        $this->assertSame('X', $result['metadata']['source']);
    }

    public function testAbsentFieldsKeepValuesAndEmptySubmittedFieldsAreRemoved(): void
    {
        $result = $this->service->prepare(
            'general',
            ['source' => ''],
            ['source' => 'old', 'title_alt' => 'kept']
        );

        $this->assertArrayNotHasKey('source', $result['metadata']);
        $this->assertSame('kept', $result['metadata']['title_alt']);
    }

    public function testMultipleTextValuesAreTrimmedAndBlanksDropped(): void
    {
        $result = $this->service->prepare(
            'general',
            ['subjects' => ['a', '', ' b ']]
        );

        $this->assertSame(['a', 'b'], $result['metadata']['subjects']);
    }

    public function testRepeaterDropsEmptyRowsAndEmptySubfields(): void
    {
        $result = $this->service->prepare('general', [
            'creators' => [
                ['name' => 'Budi', 'role' => ''],
                ['name' => '', 'role' => ''],
            ],
        ]);

        $this->assertSame([['name' => 'Budi']], $result['metadata']['creators']);
    }

    public function testRepeaterSubfieldRequiredAppliesToRowsWithData(): void
    {
        $result = $this->service->prepare('general', [
            'creators' => [['name' => '', 'role' => 'editor']],
        ]);

        $this->assertSame(['creators.0.name: value is required.'], $result['errors']);
    }

    public function testUnknownSchemaReturnsError(): void
    {
        $result = $this->service->prepare('ghost', []);

        $this->assertNotSame([], $result['errors']);
        $this->assertNull($result['schema']);
    }

    public function testEncodeEmptyMetadataAsJsonObject(): void
    {
        $this->assertSame('{}', $this->service->encode([]));
    }

    public function testDecodeInvalidJsonReturnsEmptyArray(): void
    {
        $this->assertSame([], $this->service->decode('not json'));
        $this->assertSame([], $this->service->decode('[1,2]'));
        $this->assertSame([], $this->service->decode(null));
    }

    public function testRenderFormEscapesValues(): void
    {
        $html = $this->service->renderForm(
            $this->service->getFields('general'),
            ['source' => '"><script>alert(1)</script>']
        );

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('name="metadata[source]"', $html);
    }
}
