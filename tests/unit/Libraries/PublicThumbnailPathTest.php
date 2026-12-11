<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries;

use App\Libraries\PublicThumbnailPath;
use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;

/** @internal */
final class PublicThumbnailPathTest extends CIUnitTestCase
{
    private PublicThumbnailPath $paths;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paths = new PublicThumbnailPath();
    }

    public function testThumbnailPathUsesCreationYearAndMonth(): void
    {
        $path = $this->paths->relativePath(42, [
            'stored_name' => '0123456789abcdef0123456789abcdef.webp',
            'created_at' => '2026-12-09 10:15:30',
        ]);

        $this->assertSame(
            '2026/12/item-42-0123456789abcdef0123456789abcdef-s.webp',
            $path
        );
    }

    public function testSmallMediumAndLargeVariantsUseCompactFilenameSuffixes(): void
    {
        $file = [
            'stored_name' => '0123456789abcdef0123456789abcdef.webp',
            'created_at' => '2027-01-01 00:00:00',
        ];

        $this->assertSame(
            '2027/01/item-42-0123456789abcdef0123456789abcdef-s.webp',
            $this->paths->relativePath(42, $file, 'small')
        );
        $this->assertSame(
            '2027/01/item-42-0123456789abcdef0123456789abcdef-m.webp',
            $this->paths->relativePath(42, $file, 'medium')
        );
        $this->assertSame(
            '2027/01/item-42-0123456789abcdef0123456789abcdef-l.webp',
            $this->paths->relativePath(42, $file, 'large')
        );
    }

    public function testVariantCanBeReadFromMetadataWhenNotExplicitlyProvided(): void
    {
        $path = $this->paths->relativePath(7, [
            'stored_name' => '0123456789abcdef0123456789abcdef.jpg',
            'created_at' => '2026-03-31 23:59:59',
            'metadata' => ['variant' => 'medium'],
        ]);

        $this->assertSame(
            '2026/03/item-7-0123456789abcdef0123456789abcdef-m.jpg',
            $path
        );
    }

    public function testRejectsInvalidCreationTimestamp(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->paths->relativePath(42, [
            'stored_name' => '0123456789abcdef0123456789abcdef.webp',
            'created_at' => 'not-a-date',
        ]);
    }

    public function testRejectsPathTraversalInStoredName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->paths->relativePath(42, [
            'stored_name' => '../../index.php',
            'created_at' => '2026-12-09 10:15:30',
        ]);
    }

    public function testRejectsUnknownVariant(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->paths->relativePath(42, [
            'stored_name' => '0123456789abcdef0123456789abcdef.webp',
            'created_at' => '2026-12-09 10:15:30',
        ], 'original');
    }

    public function testRejectsNonPositiveItemId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->paths->relativePath(0, [
            'stored_name' => '0123456789abcdef0123456789abcdef.webp',
            'created_at' => '2026-12-09 10:15:30',
        ]);
    }
}
