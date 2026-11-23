<?php

use App\Libraries\Storage\StorageManager;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * @internal
 */
final class StorageServiceTest extends CIUnitTestCase
{
	public function testReturnsStorageManager(): void
	{
		$storage = service('storage');

		$this->assertInstanceOf(
			StorageManager::class,
			$storage
		);
	}

	public function testReturnsSharedInstance(): void
	{
		$first = service('storage');
		$second = service('storage');

		$this->assertSame($first, $second);
	}

	public function testCanCreateNewInstance(): void
	{
		$first = service('storage');
		$second = service('storage', false);

		$this->assertInstanceOf(
			StorageManager::class,
			$second
		);

		$this->assertNotSame($first, $second);
	}

	public function testUsesConfiguredDefaultDisk(): void
	{
		$storage = service('storage');

		$config = config(\Config\Storage::class);

		$this->assertSame(
			$config->default,
			$storage->defaultDiskName()
		);
	}
}
