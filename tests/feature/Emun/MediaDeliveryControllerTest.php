<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Installer;
use Config\Storage;
use DateTimeInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The protected thumbnail endpoint (contract sections 9.1 and 9.2).
 *
 * @internal
 */
final class MediaDeliveryControllerTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $lockFile;
	private string $base;
	private StorageManager $storage;
	private User $owner;
	private User $stranger;
	private User $manager;
	private int $itemId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->ensureSchema();

		$this->lockFile = sys_get_temp_dir() . '/emun-test-' . bin2hex(random_bytes(4)) . '.lock';
		touch($this->lockFile);

		$installer           = new Installer();
		$installer->lockFile = $this->lockFile;
		Factories::injectMock('config', 'Installer', $installer);

		$this->base = sys_get_temp_dir() . '/emun-media-' . bin2hex(random_bytes(4));

		$config                                = new Storage();
		$config->disks['local']['root']        = $this->base . '/protected';
		$config->disks['local']['public_root'] = $this->base . '/public';
		$this->useStorage(new StorageManager($config));

		$this->owner    = $this->createUser('author');
		$this->stranger = $this->createUser('author');
		$this->manager  = $this->createUser('editor');

		$this->db->table('items')->insert([
			'ulid'       => strtoupper(bin2hex(random_bytes(13))),
			'created_by' => $this->owner->id,
			'owner_id'   => $this->owner->id,
			'title'      => 'Item',
			'slug'       => 'item-' . bin2hex(random_bytes(3)),
			'item_type'  => 'image',
			'status'     => 'published',
		]);
		$this->itemId = (int) $this->db->insertID();
	}

	/**
	 * Some older tests drop item_files and leave a different table behind;
	 * rebuild the real schema when it is missing.
	 */
	private function ensureSchema(): void
	{
		if (! $this->db->tableExists('item_files')) {
			$this->regressDatabase();
			$this->migrateDatabase();
		}
	}

	protected function tearDown(): void
	{
		@unlink($this->lockFile);
		Factories::reset('config');
		Services::resetSingle('storage');
		$this->logout();
		$this->removeDirectory($this->base);

		parent::tearDown();
	}

	public function testVisitorCanFetchPublicAsset(): void
	{
		$id = $this->createAsset('public');

		$response = $this->asVisitor()->get('media/' . $id . '/small');

		$response->assertStatus(200);
		$this->assertSame('public, max-age=31536000, immutable', $response->response()->getHeaderLine('Cache-Control'));
		$this->assertSame('nosniff', $response->response()->getHeaderLine('X-Content-Type-Options'));
	}

	public function testAuthenticatedAssetNeedsLogin(): void
	{
		$id = $this->createAsset('authenticated');

		$this->asVisitor()->get('media/' . $id . '/small')->assertStatus(404);

		$response = $this->actingAs($this->stranger)->get('media/' . $id . '/small');

		$response->assertStatus(200);
		$this->assertSame('private, no-cache', $response->response()->getHeaderLine('Cache-Control'));
	}

	public function testPrivateAssetIsHiddenFromEveryoneButOwnerAndManager(): void
	{
		$id = $this->createAsset('private');

		$this->asVisitor()->get('media/' . $id . '/small')->assertStatus(404);
		$this->actingAs($this->stranger)->get('media/' . $id . '/small')->assertStatus(404);

		$owner = $this->actingAs($this->owner)->get('media/' . $id . '/small');
		$owner->assertStatus(200);
		$this->assertSame('private, no-store', $owner->response()->getHeaderLine('Cache-Control'));

		$this->actingAs($this->manager)->get('media/' . $id . '/small')->assertStatus(200);
	}

	public function testPublishedItemDoesNotPublishAPrivateAsset(): void
	{
		// The item is published; the asset it uses is private.
		$id = $this->createAsset('private');

		$response = $this->asVisitor()->get('media/' . $id . '/small');

		$response->assertStatus(404);
		$this->assertSame('private, no-store', $response->response()->getHeaderLine('Cache-Control'));
	}

	public function testDeniedAndMissingLookAlike(): void
	{
		$id = $this->createAsset('private');

		$denied  = $this->asVisitor()->get('media/' . $id . '/small');
		$missing = $this->asVisitor()->get('media/999999/small');

		$this->assertSame($missing->response()->getStatusCode(), $denied->response()->getStatusCode());
		$this->assertSame($missing->response()->getBody(), $denied->response()->getBody());
	}

	public function testOnlyThumbnailRowsAreServed(): void
	{
		$original = (int) (new \App\Models\ItemFileModel())->insert([
			'item_id'       => $this->itemId,
			'kind'          => 'original',
			'original_name' => 'a.jpg',
			'stored_name'   => 'a.jpg',
			'access'        => 'public',
			'disk'          => 'local',
			'path'          => 'thumbnails/2026/12/x-s.webp',
		]);

		$this->asVisitor()->get('media/' . $original . '/small')->assertStatus(404);
	}

	public function testUnknownVariantFallsBackAndMissingFileIsNotFound(): void
	{
		$id = $this->createAsset('public');

		$this->asVisitor()->get('media/' . $id . '/huge')->assertStatus(200);

		unlink($this->base . '/public/thumbnails/2026/12/a-s.webp');
		$this->asVisitor()->get('media/' . $id . '/small')->assertStatus(404);
	}

	public function testRemoteDiskRedirectsToAShortLivedSignedUrl(): void
	{
		$id = $this->createAsset('private');

		$this->useStorage($this->remote($this->storage->disk('local')));

		$response = $this->actingAs($this->owner)->get('media/' . $id . '/small');

		$response->assertStatus(302);
		$this->assertStringStartsWith('https://signed.example.com/', $response->response()->getHeaderLine('Location'));
		$this->assertSame('private, no-store', $response->response()->getHeaderLine('Cache-Control'));

		$this->asVisitor()->get('media/' . $id . '/small')->assertStatus(404);
	}

	// ------------------------------------------------------------------

	/**
	 * Requests after actingAs() would still be logged in; drop the session.
	 */
	private function asVisitor(): static
	{
		$this->logout();

		return $this;
	}

	private function logout(): void
	{
		if (auth()->loggedIn()) {
			auth()->logout();
		}

		Services::resetSingle('auth');
	}

	private function useStorage(StorageManager $manager): void
	{
		$this->storage = $manager;
		Services::injectMock('storage', $manager);
	}

	/**
	 * A disk with no local path that signs URLs, like S3.
	 */
	private function remote(StorageInterface $inner): StorageManager
	{
		$disk = new class ($inner) implements StorageInterface {
			public function __construct(private StorageInterface $inner)
			{
			}

			public function writeStream(string $path, mixed $stream, array $config = []): void { $this->inner->writeStream($path, $stream, $config); }
			public function readStream(string $path): mixed { return $this->inner->readStream($path); }
			public function delete(string $path): void { $this->inner->delete($path); }
			public function exists(string $path): bool { return $this->inner->exists($path); }
			public function mimeType(string $path): string { return $this->inner->mimeType($path); }
			public function fileSize(string $path): int { return $this->inner->fileSize($path); }
			public function localPath(string $path): ?string { return null; }
			public function setVisibility(string $path, string $visibility): void { $this->inner->setVisibility($path, $visibility); }
			public function publicUrl(string $path): ?string { return null; }

			public function temporaryUrl(string $path, DateTimeInterface $expiresAt, array $options = []): ?string
			{
				return 'https://signed.example.com/' . $path . '?expires=' . $expiresAt->getTimestamp();
			}
		};

		return new class ($disk) extends StorageManager {
			public function __construct(private StorageInterface $disk)
			{
			}

			public function disk(?string $name = null): StorageInterface
			{
				return $this->disk;
			}
		};
	}

	private function createUser(string $group): User
	{
		$users = auth()->getProvider();
		$name  = $group . '-' . bin2hex(random_bytes(3));

		$users->save(new User([
			'username' => $name,
			'email'    => $name . '@example.test',
			'password' => 'Correct-Horse-Battery-1',
		]));

		$user = $users->findById($users->getInsertID());
		$user->activate();
		$user = $users->findById($user->id);
		$user->addGroup($group);

		return $users->findById($user->id);
	}

	/**
	 * Write a one-variant asset and register it with the given access.
	 */
	private function createAsset(string $access): int
	{
		$path  = 'thumbnails/2026/12/a-s.webp';
		$image = imagecreatetruecolor(150, 150);
		ob_start();
		imagewebp($image);
		$bytes = (string) ob_get_clean();
		imagedestroy($image);

		$stream = fopen('php://memory', 'rb+');
		fwrite($stream, $bytes);
		rewind($stream);
		$this->storage->disk()->writeStream($path, $stream, ['visibility' => $access]);
		fclose($stream);

		$metadata = ThumbnailService::buildMetadata('manual', (int) $this->owner->id, [
			'small' => ['path' => $path, 'width' => 150, 'height' => 150, 'size' => strlen($bytes)],
		]);

		return (new ThumbnailService($this->storage))->register($this->itemId, [
			'path'          => $path,
			'original_name' => 'cover.jpg',
			'mime_type'     => 'image/webp',
			'extension'     => 'webp',
			'file_size'     => strlen($bytes),
			'checksum'      => hash('sha256', $bytes),
		], $metadata, $access);
	}

	private function removeDirectory(string $dir): void
	{
		if (! is_dir($dir)) {
			return;
		}

		foreach (new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		) as $entry) {
			$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}

		rmdir($dir);
	}
}
