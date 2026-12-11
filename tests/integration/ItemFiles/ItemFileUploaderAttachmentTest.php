<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

use App\Libraries\ItemFileUploader;
use App\Libraries\Storage\StorageManager;
use App\Libraries\ThumbnailVisibilitySynchronizer;
use App\Models\ItemFileModel;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Storage;
use FilesystemIterator;
use RuntimeException;

/**
 * @internal
 */
final class ItemFileUploaderAttachmentTest extends CIUnitTestCase
{
    private string $storageRoot;

    private StorageManager $storageManager;

    protected function setUp(): void
    {
        parent::setUp();

        $forge = \Config\Database::forge();
        $forge->dropTable('item_files', true);
        $forge->addField([
            'id' => [
                'type'           => 'INTEGER',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'item_id' => [
                'type'     => 'INTEGER',
                'unsigned' => true,
            ],
            'kind' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
            ],
            'original_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'stored_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
            ],
            'is_primary' => [
                'type'    => 'BOOLEAN',
                'default' => false,
            ],
            'access' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'default'    => 'public',
                'null'       => false,
            ],
            'disk' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
            ],
            'path' => [
                'type'       => 'VARCHAR',
                'constraint' => 500,
            ],
            'mime_type' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'extension' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'file_size' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
                'null'     => true,
            ],
            'checksum' => [
                'type'       => 'CHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'metadata' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);
        $forge->addPrimaryKey('id');
        $forge->createTable('item_files');

        $this->storageRoot = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'emun-attachment-test-'
            . bin2hex(random_bytes(8));

        $storageConfig = new Storage();
        $storageConfig->default = 'test';
        $storageConfig->disks = [
            'test' => [
                'driver' => 'local',
                'root'   => $this->storageRoot,
            ],
        ];

        $this->storageManager = new StorageManager($storageConfig);
    }

    protected function tearDown(): void
    {
        \Config\Database::forge()->dropTable('item_files', true);

        $this->removeDirectory($this->storageRoot);

        parent::tearDown();
    }

    public function testAttachesManualThumbnailWithoutCopyingPhysicalObject(): void
    {
        $sourceId = $this->insertSource();

        $synchronizer = $this->createMock(ThumbnailVisibilitySynchronizer::class);
        $synchronizer->expects($this->once())
            ->method('sync')
            ->with(42)
            ->willReturn(true);

        $uploader = new ItemFileUploader($this->storageManager, $synchronizer);
        $result = $uploader->attachManualThumbnail(42, $sourceId);

        $this->assertGreaterThan(0, $result['file_id']);
        $this->assertFalse($result['thumbnail_sync_failed']);

        $records = (new ItemFileModel())
            ->where('item_id', 42)
            ->where('kind', 'thumbnail')
            ->findAll();

        $this->assertCount(1, $records);
        $this->assertSame('test', $records[0]['disk']);
        $this->assertSame('images/source.jpg', $records[0]['path']);
        $this->assertFalse(
            $this->storageManager->disk('test')->exists('images/source.jpg')
        );
        $this->assertSame(2, (new ItemFileModel())->countAllResults());
    }

    public function testRepeatedAttachmentReusesExistingRelationAndSynchronizes(): void
    {
        $sourceId = $this->insertSource();

        $synchronizer = $this->createMock(ThumbnailVisibilitySynchronizer::class);
        $synchronizer->expects($this->exactly(2))
            ->method('sync')
            ->with(42)
            ->willReturn(true);

        $uploader = new ItemFileUploader($this->storageManager, $synchronizer);

        $first = $uploader->attachManualThumbnail(42, $sourceId);
        $second = $uploader->attachManualThumbnail(42, $sourceId);

        $this->assertSame($first['file_id'], $second['file_id']);
        $this->assertSame(
            1,
            (new ItemFileModel())->where('item_id', 42)->countAllResults()
        );
    }

    public function testRejectsGeneratedThumbnailAsMediaSource(): void
    {
        $sourceId = $this->insertSource(['source' => 'generated']);

        $synchronizer = $this->createMock(ThumbnailVisibilitySynchronizer::class);
        $synchronizer->expects($this->never())->method('sync');

        $uploader = new ItemFileUploader($this->storageManager, $synchronizer);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'The selected file cannot be used as a thumbnail.'
        );

        $uploader->attachManualThumbnail(42, $sourceId);
    }

    public function testRejectsNonImageMediaSource(): void
    {
        $sourceId = $this->insertSource(
            ['source' => 'manual'],
            'application/pdf'
        );

        $synchronizer = $this->createMock(ThumbnailVisibilitySynchronizer::class);
        $synchronizer->expects($this->never())->method('sync');

        $uploader = new ItemFileUploader($this->storageManager, $synchronizer);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'The selected file cannot be used as a thumbnail.'
        );

        $uploader->attachManualThumbnail(42, $sourceId);
    }

    public function testRejectsMissingSourceRecord(): void
    {
        $synchronizer = $this->createMock(ThumbnailVisibilitySynchronizer::class);
        $synchronizer->expects($this->never())->method('sync');

        $uploader = new ItemFileUploader($this->storageManager, $synchronizer);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'The selected media is no longer available.'
        );

        $uploader->attachManualThumbnail(42, 99999);
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function insertSource(
        array $metadata = ['source' => 'manual'],
        string $mimeType = 'image/jpeg'
    ): int {
        $model = new ItemFileModel();
        $id = $model->insert([
            'item_id'       => 7,
            'kind'          => 'thumbnail',
            'original_name' => 'source.jpg',
            'stored_name'   => '0123456789abcdef0123456789abcdef.jpg',
            'is_primary'    => false,
            'disk'          => 'test',
            'path'          => 'images/source.jpg',
            'mime_type'     => $mimeType,
            'extension'     => $mimeType === 'application/pdf' ? 'pdf' : 'jpg',
            'file_size'     => 123,
            'checksum'      => str_repeat('a', 64),
            'metadata'      => json_encode($metadata, JSON_THROW_ON_ERROR),
        ]);

        if ($id === false) {
            self::fail('Unable to insert attachment test source record.');
        }

        return (int) $id;
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $iterator = new FilesystemIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS
        );

        foreach ($iterator as $entry) {
            $path = $entry->getPathname();

            if ($entry->isDir() && ! $entry->isLink()) {
                $this->removeDirectory($path);
                continue;
            }

            unlink($path);
        }

        rmdir($directory);
    }
}
