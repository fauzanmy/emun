<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use App\Libraries\Metadata\MetadataSchemaManager;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\StreamFilterTrait;

/**
 * The schema commands print schema file warnings as "file: message".
 *
 * @internal
 */
final class SchemaCommandsTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use StreamFilterTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $schemaDir;

	protected function setUp(): void
	{
		parent::setUp();

		if (! $this->db->tableExists('items')) {
			$this->regressDatabase();
			$this->migrateDatabase();
		}

		$this->schemaDir = sys_get_temp_dir() . '/emun-schemas-' . bin2hex(random_bytes(4));
		mkdir($this->schemaDir);
		file_put_contents($this->schemaDir . '/broken.json', '{"label": ');

		Services::injectMock(
			'metadataSchemas',
			new MetadataSchemaManager(APPPATH . 'Schemas', $this->schemaDir)
		);
	}

	protected function tearDown(): void
	{
		@unlink($this->schemaDir . '/broken.json');
		@rmdir($this->schemaDir);
		Services::resetSingle('metadataSchemas');

		parent::tearDown();
	}

	public function testCheckPrintsSchemaFileWarnings(): void
	{
		command('emun:schema:check');

		$output = $this->getStreamFilterBuffer();

		$this->assertStringContainsString('- ' . $this->schemaDir . '/broken.json: Invalid JSON', $output);
		$this->assertStringNotContainsString('Array', $output);
		$this->assertStringContainsString('Schema check completed with issues.', $output);
	}

	public function testListPrintsSchemaFileWarnings(): void
	{
		command('emun:schema:list');

		$output = $this->getStreamFilterBuffer();

		$this->assertStringContainsString('- ' . $this->schemaDir . '/broken.json: Invalid JSON', $output);
		$this->assertStringNotContainsString('Array', $output);
	}
}
