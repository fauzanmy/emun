<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Storage;

use App\Libraries\Storage\S3Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class S3StorageTest extends TestCase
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

    public function testRejectsEmptyBucket(): void
    {
        $config = $this->validConfig();
        $config['bucket'] = '';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'S3 bucket is not configured.'
        );

        new S3Storage($config);
    }

    public function testRejectsEmptyRegion(): void
    {
        $config = $this->validConfig();
        $config['region'] = '';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'S3 region is not configured.'
        );

        new S3Storage($config);
    }

    public function testRejectsIncompleteCredentials(): void
    {
        $config = $this->validConfig();
        $config['secret'] = '';

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Both S3 access key and secret key must be configured.'
        );

        new S3Storage($config);
    }

    public function testAllowsDefaultCredentialProviderChain(): void
    {
        $config = $this->validConfig();
        $config['key'] = '';
        $config['secret'] = '';

        $storage = new S3Storage($config);

        $this->assertInstanceOf(S3Storage::class, $storage);
    }

    public function testRejectsInvalidEndpoint(): void
    {
        $config = $this->validConfig();
        $config['endpoint'] = 'not-a-valid-url';

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Invalid S3 endpoint.'
        );

        new S3Storage($config);
    }

    public function testRejectsUnsupportedEndpointScheme(): void
    {
        $config = $this->validConfig();
        $config['endpoint'] = 'ftp://storage.example.com';

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'S3 endpoint must use HTTP or HTTPS.'
        );

        new S3Storage($config);
    }

    public function testAcceptsCustomS3Endpoint(): void
    {
        $config = $this->validConfig();
        $config['endpoint'] = 'https://s3.example.com';
        $config['use_path_style_endpoint'] = true;
        $config['prefix'] = 'emun/repository';

        $storage = new S3Storage($config);

        $this->assertInstanceOf(S3Storage::class, $storage);
    }

    public function testRejectsInvalidPathStyleConfiguration(): void
    {
        $config = $this->validConfig();
        $config['use_path_style_endpoint'] = 'invalid';

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Invalid S3 path-style endpoint configuration.'
        );

        new S3Storage($config);
    }

    public function testLocalPathAlwaysReturnsNull(): void
    {
        $storage = new S3Storage($this->validConfig());

        $this->assertNull(
            $storage->localPath('documents/example.pdf')
        );
    }

    #[DataProvider('invalidPaths')]
    public function testRejectsInvalidStoragePaths(string $path): void
    {
        $storage = new S3Storage($this->validConfig());

        $this->expectException(InvalidArgumentException::class);

        $storage->exists($path);
    }

    public static function invalidPaths(): array
    {
        return [
            'parent traversal' => ['../secret.txt'],
            'nested traversal' => ['documents/../secret.txt'],
            'absolute path'    => ['/etc/passwd'],
            'windows path'     => ['C:/secret.txt'],
            'backslash'        => ['documents\\secret.txt'],
            'empty segment'    => ['documents//file.txt'],
            'dot segment'      => ['documents/./file.txt'],
            'empty path'       => [''],
        ];
    }
}
