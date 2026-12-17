<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

use App\Libraries\Storage\S3Storage;
use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailRealigner;
use App\Models\ItemFileModel;
use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\RequestInterface;

/**
 * @internal
 */
final class ThumbnailRealignerTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	/** @var array<string, string> key => body */
	private array $objects = [];

	private StorageManager $manager;

	protected function setUp(): void
	{
		parent::setUp();

		if (! $this->db->tableExists('item_files')) {
			$this->regressDatabase();
			$this->migrateDatabase();
		}

		foreach (['item_files', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert(['username' => 'tester', 'active' => 1]);
		$userId = (int) $this->db->insertID();

		$this->db->table('items')->insert([
			'ulid' => strtoupper(bin2hex(random_bytes(13))), 'created_by' => $userId, 'owner_id' => $userId,
			'title' => 'Item', 'slug' => 'item-' . bin2hex(random_bytes(3)), 'item_type' => 'image', 'status' => 'published',
		]);
		$itemId = (int) $this->db->insertID();

		$this->objects = [];

		$client = new S3Client([
			'version'     => 'latest',
			'region'      => 'us-east-1',
			'credentials' => ['key' => 'k', 'secret' => 's'],
			'handler'     => function (CommandInterface $cmd, RequestInterface $req) {
				$key = $cmd['Key'] ?? null;

				switch ($cmd->getName()) {
					case 'PutObject':
						$this->objects[$key] = (string) $cmd['Body'];

						return Create::promiseFor(new Result([]));

					case 'GetObject':
					case 'HeadObject':
						if (! isset($this->objects[$key])) {
							return Create::rejectionFor(new S3Exception('Not found', $cmd, ['code' => 'NotFound', 'response' => new Response(404)]));
						}

						return Create::promiseFor(new Result([
							'Body' => Utils::streamFor($this->objects[$key]), 'ContentLength' => strlen($this->objects[$key]),
						]));

					case 'DeleteObject':
						unset($this->objects[$key]);
				}

				return Create::promiseFor(new Result([]));
			},
		]);

		$disk = new S3Storage(['driver' => 's3', 'region' => 'us-east-1', 'bucket' => 'b', 'prefix' => 'emun'], $client);

		$this->manager = new class ($disk) extends StorageManager {
			public function __construct(private StorageInterface $disk)
			{
			}

			public function disk(?string $name = null): StorageInterface
			{
				return $this->disk;
			}
		};

		// Two assets from the earlier layout: one public, one private.
		$this->objects['emun/public/thumbnails/2026/12/pub-l.webp'] = 'PUB';
		$this->objects['emun/thumbnails/2026/12/priv-l.webp']       = 'PRIV';

		foreach (['pub' => 'public', 'priv' => 'private'] as $name => $access) {
			$path = 'thumbnails/2026/12/' . $name . '-l.webp';

			(new ItemFileModel())->insert([
				'item_id' => $itemId, 'kind' => 'thumbnail', 'original_name' => $name . '.webp', 'stored_name' => $name . '.webp',
				'mime_type' => 'image/webp', 'size' => 3, 'access' => $access, 'disk' => 's3', 'path' => $path,
				'metadata' => json_encode(['source' => 'generated', 'owner_id' => $userId, 'variants' => [
					'large' => ['path' => $path, 'width' => 10, 'height' => 10, 'size' => 3],
				]]),
			]);
		}
	}

	public function testDryRunMovesNothing(): void
	{
		$before = $this->objects;

		$result = (new ThumbnailRealigner($this->manager))->run(false);

		$this->assertSame(2, $result['would_move']);
		$this->assertSame($before, $this->objects);
	}

	public function testExecuteMovesEachObjectToItsAreaAndIsIdempotent(): void
	{
		$realigner = new ThumbnailRealigner($this->manager);

		$result = $realigner->run(true);

		$this->assertSame(2, $result['moved']);
		$this->assertSame([], $result['failed']);
		$this->assertEqualsCanonicalizing(
			['emun/thumbnails/2026/12/pub-l.webp', 'emun/protected/thumbnails/2026/12/priv-l.webp'],
			array_keys($this->objects)
		);

		$again = $realigner->run(true);
		$this->assertSame(0, $again['moved']);
		$this->assertSame(2, $again['ok']);
	}
}
