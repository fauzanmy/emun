<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Items;

use App\Libraries\Items\ItemMetadataFormBuilder;
use App\Libraries\Metadata\MetadataSchemaManager;
use App\Libraries\Metadata\MetadataService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ItemMetadataFormBuilderTest extends CIUnitTestCase
{
	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();

		$this->dir = sys_get_temp_dir() . '/emun-forms-' . bin2hex(random_bytes(4));
		mkdir($this->dir . '/builtin', 0750, true);
		mkdir($this->dir . '/custom', 0750, true);

		unset($_SESSION['_ci_old_input']);
	}

	protected function tearDown(): void
	{
		foreach (['builtin', 'custom'] as $sub) {
			array_map('unlink', glob($this->dir . '/' . $sub . '/*.json') ?: []);
			@rmdir($this->dir . '/' . $sub);
		}

		@rmdir($this->dir);
		unset($_SESSION['_ci_old_input']);

		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $extra
	 */
	private function writeSchema(string $where, string $key, array $extra = []): void
	{
		file_put_contents(
			$this->dir . '/' . $where . '/' . $key . '.json',
			json_encode(array_merge([
				'label'  => ucfirst($key),
				'fields' => [['name' => $key . '_field', 'label' => 'Field', 'type' => 'text']],
			], $extra))
		);
	}

	/**
	 * A builder whose rendered forms are JSON of the first field name and
	 * the values, so the tests can see which form got which values.
	 */
	private function builder(): ItemMetadataFormBuilder
	{
		$metadata = $this->createMock(MetadataService::class);

		$metadata->method('renderForm')->willReturnCallback(
			static fn (array $fields, array $values = []): string => json_encode([
				'field'  => $fields[0]['name'] ?? null,
				'values' => $values,
			])
		);

		$metadata->method('decode')->willReturnCallback(
			static fn (?string $json): array => $json === null ? [] : (json_decode($json, true) ?: [])
		);

		return new ItemMetadataFormBuilder(
			new MetadataSchemaManager($this->dir . '/builtin', $this->dir . '/custom'),
			$metadata
		);
	}

	/**
	 * @return array{field: string|null, values: array<mixed>}
	 */
	private function form(array $result, string $key): array
	{
		return json_decode($result['metadataForms'][$key], true);
	}

	/*
	|--------------------------------------------------------------------------
	| forCreate
	|--------------------------------------------------------------------------
	*/

	public function testCreateOffersOnlyActiveSchemasAndDefaultsToGeneral(): void
	{
		$this->writeSchema('builtin', 'general');
		$this->writeSchema('custom', 'thesis');
		$this->writeSchema('custom', 'legacy', ['active' => false]);

		$result = $this->builder()->forCreate(null);

		$this->assertSame(['general', 'thesis'], array_keys($result['schemas']));
		$this->assertSame(['general', 'thesis'], array_keys($result['metadataForms']));
		$this->assertSame('general', $result['selectedSchema']);
		$this->assertSame('general_field', $this->form($result, 'general')['field']);
	}

	public function testCreateUsesRequestedActiveSchema(): void
	{
		$this->writeSchema('builtin', 'general');
		$this->writeSchema('custom', 'thesis');

		$this->assertSame('thesis', $this->builder()->forCreate('thesis')['selectedSchema']);
	}

	public function testCreateIgnoresRequestedInactiveOrNonStringSchema(): void
	{
		$this->writeSchema('builtin', 'general');
		$this->writeSchema('custom', 'legacy', ['active' => false]);

		$this->assertSame('general', $this->builder()->forCreate('legacy')['selectedSchema']);
		$this->assertSame('general', $this->builder()->forCreate(['general'])['selectedSchema']);
	}

	public function testCreateFallsBackToFirstActiveSchemaWithoutGeneral(): void
	{
		$this->writeSchema('custom', 'thesis');
		$this->writeSchema('custom', 'article');

		$result = $this->builder()->forCreate(null);

		$this->assertSame((string) array_key_first($result['schemas']), $result['selectedSchema']);
	}

	public function testCreateSelectsEmptyKeyWhenNoSchemaIsActive(): void
	{
		$this->writeSchema('custom', 'legacy', ['active' => false]);

		$result = $this->builder()->forCreate(null);

		$this->assertSame('', $result['selectedSchema']);
		$this->assertSame([], $result['metadataForms']);
	}

	public function testCreateFillsOnlySelectedFormWithOldInput(): void
	{
		$this->writeSchema('builtin', 'general');
		$this->writeSchema('custom', 'thesis');

		$_SESSION['_ci_old_input'] = [
			'get'  => [],
			'post' => ['metadata' => ['thesis_field' => 'kept']],
		];

		$result = $this->builder()->forCreate('thesis');

		$this->assertSame(['thesis_field' => 'kept'], $this->form($result, 'thesis')['values']);
		$this->assertSame([], $this->form($result, 'general')['values']);
	}

	/*
	|--------------------------------------------------------------------------
	| forEdit
	|--------------------------------------------------------------------------
	*/

	public function testEditKeepsCurrentSchemaAndFillsStoredMetadata(): void
	{
		$this->writeSchema('builtin', 'general');
		$this->writeSchema('custom', 'thesis');

		$result = $this->builder()->forEdit([
			'metadata_schema' => 'thesis',
			'metadata'        => json_encode(['thesis_field' => 'stored']),
		], null);

		$this->assertSame('thesis', $result['selectedSchema']);
		$this->assertFalse($result['schemaUnavailable']);
		$this->assertSame(['thesis_field' => 'stored'], $this->form($result, 'thesis')['values']);
		$this->assertSame([], $this->form($result, 'general')['values']);
	}

	public function testEditDefaultsToGeneralWhenItemHasNoSchema(): void
	{
		$this->writeSchema('builtin', 'general');

		$this->assertSame('general', $this->builder()->forEdit([], null)['selectedSchema']);
	}

	public function testEditSwitchesToRequestedActiveSchemaWithStoredValues(): void
	{
		$this->writeSchema('builtin', 'general');
		$this->writeSchema('custom', 'thesis');

		$result = $this->builder()->forEdit([
			'metadata_schema' => 'general',
			'metadata'        => json_encode(['general_field' => 'stored']),
		], 'thesis');

		$this->assertSame('thesis', $result['selectedSchema']);
		$this->assertSame(['general_field' => 'stored'], $this->form($result, 'thesis')['values']);
	}

	public function testEditIgnoresRequestedInactiveSchema(): void
	{
		$this->writeSchema('builtin', 'general');
		$this->writeSchema('custom', 'legacy', ['active' => false]);

		$result = $this->builder()->forEdit(['metadata_schema' => 'general'], 'legacy');

		$this->assertSame('general', $result['selectedSchema']);
		$this->assertArrayNotHasKey('legacy', $result['schemas']);
	}

	public function testEditKeepsInactiveCurrentSchemaAppendedAfterActiveOnes(): void
	{
		$this->writeSchema('builtin', 'general');
		$this->writeSchema('custom', 'legacy', ['active' => false]);

		$result = $this->builder()->forEdit(['metadata_schema' => 'legacy'], null);

		$this->assertSame('legacy', $result['selectedSchema']);
		$this->assertFalse($result['schemaUnavailable']);
		$this->assertSame(['general', 'legacy'], array_keys($result['schemas']));
	}

	public function testEditReportsUnknownSchemaWithoutReplacingIt(): void
	{
		$this->writeSchema('builtin', 'general');

		$result = $this->builder()->forEdit(['metadata_schema' => 'gone'], null);

		$this->assertSame('gone', $result['selectedSchema']);
		$this->assertTrue($result['schemaUnavailable']);
		$this->assertSame(['general'], array_keys($result['schemas']));
		$this->assertSame([], $this->form($result, 'general')['values']);
	}

	public function testEditPrefersOldInputOverStoredMetadata(): void
	{
		$this->writeSchema('builtin', 'general');

		$_SESSION['_ci_old_input'] = [
			'get'  => [],
			'post' => ['metadata' => ['general_field' => 'resubmitted']],
		];

		$result = $this->builder()->forEdit([
			'metadata_schema' => 'general',
			'metadata'        => json_encode(['general_field' => 'stored']),
		], null);

		$this->assertSame(['general_field' => 'resubmitted'], $this->form($result, 'general')['values']);
	}
}
