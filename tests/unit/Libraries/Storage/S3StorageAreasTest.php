<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Storage;

use App\Libraries\Storage\S3Storage;
use Aws\CommandInterface;
use Aws\S3\Exception\S3Exception;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Public/protected separation on S3 is done by key area, never by ACL.
 */
final class S3StorageAreasTest extends TestCase
{
	/** @var array<string, array{body:string, cache:?string}> */
	private array $objects = [];

	/** @var list<array{name:string, key:?string, acl:bool, acl_value:string}> */
	private array $calls = [];

	private S3Storage $storage;

	protected function setUp(): void
	{
		$this->objects = [];
		$this->calls   = [];

		$client = new S3Client([
			'version'     => 'latest',
			'region'      => 'us-east-1',
			'credentials' => ['key' => 'k', 'secret' => 's'],
			'handler'     => fn (CommandInterface $cmd, RequestInterface $req) => $this->handle($cmd, $req),
		]);

		$this->storage = new S3Storage([
			'driver'     => 's3',
			'region'     => 'us-east-1',
			'bucket'     => 'emun-test',
			'prefix'     => 'emun',
			'public_url' => 'https://cdn.example.com',
		], $client);
	}

	private function handle(CommandInterface $cmd, RequestInterface $req): mixed
	{
		$key = $cmd['Key'] ?? null;

		$this->calls[] = [
			'name'     => $cmd->getName(),
			'key'      => $key,
			'acl'      => $req->hasHeader('x-amz-acl'),
			'acl_value' => $req->getHeaderLine('x-amz-acl'),
		];

		switch ($cmd->getName()) {
			case 'PutObject':
				$this->objects[$key] = [
					'body'  => (string) $cmd['Body'],
					'cache' => $cmd['CacheControl'] ?? null,
				];

				return Create::promiseFor(new Result([]));

			case 'GetObject':
			case 'HeadObject':
				if (! isset($this->objects[$key])) {
					return Create::rejectionFor(new S3Exception(
						'Not found',
						$cmd,
						['code' => 'NotFound', 'response' => new Response(404)]
					));
				}

				return Create::promiseFor(new Result([
					'Body'          => Utils::streamFor($this->objects[$key]['body']),
					'ContentLength' => strlen($this->objects[$key]['body']),
				]));

			case 'DeleteObject':
				unset($this->objects[$key]);

				return Create::promiseFor(new Result([]));
		}

		return Create::promiseFor(new Result([]));
	}

	private function write(string $path, string $visibility, array $config = []): void
	{
		$stream = fopen('php://temp', 'r+');
		fwrite($stream, 'data');
		rewind($stream);

		$this->storage->writeStream($path, $stream, ['visibility' => $visibility] + $config);
		fclose($stream);
	}

	public function testPublicThumbnailIsWrittenToPublicAreaWithoutAcl(): void
	{
		$this->write('thumbnails/2026/12/a.webp', 'public');

		$this->assertSame(['emun/thumbnails/2026/12/a.webp'], array_keys($this->objects));
		$this->assertSame(
			'public, max-age=31536000, immutable',
			$this->objects['emun/thumbnails/2026/12/a.webp']['cache']
		);

		foreach ($this->calls as $call) {
			$this->assertFalse($call['acl'], 'No request may send an ACL header.');
		}
	}

	public function testPrivateThumbnailAndOtherFilesStayInProtectedArea(): void
	{
		$this->write('thumbnails/2026/12/p.webp', 'private');
		$this->write('images/2026/12/o.jpg', 'public');

		$this->assertEqualsCanonicalizing(
			['emun/protected/thumbnails/2026/12/p.webp', 'emun/images/2026/12/o.jpg'],
			array_keys($this->objects)
		);
		$this->assertSame(
			'private, no-store, max-age=0',
			$this->objects['emun/images/2026/12/o.jpg']['cache']
		);
	}

	public function testCallerCacheControlCannotMakeProtectedObjectCacheable(): void
	{
		$this->write('images/2026/12/o.jpg', 'private', [
			'CacheControl' => 'public, max-age=31536000, immutable',
		]);

		$this->assertSame(
			'private, no-store, max-age=0',
			$this->objects['emun/images/2026/12/o.jpg']['cache']
		);
	}

