<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Storage;

use App\Libraries\Storage\S3Storage;
use PHPUnit\Framework\TestCase;

final class S3StoragePublicUrlTest extends TestCase
{
    private function config(): array
    {
        return [
            'driver' => 's3',
            'key' => 'test-access-key',
            'secret' => 'test-secret-key',
            'region' => 'us-east-1',
            'bucket' => 'emun-test',
            'endpoint' => '',
            'public_url' => 'https://cdn.example.com',
            'use_path_style_endpoint' => false,
            'prefix' => 'emun',
        ];
    }

    public function testPublicUrlAddsPrefixExactlyOnceAndEncodesSegments(): void
    {
        $storage = new S3Storage($this->config());

        self::assertSame(
            'https://cdn.example.com/emun/thumbnails/2026/12/example%20file.webp',
            $storage->publicUrl('thumbnails/2026/12/example file.webp')
        );
    }

    public function testPublicUrlIsNullWhenNotConfigured(): void
    {
        $config = $this->config();
        $config['public_url'] = '';
        $storage = new S3Storage($config);

        self::assertNull($storage->publicUrl('thumbnails/example.webp'));
    }
}
