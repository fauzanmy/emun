<?php

use App\Libraries\Storage\LocalStorage;
use App\Libraries\Storage\StorageManager;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Storage;

/**
 * @internal
 */
final class StorageManagerTest extends CIUnitTestCase
{
    private string $tempRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempRoot = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'emun-manager-test-'
            . bin2hex(random_bytes(8));

        mkdir($this->tempRoot, 0750, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempRoot);

        parent::tearDown();
    }

    public function testResolvesDefaultDisk(): void
    {
        $manager = new StorageManager(
            $this->createConfig()
        );

        $this->assertInstanceOf(
            LocalStorage::class,
            $manager->disk()
        );

        $this->assertSame('local', $manager->defaultDiskName());
    }

    public function testResolvesNamedDisk(): void
    {
        $manager = new StorageManager(
            $this->createConfig([
                'local' => [
                    'driver' => 'local',
                    'root'   => $this->tempRoot . '/local',
                ],
                'archive' => [
                    'driver' => 'local',
                    'root'   => $this->tempRoot . '/archive',
                ],
            ])
        );

        $this->assertInstanceOf(
            LocalStorage::class,
            $manager->disk('archive')
        );

        $this->assertDirectoryExists(
            $this->tempRoot . '/archive'
        );
    }

    public function testUsesDefaultDiskWhenNameIsNull(): void
    {
        $manager = new StorageManager(
            $this->createConfig()
        );

        $defaultDisk = $manager->disk();
        $explicitDisk = $manager->disk('local');

        $this->assertSame($defaultDisk, $explicitDisk);
    }

    public function testCachesStorageInstances(): void
    {
        $manager = new StorageManager(
            $this->createConfig()
        );

        $first = $manager->disk('local');
        $second = $manager->disk('local');

        $this->assertSame($first, $second);
    }

    public function testReturnsConfiguredDefaultDiskName(): void
    {
        $manager = new StorageManager(
            $this->createConfig(
                disks: [
                    'local' => [
                        'driver' => 'local',
                        'root'   => $this->tempRoot . '/local',
                    ],
                    'archive' => [
                        'driver' => 'local',
                        'root'   => $this->tempRoot . '/archive',
                    ],
                ],
                default: 'archive'
            )
        );

        $this->assertSame(
            'archive',
            $manager->defaultDiskName()
        );

        $this->assertInstanceOf(
            LocalStorage::class,
            $manager->disk()
        );
    }

    public function testRejectsUnknownDisk(): void
    {
        $manager = new StorageManager(
            $this->createConfig()
        );

        $this->expectException(InvalidArgumentException::class);

        $manager->disk('unknown');
    }

    public function testRejectsEmptyDiskName(): void
    {
        $manager = new StorageManager(
            $this->createConfig()
        );

        $this->expectException(InvalidArgumentException::class);

        $manager->disk('');
    }

    public function testRejectsUnsupportedDriver(): void
    {
        $manager = new StorageManager(
            $this->createConfig([
                'local' => [
                    'driver' => 'ftp',
                    'root'   => $this->tempRoot,
                ],
            ])
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Unsupported storage driver: ftp'
        );

        $manager->disk();
    }

    public function testRejectsMissingDriverConfiguration(): void
    {
        $manager = new StorageManager(
            $this->createConfig([
                'local' => [
                    'root' => $this->tempRoot,
                ],
            ])
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Storage driver is not configured for disk: local'
        );

        $manager->disk();
    }

    public function testRejectsMissingLocalRoot(): void
    {
        $manager = new StorageManager(
            $this->createConfig([
                'local' => [
                    'driver' => 'local',
                ],
            ])
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Local storage root is not configured for disk: local'
        );

        $manager->disk();
    }

    public function testRejectsEmptyDefaultDisk(): void
    {
        $config = $this->createConfig();
        $config->default = '';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Default storage disk is not configured.'
        );

        new StorageManager($config);
    }

    public function testRejectsUnconfiguredDefaultDisk(): void
    {
        $config = $this->createConfig();
        $config->default = 'missing';

        $this->expectException(InvalidArgumentException::class);

        new StorageManager($config);
    }

    /**
     * Create a storage configuration for testing.
     *
     * @param array<string, array<string, mixed>>|null $disks
     */
    private function createConfig(
        ?array $disks = null,
        string $default = 'local'
    ): Storage {
        $config = new Storage();

        $config->default = $default;
        $config->disks = $disks ?? [
            'local' => [
                'driver' => 'local',
                'root'   => $this->tempRoot . '/local',
            ],
        ];

        return $config;
    }

    /**
     * Recursively remove a temporary directory.
     */
    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $iterator = new FilesystemIterator(
            $directory,
            FilesystemIterator::SKIP_DOTS
        );

        foreach ($iterator as $item) {
            $path = $item->getPathname();

            if ($item->isDir() && ! $item->isLink()) {
                $this->removeDirectory($path);
                continue;
            }

            unlink($path);
        }

        rmdir($directory);
    }
}