	public function testSetVisibilityMovesBetweenAreasWithoutAcl(): void
	{
		$this->write('thumbnails/2026/12/m.webp', 'private');

		$this->storage->setVisibility('thumbnails/2026/12/m.webp', 'public');
		$this->assertSame(['emun/thumbnails/2026/12/m.webp'], array_keys($this->objects));

		$this->storage->setVisibility('thumbnails/2026/12/m.webp', 'private');
		$this->assertSame(['emun/protected/thumbnails/2026/12/m.webp'], array_keys($this->objects));

		$this->assertTrue($this->storage->exists('thumbnails/2026/12/m.webp'));

		foreach ($this->calls as $call) {
			$this->assertFalse($call['acl']);
			$this->assertNotSame('PutObjectAcl', $call['name']);
			$this->assertNotSame('GetObjectAcl', $call['name']);
		}
	}

	public function testOnlyThumbnailsCanBePublic(): void
	{
		$this->write('images/2026/12/o.jpg', 'private');

		$this->expectException(InvalidArgumentException::class);
		$this->storage->setVisibility('images/2026/12/o.jpg', 'public');
	}

	public function testRewriteInOtherAreaLeavesNoDuplicate(): void
	{
		$this->write('thumbnails/2026/12/r.webp', 'public');
		$this->write('thumbnails/2026/12/r.webp', 'private');

		$this->assertSame(['emun/protected/thumbnails/2026/12/r.webp'], array_keys($this->objects));
	}

	public function testDeleteRemovesObjectFromBothAreas(): void
	{
		$this->objects['emun/protected/thumbnails/x.webp']        = ['body' => 'a', 'cache' => null];
		$this->objects['emun/thumbnails/x.webp'] = ['body' => 'b', 'cache' => null];

		$this->storage->delete('thumbnails/x.webp');

		$this->assertSame([], $this->objects);
	}

	public function testPublicUrlPointsToPublicAreaOfThumbnailsOnly(): void
	{
		$this->assertSame(
			'https://cdn.example.com/emun/thumbnails/2026/12/example%20file.webp',
			$this->storage->publicUrl('thumbnails/2026/12/example file.webp')
		);
		$this->assertNull($this->storage->publicUrl('images/2026/12/o.jpg'));
	}

	public function testPathCannotEnterAnAreaPrefix(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->write('protected/thumbnails/x.webp', 'private');
	}

	public function testPrivateThumbnailNeverSitsInThePublicKeySpace(): void
	{
		$this->write('thumbnails/2026/12/a.webp', 'private');
		$this->write('thumbnails/2026/12/b.webp', 'authenticated');

		foreach (array_keys($this->objects) as $key) {
			$this->assertStringStartsWith('emun/protected/thumbnails/', $key);
		}
	}

	public function testPrefixesMustNotCollide(): void
	{
		$this->expectException(InvalidArgumentException::class);

		new S3Storage([
			'driver' => 's3', 'region' => 'us-east-1', 'bucket' => 'b',
			'key' => 'k', 'secret' => 's',
			'public_prefix' => 'x', 'protected_prefix' => 'x',
		]);
	}

	public function testRealignMovesLegacyObjectsAndKeepsThemVerified(): void
	{
		// Earlier layout: public under <prefix>/public, protected at <prefix>/thumbnails.
		$this->objects['emun/public/thumbnails/pub.webp']  = ['body' => 'P', 'cache' => null];
		$this->objects['emun/thumbnails/priv.webp']        = ['body' => 'V', 'cache' => null];

		$this->assertSame('would-move', $this->storage->realignThumbnail('thumbnails/pub.webp', 'public', true));
		$this->assertSame('would-move', $this->storage->realignThumbnail('thumbnails/priv.webp', 'private', true));
		$this->assertArrayHasKey('emun/public/thumbnails/pub.webp', $this->objects, 'A dry run changes nothing.');

		$this->assertSame('moved', $this->storage->realignThumbnail('thumbnails/pub.webp', 'public'));
		$this->assertSame('moved', $this->storage->realignThumbnail('thumbnails/priv.webp', 'private'));

		$this->assertEqualsCanonicalizing(
			['emun/thumbnails/pub.webp', 'emun/protected/thumbnails/priv.webp'],
			array_keys($this->objects)
		);
		$this->assertSame('public, max-age=31536000, immutable', $this->objects['emun/thumbnails/pub.webp']['cache']);
		$this->assertSame('P', $this->objects['emun/thumbnails/pub.webp']['body']);
	}

