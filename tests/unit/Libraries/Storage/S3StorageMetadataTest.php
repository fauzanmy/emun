<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Storage;

use App\Libraries\Storage\S3Storage;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use PHPUnit\Framework\TestCase;

class S3StorageMetadataTest extends TestCase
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
    private function createStorage(
        array $responses,
        array $configOverrides = []
    ): S3Storage {
        $config = array_merge(
            $this->validConfig(),
            $configOverrides
        );

        $mock = new MockHandler();

        foreach ($responses as $response) {
            $mock->append($response);
        }

        $clientConfig = [
            'version'     => 'latest',
            'region'      => $config['region'],
            'credentials' => [
                'key'    => $config['key'],
                'secret' => $config['secret'],
            ],
            'handler' => $mock,
        ];

        if ($config['endpoint'] !== '') {
            $clientConfig['endpoint'] = $config['endpoint'];
        }

        $clientConfig['use_path_style_endpoint'] =
            $config['use_path_style_endpoint'];

        $client = new S3Client($clientConfig);

        return new S3Storage($config, $client);
    }

    public function testExistsReturnsTrueWhenObjectExists(): void
    {
        $storage = $this->createStorage([
            new Result([
                'ContentLength' => 1024,
                'ContentType'   => 'text/plain',
            ]),
        ]);

        $this->assertTrue(
            $storage->exists('documents/test.txt')
        );
    }

    public function testFileSizeReturnsObjectSize(): void
    {
        $storage = $this->createStorage([
            new Result([
                'ContentLength' => 2048,
                'ContentType'   => 'application/pdf',
            ]),
        ]);

        $this->assertSame(
            2048,
            $storage->fileSize('documents/test.pdf')
        );
    }

    public function testMimeTypeReturnsObjectMimeType(): void
    {
        $storage = $this->createStorage([
            new Result([
                'ContentLength' => 1024,
                'ContentType'   => 'application/pdf',
            ]),
        ]);

        $this->assertSame(
            'application/pdf',
            $storage->mimeType('documents/test.pdf')
        );
    }

    public function testTemporaryUrlReturnsPresignedUrl(): void
    {
        $storage = $this->createStorage([]);

        $expiresAt = new \DateTimeImmutable('+15 minutes');

        $url = $storage->temporaryUrl(
            'documents/test.pdf',
            $expiresAt
        );

        $this->assertNotNull($url);
        $this->assertStringContainsString(
            'X-Amz-Algorithm=AWS4-HMAC-SHA256',
            $url
        );
        $this->assertStringContainsString(
            'X-Amz-Signature=',
            $url
        );
    }

    public function testTemporaryUrlIncludesConfiguredPrefix(): void
    {
        $storage = $this->createStorage(
            [],
            [
                'endpoint'                => 'https://s3.example.test',
                'use_path_style_endpoint' => true,
                'prefix'                  => 'emun-files',
            ]
        );

        $url = $storage->temporaryUrl(
            'documents/test.pdf',
            new \DateTimeImmutable('+15 minutes')
        );

        $this->assertNotNull($url);

        $path = parse_url($url, PHP_URL_PATH);

        $this->assertSame(
            '/emun-test/emun-files/documents/test.pdf',
            $path
        );
    }
}
