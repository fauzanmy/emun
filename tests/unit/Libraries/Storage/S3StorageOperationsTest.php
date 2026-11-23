<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Storage;

use App\Libraries\Storage\S3Storage;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;

class S3StorageOperationsTest extends TestCase
{
    private function validConfig(): array
    {
        return [
            'driver'                  => 's3',
            'key'                     => 'test-access-key',
            'secret'                  => 'test-secret-key',
            'region'                  => 'us-east-1',
            'bucket'                  => 'emun-test',
            'endpoint'                => '',
            'use_path_style_endpoint' => false,
            'prefix'                  => '',
        ];
    }

    /**
     * Create S3Storage using AWS SDK MockHandler.
     *
     * @param array<int, Result> $responses
     */
    private function createStorage(array $responses): S3Storage
    {
        $mock = new MockHandler();

        foreach ($responses as $response) {
            $mock->append($response);
        }

        $client = new S3Client([
            'version'     => 'latest',
            'region'      => 'us-east-1',
            'credentials' => [
                'key'    => 'test-access-key',
                'secret' => 'test-secret-key',
            ],
            'handler' => $mock,
        ]);

        return new S3Storage(
            $this->validConfig(),
            $client
        );
    }

    /**
     * Create a readable PHP stream.
     *
     * @return resource
     */
    private function createReadableStream(string $content)
    {
        $stream = fopen('php://temp', 'w+b');

        if ($stream === false) {
            throw new \RuntimeException(
                'Unable to create temporary stream.'
            );
        }

        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    public function testWriteStreamUploadsObject(): void
    {
        $storage = $this->createStorage([
            new Result([
                'ETag' => '"test-etag"',
            ]),
        ]);

        $content = 'Emun S3 upload test';
        $stream = $this->createReadableStream($content);

        try {
            $storage->writeStream(
                'documents/test.txt',
                $stream
            );

            $this->assertTrue(true);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function testReadStreamDownloadsObject(): void
    {
        $content = 'Emun S3 download test';

        $storage = $this->createStorage([
            new Result([
                'Body' => Utils::streamFor($content),
                'ContentLength' => strlen($content),
                'ContentType'   => 'text/plain',
            ]),
        ]);

        $stream = $storage->readStream(
            'documents/test.txt'
        );

        $this->assertIsResource($stream);

        try {
            $this->assertSame(
                $content,
                stream_get_contents($stream)
            );
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function testDeleteRemovesObject(): void
    {
        $storage = $this->createStorage([
            new Result([]),
        ]);

        $storage->delete('documents/test.txt');

        $this->assertTrue(true);
    }
}