	public function testRealignIsIdempotentAndReportsMissing(): void
	{
		$this->write('thumbnails/2026/12/a.webp', 'public');
		$this->write('thumbnails/2026/12/b.webp', 'private');

		$this->assertSame('ok', $this->storage->realignThumbnail('thumbnails/2026/12/a.webp', 'public'));
		$this->assertSame('ok', $this->storage->realignThumbnail('thumbnails/2026/12/b.webp', 'private'));
		$this->assertSame('missing', $this->storage->realignThumbnail('thumbnails/none.webp', 'public'));
	}

	public function testRealignRemovesAnExposedCopyOfAProtectedThumbnail(): void
	{
		// Already in the protected area, plus a leftover at the public key.
		$this->objects['emun/protected/thumbnails/x.webp'] = ['body' => 'same', 'cache' => null];
		$this->objects['emun/thumbnails/x.webp']           = ['body' => 'same', 'cache' => null];

		$this->assertSame('ok', $this->storage->realignThumbnail('thumbnails/x.webp', 'private'));
		$this->assertSame(['emun/protected/thumbnails/x.webp'], array_keys($this->objects));
	}

	public function testRealignNeverTouchesNonThumbnails(): void
	{
		$this->expectException(InvalidArgumentException::class);
		$this->storage->realignThumbnail('images/2026/12/o.jpg', 'public');
	}

	private function storageWithAcl(): S3Storage
	{
		$client = new S3Client([
			'version'     => 'latest',
			'region'      => 'us-east-1',
			'credentials' => ['key' => 'k', 'secret' => 's'],
			'handler'     => fn (CommandInterface $cmd, RequestInterface $req) => $this->handle($cmd, $req),
		]);

		return new S3Storage([
			'driver' => 's3', 'region' => 'us-east-1', 'bucket' => 'emun-test', 'prefix' => 'emun', 'use_acl' => true,
		], $client);
	}

	public function testUseAclGivesOnlyPublicThumbnailsThePublicReadAcl(): void
	{
		$storage = $this->storageWithAcl();

		foreach ([['thumbnails/a.webp', 'public'], ['thumbnails/b.webp', 'private'], ['images/o.jpg', 'public']] as [$path, $vis]) {
			$stream = fopen('php://temp', 'r+');
			fwrite($stream, 'x');
			rewind($stream);
			$storage->writeStream($path, $stream, ['visibility' => $vis]);
			fclose($stream);
		}

		$acls = [];

		foreach ($this->calls as $call) {
			if ($call['name'] === 'PutObject') {
				$acls[$call['key']] = $call['acl_value'];
			}
		}

		$this->assertSame('public-read', $acls['emun/thumbnails/a.webp']);
		$this->assertSame('', $acls['emun/protected/thumbnails/b.webp']);
		$this->assertSame('', $acls['emun/images/o.jpg']);
	}

	public function testRealignSetsThePublicAclOnObjectsAlreadyInPlace(): void
	{
		$this->objects['emun/thumbnails/a.webp'] = ['body' => 'x', 'cache' => null];

		$this->assertSame('ok', $this->storageWithAcl()->realignThumbnail('thumbnails/a.webp', 'public'));

		$names = array_column($this->calls, 'name');
		$this->assertContains('PutObjectAcl', $names);
	}

	public function testWithoutUseAclNoAclRequestIsEverSent(): void
	{
		$this->objects['emun/thumbnails/a.webp'] = ['body' => 'x', 'cache' => null];

		$this->storage->realignThumbnail('thumbnails/a.webp', 'public');

		$this->assertNotContains('PutObjectAcl', array_column($this->calls, 'name'));
	}
}
