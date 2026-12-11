<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Storage;

use App\Libraries\Storage\LocalStorage;
use PHPUnit\Framework\TestCase;

final class LocalStorageVisibilityTest extends TestCase
{
    public function testLocalDiskDoesNotExposePublicUrlAndSupportsVisibility(): void
    {
        $root = sys_get_temp_dir() . '/emun-local-visibility-' . bin2hex(random_bytes(6));
        $storage = new LocalStorage($root);

        try {
            $stream = fopen('php://temp', 'w+b');
            fwrite($stream, 'private preview');
            rewind($stream);
            $storage->writeStream('images/previews/test.webp', $stream);
            fclose($stream);

            $storage->setVisibility('images/previews/test.webp', 'private');

            self::assertNull($storage->publicUrl('images/previews/test.webp'));
            self::assertTrue($storage->exists('images/previews/test.webp'));
        } finally {
            $file = $root . '/images/previews/test.webp';
            if (is_file($file)) {
                @unlink($file);
            }
            @rmdir($root . '/images/previews');
            @rmdir($root . '/images');
            @rmdir($root);
        }
    }
}
