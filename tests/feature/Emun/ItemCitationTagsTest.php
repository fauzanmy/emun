<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use App\Libraries\Metadata\Fields\FieldTypeRegistry;
use App\Libraries\Metadata\MetadataSchemaManager;
use App\Libraries\Metadata\MetadataService;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Installer;

/**
 * Item pages print citation_* tags only for schemas with "citation": true.
 *
 * @internal
 */
final class ItemCitationTagsTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $lockFile;
	private string $schemaDir;
	private int $userId;
	private int $collectionId;

	protected function setUp(): void
	{
		parent::setUp();

		if (! $this->db->tableExists('item_files')) {
			$this->regressDatabase();
			$this->migrateDatabase();
		}

		foreach (['item_likes', 'item_files', 'item_tags', 'item_counters', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->lockFile = sys_get_temp_dir() . '/emun-test-' . bin2hex(random_bytes(4)) . '.lock';
		touch($this->lockFile);

		$installer           = new Installer();
		$installer->lockFile = $this->lockFile;
		Factories::injectMock('config', 'Installer', $installer);

		// A custom schema directory with one citation schema.
		$this->schemaDir = sys_get_temp_dir() . '/emun-schemas-' . bin2hex(random_bytes(4));
		mkdir($this->schemaDir);
		file_put_contents($this->schemaDir . '/skripsi.json', json_encode([
			'label'    => 'Skripsi',
			'citation' => true,
			'fields'   => [
				[
					'name'   => 'creators',
					'label'  => 'Penulis',
					'type'   => 'repeater',
					'fields' => [['name' => 'name', 'label' => 'Nama', 'type' => 'text']],
				],
				['name' => 'date_issued', 'label' => 'Tahun', 'type' => 'text'],
				['name' => 'degree_grantor', 'label' => 'Perguruan Tinggi', 'type' => 'text'],
			],
		]));

		Services::injectMock('metadata', new MetadataService(
			new MetadataSchemaManager(APPPATH . 'Schemas', $this->schemaDir),
			new FieldTypeRegistry()
		));

		Services::resetSingle('renderer');

		$this->db->table('users')->insert(['username' => 'tester', 'active' => 1]);
		$this->userId = (int) $this->db->insertID();

		$this->db->table('collections')->insert([
			'created_by' => $this->userId,
			'name'       => 'Public',
			'slug'       => 'public-' . bin2hex(random_bytes(3)),
			'visibility' => 'public',
		]);
		$this->collectionId = (int) $this->db->insertID();
	}

	protected function tearDown(): void
	{
		@unlink($this->lockFile);
		@unlink($this->schemaDir . '/skripsi.json');
		@rmdir($this->schemaDir);
		Factories::reset('config');
		Services::resetSingle('metadata');

		parent::tearDown();
	}

	public function testCitationSchemaItemPrintsTheTags(): void
	{
		$slug = $this->createItem('skripsi', 'Sistem <Rekomendasi> & Buku', [
			'creators'       => [['name' => 'Lestari, Rina'], ['name' => 'Putra, Adi']],
			'date_issued'    => '2026-05',
			'degree_grantor' => 'Universitas Contoh',
		]);

		$body = $this->page($slug);

		$this->assertStringContainsString(
			implode("\n", [
				'<meta name="citation_title" content="Sistem &lt;Rekomendasi&gt; &amp; Buku">',
				'<meta name="citation_author" content="Lestari, Rina">',
				'<meta name="citation_author" content="Putra, Adi">',
				'<meta name="citation_publication_date" content="2026">',
				'<meta name="citation_dissertation_institution" content="Universitas Contoh">',
			]),
			$body
		);
	}

	public function testCitationSchemaItemWithoutADatePrintsNoTags(): void
	{
		$slug = $this->createItem('skripsi', 'No date', [
			'creators'       => [['name' => 'Lestari, Rina']],
			'degree_grantor' => 'Universitas Contoh',
		]);

		$this->assertStringNotContainsString(
			'citation_',
			$this->page($slug)
		);
	}

	public function testGeneralSchemaItemPrintsNoTags(): void
	{
		$slug = $this->createItem('general', 'General item', [
			'creators'    => [['name' => 'Lestari, Rina']],
			'date_issued' => '2026-05-01',
		]);

		$this->assertStringNotContainsString(
			'citation_',
			$this->page($slug)
		);
	}

	private function page(string $slug): string
	{
		$result = $this->get('items/' . $slug);
		$result->assertStatus(200);

		return (string) $result->getBody();
	}

	/**
	 * @param array<string, mixed> $metadata
	 */
	private function createItem(string $schema, string $title, array $metadata): string
	{
		$slug = 'item-' . bin2hex(random_bytes(3));

		$this->db->table('items')->insert([
			'ulid'            => strtoupper(bin2hex(random_bytes(13))),
			'created_by'      => $this->userId,
			'owner_id'        => $this->userId,
			'collection_id'   => $this->collectionId,
			'title'           => $title,
			'slug'            => $slug,
			'item_type'       => 'document',
			'status'          => 'published',
			'metadata_schema' => $schema,
			'metadata'        => json_encode($metadata),
		]);

		return $slug;
	}
}
