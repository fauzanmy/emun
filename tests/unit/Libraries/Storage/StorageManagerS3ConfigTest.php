<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Storage;

use App\Libraries\Storage\StorageManager;
use Config\Storage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StorageManagerS3ConfigTest extends TestCase
{
	private function manager(string $default, array $s3): StorageManager
	{
		$config          = new Storage();
		$config->default = $default;
		$config->disks   = [
			'local' => [
				'driver' => 'local',
				'root'   => sys_get_temp_dir() . '/emun-s3cfg-' . bin2hex(random_bytes(4)),
			],
			's3' => ['driver' => 's3'] + $s3,
		];

		return new StorageManager($config);
	}

	public function testDefaultDiskIsNeverReplacedSilently(): void
	{
		$manager = $this->manager('s3', ['bucket' => '', 'region' => 'us-east-1']);

		$this->assertSame('s3', $manager->defaultDiskName());
	}

	public function testIncompleteDefaultS3DiskFailsWithClearMessage(): void
	{
		$manager = $this->manager('s3', ['bucket' => '', 'region' => '']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('S3_BUCKET and S3_REGION');

		$manager->disk();
	}

	public function testIncompleteS3DiskFailsWhenReferencedByName(): void
	{
		$manager = $this->manager('local', ['bucket' => '', 'region' => 'us-east-1']);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('S3_BUCKET');

		$manager->disk('s3');
	}

	public function testLocalDiskStillWorksWhenS3IsIncomplete(): void
	{
		$manager = $this->manager('local', ['bucket' => '', 'region' => '']);

		$this->assertSame('local', $manager->defaultDiskName());
		$this->assertNotNull($manager->disk());
	}
}
