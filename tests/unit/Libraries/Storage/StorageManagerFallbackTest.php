<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Storage;

use App\Libraries\Storage\LocalStorage;
use App\Libraries\Storage\StorageManager;
use Config\Storage;
use PHPUnit\Framework\TestCase;

final class StorageManagerFallbackTest extends TestCase
{
    public function testFallsBackToLocalWhenS3BucketIsNotConfigured(): void
    {
        $root = sys_get_temp_dir() . '/emun-storage-fallback-' . bin2hex(random_bytes(6));
        $config = new Storage();
        $config->default = 's3';
        $config->disks = [
            'local' => ['driver' => 'local', 'root' => $root],
            's3' => ['driver' => 's3', 'bucket' => '', 'region' => 'us-east-1'],
        ];

        try {
            $manager = new StorageManager($config);
            self::assertSame('local', $manager->defaultDiskName());
            self::assertInstanceOf(LocalStorage::class, $manager->disk());
        } finally {
            if (is_dir($root)) {
                @rmdir($root);
            }
        }
    }
}
