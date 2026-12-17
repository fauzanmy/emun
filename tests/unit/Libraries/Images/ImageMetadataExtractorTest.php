<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Images;

use App\Libraries\Images\ImageMetadataExtractor;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ImageMetadataExtractorTest extends CIUnitTestCase
{
    private string $directory;

    private ImageMetadataExtractor $extractor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir()
            . '/emun-image-metadata-'
            . bin2hex(random_bytes(4));

        mkdir($this->directory, 0775, true);

        $this->extractor = new ImageMetadataExtractor();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->directory);

        parent::tearDown();
    }

    public function testExtractsDimensionsAndFormatFromPngContent(): void
    {
        $path = $this->createPng(640, 480);

        $this->assertSame(
            [
                'width'  => 640,
                'height' => 480,
                'format' => 'png',
            ],
            $this->extractor->extract($path, 'image/png')
        );
    }

    public function testRejectsMimeTypeThatDoesNotMatchImageContent(): void
    {
        $path = $this->createPng(320, 200);

        $this->assertNull(
            $this->extractor->extract($path, 'image/jpeg')
        );
    }

    public function testReturnsNullForNonImageMimeType(): void
    {
        $path = $this->createPng(100, 100);

        $this->assertNull(
            $this->extractor->extract($path, 'application/pdf')
        );
    }

    public function testReturnsNullForMissingOrUnreadableSource(): void
    {
        $this->assertNull(
            $this->extractor->extract(
                $this->directory . '/missing.png',
                'image/png'
            )
        );
    }

    private function createPng(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $path = $this->directory . '/image-' . bin2hex(random_bytes(3)) . '.png';

        try {
            $this->assertTrue(imagepng($image, $path));
        } finally {
            imagedestroy($image);
        }

        return $path;
    }
}
